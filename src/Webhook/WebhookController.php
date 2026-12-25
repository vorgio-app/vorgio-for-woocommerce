<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Webhook;

use DateTimeImmutable;
use DateTimeZone;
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
 * trigger. `invoice.cancelled` cancels an order still waiting for payment
 * (`on-hold` / `pending`) and only notes any other; `invoice.reminder_sent`
 * adds a note. Every other event type, and events for orders that didn't
 * originate from this WC instance (no `metadata.wc_order_id`), are
 * acknowledged but ignored.
 *
 * A delivery is handled once: the ids of handled events are recorded on
 * the order, and an event id already recorded is acknowledged without
 * touching the order again, so a retried delivery changes nothing.
 *
 * An event changes an order only when it names the invoice stored on the
 * order ({@see CheckoutHandler::META_INVOICE_ID}): `metadata.wc_order_id`
 * also sits on an invoice a lost checkout attempt created, which the order
 * never took over. Such an event adds one note and changes nothing else;
 * an `invoice.cancelled` for it adds none, since the usual cause is the
 * orphan clean-up cancelling that invoice, which notes the order itself.
 * While a checkout of the order is still waiting for its answer, an event
 * for an order without a stored invoice id is answered with a 409, so
 * Vorgio delivers it again once the answer stored the id.
 *
 * Neither applies to an event for an invoice the order does not hold
 * whose `metadata.wc_operation_id` names another checkout attempt than
 * the order's {@see CheckoutHandler::META_OPERATION_ID}, or whose order
 * has none: the invoice belongs to another shop or attempt with the same
 * WooCommerce order id. Such an event is recorded as handled and logged,
 * with no note and no 409. Events without the key, and events of the
 * order's own attempt, are judged as above.
 *
 * A checkout that takes over the invoice of an earlier attempt applies
 * that invoice's `invoice.sent` itself ({@see self::applyTakenOverInvoiceSent()}):
 * the event may have reached the order before, as a foreign invoice. The
 * first `invoice.sent` for that invoice afterwards then changes nothing more.
 */
final class WebhookController
{
    /**
     * Order meta holding the ids of the webhook events already applied to
     * the order, as a JSON list, oldest first.
     */
    public const META_HANDLED_EVENTS = '_vorgio_webhook_events';

    /**
     * Order meta holding the id of an invoice whose `invoice.sent` a checkout
     * takeover already applied. The first `invoice.sent` for that invoice
     * deletes it and applies nothing else; later ones (a resend) apply as
     * usual.
     */
    public const META_SENT_APPLIED_INVOICE = '_vorgio_sent_applied_invoice';

    /**
     * How many handled event ids an order keeps, so the list stays bounded.
     * An order sees a handful of events, and a retry follows its original
     * long before 20 newer ones.
     */
    private const HANDLED_EVENTS_KEPT = 20;

    /**
     * How long after {@see CheckoutHandler::META_CHECKOUT_STARTED_AT} a
     * checkout counts as waiting for its answer. Far above the SDK's request
     * timeout; a marker left behind by a crashed request expires after it.
     */
    private const CHECKOUT_IN_FLIGHT_SECONDS = 600;

    /** The event types the controller applies to an order; every other one is acknowledged and ignored. */
    private const HANDLED_TYPES = ['invoice.sent', 'invoice.paid', 'invoice.cancelled', 'invoice.reminder_sent'];

    /**
     * The statuses an `invoice.cancelled` moves to `cancelled`: the order
     * still waits for its payment. Any other status only gets a note.
     */
    private const CANCELLABLE_STATUSES = ['on-hold', 'pending'];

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

        $error = $this->dispatch($event, $settings);
        if ($error instanceof WP_Error) {
            return $error;
        }

        return new WP_REST_Response(['received' => true, 'event_id' => $event->id], 200);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return WP_Error|null an error when Vorgio should deliver the event again
     */
    private function dispatch(WebhookEvent $event, array $settings): ?WP_Error
    {
        if (! in_array($event->type, self::HANDLED_TYPES, true)) {
            Logger::info('Webhook ignored: unhandled event type.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
            ]);

            return null;
        }

        $order = $this->resolveOrder($event);
        if (! $order instanceof WC_Order) {
            Logger::info('Webhook ignored: no matching WC order.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
            ]);

            return null;
        }

        if ($this->wasHandled($order, $event)) {
            Logger::info('Webhook ignored: event already handled.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
                'order_id' => $order->get_id(),
            ]);

            return null;
        }

        $storedInvoiceId = (string) $order->get_meta(CheckoutHandler::META_INVOICE_ID);
        $eventInvoiceId = (string) ($this->invoiceData($event)['id'] ?? '');
        if ($eventInvoiceId === '' || $eventInvoiceId !== $storedInvoiceId) {
            if ($this->isAnotherAttempt($order, $event)) {
                $this->onAnotherAttempt($order, $event);

                return null;
            }

            if ($storedInvoiceId === '' && $this->checkoutInFlight($order)) {
                Logger::info('Webhook deferred: the order\'s checkout is waiting for its answer.', [
                    'event_id' => $event->id,
                    'event_type' => $event->type,
                    'order_id' => $order->get_id(),
                ]);

                return new WP_Error(
                    'vorgio_webhook_checkout_in_flight',
                    __('The checkout of this order is still waiting for its answer; please deliver the event again.', 'vorgio-for-woocommerce'),
                    ['status' => 409],
                );
            }

            $this->onForeignInvoice($order, $event);

            return null;
        }

        switch ($event->type) {
            case 'invoice.sent':
                $this->onInvoiceSent($order, $event, $settings);
                break;

            case 'invoice.paid':
                $this->onInvoicePaid($order, $event, self::statusAfterTrigger($settings));
                break;

            case 'invoice.cancelled':
                $this->onInvoiceCancelled($order, $event);
                break;

            case 'invoice.reminder_sent':
                $this->onInvoiceReminderSent($order, $event);
                break;
        }

        return null;
    }

    /**
     * Whether a checkout of `$order` sent its request and has not stored the
     * answer yet: {@see CheckoutHandler} sets the marker before the call and
     * removes it once the order is `on-hold` or `failed`.
     */
    private function checkoutInFlight(WC_Order $order): bool
    {
        $startedAt = (int) $order->get_meta(CheckoutHandler::META_CHECKOUT_STARTED_AT);

        return $startedAt > 0 && time() - $startedAt < self::CHECKOUT_IN_FLIGHT_SECONDS;
    }

    /**
     * Whether the event's invoice was created by another checkout attempt
     * than the order's current one: its `metadata.wc_operation_id` is set
     * and differs from the order's {@see CheckoutHandler::META_OPERATION_ID},
     * or the order has none. Such an invoice belongs to another shop or to
     * an attempt the orphan clean-up already settled: the WooCommerce order
     * id alone does not make it this order's. An event without the key (an
     * invoice created before 1.0.2) is not judged by it.
     */
    private function isAnotherAttempt(WC_Order $order, WebhookEvent $event): bool
    {
        $eventOperationId = $event->metadata['wc_operation_id'] ?? null;
        if (! is_string($eventOperationId) || $eventOperationId === '') {
            return false;
        }

        return $eventOperationId !== (string) $order->get_meta(CheckoutHandler::META_OPERATION_ID);
    }

    /**
     * An event for an invoice of another checkout attempt
     * ({@see self::isAnotherAttempt()}): recorded as handled and logged,
     * with no order note and no redelivery: a note would tie the order to
     * an invoice it does not hold, and no later answer of the order's own
     * checkout makes that invoice the order's.
     */
    private function onAnotherAttempt(WC_Order $order, WebhookEvent $event): void
    {
        $this->recordHandled($order, $event);
        $order->save();

        Logger::info('Webhook ignored: the invoice belongs to another checkout attempt.', [
            'event_id' => $event->id,
            'event_type' => $event->type,
            'order_id' => $order->get_id(),
        ]);
    }

    /**
     * An event for an invoice the order does not hold, e.g. one a lost
     * checkout attempt created: one note, recorded as handled so a repeated
     * delivery adds no second one, and nothing else. The orphan clean-up
     * ({@see \Vorgio\WooCommerce\Checkout\OrphanReconciler}) deals with the
     * invoice. An `invoice.cancelled` adds no note: the usual cause is that
     * clean-up cancelling the invoice, which notes the order already.
     */
    private function onForeignInvoice(WC_Order $order, WebhookEvent $event): void
    {
        $this->recordHandled($order, $event);

        if ($event->type === 'invoice.cancelled') {
            $order->save();

            Logger::info('Webhook applied nothing: a cancelled invoice that is not the order\'s own.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
                'order_id' => $order->get_id(),
            ]);

            return;
        }

        $order->add_order_note(sprintf(
            /* translators: 1: webhook event type, e.g. invoice.sent; 2: Vorgio invoice number */
            __('Vorgio sent %1$s for invoice %2$s, which is not this order\'s invoice; the order was left unchanged.', 'vorgio-for-woocommerce'),
            $event->type,
            $this->invoiceLabel($event),
        ));
        $order->save();

        Logger::info('Webhook ignored: the invoice is not the order\'s own.', [
            'event_id' => $event->id,
            'event_type' => $event->type,
            'order_id' => $order->get_id(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function onInvoiceSent(WC_Order $order, WebhookEvent $event, array $settings): void
    {
        $this->recordHandled($order, $event);
        $this->storeInvoiceUrl($order, $event);

        $invoiceId = (string) ($this->invoiceData($event)['id'] ?? '');
        if ($invoiceId === (string) $order->get_meta(self::META_SENT_APPLIED_INVOICE)) {
            // A checkout takeover applied this invoice's sending already.
            $order->delete_meta_data(self::META_SENT_APPLIED_INVOICE);
            $order->save();

            Logger::info('Webhook applied nothing: the checkout takeover applied the invoice\'s sending.', [
                'event_id' => $event->id,
                'event_type' => $event->type,
                'order_id' => $order->get_id(),
            ]);

            return;
        }

        $invoiceNumber = $this->invoiceNumber($event);
        $note = $invoiceNumber !== ''
            ? sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio confirmed invoice %s was sent.', 'vorgio-for-woocommerce'),
                $invoiceNumber,
            )
            : __('Vorgio confirmed the invoice was sent.', 'vorgio-for-woocommerce');

        self::applyInvoiceSent($order, $note, $settings);

        $order->save();
    }

    /**
     * Applies the sending of the invoice of an earlier checkout attempt that
     * `$order` took over: its `invoice.sent` may have reached the order before
     * the takeover and been noted as a foreign invoice. Marks the invoice, so
     * the first `invoice.sent` for it afterwards changes nothing more. Called
     * by {@see CheckoutHandler}; the caller saves the order.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function applyTakenOverInvoiceSent(WC_Order $order, string $invoiceId, string $note, array $settings): void
    {
        $order->update_meta_data(self::META_SENT_APPLIED_INVOICE, $invoiceId);
        self::applyInvoiceSent($order, $note, $settings);
    }

    /**
     * What a sent invoice does to its order: the order moves to the
     * configured status with `$note`, unless the fulfilment trigger is
     * `invoice.paid` — any other value, an unknown one included, counts as
     * the default `invoice.sent`. An order whose invoice total differs from
     * the order total ({@see CheckoutHandler::META_TOTAL_MISMATCH}) is not
     * moved either: it gets `$note` and the reason it stays on hold. Never
     * marks the order paid. The caller saves the order.
     *
     * @param  array<string, mixed>  $settings
     */
    private static function applyInvoiceSent(WC_Order $order, string $note, array $settings): void
    {
        if ((string) $order->get_meta(CheckoutHandler::META_TOTAL_MISMATCH) !== '') {
            $order->add_order_note($note.' '.__('The order stays on hold because the invoice total differs from the order total.', 'vorgio-for-woocommerce'));

            return;
        }

        if (($settings['fulfilment_trigger'] ?? null) === Gateway::TRIGGER_INVOICE_PAID) {
            $order->add_order_note($note);
        } else {
            $order->update_status(self::statusAfterTrigger($settings), $note);
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function statusAfterTrigger(array $settings): string
    {
        return (string) ($settings['order_status_after_trigger'] ?? 'processing');
    }

    private function onInvoicePaid(WC_Order $order, WebhookEvent $event, string $statusAfterTrigger): void
    {
        $this->recordHandled($order, $event);
        $this->storeInvoiceUrl($order, $event);

        $invoiceNumber = $this->invoiceNumber($event);
        $note = $invoiceNumber !== ''
            ? sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio marked invoice %s as paid.', 'vorgio-for-woocommerce'),
                $invoiceNumber,
            )
            : __('Vorgio marked the invoice as paid.', 'vorgio-for-woocommerce');

        // Before the status change: once the order is `processing`, it counts
        // as paid, and payment_complete() would neither run nor store the id.
        if ($invoiceNumber !== '' && (string) $order->get_transaction_id() === '') {
            $order->set_transaction_id($invoiceNumber);
        }

        $current = $order->get_status();
        if (in_array($current, ['processing', 'completed'], true)) {
            // Already past the trigger — record the note, leave status alone.
            $order->add_order_note($note);
        } else {
            $order->update_status($statusAfterTrigger, $note);
        }

        if (! $order->is_paid()) {
            $order->payment_complete($invoiceNumber);
        }

        $order->save();
    }

    /**
     * The order's invoice was cancelled (a Stornorechnung in Vorgio): an
     * order still waiting for its payment moves to `cancelled`, any other
     * only gets the note — a paid, shipped or already closed order is the
     * merchant's to settle. No refund; WooCommerce restocks on `cancelled`
     * itself.
     */
    private function onInvoiceCancelled(WC_Order $order, WebhookEvent $event): void
    {
        $this->recordHandled($order, $event);

        $note = sprintf(
            /* translators: %s: Vorgio invoice number */
            __('Vorgio invoice %s was cancelled.', 'vorgio-for-woocommerce'),
            $this->invoiceLabel($event),
        );

        if (in_array($order->get_status(), self::CANCELLABLE_STATUSES, true)) {
            $order->update_status('cancelled', $note);
        } else {
            $order->add_order_note($note);
        }

        $order->save();
    }

    /**
     * Vorgio sent a payment reminder for the order's invoice: one note,
     * with the new due date when the event carries one. Nothing else.
     */
    private function onInvoiceReminderSent(WC_Order $order, WebhookEvent $event): void
    {
        $this->recordHandled($order, $event);

        $reminder = $event->data['reminder'] ?? null;
        $payBy = is_array($reminder) ? ($reminder['pay_by'] ?? null) : null;

        $note = is_string($payBy) && $payBy !== ''
            ? sprintf(
                /* translators: 1: Vorgio invoice number; 2: date the reminder asks payment by, in the site's date format */
                __('Vorgio sent a payment reminder for invoice %1$s, payable by %2$s.', 'vorgio-for-woocommerce'),
                $this->invoiceLabel($event),
                self::localDate($payBy),
            )
            : sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio sent a payment reminder for invoice %s.', 'vorgio-for-woocommerce'),
                $this->invoiceLabel($event),
            );

        $order->add_order_note($note);
        $order->save();
    }

    /**
     * A `Y-m-d` calendar date in the site's date format and language. Read and
     * written in UTC, so the site's timezone never moves it to another day. A
     * value in any other shape is returned as it came.
     */
    private static function localDate(string $date): string
    {
        $utc = new DateTimeZone('UTC');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $utc);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return $date;
        }

        $formatted = wp_date(wc_date_format(), $parsed->getTimestamp(), $utc);

        return is_string($formatted) && $formatted !== '' ? $formatted : $date;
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

    /**
     * Whether the event was already applied to the order. An event without
     * an id cannot be recognised again and counts as new every time.
     */
    private function wasHandled(WC_Order $order, WebhookEvent $event): bool
    {
        return $event->id !== '' && in_array($event->id, $this->handledEventIds($order), true);
    }

    /**
     * Adds the event id to the order's handled list, keeping the newest
     * {@see self::HANDLED_EVENTS_KEPT}. Called before the status change, so
     * the id is persisted by the same save — also by the one
     * `update_status()` and `payment_complete()` run themselves. The caller
     * saves the order.
     */
    private function recordHandled(WC_Order $order, WebhookEvent $event): void
    {
        if ($event->id === '') {
            return;
        }

        $ids = $this->handledEventIds($order);
        $ids[] = $event->id;

        $order->update_meta_data(
            self::META_HANDLED_EVENTS,
            (string) wp_json_encode(array_slice($ids, -self::HANDLED_EVENTS_KEPT), JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * @return array<int, string>
     */
    private function handledEventIds(WC_Order $order): array
    {
        $ids = json_decode((string) $order->get_meta(self::META_HANDLED_EVENTS), true);
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_filter($ids, 'is_string'));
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

        // The meta lookup runs only for a webhook without `wc_order_id` metadata,
        // is limited to one order of this gateway and goes through the WC_Order
        // CRUD query, so it stays HPOS-safe; there is no indexed column to use instead.
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $orders = wc_get_orders([
            'limit' => 1,
            'meta_key' => CheckoutHandler::META_INVOICE_ID,
            'meta_value' => $invoiceId,
            'payment_method' => Gateway::ID,
            'return' => 'objects',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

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

    /**
     * The invoice's number for a note, or its id when the event carries no
     * number.
     */
    private function invoiceLabel(WebhookEvent $event): string
    {
        $invoiceNumber = $this->invoiceNumber($event);

        return $invoiceNumber !== '' ? $invoiceNumber : (string) ($this->invoiceData($event)['id'] ?? '');
    }
}
