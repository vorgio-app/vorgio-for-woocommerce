<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Vorgio\Support\OperationDerivation;
use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Checkout\OrphanReconciler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_TaxItemStub;
use Vorgio\WooCommerce\Webhook\WebhookController;

it('stores the invoice from the data envelope and moves the order to on-hold', function () {
    $history = vorgio_test_mock_sdk([
        new Response(201, ['Content-Type' => 'application/json'], json_encode([
            'data' => [
                'client_id' => '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e',
                'invoice' => [
                    'id' => '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b',
                    'team_id' => '0193f7b0-0000-7000-8000-000000000001',
                    'client_id' => '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e',
                    'type' => 'invoice',
                    'number' => '2026-0042',
                    'is_draft' => false,
                    'amount_net' => 1000,
                    'tax_amount' => 0,
                    'amount_total' => 1000,
                    'is_recurring_template' => false,
                    'metadata' => ['wc_order_id' => 500, 'source' => 'vorgio-for-woocommerce'],
                ],
                'mail_event_id' => '0193f7b0-3d5e-7f20-9a0b-2c3d4e5f6a7b',
            ],
        ], JSON_THROW_ON_ERROR)),
    ]);

    $order = vorgio_test_checkout_order(500);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_ERROR, 'previous failure');

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeTrue()
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('')
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_NUMBER))->toBe('2026-0042')
        ->and($order->get_meta(CheckoutHandler::META_MAIL_EVENT_ID))->toBe('0193f7b0-3d5e-7f20-9a0b-2c3d4e5f6a7b')
        ->and(vorgio_test_note_texts($order))->toBe(['Vorgio invoice 2026-0042 issued and queued for delivery.'])
        ->and($history)->toHaveCount(1)
        ->and($history[0]['request']->getMethod())->toBe('POST')
        ->and((string) $history[0]['request']->getUri())->toBe('https://vorgio.app/api/v1/checkouts');
});

it('marks the order failed and lists the field errors on a validation error', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_problem(422, 'Validation failed', 'The client.email field is required.', [
            'errors' => [
                'client.email' => ['The client.email field is required.'],
                'invoice.positions' => ['The invoice.positions field must have at least 1 items.'],
            ],
        ]),
    ]);

    $order = vorgio_test_checkout_order(501);

    $issued = (new CheckoutHandler())->handle($order);

    $reason = 'Validation failed: client.email: The client.email field is required.; '
        .'invoice.positions: The invoice.positions field must have at least 1 items.';

    expect($issued)->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe($reason)
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and(vorgio_test_note_texts($order))->toBe(['Vorgio checkout failed: '.$reason])
        ->and($history)->toHaveCount(1);
});

it('marks the order failed and names the retry delay when rate limited', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_problem(429, 'Too Many Requests', 'Rate limit exceeded.', [], ['Retry-After' => '42']),
    ]);

    $order = vorgio_test_checkout_order(502);

    (new CheckoutHandler())->handle($order);

    expect($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Vorgio rate limit exceeded. Retry after 42 seconds.')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(1);
});

it('marks the order failed and carries the status code once the SDK has retried a server error', function () {
    // The SDK retries 5xx three times: four attempts, all under one key.
    $history = vorgio_test_mock_sdk(array_map(
        static fn (): Response => vorgio_test_problem(500, 'Server Error', 'Something went wrong.'),
        range(1, 4),
    ));

    $order = vorgio_test_checkout_order(503);

    (new CheckoutHandler())->handle($order);

    expect($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Server Error: Something went wrong. (500)')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(4)
        ->and(array_unique(array_map(
            static fn (int $i): string => vorgio_test_idempotency_key($history, $i),
            [0, 1, 2, 3],
        )))->toBe([vorgio_test_idempotency_key($history, 0)])
        ->and(vorgio_test_idempotency_key($history, 0))->not->toBe('');
});

it('marks the order failed without calling Vorgio when no API token is configured', function () {
    // No `vorgio_wc_sdk_client` filter: SdkFactory must fall through to the
    // (empty) token setting and build no client at all.
    expect($GLOBALS['vorgio_wc_test_filters'])->toBe([]);
    vorgio_test_set_settings(['api_token' => '   ']);

    $order = vorgio_test_checkout_order(504);

    (new CheckoutHandler())->handle($order);

    expect($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('Vorgio API token is not configured.')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('');
});

it('leaves an order paid with another payment method untouched', function () {
    $history = vorgio_test_mock_sdk([]);

    $order = vorgio_test_checkout_order(505, paymentMethod: 'bacs');

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeFalse()
        ->and($order->get_status())->toBe('pending')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('')
        ->and($order->get_notes())->toBe([])
        ->and($history)->toHaveCount(0);
});

it('generates a UUIDv7 operation id and saves it on the order before calling Vorgio', function () {
    $order = vorgio_test_checkout_order(510);
    $savedBeforeRequest = null;

    $history = vorgio_test_mock_sdk([
        function (RequestInterface $request) use ($order, &$savedBeforeRequest): Response {
            $savedBeforeRequest = $order->get_saved_meta();

            return vorgio_test_checkout_created();
        },
    ]);

    (new CheckoutHandler())->handle($order);

    $operationId = $order->get_meta(CheckoutHandler::META_OPERATION_ID);
    $bytes = (string) hex2bin(str_replace('-', '', $operationId));

    expect($operationId)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and(ord($bytes[6]) >> 4)->toBe(7)
        ->and(ord($bytes[8]) >> 6)->toBe(0b10)
        ->and($savedBeforeRequest)->toHaveCount(1)
        ->and($savedBeforeRequest[0][CheckoutHandler::META_OPERATION_ID] ?? null)->toBe($operationId)
        ->and($history)->toHaveCount(1)
        ->and(vorgio_test_idempotency_key($history, 0))
        ->toBe((new OperationDerivation($operationId))->idempotencyKey('checkout.create'));
});

it('sends the same Idempotency-Key when the same order is processed twice', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created(), vorgio_test_checkout_created()]);

    $order = vorgio_test_checkout_order(511);
    expect($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe('');

    $handler = new CheckoutHandler();
    $handler->handle($order);
    $firstOperationId = $order->get_meta(CheckoutHandler::META_OPERATION_ID);
    $handler->handle($order);

    expect($history)->toHaveCount(2)
        ->and(vorgio_test_idempotency_key($history, 0))->not->toBe('')
        ->and(vorgio_test_idempotency_key($history, 1))->toBe(vorgio_test_idempotency_key($history, 0))
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe($firstOperationId);
});

it('sends a byte-identical body when the same order is processed twice', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created(), vorgio_test_checkout_created()]);

    $order = vorgio_test_checkout_order(514);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $handler->handle($order);

    $firstBody = (string) $history[0]['request']->getBody();
    $positions = json_decode($firstBody, true, flags: JSON_THROW_ON_ERROR)['invoice']['positions'];

    expect($history)->toHaveCount(2)
        ->and((string) $history[1]['request']->getBody())->toBe($firstBody)
        ->and($positions[0]['id'])->toBe(Uuid::v5(
            Uuid::NAMESPACE_VORGIO_OP,
            $order->get_meta(CheckoutHandler::META_OPERATION_ID).':product:0:0:1',
        ));
});

it('sends a byte-identical body on a retry after WooCommerce recreated the line items', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created(), vorgio_test_checkout_created()]);

    $order = vorgio_test_checkout_order(515);
    $handler = new CheckoutHandler();
    $handler->handle($order);

    // `woocommerce_resume_order`: the same cart, saved again under new item ids.
    $order->remove_order_items();
    $order->add_item(new WC_OrderItemStub(name: 'Widget', quantity: 1, subtotal: 10.0, total: 10.0, id: 821));
    $handler->handle($order);

    expect($history)->toHaveCount(2)
        ->and((string) $history[1]['request']->getBody())->toBe((string) $history[0]['request']->getBody())
        ->and(vorgio_test_idempotency_key($history, 1))->toBe(vorgio_test_idempotency_key($history, 0));
});

it('reuses an operation id already stored on the order', function () {
    $stored = Uuid::v7();
    $order = vorgio_test_checkout_order(512);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, $stored);
    $savedBeforeRequest = null;

    $history = vorgio_test_mock_sdk([
        function (RequestInterface $request) use ($order, &$savedBeforeRequest): Response {
            $savedBeforeRequest = $order->get_saved_meta();

            return vorgio_test_checkout_created();
        },
    ]);

    (new CheckoutHandler())->handle($order);

    expect($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe($stored)
        // One save before the call, for the payload; it keeps the stored id.
        ->and($savedBeforeRequest)->toHaveCount(1)
        ->and($savedBeforeRequest[0][CheckoutHandler::META_OPERATION_ID] ?? null)->toBe($stored)
        ->and(vorgio_test_idempotency_key($history, 0))
        ->toBe((new OperationDerivation($stored))->idempotencyKey('checkout.create'));
});

it('replaces a stored operation id that is not a UUIDv7 instead of failing the checkout', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);

    $order = vorgio_test_checkout_order(513);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, 'wc-order-513-wc_order_test');

    (new CheckoutHandler())->handle($order);

    $operationId = $order->get_meta(CheckoutHandler::META_OPERATION_ID);

    expect($order->get_status())->toBe('on-hold')
        ->and($operationId)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and(vorgio_test_idempotency_key($history, 0))
        ->toBe((new OperationDerivation($operationId))->idempotencyKey('checkout.create'));
});

it('stores the invoice url from the response', function () {
    vorgio_test_mock_sdk([vorgio_test_checkout_created([
        'url' => 'https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b',
    ])]);

    $order = vorgio_test_checkout_order(520);

    (new CheckoutHandler())->handle($order);

    expect($order->get_meta(CheckoutHandler::META_INVOICE_URL))
        ->toBe('https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())][CheckoutHandler::META_INVOICE_URL] ?? null)
        ->toBe('https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b');
});

it('stores no invoice url when the response has none', function (array $invoiceExtra) {
    vorgio_test_mock_sdk([vorgio_test_checkout_created($invoiceExtra)]);

    $order = vorgio_test_checkout_order(521);

    (new CheckoutHandler())->handle($order);

    expect($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_meta_writes())->not->toContain(CheckoutHandler::META_INVOICE_URL);
})->with([
    'url absent' => [[]],
    'url null (team deleted)' => [['url' => null]],
]);

const VORGIO_TEST_REPLAY_NOTE = 'This order took over the Vorgio invoice of an earlier checkout attempt. '
    .'The invoice carries the details of that attempt; changes made since, such as a new billing address, are not on it. '
    .'If an earlier note called invoice 2026-0042 not this order\'s invoice, that note is outdated: the order holds it now.';

const VORGIO_TEST_TAKEOVER_SENT_NOTE = 'Vorgio invoice 2026-0042 was sent with an earlier checkout attempt.';

/**
 * Settings with the fulfilment trigger `$trigger` and the status the trigger
 * moves an order to.
 */
function vorgio_test_trigger_settings(string $trigger, string $statusAfterTrigger = 'processing'): void
{
    vorgio_test_set_settings([
        'fulfilment_trigger' => $trigger,
        'order_status_after_trigger' => $statusAfterTrigger,
    ]);
}

it('replays the stored first payload when a retry with a changed billing address hits an idempotency conflict', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_PAID);
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created([
            'url' => 'https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b',
        ])->withHeader('Idempotency-Replay', 'true'),
    ]);

    $order = vorgio_test_checkout_order(530);
    $handler = new CheckoutHandler();

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed');

    $order->set_billing_address_1('Side Street 2');
    $issued = $handler->handle($order);

    $firstBody = (string) $history[0]['request']->getBody();
    $retryBody = (string) $history[4]['request']->getBody();
    $notes = vorgio_test_note_texts($order);

    expect($issued)->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_NUMBER))->toBe('2026-0042')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_URL))
        ->toBe('https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and(array_slice($notes, -3))->toBe([
            'Vorgio invoice 2026-0042 issued and queued for delivery.',
            VORGIO_TEST_REPLAY_NOTE,
            VORGIO_TEST_TAKEOVER_SENT_NOTE,
        ])
        ->and($history)->toHaveCount(6)
        ->and($retryBody)->toContain('Side Street 2')
        ->and($retryBody)->not->toBe($firstBody)
        ->and((string) $history[5]['request']->getBody())->toBe($firstBody)
        ->and(array_unique(array_map(
            static fn (int $i): string => vorgio_test_idempotency_key($history, $i),
            [0, 4, 5],
        )))->toBe([vorgio_test_idempotency_key($history, 0)]);
});

it('fails the order without a replay on a 409 of another problem type', function () {
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_problem(409, 'Subscription exists', 'The client already has a running subscription.', [
            'client_id' => '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e',
            'invoice' => ['id' => '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b', 'number' => 'T-0001'],
        ]),
        vorgio_test_checkout_created(),
    ]);

    $order = vorgio_test_checkout_order(531);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $order->set_billing_address_1('Side Street 2');

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Subscription exists: The client already has a running subscription. (409)')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(5);
});

it('fails the order without a replay when no earlier payload is stored for the operation id', function () {
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(),
    ]);

    $order = vorgio_test_checkout_order(532);
    $handler = new CheckoutHandler();
    $handler->handle($order);

    // The first attempt ran before the plugin stored payloads.
    $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
    $order->set_billing_address_1('Side Street 2');

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Idempotency-Key conflict: Idempotency-Key was reused with a different request payload. (409)')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(5);
});

it('fails the order after one replay when the replay is refused as well', function () {
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(),
    ]);

    $order = vorgio_test_checkout_order(533);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $order->set_billing_address_1('Side Street 2');

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Idempotency-Key conflict: Idempotency-Key was reused with a different request payload. (409)')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->not->toBe('')
        ->and($history)->toHaveCount(6);
});

it('fails the order without a replay when the order amounts changed since the first attempt', function () {
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(),
    ]);

    $order = vorgio_test_checkout_order(537);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    // E.g. the merchant added an item before the customer paid the failed order.
    $order->add_item(new WC_OrderItemStub(name: 'Gadget', quantity: 1, subtotal: 5.0, total: 5.0, id: 22));
    $order->set_total(15.0);

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(5);
});

it('stores the payload with its operation id before the call and deletes it after success', function () {
    $order = vorgio_test_checkout_order(534);
    $storedBeforeRequest = null;
    $sentBody = null;

    vorgio_test_mock_sdk([
        function (RequestInterface $request) use ($order, &$storedBeforeRequest, &$sentBody): Response {
            $saved = $order->get_saved_meta();
            $storedBeforeRequest = $saved[array_key_last($saved)][CheckoutHandler::META_CHECKOUT_PAYLOAD] ?? null;
            $sentBody = (string) $request->getBody();

            return vorgio_test_checkout_created();
        },
    ]);

    (new CheckoutHandler())->handle($order);

    $stored = json_decode((string) $storedBeforeRequest, true, flags: JSON_THROW_ON_ERROR);

    expect($stored['operation_id'])->toBe($order->get_meta(CheckoutHandler::META_OPERATION_ID))
        ->and(json_encode($stored['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
        ->toBe($sentBody)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())])
        ->not->toHaveKey(CheckoutHandler::META_CHECKOUT_PAYLOAD);
});

it('drops a stored payload together with an operation id it replaces', function () {
    $order = vorgio_test_checkout_order(535);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, 'wc-order-535-wc_order_test');
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD, json_encode([
        'operation_id' => 'wc-order-535-wc_order_test',
        'payload' => ['client' => ['email' => 'stale@example.test']],
    ], JSON_THROW_ON_ERROR));
    $storedAtRequest = null;

    $history = vorgio_test_mock_sdk([
        function (RequestInterface $request) use ($order, &$storedAtRequest): Response {
            $storedAtRequest = $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD);

            return vorgio_test_idempotency_conflict();
        },
        vorgio_test_checkout_created(),
    ]);

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeFalse()
        ->and($storedAtRequest)->not->toContain('stale@example.test')
        ->and(json_decode((string) $storedAtRequest, true)['operation_id'] ?? null)
        ->toBe($order->get_meta(CheckoutHandler::META_OPERATION_ID))
        ->and($history)->toHaveCount(1);
});

it('logs no customer data from the payload while replaying it', function () {
    vorgio_test_set_settings(['debug_logging' => 'yes']);
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(),
    ]);

    $order = vorgio_test_checkout_order(536);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $order->set_billing_address_1('Side Street 2');
    $handler->handle($order);

    $logged = implode("\n", array_column($GLOBALS['vorgio_wc_test_logs'], 'message'));

    expect($order->get_status())->toBe('processing')
        ->and($logged)->toContain('Checkout succeeded.')
        ->and($logged)->toContain('"replayed":true');

    foreach (['buyer@example.test', 'Jane', 'Doe', 'Main 1', 'Side Street 2', '10115', 'Berlin', 'Widget'] as $personal) {
        expect($logged)->not->toContain($personal);
    }
});

it('replays the latest attempt, not one the app refused, after a validation error and a timeout', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_problem(422, 'Validation failed', 'The client.address_line1 field is invalid.', [
            'errors' => ['client.address_line1' => ['The client.address_line1 field is invalid.']],
        ]),
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created()->withHeader('Idempotency-Replay', 'true'),
    ]);

    $order = vorgio_test_checkout_order(540);
    $handler = new CheckoutHandler();

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('');

    // The customer fixes the address; the server saves it, the answer is lost.
    $order->set_billing_address_1('Fixed Street 1');
    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toContain('Fixed Street 1');

    $order->set_billing_address_1('Side Street 2');
    $issued = $handler->handle($order);

    $secondBody = (string) $history[1]['request']->getBody();

    expect($issued)->toBeTrue()
        ->and($order->get_status())->toBe('processing')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($history)->toHaveCount(7)
        ->and($secondBody)->toContain('Fixed Street 1')
        ->and((string) $history[5]['request']->getBody())->toContain('Side Street 2')
        ->and((string) $history[6]['request']->getBody())->toBe($secondBody);
});

it('drops the stored payload after an answer that proves the app stored nothing under the key', function (Response $answer) {
    vorgio_test_mock_sdk([$answer]);

    $order = vorgio_test_checkout_order(541);

    expect((new CheckoutHandler())->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())])
        ->not->toHaveKey(CheckoutHandler::META_CHECKOUT_PAYLOAD);
})->with([
    '402 quota' => fn () => vorgio_test_problem(402, 'Quota exceeded', 'The monthly invoice quota is used up.'),
    '422 validation' => fn () => vorgio_test_problem(422, 'Validation failed', 'The client.email field is required.', [
        'errors' => ['client.email' => ['The client.email field is required.']],
    ]),
    '409 subscription exists' => fn () => vorgio_test_problem(409, 'Subscription exists', 'The client already has a running subscription.'),
    '400 bad request' => fn () => vorgio_test_problem(400, 'Bad Request', 'The request body is not valid JSON.'),
]);

it('keeps the stored payload when the outcome under the key is unknown', function (array $answers) {
    vorgio_test_mock_sdk($answers);

    $order = vorgio_test_checkout_order(542);

    expect((new CheckoutHandler())->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and(json_decode((string) $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD), true)['operation_id'] ?? null)
        ->toBe($order->get_meta(CheckoutHandler::META_OPERATION_ID));
})->with([
    'transport error' => fn () => vorgio_test_timed_out_attempt(),
    '401 unauthenticated' => fn () => [vorgio_test_problem(401, 'Unauthenticated', 'The API token is invalid.')],
    '403 forbidden' => fn () => [vorgio_test_problem(403, 'Forbidden', 'The token lacks the checkouts:write ability.')],
    '429 rate limited' => fn () => [vorgio_test_problem(429, 'Too Many Requests', 'Rate limit exceeded.', [], ['Retry-After' => '42'])],
    '503 after the SDK retries' => fn () => array_map(
        static fn (): Response => vorgio_test_problem(503, 'Service Unavailable', 'Down for maintenance.'),
        range(1, 4),
    ),
]);

it('keeps the stored payload when the replay itself is refused with a 4xx', function () {
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_problem(402, 'Quota exceeded', 'The monthly invoice quota is used up.'),
    ]);

    $order = vorgio_test_checkout_order(543);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $stored = $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD);
    $order->set_billing_address_1('Side Street 2');

    // The conflict proved a row under the key: the payload that may match it stays.
    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe($stored)
        ->and($stored)->toContain('Main 1');
});

it('schedules the orphan check 15 minutes out when the outcome of an attempt is unknown', function (array $answers) {
    vorgio_test_mock_sdk($answers);
    $order = vorgio_test_checkout_order(560);
    $before = time();

    expect((new CheckoutHandler())->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toHaveCount(1)
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['hook'])->toBe(OrphanReconciler::HOOK)
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['args'])->toBe([560])
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['group'])->toBe(OrphanReconciler::GROUP)
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['timestamp'])
        ->toBeGreaterThanOrEqual($before + 900)->toBeLessThanOrEqual(time() + 900);
})->with([
    'transport error' => fn () => vorgio_test_timed_out_attempt(),
    '503 after the SDK retries' => fn () => array_map(
        static fn (): Response => vorgio_test_problem(503, 'Service Unavailable', 'Down for maintenance.'),
        range(1, 4),
    ),
]);

it('schedules no orphan check when the answer proves nothing was created', function (array $answers) {
    vorgio_test_mock_sdk($answers);
    $order = vorgio_test_checkout_order(561);

    expect((new CheckoutHandler())->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toBe([]);
})->with([
    '422 validation' => fn () => [vorgio_test_problem(422, 'Validation failed', 'The client.email field is required.', [
        'errors' => ['client.email' => ['The client.email field is required.']],
    ])],
    '403 forbidden' => fn () => [vorgio_test_problem(403, 'Forbidden', 'The token lacks the checkouts:write ability.')],
]);

it('schedules the orphan check once per order across repeated unknown outcomes', function () {
    vorgio_test_mock_sdk([...vorgio_test_timed_out_attempt(), ...vorgio_test_timed_out_attempt()]);
    $order = vorgio_test_checkout_order(562);
    $handler = new CheckoutHandler();

    $handler->handle($order);
    $handler->handle($order);

    expect($GLOBALS['vorgio_wc_test_scheduled'])->toHaveCount(1);
});

it('schedules the orphan check when a conflict proves an invoice whose amounts the order no longer has', function () {
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
    ]);
    $order = vorgio_test_checkout_order(563);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $GLOBALS['vorgio_wc_test_scheduled'] = [];
    $order->add_item(new WC_OrderItemStub(name: 'Gadget', quantity: 1, subtotal: 5.0, total: 5.0, id: 22));
    $order->set_total(15.0);

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toHaveCount(1)
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['args'])->toBe([563]);
});

it('schedules the orphan check when the replay of a proven invoice is refused', function () {
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_problem(402, 'Quota exceeded', 'The monthly invoice quota is used up.'),
    ]);
    $order = vorgio_test_checkout_order(564);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $GLOBALS['vorgio_wc_test_scheduled'] = [];
    $order->set_billing_address_1('Side Street 2');

    expect($handler->handle($order))->toBeFalse()
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toHaveCount(1)
        ->and($GLOBALS['vorgio_wc_test_scheduled'][0]['args'])->toBe([564]);
});

it('schedules the orphan check of a second order while the first one is pending', function () {
    // Action Scheduler before 4.0 matches `unique` on hook and group alone.
    vorgio_test_mock_sdk([...vorgio_test_timed_out_attempt(), ...vorgio_test_timed_out_attempt()]);
    $handler = new CheckoutHandler();

    $handler->handle(vorgio_test_checkout_order(565));
    $handler->handle(vorgio_test_checkout_order(566));

    expect(array_column($GLOBALS['vorgio_wc_test_scheduled'], 'args'))->toBe([[565], [566]]);
});

it('marks the checkout in flight in the save before the call and clears the mark after success', function () {
    $order = vorgio_test_checkout_order(560);
    $markedBeforeRequest = null;
    $before = time();

    vorgio_test_mock_sdk([
        function () use ($order, &$markedBeforeRequest): Response {
            $saved = $order->get_saved_meta();
            $markedBeforeRequest = $saved[array_key_last($saved)][CheckoutHandler::META_CHECKOUT_STARTED_AT] ?? null;

            return vorgio_test_checkout_created();
        },
    ]);

    (new CheckoutHandler())->handle($order);

    expect((int) $markedBeforeRequest)->toBeGreaterThanOrEqual($before)->toBeLessThanOrEqual(time())
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_STARTED_AT))->toBe('')
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())])
        ->not->toHaveKey(CheckoutHandler::META_CHECKOUT_STARTED_AT);
});

it('clears the in-flight mark when the checkout fails', function (array $answers) {
    vorgio_test_mock_sdk($answers);

    $order = vorgio_test_checkout_order(561);

    expect((new CheckoutHandler())->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_STARTED_AT))->toBe('')
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())])
        ->not->toHaveKey(CheckoutHandler::META_CHECKOUT_STARTED_AT);
})->with([
    'transport error' => fn () => vorgio_test_timed_out_attempt(),
    '422 validation error' => fn () => [vorgio_test_problem(422, 'Validation failed', 'The client.email field is required.')],
    'answer without an invoice id' => fn () => [new Response(201, ['Content-Type' => 'application/json'], json_encode(['data' => ['invoice' => []]], JSON_THROW_ON_ERROR))],
]);

it('moves a takeover on to the configured status when the fulfilment trigger is invoice.sent', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_SENT, 'completed');

    $order = vorgio_test_take_over(560);

    expect($order->get_status())->toBe('completed')
        ->and($order->get_date_paid())->toBeNull()
        ->and(array_slice(vorgio_test_note_texts($order), -3))->toBe([
            'Vorgio invoice 2026-0042 issued and queued for delivery.',
            VORGIO_TEST_REPLAY_NOTE,
            VORGIO_TEST_TAKEOVER_SENT_NOTE,
        ])
        ->and($order->get_meta(WebhookController::META_SENT_APPLIED_INVOICE))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and(vorgio_test_last_saved_meta($order)[WebhookController::META_SENT_APPLIED_INVOICE] ?? null)
        ->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b');
});

it('keeps a takeover on-hold when the fulfilment trigger is invoice.paid', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_PAID);

    $order = vorgio_test_take_over(561);

    expect($order->get_status())->toBe('on-hold')
        ->and($order->is_paid())->toBeFalse()
        ->and(array_slice(vorgio_test_note_texts($order), -1))->toBe([VORGIO_TEST_TAKEOVER_SENT_NOTE]);
});

it('leaves a checkout without a takeover on-hold with trigger invoice.sent', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_SENT);
    vorgio_test_mock_sdk([vorgio_test_checkout_created()]);

    $order = vorgio_test_checkout_order(562);

    expect((new CheckoutHandler())->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and(vorgio_test_note_texts($order))->toBe(['Vorgio invoice 2026-0042 issued and queued for delivery.'])
        ->and($order->get_meta(WebhookController::META_SENT_APPLIED_INVOICE))->toBe('');
});

/** Tax rate ids of the orders below: 19 % (standard) and 7 % (reduced). */
const VORGIO_TEST_RATE_STANDARD = 1;
const VORGIO_TEST_RATE_REDUCED = 7;

const VORGIO_TEST_UNSUPPORTED_TAXES_NOTE = 'Vorgio checkout failed: Vorgio cannot invoice the taxes of this order: a line is taxed at several rates at once or only in part, a tax rate is unknown or has more than two decimals, or the amounts at one tax rate add up to less than zero. No invoice was issued.';

/**
 * An item's `get_taxes()` for one rate: `$subtotalTax` before, `$totalTax` after discounts.
 *
 * @return array<string, array<int, string>>
 */
function vorgio_test_taxes(int $rateId, float $subtotalTax, ?float $totalTax = null): array
{
    return [
        'total' => [$rateId => (string) ($totalTax ?? $subtotalTax)],
        'subtotal' => [$rateId => (string) $subtotalTax],
    ];
}

/**
 * An order taxed like WooCommerce records it: net line amounts, their taxes
 * by rate id and one tax line per rate, plus the order total the customer pays.
 *
 * @param  array<int, WC_OrderItemStub>  $lineItems
 * @param  array<int, WC_OrderItemStub>  $shippingItems
 */
function vorgio_test_taxed_order(int $id, array $lineItems, float $total, array $shippingItems = [], float $discount = 0.0): WC_OrderStub
{
    return new WC_OrderStub(
        id: $id,
        paymentMethod: Gateway::ID,
        email: 'buyer@example.test',
        firstName: 'Jane',
        lastName: 'Doe',
        address1: 'Main 1',
        postcode: '10115',
        city: 'Berlin',
        discount: $discount,
        lineItems: $lineItems,
        shippingItems: $shippingItems,
        total: $total,
        taxItems: [
            new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_STANDARD, ratePercent: 19.0),
            new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_REDUCED, ratePercent: 7.0),
        ],
    );
}

/**
 * An order with 10,00 € at 19 % and 20,00 € at 7 %.
 */
function vorgio_test_mixed_rate_order(int $id): WC_OrderStub
{
    return vorgio_test_taxed_order($id, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9)),
        new WC_OrderItemStub(name: 'Book', subtotal: 20.0, total: 20.0, id: 32, productId: 2, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_REDUCED, 1.4)),
    ], total: 33.30);
}

/**
 * An order whose one item is taxed at both rates at once, which no invoice can show.
 */
function vorgio_test_compound_tax_order(int $id): WC_OrderStub
{
    $taxes = [VORGIO_TEST_RATE_STANDARD => '1.9', VORGIO_TEST_RATE_REDUCED => '0.7'];

    return vorgio_test_taxed_order($id, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 31, productId: 1, taxes: ['total' => $taxes, 'subtotal' => $taxes]),
    ], total: 12.60);
}

it('issues an invoice whose total matches the order total', function (Closure $makeOrder, float $expectedRate, int $expectedNetCents) {
    vorgio_test_set_settings(['tax_rate' => '19']);
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    /** @var WC_OrderStub $order */
    $order = $makeOrder();

    $issued = (new CheckoutHandler())->handle($order);

    $invoice = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR)['invoice'];
    $netCents = array_sum(array_column($invoice['positions'], 'amount_cents'));
    $invoiceCents = $netCents + (int) round($netCents * $invoice['tax_rate'] / 100);
    $orderCents = (int) round($order->get_total() * 100);

    expect($issued)->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and((float) $invoice['tax_rate'])->toBe($expectedRate)
        ->and($netCents)->toBe($expectedNetCents)
        ->and(abs($invoiceCents - $orderCents))->toBeLessThanOrEqual(count($invoice['positions']));
})->with([
    '19 %' => [fn () => vorgio_test_taxed_order(570, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9)),
    ], total: 11.90), 19.0, 1000],
    '7 %' => [fn () => vorgio_test_taxed_order(571, [
        new WC_OrderItemStub(name: 'Book', subtotal: 20.0, total: 20.0, id: 32, productId: 2, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_REDUCED, 1.4)),
    ], total: 21.40), 7.0, 2000],
    '0 %' => [fn () => vorgio_test_taxed_order(572, [
        new WC_OrderItemStub(name: 'Voucher', subtotal: 25.0, total: 25.0, id: 33, productId: 3),
    ], total: 25.0), 0.0, 2500],
    'taxed shipping' => [fn () => vorgio_test_taxed_order(573, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9)),
    ], total: 17.73, shippingItems: [
        new WC_ShippingItemStub(name: 'DHL', total: 4.90, id: 41, methodId: 'flat_rate', taxes: ['total' => [VORGIO_TEST_RATE_STANDARD => '0.931']]),
    ]), 19.0, 1490],
    'discount coupon' => [fn () => vorgio_test_taxed_order(574, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 8.0, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9, 1.52)),
    ], total: 9.52, discount: 2.0), 19.0, 800],
    // 9.99 entered including 19 %: WooCommerce stores the unrounded net.
    'prices entered including tax' => [fn () => vorgio_test_taxed_order(575, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 8.394958, total: 8.394958, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.595042)),
    ], total: 9.99), 19.0, 839],
    'taxes off, prices gross at the fallback rate' => [function () {
        $GLOBALS['vorgio_wc_test_tax_enabled'] = false;

        return vorgio_test_taxed_order(576, [
            new WC_OrderItemStub(name: 'Widget', subtotal: 11.90, total: 11.90, id: 31, productId: 1),
        ], total: 11.90);
    }, 19.0, 1000],
]);

it('refuses an order with taxes no invoice can show before minting an operation id and calls Vorgio for none', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_compound_tax_order(577);

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and(vorgio_test_note_texts($order))->toBe([VORGIO_TEST_UNSUPPORTED_TAXES_NOTE])
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe('')
        ->and(vorgio_test_last_saved_meta($order))->not->toHaveKeys([
            CheckoutHandler::META_OPERATION_ID,
            CheckoutHandler::META_CHECKOUT_PAYLOAD,
            CheckoutHandler::META_CHECKOUT_STARTED_AT,
        ])
        ->and($history)->toHaveCount(0)
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toBe([]);
});

it('invoices 7 % and 19 % with a coupon and shipping at the order total', function () {
    vorgio_test_set_settings(['debug_logging' => 'yes']);
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    // 10 % off 10,00 € at 19 % and 20,00 € at 7 %, 4,90 € shipping at 19 %:
    // 13,90 € net + 2,64 € VAT, 18,00 € net + 1,26 € VAT.
    $order = vorgio_test_taxed_order(584, [
        new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 9.0, id: 31, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9, 1.71)),
        new WC_OrderItemStub(name: 'Book', subtotal: 20.0, total: 18.0, id: 32, productId: 2, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_REDUCED, 1.4, 1.26)),
    ], total: 35.80, shippingItems: [
        new WC_ShippingItemStub(name: 'DHL', total: 4.90, id: 41, methodId: 'flat_rate', taxes: ['total' => [VORGIO_TEST_RATE_STANDARD => '0.931']]),
    ], discount: 3.0);

    expect((new CheckoutHandler())->handle($order))->toBeTrue();

    $invoice = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR)['invoice'];

    expect($invoice['tax_rate'])->toBe(19)
        ->and(array_map(static fn (array $p): array => [$p['amount_cents'], $p['tax_rate'] ?? null], $invoice['positions']))
        ->toBe([[1000, null], [2000, 7], [490, null], [-100, null], [-200, 7]])
        // No note about a rounding difference: the totals are equal to the cent.
        ->and(implode("\n", array_column($GLOBALS['vorgio_wc_test_logs'], 'message')))->not->toContain('differs');
});

it('sends a byte-identical body when a mixed-rate order is processed twice', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_problem(422, 'Validation failed', 'Refused.', ['errors' => []]),
        vorgio_test_checkout_created(),
    ]);
    $order = vorgio_test_mixed_rate_order(585);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $handler->handle($order);

    expect($history)->toHaveCount(2)
        ->and((string) $history[1]['request']->getBody())->toBe((string) $history[0]['request']->getBody());
});

it('fails the order without a replay when only a position\'s tax rate changed since the first attempt', function () {
    $history = vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(),
    ]);
    $order = vorgio_test_mixed_rate_order(586);
    $handler = new CheckoutHandler();
    $handler->handle($order);

    // The same amounts, but the book is untaxed now.
    $order->remove_order_items('line_item');
    $order->add_item(new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 33, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9)));
    $order->add_item(new WC_OrderItemStub(name: 'Book', subtotal: 20.0, total: 20.0, id: 34, productId: 2));
    $order->set_total(31.90);

    expect($handler->handle($order))->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('')
        ->and($history)->toHaveCount(5);
});

it('issues the invoice on a retry once the order\'s taxes can be shown', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_compound_tax_order(578);
    $handler = new CheckoutHandler();
    $handler->handle($order);

    $order->remove_order_items('line_item');
    $order->add_item(new WC_OrderItemStub(name: 'Widget', subtotal: 10.0, total: 10.0, id: 33, productId: 1, taxes: vorgio_test_taxes(VORGIO_TEST_RATE_STANDARD, 1.9)));
    $order->set_total(11.90);

    expect($handler->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('')
        ->and($history)->toHaveCount(1);
});

it('refuses an order whose invoice total would differ by more than rounding, before storing or sending anything', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    // One position: up to 1 cent is rounding, 2 cents is not.
    $order = vorgio_test_checkout_order(579);
    $order->set_total(10.02);

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and(vorgio_test_note_texts($order))->toBe([
            'Vorgio checkout failed: The Vorgio invoice total would be 10.00 EUR, but the order total is 10.02 EUR. No invoice was issued.',
        ])
        ->and(vorgio_test_last_saved_meta($order))->not->toHaveKeys([
            CheckoutHandler::META_CHECKOUT_PAYLOAD,
            CheckoutHandler::META_CHECKOUT_STARTED_AT,
        ])
        ->and($history)->toHaveCount(0)
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toBe([]);
});

it('issues the invoice on a retry once the order total matches again', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_checkout_order(580);
    $order->set_total(10.50);
    $handler = new CheckoutHandler();
    $handler->handle($order);

    $order->set_total(10.0);

    expect($handler->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and($history)->toHaveCount(1);
});

it('issues the invoice and logs ids and cents only when the totals differ by rounding', function () {
    vorgio_test_set_settings(['debug_logging' => 'yes']);
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_checkout_order(581);
    $order->set_total(10.01);

    $issued = (new CheckoutHandler())->handle($order);

    $logged = implode("\n", array_column($GLOBALS['vorgio_wc_test_logs'], 'message'));

    expect($issued)->toBeTrue()
        ->and($history)->toHaveCount(1)
        ->and($logged)->toContain('Invoice total differs from the order total by rounding. {"order_id":581,"invoice_total_cents":1000,"order_total_cents":1001,"tax_rate":0}');

    foreach (['buyer@example.test', 'Jane', 'Doe', 'Main 1', '10115', 'Berlin', 'Widget'] as $personal) {
        expect($logged)->not->toContain($personal);
    }
});

it('logs nothing about the total when it matches the order total', function () {
    vorgio_test_set_settings(['debug_logging' => 'yes']);
    vorgio_test_mock_sdk([vorgio_test_checkout_created()]);

    (new CheckoutHandler())->handle(vorgio_test_checkout_order(582));

    expect(implode("\n", array_column($GLOBALS['vorgio_wc_test_logs'], 'message')))->not->toContain('differs from the order total');
});

/** A one-line, untaxed order (total 10.00) in `$currency`. */
function vorgio_test_order_in(int $id, string $currency): WC_OrderStub
{
    return new WC_OrderStub(
        id: $id,
        paymentMethod: Gateway::ID,
        email: 'buyer@example.test',
        firstName: 'Jane',
        lastName: 'Doe',
        address1: 'Main 1',
        postcode: '10115',
        city: 'Berlin',
        currency: $currency,
        lineItems: [new WC_OrderItemStub(name: 'Widget', quantity: 1, subtotal: 10.0, total: 10.0, id: 21)],
        total: 10.0,
    );
}

it('refuses a non-EUR order before minting an operation id and calls Vorgio for none', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_order_in(590, 'USD');

    $issued = (new CheckoutHandler())->handle($order);

    expect($issued)->toBeFalse()
        ->and($order->get_status())->toBe('failed')
        ->and(vorgio_test_note_texts($order))->toBe([
            'Vorgio checkout failed: The order is in USD, but Vorgio issues invoices in EUR only. No invoice was issued.',
        ])
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe('')
        ->and(vorgio_test_last_saved_meta($order))->not->toHaveKeys([
            CheckoutHandler::META_OPERATION_ID,
            CheckoutHandler::META_CHECKOUT_PAYLOAD,
            CheckoutHandler::META_CHECKOUT_STARTED_AT,
        ])
        ->and($history)->toHaveCount(0)
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toBe([]);
});

it('judges the order by its own currency, not the shop\'s current one', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    // A currency switcher has moved the session to USD since the EUR order was placed.
    $GLOBALS['vorgio_wc_test_currency'] = 'USD';
    $order = vorgio_test_order_in(591, 'EUR');

    expect((new CheckoutHandler())->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and($history)->toHaveCount(1);
});

it('accepts the EUR code in any letter case', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_order_in(592, 'eur');

    expect((new CheckoutHandler())->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and($history)->toHaveCount(1);
});

const VORGIO_TEST_RETURNED_TOTAL_NOTE = 'The Vorgio invoice total is 8.40 EUR, but the order total is 10.00 EUR. '
    .'The invoice was issued and sent as it is; the order stays on hold until you settle the difference. '
    .'Kleinunternehmer team: switch WooCommerce taxes off and set "Fallback tax rate (%)" to 0.';

it('keeps the invoice, holds the order and notes both totals when Vorgio returns a different total', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_SENT);
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created(['amount_total' => 840, 'vat_exempt' => true])]);
    $order = vorgio_test_checkout_order(590);

    $issued = (new CheckoutHandler())->handle($order);

    $warnings = array_values(array_filter(
        $GLOBALS['vorgio_wc_test_logs'],
        static fn (array $log): bool => $log['level'] === 'warning',
    ));

    expect($issued)->toBeTrue()
        ->and($history)->toHaveCount(1)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_notes())->toBe([
            ['type' => 'status', 'fn' => 'Vorgio invoice 2026-0042 issued and queued for delivery.'],
            ['type' => 'note', 'fn' => VORGIO_TEST_RETURNED_TOTAL_NOTE],
        ])
        ->and(vorgio_test_last_saved_meta($order)[CheckoutHandler::META_TOTAL_MISMATCH] ?? null)->toBe('840')
        // Logged although debug logging is off; ids and cents only.
        ->and($warnings)->toBe([[
            'level' => 'warning',
            'message' => 'Invoice total returned by Vorgio differs from the order total. '
                .'{"order_id":590,"invoice_id":"0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b","invoice_total_cents":840,"order_total_cents":1000,"vat_exempt":true}',
        ]]);
});

it('changes nothing when the returned total matches the order total within rounding', function (int $amountTotal) {
    vorgio_test_mock_sdk([vorgio_test_checkout_created(['amount_total' => $amountTotal, 'vat_exempt' => false])]);
    $order = vorgio_test_checkout_order(591);
    // Left over from nothing real; a matching answer clears it.
    $order->update_meta_data(CheckoutHandler::META_TOTAL_MISMATCH, '1');

    expect((new CheckoutHandler())->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and(vorgio_test_note_texts($order))->toBe(['Vorgio invoice 2026-0042 issued and queued for delivery.'])
        ->and($order->get_meta(CheckoutHandler::META_TOTAL_MISMATCH))->toBe('')
        ->and(array_column($GLOBALS['vorgio_wc_test_logs'], 'level'))->not->toContain('warning');
})->with([
    'equal' => [1000],
    'one cent for the one position' => [1001],
]);

it('holds a taken-over order whose returned total differs instead of moving it on with trigger invoice.sent', function () {
    vorgio_test_trigger_settings(Gateway::TRIGGER_INVOICE_SENT);
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created(['amount_total' => 840])->withHeader('Idempotency-Replay', 'true'),
    ]);
    $order = vorgio_test_checkout_order(592);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $order->set_billing_address_1('Side Street 2');

    expect($handler->handle($order))->toBeTrue()
        ->and($order->get_status())->toBe('on-hold')
        ->and(array_slice(vorgio_test_note_texts($order), -2))->toBe([
            VORGIO_TEST_REPLAY_NOTE,
            VORGIO_TEST_TAKEOVER_SENT_NOTE.' The order stays on hold because the invoice total differs from the order total.',
        ]);
});
