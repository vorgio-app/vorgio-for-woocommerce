<?php

declare(strict_types=1);

use Vorgio\Webhooks;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Webhook\WebhookController;

const SECRET = 'whsec_test_secret_value';

function vorgio_test_webhook_request(array $payload, ?int $clockSkew = null): WP_REST_Request
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature = Webhooks::sign($body, SECRET, $clockSkew !== null ? time() + $clockSkew : null);

    $req = new WP_REST_Request();
    $req->set_body($body);
    $req->set_header('Vorgio-Signature', $signature);

    return $req;
}

function vorgio_test_event_payload(string $type, int $orderId, string $invoiceId, string $invoiceNumber): array
{
    return [
        'id' => 'evt_test_'.$type,
        'type' => $type,
        'created_at' => '2026-05-10T10:00:00Z',
        'data' => [
            'invoice' => [
                'id' => $invoiceId,
                'number' => $invoiceNumber,
                'url' => 'https://vorgio.app/acme/invoices/'.$invoiceId,
            ],
            'client' => ['id' => 'cli_test'],
        ],
        'metadata' => [
            'wc_order_id' => $orderId,
            'wc_order_number' => (string) $orderId,
            'source' => 'vorgio-for-woocommerce',
        ],
    ];
}

function vorgio_test_make_order(int $id): WC_OrderStub
{
    $order = new WC_OrderStub(id: $id);
    $order->set_payment_method(Gateway::ID);
    $order->update_status('on-hold');
    $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, 'inv_'.$id);

    return $order;
}

it('rejects requests when no webhook secret is configured', function () {
    vorgio_test_set_settings(['api_token' => 'act_x']);

    $controller = new WebhookController();
    $response = $controller->handle(new WP_REST_Request());

    expect($response)->toBeInstanceOf(WP_Error::class)
        ->and($response->get_error_code())->toBe('vorgio_webhook_not_configured');
});

it('rejects requests with a tampered payload', function () {
    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $request = vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 1, 'inv_1', '2026-0001'));
    $request->set_body($request->get_body().'tampered');

    $response = (new WebhookController())->handle($request);

    expect($response)->toBeInstanceOf(WP_Error::class)
        ->and($response->get_error_code())->toBe('vorgio_webhook_invalid_signature');
});

it('moves the order to the configured status on invoice.sent when trigger=invoice.sent', function () {
    $order = vorgio_test_make_order(300);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $request = vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 300, 'inv_300', '2026-0300'));
    $response = (new WebhookController())->handle($request);

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('processing');
});

it('only adds a note on invoice.sent when trigger=invoice.paid', function () {
    $order = vorgio_test_make_order(301);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $request = vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 301, 'inv_301', '2026-0301'));
    (new WebhookController())->handle($request);

    expect($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->not->toBeEmpty();
});

it('marks the order paid and transitions on invoice.paid', function () {
    $order = vorgio_test_make_order(302);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $request = vorgio_test_webhook_request(vorgio_test_event_payload('invoice.paid', 302, 'inv_302', '2026-0302'));
    (new WebhookController())->handle($request);

    expect($order->get_status())->toBe('processing')
        ->and($order->is_paid())->toBeTrue();
});

it('ignores events whose metadata points at an unknown order', function () {
    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
    ]);

    $request = vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 999999, 'inv_x', '2026-9999'));
    $response = (new WebhookController())->handle($request);

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200);
});

it('falls back to looking up by invoice ID when wc_order_id is missing', function () {
    $order = vorgio_test_make_order(303);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'completed',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 303, 'inv_303', '2026-0303');
    unset($payload['metadata']['wc_order_id']);

    $request = vorgio_test_webhook_request($payload);
    (new WebhookController())->handle($request);

    expect($order->get_status())->toBe('completed');
});

it('accepts a signature header carrying an old and the current v1 value during secret rotation', function () {
    $order = vorgio_test_make_order(304);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $body = json_encode(vorgio_test_event_payload('invoice.sent', 304, 'inv_304', '2026-0304'), JSON_THROW_ON_ERROR);
    $timestamp = time();
    $old = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_previous_secret');
    $current = hash_hmac('sha256', $timestamp.'.'.$body, SECRET);

    $request = new WP_REST_Request();
    $request->set_body($body);
    $request->set_header('Vorgio-Signature', 't='.$timestamp.',v1='.$old.',v1='.$current);

    $response = (new WebhookController())->handle($request);

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('processing');
});

it('rejects a signature header whose v1 values were all made with foreign secrets', function () {
    $order = vorgio_test_make_order(305);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $body = json_encode(vorgio_test_event_payload('invoice.sent', 305, 'inv_305', '2026-0305'), JSON_THROW_ON_ERROR);
    $timestamp = time();
    $foreignA = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_foreign_a');
    $foreignB = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_foreign_b');

    $request = new WP_REST_Request();
    $request->set_body($body);
    $request->set_header('Vorgio-Signature', 't='.$timestamp.',v1='.$foreignA.',v1='.$foreignB);

    $response = (new WebhookController())->handle($request);

    expect($response)->toBeInstanceOf(WP_Error::class)
        ->and($response->get_error_code())->toBe('vorgio_webhook_invalid_signature')
        ->and($order->get_status())->toBe('on-hold');
});

/**
 * The keys of `$order`'s meta writes that touched the invoice url.
 *
 * @return array<int, string>
 */
function vorgio_test_invoice_url_writes(WC_OrderStub $order): array
{
    return array_values(array_filter(
        $order->get_meta_writes(),
        static fn (string $key): bool => $key === CheckoutHandler::META_INVOICE_URL,
    ));
}

/**
 * The order's meta as it stood at its last save(), so a test sees what was persisted.
 *
 * @return array<string, string>
 */
function vorgio_test_last_saved_meta(WC_OrderStub $order): array
{
    $saved = $order->get_saved_meta();

    return $saved === [] ? [] : $saved[array_key_last($saved)];
}

it('backfills the invoice url on invoice.sent without an extra status change or note', function () {
    $order = vorgio_test_make_order(310);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 310, 'inv_310', '2026-0310')),
    );

    expect($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('https://vorgio.app/acme/invoices/inv_310')
        ->and(vorgio_test_last_saved_meta($order)[CheckoutHandler::META_INVOICE_URL] ?? null)
        ->toBe('https://vorgio.app/acme/invoices/inv_310')
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => 'Vorgio confirmed invoice 2026-0310 was sent.']]);
});

it('backfills the invoice url on invoice.paid', function () {
    $order = vorgio_test_make_order(311);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.paid', 311, 'inv_311', '2026-0311')),
    );

    expect($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('https://vorgio.app/acme/invoices/inv_311')
        ->and(vorgio_test_last_saved_meta($order)[CheckoutHandler::META_INVOICE_URL] ?? null)
        ->toBe('https://vorgio.app/acme/invoices/inv_311')
        ->and($order->get_status())->toBe('processing')
        ->and($order->get_notes())->toBe([['type' => 'status', 'fn' => 'Vorgio marked invoice 2026-0311 as paid.']]);
});

it('leaves the stored invoice url untouched when the event carries no url', function () {
    $order = vorgio_test_make_order(312);
    $order->update_meta_data(CheckoutHandler::META_INVOICE_URL, 'https://vorgio.app/acme/invoices/inv_312');

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 312, 'inv_312', '2026-0312');
    unset($payload['data']['invoice']['url']);
    (new WebhookController())->handle(vorgio_test_webhook_request($payload));

    expect($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('https://vorgio.app/acme/invoices/inv_312')
        ->and(vorgio_test_invoice_url_writes($order))->toHaveCount(1)
        ->and($order->get_status())->toBe('processing');
});

it('treats a null invoice url like an absent one', function () {
    $order = vorgio_test_make_order(313);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 313, 'inv_313', '2026-0313');
    $payload['data']['invoice']['url'] = null;
    (new WebhookController())->handle(vorgio_test_webhook_request($payload));

    expect(vorgio_test_invoice_url_writes($order))->toBe([])
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('')
        ->and($order->get_status())->toBe('processing');
});

it('writes the invoice url and the note only once when a delivery is repeated', function () {
    $order = vorgio_test_make_order(314);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 314, 'inv_314', '2026-0314');
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($payload));
    $controller->handle(vorgio_test_webhook_request($payload));

    expect(vorgio_test_invoice_url_writes($order))->toBe([CheckoutHandler::META_INVOICE_URL])
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('https://vorgio.app/acme/invoices/inv_314')
        ->and($order->get_status())->toBe('processing')
        ->and($order->get_notes())->toBe([['type' => 'status', 'fn' => 'Vorgio confirmed invoice 2026-0314 was sent.']]);
});

/**
 * The event ids the order recorded as handled, as persisted at its last save().
 *
 * @return array<int, string>
 */
function vorgio_test_recorded_event_ids(WC_OrderStub $order): array
{
    $stored = vorgio_test_last_saved_meta($order)[WebhookController::META_HANDLED_EVENTS] ?? '';
    $ids = json_decode($stored, true);

    return is_array($ids) ? $ids : [];
}

it('adds one note when an invoice.sent delivery is repeated with trigger=invoice.paid', function () {
    $order = vorgio_test_make_order(320);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 320, 'inv_320', '2026-0320');
    $controller = new WebhookController();
    $first = $controller->handle(vorgio_test_webhook_request($payload));
    $repeat = $controller->handle(vorgio_test_webhook_request($payload));

    expect($first->get_status())->toBe(200)
        ->and($repeat)->toBeInstanceOf(WP_REST_Response::class)
        ->and($repeat->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => 'Vorgio confirmed invoice 2026-0320 was sent.']])
        ->and($order->get_saved_meta())->toHaveCount(1);
});

it('adds one note when an invoice.paid delivery is repeated on a processing order', function () {
    $order = vorgio_test_make_order(321);
    $order->update_status('processing');

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.paid', 321, 'inv_321', '2026-0321');
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($payload));
    $controller->handle(vorgio_test_webhook_request($payload));

    expect($order->get_status())->toBe('processing')
        ->and($order->is_paid())->toBeTrue()
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => 'Vorgio marked invoice 2026-0321 as paid.']])
        ->and($order->get_saved_meta())->toHaveCount(1);
});

it('still handles a new event id after a repeated one', function () {
    $order = vorgio_test_make_order(322);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $sent = vorgio_test_event_payload('invoice.sent', 322, 'inv_322', '2026-0322');
    $paid = vorgio_test_event_payload('invoice.paid', 322, 'inv_322', '2026-0322');
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($sent));
    $controller->handle(vorgio_test_webhook_request($sent));
    $controller->handle(vorgio_test_webhook_request($paid));

    expect($order->get_status())->toBe('processing')
        ->and($order->is_paid())->toBeTrue()
        ->and($order->get_notes())->toBe([
            ['type' => 'note', 'fn' => 'Vorgio confirmed invoice 2026-0322 was sent.'],
            ['type' => 'status', 'fn' => 'Vorgio marked invoice 2026-0322 as paid.'],
        ])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent', 'evt_test_invoice.paid']);
});

it('persists the handled event id in the same save as the change it guards', function () {
    $order = vorgio_test_make_order(323);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 323, 'inv_323', '2026-0323')),
    );

    expect($order->get_saved_meta())->toHaveCount(1)
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent']);
});

it('keeps only the last 20 handled event ids', function () {
    $order = vorgio_test_make_order(324);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $controller = new WebhookController();
    foreach (range(1, 21) as $n) {
        $payload = vorgio_test_event_payload('invoice.sent', 324, 'inv_324', '2026-0324');
        $payload['id'] = 'evt_'.$n;
        $controller->handle(vorgio_test_webhook_request($payload));
    }

    $ids = vorgio_test_recorded_event_ids($order);

    expect($ids)->toHaveCount(20)
        ->and($ids[0])->toBe('evt_2')
        ->and($ids[19])->toBe('evt_21')
        ->and($order->get_notes())->toHaveCount(21);
});

it('handles events without an id every time, without recording them', function () {
    $order = vorgio_test_make_order(325);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 325, 'inv_325', '2026-0325');
    unset($payload['id']);
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($payload));
    $controller->handle(vorgio_test_webhook_request($payload));

    expect($order->get_notes())->toHaveCount(2)
        ->and($order->get_meta(WebhookController::META_HANDLED_EVENTS))->toBe('');
});
