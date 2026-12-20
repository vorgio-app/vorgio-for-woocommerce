<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Support\SdkFactory;

/**
 * "Pay by invoice (Vorgio)" in the Cart and Checkout blocks. It only lists the
 * gateway there: the Store API places the order through
 * {@see Gateway::process_payment()}, the same as the classic checkout, and
 * lists the method only while {@see Gateway::is_available()} holds for the
 * cart, so the EUR and one-rate rules need no counterpart here.
 */
final class PaymentMethodType extends AbstractPaymentMethodType
{
    public const SCRIPT_HANDLE = 'vorgio-blocks-checkout';

    /** Relative to the plugin directory. */
    public const SCRIPT_PATH = 'assets/js/blocks-checkout.js';

    /** The script reads the data through `wc.wcSettings` and renders text only. */
    public const SCRIPT_DEPENDENCIES = ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'];

    /** @var string */
    protected $name = Gateway::ID;

    /**
     * @param  string  $pluginFile  The plugin's main file, for the script URL
     * @param  string  $version  The plugin version, for the script's cache busting
     */
    public function __construct(
        private readonly string $pluginFile,
        private readonly string $version,
    ) {
    }

    public function initialize(): void
    {
        $this->settings = SdkFactory::settings();
    }

    /**
     * Enabled and configured with an API token; whether the current cart can
     * be invoiced is {@see Gateway::is_available()}'s call.
     */
    public function is_active(): bool
    {
        return $this->textSetting('enabled') === 'yes'
            && trim($this->textSetting('api_token')) !== '';
    }

    /**
     * @return array<int, string>
     */
    public function get_payment_method_script_handles(): array
    {
        wp_register_script(
            self::SCRIPT_HANDLE,
            plugin_dir_url($this->pluginFile).self::SCRIPT_PATH,
            self::SCRIPT_DEPENDENCIES,
            $this->version,
            true,
        );

        return [self::SCRIPT_HANDLE];
    }

    /**
     * @return array<int, string>
     */
    public function get_supported_features(): array
    {
        return Gateway::SUPPORTS;
    }

    /**
     * What the checkout script receives: the title and description the
     * customer sees, and the supported features. Nothing else of the
     * settings, which hold the API token and the webhook secret, ever reaches
     * the browser.
     *
     * Settings never saved on the gateway's page carry no title or
     * description; the texts then fall back to the form fields' defaults,
     * as `WC_Settings_API::get_option()` does for the classic checkout.
     *
     * @return array{title: string, description: string, supports: array<int, string>}
     */
    public function get_payment_method_data(): array
    {
        return [
            'title' => $this->textSetting('title', Gateway::defaultTitle()),
            'description' => $this->textSetting('description', Gateway::defaultDescription()),
            'supports' => $this->get_supported_features(),
        ];
    }

    /**
     * A setting as text; `$default` when it is missing, empty when it is not
     * a scalar. A text the merchant saved empty stays empty, as in the
     * classic checkout.
     */
    private function textSetting(string $key, string $default = ''): string
    {
        $value = $this->get_setting($key, $default);

        return is_scalar($value) ? (string) $value : '';
    }
}
