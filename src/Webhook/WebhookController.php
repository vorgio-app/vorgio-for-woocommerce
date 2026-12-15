<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Webhook;

use Vorgio\Exception\VorgioSignatureException;
use Vorgio\WebhookEvent;
use Vorgio\Webhooks;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Support\Logger;
use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoint receiving webhook deliveries from Vorgio.
 *
 * Routes:
 *   POST /wp-json/vorgio/v1/webhook
 *
 * Signature verification uses {@see Webhooks::constructEvent()} from the
 * SDK — byte-for-byte the same scheme the server emits in
 * `app/Jobs/DispatchWebhook.php`.
 *
 * The route maps `invoice.sent` and `invoice.paid` events to WC order
 * status transitions according to the merchant's configured fulfilment
 * trigger. Events for orders that didn't originate from this WC instance
 * (no `metadata.wc_order_id`) are acknowledged but ignored.
 */
final class WebhookController
{
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route('vorgio/v1', '/webhook', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'handle'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function handle(WP_REST_Request $request)
    {
        $settings = SdkFactory::settings();
        $secret = trim((string) ($settings['webhook_secret'] ?? ''));
        if ($secret === '') {
            Logger::error('Webhook received but no webhook secret is configured.');

            return new WP_Error(
                'vorgio_webhook_not_configured',
                __('Webhook secret not configured.', 'vorgio-for-woocommerce'),
                ['status' => 503],
            );
        }

        $payload = (string) $request->get_body();
        $signature = (string) $request->get_header('vorgio_signature');
        if ($signature === '') {
            // WordPress lower-cases header names and replaces dashes with
            // underscores; covering both styles defensively.
            $signature = (string) $request->get_header('Vorgio-Signature');
        }

        try {
            $event = Webhooks::constructEvent($payload, $signature, $secret);
        } catch (VorgioSignatureException $e) {
            Logger::error('Webhook signature verification failed.', ['error' => $e->getMessage()]);

            return new WP_Error('vorgio_webhook_invalid_signature', $e->getMessage(), ['status' => 400]);
        }

        $this->dispatch($event, $settings);

        return new WP_REST_Response(['received' => true, 'event_id' => $event->id], 200);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function dispatch(WebhookEvent $event, array $settings): void
    {
        $order = $this->resolveOrder($event);
        if (! $order instanceof WC_Order) {
            Logger::info('Webhook ignored: no matching WC order.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
            ]);

            return;
        }

        $trigger = (string) ($settings['fulfilment_trigger'] ?? Gateway::TRIGGER_INVOICE_SENT);
        $statusAfterTrigger = (string) ($settings['order_status_after_trigger'] ?? 'processing');

        switch ($event->type) {
            case 'invoice.sent':
                $this->onInvoiceSent($order, $event, $trigger, $statusAfterTrigger);
                break;

            case 'invoice.paid':
                $this->onInvoicePaid($order, $event, $statusAfterTrigger);
                break;

            default:
                Logger::info('Webhook ignored: unhandled event type.', [
                    'event_id' => $event->id,
                    'event_type' => $event->type,
                ]);
        }
    }

    private function onInvoiceSent(
        WC_Order $order,
        WebhookEvent $event,
        string $trigger,
        string $statusAfterTrigger,
    ): void {
        $this->storeInvoiceUrl($order, $event);

        $invoiceNumber = $this->invoiceNumber($event);
        $note = $invoiceNumber !== ''
            ? sprintf(__('Vorgio confirmed invoice %s was sent.', 'vorgio-for-woocommerce'), $invoiceNumber)
            : __('Vorgio confirmed the invoice was sent.', 'vorgio-for-woocommerce');

        if ($trigger === Gateway::TRIGGER_INVOICE_SENT) {
            $order->update_status($statusAfterTrigger, $note);
        } else {
            $order->add_order_note($note);
        }

        $order->save();
    }

    private function onInvoicePaid(WC_Order $order, WebhookEvent $event, string $statusAfterTrigger): void
    {
        $this->storeInvoiceUrl($order, $event);

        $invoiceNumber = $this->invoiceNumber($event);
        $note = $invoiceNumber !== ''
            ? sprintf(__('Vorgio marked invoice %s as paid.', 'vorgio-for-woocommerce'), $invoiceNumber)
            : __('Vorgio marked the invoice as paid.', 'vorgio-for-woocommerce');

        $current = $order->get_status();
        if (in_array($current, ['processing', 'completed'], true)) {
            // Already past the trigger — record the note, leave status alone.
            $order->add_order_note($note);
        } else {
            $order->update_status($statusAfterTrigger, $note);
        }

        if (! $order->is_paid()) {
            $order->payment_complete((string) ($this->invoiceData($event)['number'] ?? ''));
        }

        $order->save();
    }

    /**
     * Stores the invoice's `url` on the order so the "View in Vorgio" link
     * appears also for orders placed before the API sent it at checkout.
     * Writes only when the event carries a non-empty string that differs
     * from the stored one: `url` is absent from older payloads and `null`
     * when the invoice's team is gone, and a repeated delivery changes
     * nothing. The caller saves the order.
     */
    private function storeInvoiceUrl(WC_Order $order, WebhookEvent $event): void
    {
        $url = $this->invoiceData($event)['url'] ?? null;
        if (! is_string($url) || $url === '') {
            return;
        }

        if ($url === (string) $order->get_meta(CheckoutHandler::META_INVOICE_URL)) {
            return;
        }

        $order->update_meta_data(CheckoutHandler::META_INVOICE_URL, $url);
    }

    private function resolveOrder(WebhookEvent $event): ?WC_Order
    {
        $orderId = (int) ($event->metadata['wc_order_id'] ?? 0);
        if ($orderId > 0) {
            $order = wc_get_order($orderId);
            if ($order instanceof WC_Order && $order->get_payment_method() === Gateway::ID) {
                return $order;
            }
        }

        // Fall back to looking up by the Vorgio invoice ID stored on order
        // meta. Useful for events emitted before metadata was populated, or
        // where someone configured a non-default webhook in Vorgio.
        $invoiceId = (string) ($this->invoiceData($event)['id'] ?? '');
        if ($invoiceId === '') {
            return null;
        }

        $orders = wc_get_orders([
            'limit' => 1,
            'meta_key' => CheckoutHandler::META_INVOICE_ID,
            'meta_value' => $invoiceId,
            'payment_method' => Gateway::ID,
            'return' => 'objects',
        ]);

        $first = is_array($orders) && $orders !== [] ? $orders[0] : null;

        return $first instanceof WC_Order ? $first : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceData(WebhookEvent $event): array
    {
        $invoice = $event->data['invoice'] ?? null;

        return is_array($invoice) ? $invoice : [];
    }

    private function invoiceNumber(WebhookEvent $event): string
    {
        return (string) ($this->invoiceData($event)['number'] ?? '');
    }
}
