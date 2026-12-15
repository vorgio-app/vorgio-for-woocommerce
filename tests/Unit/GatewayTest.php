<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Plugin;

it('exposes the expected form-field keys', function () {
    $gateway = new Gateway();

    $keys = array_keys($gateway->form_fields);

    expect($keys)->toContain('enabled')
        ->and($keys)->toContain('api_token')
        ->and($keys)->toContain('webhook_secret')
        ->and($keys)->toContain('fulfilment_trigger')
        ->and($keys)->toContain('default_language')
        ->and($keys)->toContain('due_offset_days')
        ->and($keys)->toContain('tax_rate');
});

it('defaults the vorgio base url to https://vorgio.app', function () {
    $field = (new Gateway())->form_fields['api_base_url'];

    expect($field['default'])->toBe('https://vorgio.app')
        ->and($field['description'])->toBe('Change only for testing against another Vorgio instance.');
});

it('reports unavailable when the api token is empty', function () {
    update_option('woocommerce_vorgio_settings', ['enabled' => 'yes', 'api_token' => '']);

    $gateway = new Gateway();
    $gateway->enabled = 'yes';

    expect($gateway->is_available())->toBeFalse();
});

it('issues the invoice in process_payment and leaves the order unpaid on-hold', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_checkout_created()]);
    $order = vorgio_test_checkout_order(600);

    $result = (new Gateway())->process_payment(600);

    expect($result)->toBe([
        'result' => 'success',
        'redirect' => 'https://example.test/checkout/order-received/',
    ])
        ->and($history)->toHaveCount(1)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->is_paid())->toBeFalse()
        ->and($order->get_date_paid())->toBeNull()
        ->and($GLOBALS['vorgio_wc_test_notices'])->toBe([]);
});

it('returns failure with the customer notice and fails the order when Vorgio refuses the checkout', function () {
    vorgio_test_mock_sdk([
        vorgio_test_problem(422, 'Validation failed', 'The client.email field is required.', [
            'errors' => ['client.email' => ['The client.email field is required.']],
        ]),
    ]);
    $order = vorgio_test_checkout_order(601);

    $result = (new Gateway())->process_payment(601);

    expect($result)->toBe(['result' => 'failure', 'redirect' => ''])
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))
        ->toBe('Validation failed: client.email: The client.email field is required.')
        ->and($order->is_paid())->toBeFalse()
        ->and($GLOBALS['vorgio_wc_test_notices'])->toBe([[
            'type' => 'error',
            'message' => 'We could not issue your invoice. Please try again or contact us if the problem persists.',
        ]]);
});

it('replays the same Idempotency-Key when the customer retries after a failure', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_problem(429, 'Too Many Requests', 'Rate limit exceeded.', [], ['Retry-After' => '1']),
        vorgio_test_checkout_created(),
    ]);
    $order = vorgio_test_checkout_order(602);
    $gateway = new Gateway();

    $first = $gateway->process_payment(602);
    $retry = $gateway->process_payment(602);

    expect($first['result'])->toBe('failure')
        ->and($retry['result'])->toBe('success')
        ->and($history)->toHaveCount(2)
        ->and(vorgio_test_idempotency_key($history, 0))->not->toBe('')
        ->and(vorgio_test_idempotency_key($history, 1))->toBe(vorgio_test_idempotency_key($history, 0))
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR))->toBe('')
        ->and($order->is_paid())->toBeFalse();
});

it('returns failure without calling Vorgio for an unknown order', function () {
    $history = vorgio_test_mock_sdk([]);

    expect((new Gateway())->process_payment(699))->toBe(['result' => 'failure', 'redirect' => ''])
        ->and($history)->toHaveCount(0);
});

it('registers no woocommerce_checkout_order_processed hook', function () {
    Plugin::instance()->boot();

    expect($GLOBALS['vorgio_wc_test_actions'])->not->toHaveKey('woocommerce_checkout_order_processed')
        ->and($GLOBALS['vorgio_wc_test_filters'])->toHaveKey('woocommerce_payment_gateways');
});
