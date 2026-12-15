<?php

declare(strict_types=1);

use Vorgio\VorgioClient;
use Vorgio\WooCommerce\Support\SdkFactory;

it('falls back to https://vorgio.app when the base url setting is missing, empty or blank', function (array $settings) {
    vorgio_test_set_settings(['api_token' => 'act_test'] + $settings);

    $client = SdkFactory::client();

    expect($client)->toBeInstanceOf(VorgioClient::class)
        ->and($client->baseUrl)->toBe('https://vorgio.app');
})->with([
    'missing' => [[]],
    'empty' => [['api_base_url' => '']],
    'blank' => [['api_base_url' => "  \t "]],
]);

it('uses the configured base url when one is set', function () {
    vorgio_test_set_settings(['api_token' => 'act_test', 'api_base_url' => ' https://staging.vorgio.test ']);

    expect(SdkFactory::client()?->baseUrl)->toBe('https://staging.vorgio.test');
});

it('returns no client without an api token, whatever the base url', function () {
    vorgio_test_set_settings(['api_token' => '  ', 'api_base_url' => 'https://staging.vorgio.test']);

    expect(SdkFactory::client())->toBeNull();
});

it('returns the client injected through the vorgio_wc_sdk_client filter', function () {
    $injected = new VorgioClient(token: 'act_injected', baseUrl: 'https://injected.vorgio.test');
    $GLOBALS['vorgio_wc_test_filters']['vorgio_wc_sdk_client'][] = fn () => $injected;
    vorgio_test_set_settings([]);

    expect(SdkFactory::client())->toBe($injected);
});

it('falls back to https://vorgio.app when the stored base url is the old placeholder host', function (string $stored) {
    vorgio_test_set_settings(['api_token' => 'act_test', 'api_base_url' => $stored]);

    expect(SdkFactory::client()?->baseUrl)->toBe('https://vorgio.app');
})->with([
    'without trailing slash' => ['https://app.vorgio.example'],
    'with trailing slash' => ['https://app.vorgio.example/'],
    'with surrounding blanks' => [' https://app.vorgio.example/ '],
]);

it('keeps a custom base url on another host of the placeholder domain', function () {
    vorgio_test_set_settings(['api_token' => 'act_test', 'api_base_url' => 'https://staging.vorgio.example']);

    expect(SdkFactory::client()?->baseUrl)->toBe('https://staging.vorgio.example');
});
