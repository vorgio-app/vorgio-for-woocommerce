<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Vorgio\Support\OperationDerivation;
use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;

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
                    'tax_amount' => 190,
                    'amount_total' => 1190,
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
    $savesBeforeRequest = null;

    $history = vorgio_test_mock_sdk([
        function (RequestInterface $request) use ($order, &$savesBeforeRequest): Response {
            $savesBeforeRequest = count($order->get_saved_meta());

            return vorgio_test_checkout_created();
        },
    ]);

    (new CheckoutHandler())->handle($order);

    expect($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe($stored)
        ->and($savesBeforeRequest)->toBe(0)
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
