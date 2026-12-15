<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Gateway;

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
