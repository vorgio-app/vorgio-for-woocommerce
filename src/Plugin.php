<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Vorgio\WooCommerce\Admin\OrderAdmin;
use Vorgio\WooCommerce\Blocks\PaymentMethodType;
use Vorgio\WooCommerce\Checkout\OrphanReconciler;
use Vorgio\WooCommerce\Webhook\WebhookController;

/**
 * Boot orchestrator. Wires the translations, gateway registration, the Cart
 * and Checkout blocks integration, webhook REST route, order-admin meta box
 * and the orphaned-invoice check once WooCommerce is loaded. The invoice is issued
 * by the gateway itself ({@see Gateway::process_payment()}), not by a hook.
 */
final class Plugin
{
    private static ?self $instance = null;

    private bool $booted = false;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        add_action('init', [$this, 'loadTextDomain']);
        add_filter('woocommerce_payment_gateways', [$this, 'registerGateway']);

        // WooCommerce before the Cart and Checkout blocks has no such class.
        if (class_exists(AbstractPaymentMethodType::class)) {
            add_action('woocommerce_blocks_payment_method_type_registration', [$this, 'registerBlocksPaymentMethod']);
        }

        (new WebhookController())->register();
        (new OrderAdmin())->register();
        (new OrphanReconciler())->register();
    }

    /**
     * Points WordPress at the bundled languages/ folder. A translation from
     * wordpress.org in WP_LANG_DIR still wins; this folder is the fallback the
     * release ZIP ships. Hooked on `init`, since loading or using translations
     * earlier triggers WordPress's "translation loaded too early" notice.
     * The deprecated second parameter is skipped by naming the third: the
     * release build rewrites a literal `false` to `\false`, which Plugin
     * Check reports as an error.
     */
    public function loadTextDomain(): void
    {
        load_plugin_textdomain('vorgio-for-woocommerce', plugin_rel_path: dirname(plugin_basename(VORGIO_WC_PLUGIN_FILE)).'/languages');
    }

    /**
     * @param  array<int, class-string>  $gateways
     * @return array<int, class-string>
     */
    public function registerGateway(array $gateways): array
    {
        $gateways[] = Gateway::class;

        return $gateways;
    }

    /**
     * Lists the gateway in the Cart and Checkout blocks.
     */
    public function registerBlocksPaymentMethod(PaymentMethodRegistry $registry): void
    {
        $registry->register(new PaymentMethodType(VORGIO_WC_PLUGIN_FILE, VORGIO_WC_VERSION));
    }
}
