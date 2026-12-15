<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Support;

use Vorgio\VorgioClient;

/**
 * Builds a configured {@see VorgioClient} from the gateway settings.
 *
 * Centralised so tests can swap in a mock client via the
 * `vorgio_wc_sdk_client` filter without touching call sites.
 */
final class SdkFactory
{
    /**
     * Host the plugin talks to when the "Vorgio base URL" setting is left empty.
     */
    public const DEFAULT_BASE_URL = 'https://vorgio.app';

    public static function client(): ?VorgioClient
    {
        /** @var VorgioClient|null $override */
        $override = apply_filters('vorgio_wc_sdk_client', null);
        if ($override instanceof VorgioClient) {
            return $override;
        }

        $settings = self::settings();
        $token = trim((string) ($settings['api_token'] ?? ''));
        if ($token === '') {
            return null;
        }

        $baseUrl = trim((string) ($settings['api_base_url'] ?? '')) ?: self::DEFAULT_BASE_URL;

        return new VorgioClient(
            token: $token,
            baseUrl: $baseUrl,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        $stored = get_option('woocommerce_vorgio_settings', []);

        return is_array($stored) ? $stored : [];
    }
}
