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

const VORGIO_TEST_FOREIGN_NOTE = 'Vorgio sent %s for invoice %s, which is not this order\'s invoice; the order was left unchanged.';

/**
 * An order whose checkout stored no invoice id, e.g. after a lost answer.
 */
function vorgio_test_order_without_invoice(int $id, string $status = 'failed'): WC_OrderStub
{
    $order = new WC_OrderStub(id: $id);
    $order->set_payment_method(Gateway::ID);
    $order->update_status($status);

    return $order;
}

it('leaves an order without an invoice id unchanged on invoice.sent and notes it once', function () {
    $order = vorgio_test_order_without_invoice(330);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 330, 'inv_lost_330', '2026-0330');
    $controller = new WebhookController();
    $first = $controller->handle(vorgio_test_webhook_request($payload));
    $repeat = $controller->handle(vorgio_test_webhook_request($payload));

    expect($first->get_status())->toBe(200)
        ->and($repeat->get_status())->toBe(200)
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('')
        ->and($order->is_paid())->toBeFalse()
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-0330')]])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent']);
});

it('changes nothing on invoice.paid naming another invoice than the order holds', function () {
    $order = vorgio_test_make_order(331);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.paid', 331, 'inv_other_331', '2026-9331')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->is_paid())->toBeFalse()
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('inv_331')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.paid', '2026-9331')]]);
});

it('asks for redelivery while the order\'s checkout waits for its answer, then applies the event', function () {
    $order = vorgio_test_order_without_invoice(332, 'pending');
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) time());

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_event_payload('invoice.sent', 332, 'inv_332', '2026-0332');
    $controller = new WebhookController();
    $deferred = $controller->handle(vorgio_test_webhook_request($payload));

    $notesWhileDeferred = $order->get_notes();
    $savesWhileDeferred = count($order->get_saved_meta());

    // The checkout's answer arrives and is stored.
    $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, 'inv_332');
    $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT);
    $order->update_status('on-hold');

    $redelivered = $controller->handle(vorgio_test_webhook_request($payload));

    expect($deferred)->toBeInstanceOf(WP_Error::class)
        ->and($deferred->get_error_code())->toBe('vorgio_webhook_checkout_in_flight')
        ->and($deferred->get_error_data())->toBe(['status' => 409])
        ->and($notesWhileDeferred)->toBe([])
        ->and($savesWhileDeferred)->toBe(0)
        ->and($redelivered->get_status())->toBe(200)
        ->and($order->get_status())->toBe('processing')
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent']);
});

it('treats an in-flight mark older than ten minutes as a lost checkout', function () {
    $order = vorgio_test_order_without_invoice(333);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) (time() - 601));

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 333, 'inv_lost_333', '2026-0333')),
    );

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-0333')]]);
});

it('notes an event for another invoice even while a checkout of an order holding an invoice is in flight', function () {
    $order = vorgio_test_make_order(334);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) time());

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 334, 'inv_other_334', '2026-9334')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-9334')]]);
});

const VORGIO_TEST_OWN_OPERATION_ID = '019b4a10-0000-7000-8000-000000000001';
const VORGIO_TEST_OTHER_OPERATION_ID = '019b4a10-0000-7000-8000-000000000002';

/**
 * An event payload whose invoice carries the operation id of the checkout
 * attempt that created it, as invoices from 1.0.2 on do.
 */
function vorgio_test_attempt_payload(string $type, int $orderId, string $invoiceId, string $invoiceNumber, string $operationId): array
{
    $payload = vorgio_test_event_payload($type, $orderId, $invoiceId, $invoiceNumber);
    $payload['metadata']['wc_operation_id'] = $operationId;

    return $payload;
}

it('acknowledges an event for another attempt\'s invoice without a note and without a 409 while a checkout is in flight', function () {
    $order = vorgio_test_order_without_invoice(380, 'pending');
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_OWN_OPERATION_ID);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) time());

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_attempt_payload('invoice.sent', 380, 'inv_other_shop_380', 'TEST-2026-12-02', VORGIO_TEST_OTHER_OPERATION_ID),
    ));

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('pending')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('')
        ->and($order->get_notes())->toBe([])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent']);
});

it('acknowledges an event for another attempt\'s invoice on an order holding its own without a note', function (string $type) {
    $order = vorgio_test_make_order(381);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_OWN_OPERATION_ID);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_attempt_payload($type, 381, 'inv_other_shop_381', 'TEST-2026-12-15', VORGIO_TEST_OTHER_OPERATION_ID),
    ));

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->is_paid())->toBeFalse()
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('inv_381')
        ->and($order->get_notes())->toBe([])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_'.$type]);
})->with(['invoice.sent', 'invoice.paid', 'invoice.reminder_sent']);

it('acknowledges an event carrying an operation id on an order that has none without a note', function () {
    // E.g. the orphan clean-up cancelled this order's lost attempt and cleared its id.
    $order = vorgio_test_order_without_invoice(382);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_attempt_payload('invoice.sent', 382, 'inv_lost_382', '2026-0382', VORGIO_TEST_OTHER_OPERATION_ID),
    ));

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_notes())->toBe([])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent']);
});

it('still asks for redelivery of an event of the order\'s own attempt while its checkout is in flight', function () {
    $order = vorgio_test_order_without_invoice(383, 'pending');
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_OWN_OPERATION_ID);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) time());

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $payload = vorgio_test_attempt_payload('invoice.sent', 383, 'inv_383', '2026-0383', VORGIO_TEST_OWN_OPERATION_ID);
    $controller = new WebhookController();
    $deferred = $controller->handle(vorgio_test_webhook_request($payload));

    $notesWhileDeferred = $order->get_notes();

    // The checkout's answer arrives and is stored.
    $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, 'inv_383');
    $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT);
    $order->update_status('on-hold');

    $redelivered = $controller->handle(vorgio_test_webhook_request($payload));

    expect($deferred)->toBeInstanceOf(WP_Error::class)
        ->and($deferred->get_error_data())->toBe(['status' => 409])
        ->and($notesWhileDeferred)->toBe([])
        ->and($redelivered->get_status())->toBe(200)
        ->and($order->get_status())->toBe('processing');
});

it('notes an event for another invoice of the order\'s own attempt as today', function () {
    $order = vorgio_test_order_without_invoice(384);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_OWN_OPERATION_ID);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_attempt_payload('invoice.sent', 384, 'inv_lost_384', '2026-0384', VORGIO_TEST_OWN_OPERATION_ID),
    ));

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-0384')]]);
});

it('notes an event without an operation id for another invoice as today, also on an order that has one', function () {
    $order = vorgio_test_order_without_invoice(385);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_OWN_OPERATION_ID);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_event_payload('invoice.sent', 385, 'inv_lost_385', '2026-0385'),
    ));

    expect($response->get_status())->toBe(200)
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-0385')]]);
});

it('applies an event for the order\'s own invoice whatever operation id it carries', function () {
    // The attempt check sits only on the branch of invoices the order does not hold.
    $order = vorgio_test_make_order(386);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $response = (new WebhookController())->handle(vorgio_test_webhook_request(
        vorgio_test_attempt_payload('invoice.sent', 386, 'inv_386', '2026-0386', VORGIO_TEST_OTHER_OPERATION_ID),
    ));

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('processing');
});

it('ignores an unhandled event type for an order without notes', function () {
    $order = vorgio_test_order_without_invoice(335);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_event_payload('invoice.created', 335, 'inv_lost_335', '2026-0335')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_notes())->toBe([])
        ->and($order->get_saved_meta())->toBe([]);
});

const VORGIO_TEST_WEBHOOK_CANCELLED_NOTE = 'Vorgio invoice %s was cancelled.';

/**
 * An `invoice.cancelled` payload in the server's shape: the original
 * invoice, the reversing Stornorechnung and the original's metadata.
 */
function vorgio_test_cancelled_payload(int $orderId, string $invoiceId, string $invoiceNumber): array
{
    $payload = vorgio_test_event_payload('invoice.cancelled', $orderId, $invoiceId, $invoiceNumber);
    $payload['data']['invoice']['cancelled_at'] = '2026-05-12T09:00:00Z';
    $payload['data']['storno'] = ['id' => 'inv_storno_'.$orderId, 'number' => 'S-'.$invoiceNumber];

    return $payload;
}

/**
 * An `invoice.reminder_sent` payload in the server's shape.
 */
function vorgio_test_reminder_payload(int $orderId, string $invoiceId, string $invoiceNumber, ?string $payBy = '2026-06-01'): array
{
    $payload = vorgio_test_event_payload('invoice.reminder_sent', $orderId, $invoiceId, $invoiceNumber);
    $payload['data']['reminder'] = [
        'id' => 7,
        'level' => 'first',
        'fee' => 500,
        'interest' => null,
        'flat_fee' => null,
        'total_due' => 12400,
        'pay_by' => $payBy,
    ];

    return $payload;
}

it('cancels a waiting order on invoice.cancelled for its own invoice', function (string $status) {
    $order = vorgio_test_make_order(350);
    $order->update_status($status);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_cancelled_payload(350, 'inv_350', '2026-0350')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('cancelled')
        ->and($order->get_notes())->toBe([['type' => 'status', 'fn' => sprintf(VORGIO_TEST_WEBHOOK_CANCELLED_NOTE, '2026-0350')]])
        ->and($order->get_saved_meta())->toHaveCount(1)
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.cancelled']);
})->with(['on-hold', 'pending']);

it('only notes invoice.cancelled on an order past waiting for payment', function (string $status) {
    $order = vorgio_test_make_order(351);
    $order->update_status($status);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_cancelled_payload(351, 'inv_351', '2026-0351')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe($status)
        ->and($order->get_date_paid())->toBeNull()
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_WEBHOOK_CANCELLED_NOTE, '2026-0351')]])
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.cancelled']);
})->with(['processing', 'completed', 'cancelled', 'failed']);

it('acknowledges invoice.cancelled for an unknown order without touching any order', function () {
    $other = vorgio_test_make_order(352);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_cancelled_payload(999352, 'inv_unknown_352', '2026-9352')),
    );

    expect($response)->toBeInstanceOf(WP_REST_Response::class)
        ->and($response->get_status())->toBe(200)
        ->and($other->get_status())->toBe('on-hold')
        ->and($other->get_notes())->toBe([])
        ->and($other->get_saved_meta())->toBe([]);
});

it('cancels once and notes once when an invoice.cancelled delivery is repeated', function () {
    $order = vorgio_test_make_order(353);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $payload = vorgio_test_cancelled_payload(353, 'inv_353', '2026-0353');
    $controller = new WebhookController();
    $first = $controller->handle(vorgio_test_webhook_request($payload));
    // The merchant re-opens the order before the retry arrives.
    $order->update_status('on-hold');
    $repeat = $controller->handle(vorgio_test_webhook_request($payload));

    expect($first->get_status())->toBe(200)
        ->and($repeat->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([['type' => 'status', 'fn' => sprintf(VORGIO_TEST_WEBHOOK_CANCELLED_NOTE, '2026-0353')]])
        ->and($order->get_saved_meta())->toHaveCount(1);
});

it('acknowledges invoice.cancelled for an invoice the order does not hold without a note', function () {
    $order = vorgio_test_make_order(354);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $payload = vorgio_test_cancelled_payload(354, 'inv_orphan_354', '2026-9354');
    $controller = new WebhookController();
    $first = $controller->handle(vorgio_test_webhook_request($payload));
    $repeat = $controller->handle(vorgio_test_webhook_request($payload));

    expect($first->get_status())->toBe(200)
        ->and($repeat->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([])
        ->and($order->get_saved_meta())->toHaveCount(1)
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.cancelled']);
});

it('asks for redelivery of invoice.cancelled while the order\'s checkout waits for its answer', function () {
    $order = vorgio_test_order_without_invoice(355, 'pending');
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_STARTED_AT, (string) time());

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_cancelled_payload(355, 'inv_355', '2026-0355')),
    );

    expect($response)->toBeInstanceOf(WP_Error::class)
        ->and($response->get_error_data())->toBe(['status' => 409])
        ->and($order->get_status())->toBe('pending')
        ->and($order->get_notes())->toBe([])
        ->and($order->get_saved_meta())->toBe([]);
});

it('notes invoice.reminder_sent with the date it asks payment by', function () {
    $order = vorgio_test_make_order(360);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $response = (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_reminder_payload(360, 'inv_360', '2026-0360')),
    );

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->is_paid())->toBeFalse()
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => 'Vorgio sent a payment reminder for invoice 2026-0360, payable by June 1, 2026.']])
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('')
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.reminder_sent']);
});

it('writes the reminder date in the date format of the site, on the same day in every timezone', function (string $timezone) {
    $order = vorgio_test_make_order(362);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);
    update_option('date_format', 'd.m.Y');
    update_option('timezone_string', $timezone);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_reminder_payload(362, 'inv_362', '2026-0362', '2027-01-15')),
    );

    expect($order->get_notes()[0]['fn'])->toBe('Vorgio sent a payment reminder for invoice 2026-0362, payable by 15.01.2027.');
})->with(['Europe/Berlin', 'America/Los_Angeles', 'Pacific/Auckland']);

it('keeps a reminder date it cannot read as it came', function () {
    $order = vorgio_test_make_order(363);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_reminder_payload(363, 'inv_363', '2026-0363', '2027-02-31')),
    );

    expect($order->get_notes()[0]['fn'])->toBe('Vorgio sent a payment reminder for invoice 2026-0363, payable by 2027-02-31.');
});

it('notes invoice.reminder_sent without a date when the reminder carries none', function (?string $payBy) {
    $order = vorgio_test_make_order(361);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    (new WebhookController())->handle(
        vorgio_test_webhook_request(vorgio_test_reminder_payload(361, 'inv_361', '2026-0361', $payBy)),
    );

    expect($order->get_notes())->toBe([['type' => 'note', 'fn' => 'Vorgio sent a payment reminder for invoice 2026-0361.']]);
})->with([
    'null' => [null],
    'empty' => [''],
]);

it('adds one note when an invoice.reminder_sent delivery is repeated', function () {
    $order = vorgio_test_make_order(362);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $payload = vorgio_test_reminder_payload(362, 'inv_362', '2026-0362');
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($payload));
    $repeat = $controller->handle(vorgio_test_webhook_request($payload));

    expect($repeat->get_status())->toBe(200)
        ->and($order->get_notes())->toHaveCount(1)
        ->and($order->get_saved_meta())->toHaveCount(1);
});

it('notes invoice.reminder_sent for an invoice the order does not hold as foreign, once', function () {
    $order = vorgio_test_make_order(363);

    vorgio_test_set_settings(['webhook_secret' => SECRET]);

    $payload = vorgio_test_reminder_payload(363, 'inv_orphan_363', '2026-9363');
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($payload));
    $controller->handle(vorgio_test_webhook_request($payload));

    expect($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([['type' => 'note', 'fn' => sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.reminder_sent', '2026-9363')]]);
});

const VORGIO_TEST_TAKEN_OVER_INVOICE_ID = '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b';

it('applies nothing more on the invoice.sent of an invoice whose takeover applied it', function () {
    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    $order = vorgio_test_take_over(340);
    // The merchant ships the order before the event arrives.
    $order->update_status('completed');
    $notesBefore = $order->get_notes();

    $payload = vorgio_test_event_payload('invoice.sent', 340, VORGIO_TEST_TAKEN_OVER_INVOICE_ID, '2026-0042');
    $response = (new WebhookController())->handle(vorgio_test_webhook_request($payload));

    expect($response->get_status())->toBe(200)
        ->and($order->get_status())->toBe('completed')
        ->and($order->get_notes())->toBe($notesBefore)
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))->toBe('https://vorgio.app/acme/invoices/'.VORGIO_TEST_TAKEN_OVER_INVOICE_ID)
        ->and($order->get_meta(WebhookController::META_SENT_APPLIED_INVOICE))->toBe('')
        ->and(vorgio_test_recorded_event_ids($order))->toBe(['evt_test_invoice.sent'])
        ->and(vorgio_test_last_saved_meta($order))->not->toHaveKey(WebhookController::META_SENT_APPLIED_INVOICE);
});

it('moves an order on whose retry took over an invoice the order had noted as foreign', function () {
    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created()->withHeader('Idempotency-Replay', 'true'),
    ]);

    $order = vorgio_test_checkout_order(342);
    $handler = new CheckoutHandler();
    $controller = new WebhookController();
    $payload = vorgio_test_event_payload('invoice.sent', 342, VORGIO_TEST_TAKEN_OVER_INVOICE_ID, '2026-0042');

    $handler->handle($order);
    $controller->handle(vorgio_test_webhook_request($payload));
    $statusBeforeRetry = $order->get_status();

    $order->set_billing_address_1('Side Street 2');
    $handler->handle($order);
    $notesAfterTakeover = $order->get_notes();
    $controller->handle(vorgio_test_webhook_request($payload));

    expect($statusBeforeRetry)->toBe('failed')
        ->and(vorgio_test_note_texts($order))->toContain(sprintf(VORGIO_TEST_FOREIGN_NOTE, 'invoice.sent', '2026-0042'))
        ->and(end($notesAfterTakeover))->toBe(['type' => 'status', 'fn' => 'Vorgio invoice 2026-0042 was sent with an earlier checkout attempt.'])
        ->and($order->get_status())->toBe('processing')
        ->and($order->get_date_paid())->toBeNull()
        ->and($order->get_notes())->toBe($notesAfterTakeover);
});

it('notes a later resend of a taken-over invoice again with trigger=invoice.paid', function () {
    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    $order = vorgio_test_take_over(341);
    $notesBefore = $order->get_notes();

    $original = vorgio_test_event_payload('invoice.sent', 341, VORGIO_TEST_TAKEN_OVER_INVOICE_ID, '2026-0042');
    $resend = ['id' => 'evt_test_resend'] + $original;
    $controller = new WebhookController();
    $controller->handle(vorgio_test_webhook_request($original));
    $notesAfterOriginal = $order->get_notes();
    $controller->handle(vorgio_test_webhook_request($resend));

    expect($notesAfterOriginal)->toBe($notesBefore)
        ->and($order->get_status())->toBe('on-hold')
        ->and(array_slice($order->get_notes(), count($notesBefore)))
        ->toBe([['type' => 'note', 'fn' => 'Vorgio confirmed invoice 2026-0042 was sent.']]);
});

it('stores the invoice number as transaction id on invoice.paid, also once the status counts as paid', function (string $statusBefore) {
    $order = vorgio_test_make_order(370);
    $order->update_status($statusBefore);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID,
        'order_status_after_trigger' => 'processing',
    ]);

    (new WebhookController())->handle(vorgio_test_webhook_request(vorgio_test_event_payload('invoice.paid', 370, 'inv_370', '2026-0370')));

    expect($order->get_transaction_id())->toBe('2026-0370')
        ->and($order->get_status())->toBe($statusBefore === 'on-hold' ? 'processing' : $statusBefore)
        ->and(vorgio_test_last_saved_meta($order))->not->toBe([]);
})->with(['on-hold', 'processing', 'completed']);

it('keeps a transaction id the order already has on invoice.paid', function () {
    $order = vorgio_test_make_order(371);
    $order->set_transaction_id('manual-371');

    vorgio_test_set_settings(['webhook_secret' => SECRET, 'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_PAID]);

    (new WebhookController())->handle(vorgio_test_webhook_request(vorgio_test_event_payload('invoice.paid', 371, 'inv_371', '2026-0371')));

    expect($order->get_transaction_id())->toBe('manual-371')
        ->and($order->get_status())->toBe('processing');
});

it('treats an unknown fulfilment trigger like the default invoice.sent', function (string $trigger) {
    $order = vorgio_test_make_order(372);

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => $trigger,
        'order_status_after_trigger' => 'completed',
    ]);

    (new WebhookController())->handle(vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 372, 'inv_372', '2026-0372')));

    expect($order->get_status())->toBe('completed')
        ->and($order->get_notes())->toBe([['type' => 'status', 'fn' => 'Vorgio confirmed invoice 2026-0372 was sent.']]);
})->with(['invoice_sent', '', 'paid']);

it('leaves an order whose invoice total differs on-hold on invoice.sent and says why', function () {
    $order = vorgio_test_make_order(373);
    $order->update_meta_data(CheckoutHandler::META_TOTAL_MISMATCH, '840');

    vorgio_test_set_settings([
        'webhook_secret' => SECRET,
        'fulfilment_trigger' => Gateway::TRIGGER_INVOICE_SENT,
        'order_status_after_trigger' => 'processing',
    ]);

    (new WebhookController())->handle(vorgio_test_webhook_request(vorgio_test_event_payload('invoice.sent', 373, 'inv_373', '2026-0373')));

    expect($order->get_status())->toBe('on-hold')
        ->and($order->get_notes())->toBe([[
            'type' => 'note',
            'fn' => 'Vorgio confirmed invoice 2026-0373 was sent. The order stays on hold because the invoice total differs from the order total.',
        ]]);
});
