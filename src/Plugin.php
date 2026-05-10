<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce;

use Vorgio\WooCommerce\Admin\OrderAdmin;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Webhook\WebhookController;

/**
 * Boot orchestrator. Wires gateway registration, checkout hook,
 * webhook REST route, and order-admin meta box once WooCommerce is loaded.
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

        (new CheckoutHandler())->register();
        (new WebhookController())->register();
        (new OrderAdmin())->register();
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
