<?php

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Vorgio\WooCommerce\Blocks\PaymentMethodType;
use Vorgio\WooCommerce\Gateway;

function vorgio_test_blocks_type(array $settings): PaymentMethodType
{
    vorgio_test_set_settings($settings);
    $type = new PaymentMethodType('/var/www/wp-content/plugins/vorgio-for-woocommerce/vorgio-for-woocommerce.php', '1.2.3');
    $type->initialize();

    return $type;
}

it('registers under the gateway id', function () {
    $registry = new PaymentMethodRegistry();
    $registry->register(vorgio_test_blocks_type([]));

    expect(array_keys($registry->get_all_registered()))->toBe([Gateway::ID]);
});

it('is active only while enabled and configured with an api token', function (array $settings, bool $active) {
    expect(vorgio_test_blocks_type($settings)->is_active())->toBe($active);
})->with([
    'enabled with a token' => [['enabled' => 'yes', 'api_token' => 'act_test'], true],
    'enabled without a token' => [['enabled' => 'yes', 'api_token' => ''], false],
    'enabled with a blank token' => [['enabled' => 'yes', 'api_token' => "  \t "], false],
    'enabled, token missing' => [['enabled' => 'yes'], false],
    'disabled with a token' => [['enabled' => 'no', 'api_token' => 'act_test'], false],
    'never configured' => [[], false],
]);

it('stays active for a cart Gateway::is_available() refuses, which the Store API filters instead', function () {
    $GLOBALS['vorgio_wc_test_currency'] = 'USD';
    $GLOBALS['vorgio_wc_test_cart'] = new WC_Cart(items: ['a' => vorgio_test_cart_item(10.0, [1 => 1.9])]);

    expect(vorgio_test_blocks_type(['enabled' => 'yes', 'api_token' => 'act_test'])->is_active())->toBeTrue();
});

it('sends the title, description and supported features to the browser, and nothing else', function () {
    $settings = [];
    foreach (array_keys((new Gateway())->form_fields) as $key) {
        $settings[$key] = 'sentinel-'.$key;
    }
    $settings['title'] = 'Pay by invoice';
    $settings['description'] = 'You will receive an invoice by email.';

    $data = vorgio_test_blocks_type($settings)->get_payment_method_data();

    expect($data)->toBe([
        'title' => 'Pay by invoice',
        'description' => 'You will receive an invoice by email.',
        'supports' => ['products'],
    ])
        ->and(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('sentinel-');
});

it('sends the default title and description while the settings were never saved with texts', function () {
    $data = vorgio_test_blocks_type(['enabled' => 'yes', 'api_token' => 'act_secret'])->get_payment_method_data();

    expect($data)->toBe([
        'title' => 'Pay by invoice',
        'description' => 'You will receive an invoice by email after placing the order. Pay by bank transfer within the period stated on the invoice.',
        'supports' => ['products'],
    ])
        ->and($data['title'])->toBe((new Gateway())->form_fields['title']['default'])
        ->and($data['description'])->toBe((new Gateway())->form_fields['description']['default']);
});

it('sends empty texts when the title and description were saved empty or are not text', function (array $settings) {
    expect(vorgio_test_blocks_type($settings)->get_payment_method_data())->toBe([
        'title' => '',
        'description' => '',
        'supports' => ['products'],
    ]);
})->with([
    'saved empty' => [['title' => '', 'description' => '']],
    'arrays' => [['title' => ['act_secret'], 'description' => ['whsec_secret']]],
]);

it('supports what the gateway supports', function () {
    expect(vorgio_test_blocks_type([])->get_supported_features())->toBe((new Gateway())->supports);
});

it('registers the checkout script with its dependencies, version and footer placement', function () {
    $handles = vorgio_test_blocks_type([])->get_payment_method_script_handles();

    expect($handles)->toBe(['vorgio-blocks-checkout'])
        ->and($GLOBALS['vorgio_wc_test_scripts'])->toBe([
            'vorgio-blocks-checkout' => [
                'src' => 'https://example.test/assets/js/blocks-checkout.js',
                'deps' => ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
                'ver' => '1.2.3',
                'args' => true,
            ],
        ]);
});
