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
 * Boot orchestrator. Wires gateway registration, the Cart and Checkout
 * blocks integration, webhook REST route, order-admin meta box and the
 * orphaned-invoice check once WooCommerce is loaded. The invoice is issued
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
