<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Plugin;

it('exposes exactly the settings the plugin reads', function () {
    expect(array_keys((new Gateway())->form_fields))->toBe([
        'enabled',
        'title',
        'description',
        'api_token',
        'api_base_url',
        'webhook_secret',
        'fulfilment_trigger',
        'order_status_after_trigger',
        'default_language',
        'due_offset_days',
        'tax_rate',
        'email_subject_template',
        'email_body_template',
        'debug_logging',
    ]);
});

it('describes the settings the way Vorgio and the plugin behave', function () {
    $fields = (new Gateway())->form_fields;

    expect($fields['api_token']['description'])->toBe('Create a token (act_…) on the API tokens page of your Vorgio team with the preset "Shop checkout (one-shot)".')
        ->and($fields['webhook_secret']['description'])->toBe('The signing secret of your webhook endpoint. Vorgio shows it only once. If you no longer have it, choose "Rotate secret" for the endpoint in Vorgio and paste the new secret here.')
        ->and($fields['default_language']['description'])->toBe('Used when the order carries neither German nor English as the customer language.')
        ->and($fields['debug_logging']['label'])->toBe('Also log successful checkouts and ignored webhooks to the WooCommerce log. Errors are always logged.');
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

it('sends the same Idempotency-Key when process_payment runs twice for one order', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_checkout_created(),
        vorgio_test_checkout_created()->withHeader('Idempotency-Replay', 'true'),
    ]);
    $order = vorgio_test_checkout_order(603);
    $gateway = new Gateway();

    $first = $gateway->process_payment(603);
    $second = $gateway->process_payment(603);

    expect($first['result'])->toBe('success')
        ->and($second['result'])->toBe('success')
        ->and($history)->toHaveCount(2)
        ->and(vorgio_test_idempotency_key($history, 0))->not->toBe('')
        ->and(vorgio_test_idempotency_key($history, 1))->toBe(vorgio_test_idempotency_key($history, 0))
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe('0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b')
        ->and($order->get_status())->toBe('on-hold');
});

it('issues the invoice only through process_payment: no classic or Store API checkout hook', function () {
    Plugin::instance()->boot();

    $hooks = [...array_keys($GLOBALS['vorgio_wc_test_actions']), ...array_keys($GLOBALS['vorgio_wc_test_filters'])];
    $checkoutHooks = array_values(array_filter(
        $hooks,
        static fn (string $hook): bool => $hook === 'woocommerce_checkout_order_processed'
            || str_starts_with($hook, 'woocommerce_store_api_')
            || str_starts_with($hook, 'woocommerce_rest_checkout_'),
    ));

    expect($checkoutHooks)->toBe([])
        ->and($GLOBALS['vorgio_wc_test_filters'])->toHaveKey('woocommerce_payment_gateways')
        ->and($GLOBALS['vorgio_wc_test_actions'])->toHaveKey('woocommerce_blocks_payment_method_type_registration');
});

it('renames the tax rate field to a fallback and keeps its settings key', function () {
    $field = (new Gateway())->form_fields['tax_rate'];

    expect($field['title'])->toBe('Fallback tax rate (%)')
        ->and($field['description'])->toBe('Used only while WooCommerce taxes are turned off: prices are then read as including tax at this rate. An empty or out-of-range value means 19 %. With taxes on, each invoice takes the rate from its order.')
        ->and($field['default'])->toBe('19');
});

describe('availability by the cart\'s currency and tax rates', function () {
    beforeEach(function () {
        update_option('woocommerce_vorgio_settings', ['enabled' => 'yes', 'api_token' => 'act_test']);
        $GLOBALS['vorgio_wc_test_tax_rates'] = [1 => 19.0, 2 => 7.0];
    });

    it('is available without a cart, as in admin, REST and cron requests', function () {
        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is available for a cart taxed at one rate', function () {
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(
            items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])],
            shippingTotal: 4.99,
            shippingTaxes: [1 => 0.9481],
        );

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is available for a cart taxed at 7 % and 19 % with a coupon and shipping', function () {
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(
            items: [
                'a' => vorgio_test_cart_item(10.0, [1 => 1.9], total: 9.0),
                'b' => vorgio_test_cart_item(20.0, [2 => 1.4], total: 18.0),
            ],
            shippingTotal: 4.99,
            shippingTaxes: [1 => 0.9481],
        );

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is available for 19 % products with untaxed shipping', function () {
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(
            items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])],
            shippingTotal: 4.99,
        );

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is unavailable for a cart line taxed at two rates at once', function () {
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9, 2 => 0.7])]);

        expect((new Gateway())->is_available())->toBeFalse();
    });

    it('ignores the session cart on the pay-for-order page', function () {
        $GLOBALS['vorgio_wc_test_pay_page'] = true;
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: [
            'a' => vorgio_test_cart_item(10.0, [1 => 1.9, 2 => 0.7]),
        ]);

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is available for a cart with a line taxed at two rates while WooCommerce taxes are off', function () {
        $GLOBALS['vorgio_wc_test_tax_enabled'] = false;
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: [
            'a' => vorgio_test_cart_item(10.0, [1 => 1.9, 2 => 0.7]),
        ]);

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('is unavailable for a USD cart', function () {
        $GLOBALS['vorgio_wc_test_currency'] = 'USD';
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])]);

        expect((new Gateway())->is_available())->toBeFalse();
    });

    it('is available for a EUR cart, in any letter case', function (string $currency) {
        $GLOBALS['vorgio_wc_test_currency'] = $currency;
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])]);

        expect((new Gateway())->is_available())->toBeTrue();
    })->with(['EUR', 'eur']);

    it('is available without a cart while the shop currency is USD', function () {
        $GLOBALS['vorgio_wc_test_currency'] = 'USD';

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('ignores the shop currency on the pay-for-order page', function () {
        $GLOBALS['vorgio_wc_test_pay_page'] = true;
        $GLOBALS['vorgio_wc_test_currency'] = 'USD';
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])]);

        expect((new Gateway())->is_available())->toBeTrue();
    });

    it('stays unavailable for a single-rate cart while disabled', function () {
        update_option('woocommerce_vorgio_settings', ['enabled' => 'no', 'api_token' => 'act_test']);
        $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])]);

        expect((new Gateway())->is_available())->toBeFalse();
    });
});

it('renders the stored api token and webhook secret as empty password fields', function (string $key) {
    $stored = 'stored-secret-'.$key.'-0123456789';
    vorgio_test_set_settings([$key => $stored]);
    $gateway = new Gateway();

    $html = $gateway->generate_password_html($key, $gateway->form_fields[$key]);

    expect($html)->not->toContain($stored)
        ->and($html)->toContain('type="password"')
        ->and($html)->toContain('value=""')
        ->and($html)->toContain('placeholder="Stored — leave empty to keep"')
        ->and($gateway->get_option($key))->toBe($stored);
})->with(['api_token', 'webhook_secret']);

it('renders an unset secret field empty without the stored placeholder', function () {
    $gateway = new Gateway();

    $html = $gateway->generate_password_html('api_token', $gateway->form_fields['api_token']);

    expect($html)->toContain('value=""')
        ->and($html)->toContain('placeholder=""')
        ->and($gateway->settings)->not->toHaveKey('api_token');
});

it('keeps the stored api token and webhook secret when their fields are saved empty', function () {
    vorgio_test_set_settings(['api_token' => 'act_stored-token', 'webhook_secret' => 'whsec_stored', 'title' => 'Old title']);
    $GLOBALS['vorgio_wc_test_post'] = [
        'woocommerce_vorgio_api_token' => '',
        'woocommerce_vorgio_webhook_secret' => '  ',
        'woocommerce_vorgio_title' => 'New title',
    ];

    (new Gateway())->process_admin_options();

    $saved = get_option('woocommerce_vorgio_settings');
    expect($saved['api_token'])->toBe('act_stored-token')
        ->and($saved['webhook_secret'])->toBe('whsec_stored')
        ->and($saved['title'])->toBe('New title');
});

it('replaces the stored api token and webhook secret with newly entered values', function () {
    vorgio_test_set_settings(['api_token' => 'act_old', 'webhook_secret' => 'whsec_old']);
    $GLOBALS['vorgio_wc_test_post'] = [
        'woocommerce_vorgio_api_token' => ' act_new ',
        'woocommerce_vorgio_webhook_secret' => 'whsec_new',
    ];

    (new Gateway())->process_admin_options();

    $saved = get_option('woocommerce_vorgio_settings');
    expect($saved['api_token'])->toBe('act_new')
        ->and($saved['webhook_secret'])->toBe('whsec_new');
});
