<?php

declare(strict_types=1);

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Vorgio\Support\RetryPolicy;
use Vorgio\VorgioClient;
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
