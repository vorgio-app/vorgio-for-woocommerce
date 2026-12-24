<?php

/**
 * Plugin Name: Vorgio for WooCommerce
 * Plugin URI: https://vorgio.app/docs/integrations/payment-provider/10-woocommerce
 * Description: Pay-by-invoice gateway backed by Vorgio. Issues a numbered invoice on checkout, emails it to the customer, and updates the order via webhooks.
 * Version: 1.0.3
 * Author: Vorgio
 * Author URI: https://vorgio.app
 * Text Domain: vorgio-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Vorgio\WooCommerce
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('VORGIO_WC_VERSION', '1.0.3');
define('VORGIO_WC_PLUGIN_FILE', __FILE__);
define('VORGIO_WC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('VORGIO_WC_PLUGIN_URL', plugin_dir_url(__FILE__));

// The bootstrap notices below render when the plugin cannot boot, so
// `Plugin::loadTextDomain()` never ran on `init`. Each notice loads the bundled
// translation itself; it runs on `admin_notices`, after `init`, so this does
// not load translations too early.
$vorgio_wc_load_textdomain = static function (): void {
    load_plugin_textdomain('vorgio-for-woocommerce', plugin_rel_path: dirname(plugin_basename(VORGIO_WC_PLUGIN_FILE)).'/languages');
};

$vorgio_wc_autoloader = __DIR__.'/vendor/autoload.php';
if (! is_file($vorgio_wc_autoloader)) {
    add_action('admin_notices', static function () use ($vorgio_wc_load_textdomain): void {
        $vorgio_wc_load_textdomain();
        echo '<div class="notice notice-error"><p>'
            .esc_html__('Vorgio for WooCommerce: Composer dependencies are missing. Run `composer install` or download a release ZIP.', 'vorgio-for-woocommerce')
            .'</p></div>';
    });

    return;
}

require_once $vorgio_wc_autoloader;

// Compatibility declarations (HPOS, Cart and Checkout blocks) must run on
// `before_woocommerce_init`.
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            VORGIO_WC_PLUGIN_FILE,
            true,
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            VORGIO_WC_PLUGIN_FILE,
            true,
        );
    }
});

add_action('plugins_loaded', static function () use ($vorgio_wc_load_textdomain): void {
    if (! class_exists('WooCommerce')) {
        add_action('admin_notices', static function () use ($vorgio_wc_load_textdomain): void {
            $vorgio_wc_load_textdomain();
            echo '<div class="notice notice-error"><p>'
                .esc_html__('Vorgio for WooCommerce requires WooCommerce to be installed and active.', 'vorgio-for-woocommerce')
                .'</p></div>';
        });

        return;
    }

    \Vorgio\WooCommerce\Plugin::instance()->boot();
});
