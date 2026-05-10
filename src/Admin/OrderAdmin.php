<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Admin;

use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Order;

/**
 * Surfaces the Vorgio invoice number + a "View in Vorgio" link on the
 * WC order edit screen so merchants can jump straight to the invoice
 * record.
 *
 * Compatible with both legacy post-table orders and HPOS — uses the
 * `woocommerce_admin_order_data_after_billing_address` action which is
 * fired in both contexts by WC core.
 */
final class OrderAdmin
{
    public function register(): void
    {
        add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'render']);
    }

    public function render(WC_Order $order): void
    {
        if ($order->get_payment_method() !== Gateway::ID) {
            return;
        }

        $invoiceNumber = (string) $order->get_meta(CheckoutHandler::META_INVOICE_NUMBER, true);
        $invoiceId = (string) $order->get_meta(CheckoutHandler::META_INVOICE_ID, true);
        $invoiceUrl = (string) $order->get_meta(CheckoutHandler::META_INVOICE_URL, true);
        $error = (string) $order->get_meta(CheckoutHandler::META_CHECKOUT_ERROR, true);

        if ($invoiceUrl === '' && $invoiceId !== '') {
            $invoiceUrl = $this->fallbackInvoiceUrl($invoiceId);
        }

        echo '<div class="vorgio-order-meta" style="margin-top: 1em; padding-top: 0.5em; border-top: 1px solid #ddd;">';
        echo '<h4 style="margin: 0 0 0.5em;">'.esc_html__('Vorgio invoice', 'vorgio-for-woocommerce').'</h4>';

        if ($error !== '') {
            echo '<p style="color: #b32d2e;"><strong>'.esc_html__('Checkout failed:', 'vorgio-for-woocommerce').'</strong><br>'.esc_html($error).'</p>';
        }

        if ($invoiceNumber !== '') {
            echo '<p><strong>'.esc_html__('Number:', 'vorgio-for-woocommerce').'</strong> '.esc_html($invoiceNumber).'</p>';
        } elseif ($invoiceId !== '') {
            echo '<p><strong>'.esc_html__('ID:', 'vorgio-for-woocommerce').'</strong> '.esc_html($invoiceId).'</p>';
        }

        if ($invoiceUrl !== '') {
            echo '<p><a href="'.esc_url($invoiceUrl).'" target="_blank" rel="noopener">'.esc_html__('View in Vorgio →', 'vorgio-for-woocommerce').'</a></p>';
        } elseif ($invoiceNumber === '' && $invoiceId === '' && $error === '') {
            echo '<p><em>'.esc_html__('No invoice has been issued for this order yet.', 'vorgio-for-woocommerce').'</em></p>';
        }

        echo '</div>';
    }

    private function fallbackInvoiceUrl(string $invoiceId): string
    {
        $settings = SdkFactory::settings();
        $baseUrl = trim((string) ($settings['api_base_url'] ?? ''));
        if ($baseUrl === '') {
            return '';
        }

        return rtrim($baseUrl, '/').'/invoices/'.rawurlencode($invoiceId);
    }
}
