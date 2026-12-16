<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce;

use Vorgio\WooCommerce\Admin\OrderAdmin;
use Vorgio\WooCommerce\Checkout\OrphanReconciler;
use Vorgio\WooCommerce\Webhook\WebhookController;

/**
 * Boot orchestrator. Wires gateway registration, webhook REST route,
 * order-admin meta box and the orphaned-invoice check once WooCommerce is
 * loaded. The invoice is issued by the gateway itself
 * ({@see Gateway::process_payment()}), not by a hook.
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
}
