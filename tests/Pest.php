<?php

declare(strict_types=1);

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Vorgio\Support\RetryPolicy;
use Vorgio\VorgioClient;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;

uses()->beforeEach(function () {
    $GLOBALS['vorgio_wc_test_options'] = [];
    $GLOBALS['vorgio_wc_test_filters'] = [];
    $GLOBALS['vorgio_wc_test_actions'] = [];
    $GLOBALS['vorgio_wc_test_notices'] = [];
    $GLOBALS['vorgio_wc_test_logs'] = [];
    $GLOBALS['vorgio_wc_test_scheduled'] = [];
    $GLOBALS['vorgio_wc_test_scripts'] = [];
    $GLOBALS['vorgio_wc_test_translated'] = [];
    $GLOBALS['vorgio_wc_test_textdomains'] = [];
    unset($GLOBALS['vorgio_wc_test_tax_enabled'], $GLOBALS['vorgio_wc_test_cart'], $GLOBALS['vorgio_wc_test_tax_rates'], $GLOBALS['vorgio_wc_test_pay_page'], $GLOBALS['vorgio_wc_test_currency'], $GLOBALS['vorgio_wc_test_post']);
    WC_OrderStub::resetRegistry();
})->in('Unit');

function vorgio_test_set_settings(array $settings): void
{
    $GLOBALS['vorgio_wc_test_options']['woocommerce_vorgio_settings'] = $settings;
}

/**
 * Injects a real VorgioClient whose HTTP layer answers from `$responses`, via
 * the `vorgio_wc_sdk_client` filter. Every request the client sends is
 * appended to the returned history array. The client keeps the SDK's default
 * retry count (3 retries on 5xx/transport errors) but without the delays.
 *
 * @param  array<int, Response|callable(RequestInterface): Response>  $responses
 * @return ArrayObject<int, array<string, mixed>>
 */
function vorgio_test_mock_sdk(array $responses): ArrayObject
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $client = new VorgioClient(
        token: 'act_test',
        baseUrl: 'https://vorgio.app',
        httpClient: new GuzzleClient(['handler' => $stack, 'http_errors' => false]),
        retry: new RetryPolicy(backoffMs: [0, 0, 0]),
    );

    add_filter('vorgio_wc_sdk_client', fn () => $client);

    return $history;
}

/**
 * A problem+json error body in the shape the Vorgio API renders
 * (`App\Exceptions\Handler::problem()`).
 *
 * @param  array<string, mixed>  $extra  Extra problem members, e.g. `errors`
 * @param  array<string, string>  $headers  Extra response headers, e.g. `Retry-After`
 */
function vorgio_test_problem(int $status, string $title, string $detail, array $extra = [], array $headers = []): Response
{
    return new Response(
        $status,
        ['Content-Type' => 'application/problem+json'] + $headers,
        json_encode([
            'type' => 'https://vorgio.app/problems/'.strtolower(str_replace(' ', '-', $title)),
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
        ] + $extra, JSON_THROW_ON_ERROR),
    );
}

function vorgio_test_checkout_order(int $id, string $paymentMethod = Gateway::ID): WC_OrderStub
{
    return new WC_OrderStub(
        id: $id,
        paymentMethod: $paymentMethod,
        email: 'buyer@example.test',
        firstName: 'Jane',
        lastName: 'Doe',
        address1: 'Main 1',
        postcode: '10115',
        city: 'Berlin',
        lineItems: [new WC_OrderItemStub(name: 'Widget', quantity: 1, subtotal: 10.0, total: 10.0, id: 21)],
        // Untaxed (0 %), so the invoice total is the net and equals the order total.
        total: 10.0,
    );
}

/**
 * A `201` checkout response in the API's shape (`data` envelope).
 *
 * @param  array<string, mixed>  $invoiceExtra  Extra invoice members, e.g. `url`
 */
function vorgio_test_checkout_created(array $invoiceExtra = []): Response
{
    return new Response(201, ['Content-Type' => 'application/json'], json_encode([
        'data' => [
            'client_id' => '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e',
            'invoice' => ['id' => '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b', 'number' => '2026-0042'] + $invoiceExtra,
            'mail_event_id' => '0193f7b0-3d5e-7f20-9a0b-2c3d4e5f6a7b',
        ],
    ], JSON_THROW_ON_ERROR));
}

/**
 * The `Idempotency-Key` header of the n-th request in `$history`.
 *
 * @param  ArrayObject<int, array<string, mixed>>  $history
 */
function vorgio_test_idempotency_key(ArrayObject $history, int $index): string
{
    return $history[$index]['request']->getHeaderLine('Idempotency-Key');
}

/**
 * @return array<int, string>
 */
function vorgio_test_note_texts(WC_OrderStub $order): array
{
    return array_map(static fn (array $note): string => (string) $note['fn'], $order->get_notes());
}

/**
 * A first attempt that never gets an answer: the SDK's four tries (one plus
 * three retries) all time out, while the server may well have saved it.
 *
 * @return array<int, ConnectException>
 */
function vorgio_test_timed_out_attempt(): array
{
    return array_map(
        static fn (): ConnectException => new ConnectException(
            'cURL error 28: Operation timed out after 30001 milliseconds',
            new Request('POST', 'https://vorgio.app/api/v1/checkouts'),
        ),
        range(1, 4),
    );
}

/**
 * The API's answer to a known `Idempotency-Key` sent with a different body
 * (`App\Exceptions\Handler`, problem type `idempotency-key-conflict`).
 */
function vorgio_test_idempotency_conflict(): Response
{
    return vorgio_test_problem(409, 'Idempotency-Key conflict', 'Idempotency-Key was reused with a different request payload.');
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

/**
 * Runs a timed-out first attempt and a retry with a changed billing address
 * whose 409 is resolved by the replay, i.e. a takeover of invoice 2026-0042.
 */
function vorgio_test_take_over(int $orderId): WC_OrderStub
{
    vorgio_test_mock_sdk([
        ...vorgio_test_timed_out_attempt(),
        vorgio_test_idempotency_conflict(),
        vorgio_test_checkout_created()->withHeader('Idempotency-Replay', 'true'),
    ]);

    $order = vorgio_test_checkout_order($orderId);
    $handler = new CheckoutHandler();
    $handler->handle($order);
    $order->set_billing_address_1('Side Street 2');
    expect($handler->handle($order))->toBeTrue();

    return $order;
}

/**
 * A cart line as `WC_Cart::get_cart()` holds it once totals are calculated:
 * the pre-discount `line_subtotal` and its taxes by rate id. A line with no
 * taxes is untaxed.
 *
 * @param  array<int, float>  $taxesByRate  Rate id => tax amount.
 * @param  float|null  $total  The amount after coupons, null without one.
 * @return array<string, mixed>
 */
function vorgio_test_cart_item(float $subtotal, array $taxesByRate = [], ?float $total = null): array
{
    return [
        'line_subtotal' => $subtotal,
        'line_total' => $total ?? $subtotal,
        'line_tax_data' => ['subtotal' => $taxesByRate, 'total' => $taxesByRate],
    ];
}
