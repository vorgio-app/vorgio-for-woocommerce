<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use Vorgio\Exception\VorgioApiException;
use Vorgio\Exception\VorgioException;
use Vorgio\Support\OperationDerivation;
use Vorgio\VorgioClient;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Support\Logger;
use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Order;

/**
 * Cancels the invoice a checkout attempt created in Vorgio when its answer
 * was lost and the order stayed `failed`.
 *
 * {@see CheckoutHandler} schedules one Action Scheduler action per order
 * when it fails an order whose outcome in Vorgio is unknown. The action runs
 * 15 minutes later: if the order is still `failed`, holds no invoice id and
 * still carries the payload of the unknown attempt, it looks up the invoices
 * this plugin created for that attempt (`metadata.wc_order_id`,
 * `metadata.wc_operation_id` and `metadata.source`) and cancels them, so the
 * customer's invoice does not stay open for an order the shop considers
 * failed. The order id alone is not enough: it is unique only inside one shop
 * database, so another shop of the team or a restored database has invoices
 * under the same id. An invoice without `metadata.wc_operation_id` (created
 * before 1.0.2) is never cancelled, and neither is a paid one: the customer
 * paid it, so the merchant gets a note instead. An attempt whose stored
 * payload predates 1.0.2 cannot be told apart from other orders' invoices at
 * all: it gets a note and no lookup.
 */
final class OrphanReconciler
{
    public const HOOK = 'vorgio_wc_reconcile_order';

    public const GROUP = 'vorgio-for-woocommerce';

    /**
     * Invoice ids this class cancelled for the order, comma-separated: the
     * metadata filter still lists a cancelled invoice, and the API answers a
     * second cancel with a 422.
     */
    public const META_CANCELLED_INVOICE_IDS = '_vorgio_cancelled_invoice_ids';

    /**
     * Ids of the paid invoices of the attempt the merchant got a note about,
     * comma-separated: a retried run finds them again and must not repeat
     * the note.
     */
    public const META_NOTED_PAID_INVOICE_IDS = '_vorgio_noted_paid_invoice_ids';

    /** Seconds from the failed checkout to the first run. */
    public const DELAY_SECONDS = 900;

    /** Seconds from a failed run to the one retry. */
    public const RETRY_DELAY_SECONDS = 3600;

    /** Runs per order: the first plus one retry. */
    private const MAX_ATTEMPTS = 2;

    /** The `metadata.source` {@see PayloadBuilder} puts on every invoice. */
    private const SOURCE = 'vorgio-for-woocommerce';

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'run'], 10, 2);
    }

    /**
     * Schedule a run for `$order`, once: skipped while an action with the
     * same arguments is pending or running. Not via `$unique`: Action
     * Scheduler before 4.0 matches that on hook and group alone, so one
     * order's pending action would block every other order's and the retry
     * a running action schedules.
     */
    public static function schedule(WC_Order $order, int $attempt = 1, int $delaySeconds = self::DELAY_SECONDS): void
    {
        if (! function_exists('as_schedule_single_action') || ! function_exists('as_has_scheduled_action')) {
            return;
        }

        $args = self::args((int) $order->get_id(), $attempt);
        if (as_has_scheduled_action(self::HOOK, $args, self::GROUP)) {
            return;
        }

        as_schedule_single_action(time() + $delaySeconds, self::HOOK, $args, self::GROUP);
    }

    /**
     * The action's arguments, positional as Action Scheduler passes them to
     * {@see self::run()}. The first run carries the order id alone, so its
     * `unique` check matches every earlier first run of the order.
     *
     * @return array<int, int>
     */
    private static function args(int $orderId, int $attempt = 1): array
    {
        return $attempt === 1 ? [$orderId] : [$orderId, $attempt];
    }

    /**
     * The action callback. Action Scheduler hands the stored arguments back
     * as they were stored, which may be strings.
     */
    public function run(int|string $orderId, int|string $attempt = 1): void
    {
        $orderId = (int) $orderId;
        $attempt = (int) $attempt;

        $order = wc_get_order($orderId);
        if (! $order instanceof WC_Order || ! $this->isOrphanCandidate($order)) {
            return;
        }

        if (! $this->payloadCarriesOperationId($order)) {
            // Stored before 1.0.2: the attempt's invoice carries no operation
            // id, and the order id alone also matches other orders' invoices.
            $order->add_order_note(__('A checkout attempt of this order may have created a Vorgio invoice, but its answer was lost and the order failed. The attempt started before an update of Vorgio for WooCommerce, so its invoice cannot be told apart from invoices of other orders with the same order ID and was not cancelled. Please check in Vorgio whether this order has an open invoice and cancel it by hand.', 'vorgio-for-woocommerce'));
            $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
            $order->save();
            Logger::info('Orphan check skipped: payload stored before the operation id was sent.', ['order_id' => $orderId]);

            return;
        }

        $client = SdkFactory::client();
        if ($client === null) {
            Logger::error('Orphan check skipped: no API token.', ['order_id' => $orderId]);

            return;
        }

        try {
            ['open' => $invoices, 'paid' => $paid] = $this->orphanedInvoices($client, $order);
        } catch (VorgioException $e) {
            $this->retryOrGiveUp($order, $attempt, null, $e);

            return;
        }

        if ($invoices === [] && $paid === []) {
            // Nothing was stored under the unknown attempt: the next attempt
            // stores its own body as the one to replay.
            $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
            $order->save();
            Logger::info('Orphan check found no invoice.', ['order_id' => $orderId]);

            return;
        }

        // The lookup took a moment: a retry of the checkout may have taken
        // the invoice over meanwhile.
        $fresh = wc_get_order($orderId);
        if (! $fresh instanceof WC_Order || ! $this->isOrphanCandidate($fresh)) {
            return;
        }
        $order = $fresh;
        $operationId = (string) $order->get_meta(CheckoutHandler::META_OPERATION_ID);

        // Before any cancel: a cancel that gives up must not hide that the
        // customer paid.
        $this->notePaid($order, $paid);

        $reason = sprintf(
            /* translators: %s: order number */
            __('WooCommerce order %s failed; invoice created by a checkout attempt whose answer was lost', 'vorgio-for-woocommerce'),
            $order->get_order_number(),
        );

        foreach ($invoices as $invoice) {
            try {
                $this->cancel($client, $operationId, $invoice['id'], $reason);
            } catch (VorgioApiException $e) {
                if ($e->statusCode === 403) {
                    $order->add_order_note(sprintf(
                        /* translators: %s: Vorgio invoice number */
                        __('Vorgio invoice %s belongs to a checkout attempt of this order whose answer was lost, and the order failed. The API token may not cancel invoices: please cancel the invoice in Vorgio by hand.', 'vorgio-for-woocommerce'),
                        $invoice['number'],
                    ));
                    $order->save();
                    Logger::error('Orphan cancel refused.', ['order_id' => $orderId, 'invoice_id' => $invoice['id'], 'status' => 403]);

                    return;
                }

                $this->retryOrGiveUp($order, $attempt, $invoice, $e);

                return;
            } catch (VorgioException $e) {
                $this->retryOrGiveUp($order, $attempt, $invoice, $e);

                return;
            }

            // A retry of the checkout may have taken the invoice over while
            // it was being cancelled: the order now holds a cancelled
            // invoice, which only the merchant can sort out.
            $current = wc_get_order($orderId);
            if ($current instanceof WC_Order
                && (string) $current->get_meta(CheckoutHandler::META_INVOICE_ID) === $invoice['id']) {
                $current->add_order_note(sprintf(
                    /* translators: %s: Vorgio invoice number */
                    __('Please check this order: Vorgio invoice %s was cancelled by the clean-up of a failed checkout attempt while a retry of this order took it over. The order now refers to a cancelled invoice.', 'vorgio-for-woocommerce'),
                    $invoice['number'],
                ));
                $current->save();
                Logger::error('Orphan invoice cancelled while the order took it over.', ['order_id' => $orderId, 'invoice_id' => $invoice['id']]);

                return;
            }

            $this->rememberCancelled($order, $invoice['id']);
            $order->add_order_note(sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio invoice %s was cancelled: a checkout attempt of this order created it, but its answer was lost and the order failed.', 'vorgio-for-woocommerce'),
                $invoice['number'],
            ));
            // Saved per invoice: a failure on the next one must not lose this one.
            $order->save();
            Logger::info('Orphan invoice cancelled.', ['order_id' => $orderId, 'invoice_id' => $invoice['id']]);
        }

        if ($paid !== []) {
            // The customer paid an invoice of this attempt: a retry of the
            // order replays it and takes the paid invoice over, where a fresh
            // key would bill the customer a second time.
            return;
        }

        // A retry of this order now creates a fresh invoice instead of
        // replaying the cancelled one. Cleared only after every cancel
        // succeeded: a fresh key next to an open invoice would issue a second.
        $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
        $order->delete_meta_data(CheckoutHandler::META_OPERATION_ID);
        $order->save();
    }

    /**
     * A Vorgio order that is still `failed`, holds no invoice id and still
     * carries the payload of an attempt with an unknown outcome under a
     * UUIDv7 operation id. A run that cleared the payload leaves the order
     * out, so a second run does nothing.
     */
    private function isOrphanCandidate(WC_Order $order): bool
    {
        return $order->get_payment_method() === Gateway::ID
            && $order->get_status() === 'failed'
            && (string) $order->get_meta(CheckoutHandler::META_INVOICE_ID) === ''
            && (string) $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD) !== ''
            && CheckoutHandler::isOperationId((string) $order->get_meta(CheckoutHandler::META_OPERATION_ID));
    }

    /**
     * Whether the stored payload carries the operation id it was sent under
     * in `metadata.wc_operation_id`, so the invoice it created can be found
     * by it. A payload stored before 1.0.2, or one that cannot be read, does
     * not.
     */
    private function payloadCarriesOperationId(WC_Order $order): bool
    {
        try {
            $stored = json_decode((string) $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        $operationId = is_array($stored) && is_array($stored['payload'] ?? null) && is_array($stored['payload']['metadata'] ?? null)
            ? ($stored['payload']['metadata']['wc_operation_id'] ?? null)
            : null;

        return $operationId === (string) $order->get_meta(CheckoutHandler::META_OPERATION_ID);
    }

    /**
     * One note per paid invoice of the attempt, once: the order failed, but
     * the customer paid, which only the merchant can sort out.
     *
     * @param  array<int, array{id: string, number: string}>  $paid
     */
    private function notePaid(WC_Order $order, array $paid): void
    {
        $stored = (string) $order->get_meta(self::META_NOTED_PAID_INVOICE_IDS);
        $noted = $stored === '' ? [] : explode(',', $stored);

        foreach ($paid as $invoice) {
            if (in_array($invoice['id'], $noted, true)) {
                continue;
            }

            $order->add_order_note(sprintf(
                /* translators: %s: Vorgio invoice number */
                __('The customer has paid Vorgio invoice %s, although this order failed: a checkout attempt of this order created the invoice, but its answer was lost. The invoice was not cancelled. Please check it in Vorgio and complete or refund this order by hand.', 'vorgio-for-woocommerce'),
                $invoice['number'],
            ));
            $noted[] = $invoice['id'];
            $order->update_meta_data(self::META_NOTED_PAID_INVOICE_IDS, implode(',', $noted));
            $order->save();
            Logger::error('Orphan invoice is paid; not cancelled.', ['order_id' => (int) $order->get_id(), 'invoice_id' => $invoice['id']]);
        }
    }

    /**
     * The invoices this plugin created for the order's current attempt that
     * this class has not cancelled yet, open and paid apart: a paid invoice
     * (`paid_at` set) is never cancelled. The server filters by
     * `metadata.wc_order_id` and `metadata.wc_operation_id` (all keys must
     * match); the same checks run here again, so an invoice of another shop
     * or attempt with the same order id, or one without an operation id, is
     * never cancelled. The source check keeps out an invoice another
     * integration of the team tagged with the same keys. A draft cannot be
     * cancelled and a checkout never creates one; a Stornorechnung carries no
     * order metadata.
     *
     * @return array{open: array<int, array{id: string, number: string}>, paid: array<int, array{id: string, number: string}>}
     */
    private function orphanedInvoices(VorgioClient $client, WC_Order $order): array
    {
        $orderId = (string) $order->get_id();
        // The id the stored payload was sent under: {@see isOrphanCandidate()} requires it.
        $operationId = (string) $order->get_meta(CheckoutHandler::META_OPERATION_ID);
        $response = $client->invoices()->list([
            'metadata' => ['wc_order_id' => $orderId, 'wc_operation_id' => $operationId],
            'include' => 'drafts',
            'limit' => 100,
        ]);

        $cancelled = $this->cancelledIds($order);
        $found = ['open' => [], 'paid' => []];
        foreach (is_array($response['data'] ?? null) ? $response['data'] : [] as $invoice) {
            if (! is_array($invoice)) {
                continue;
            }

            $metadata = is_array($invoice['metadata'] ?? null) ? $invoice['metadata'] : [];
            $id = (string) ($invoice['id'] ?? '');
            if ($id === ''
                || ($metadata['source'] ?? null) !== self::SOURCE
                || (string) ($metadata['wc_order_id'] ?? '') !== $orderId
                || ($metadata['wc_operation_id'] ?? null) !== $operationId
                || ($invoice['is_draft'] ?? false) === true
                || ($invoice['cancels_invoice_id'] ?? null) !== null
                || in_array($id, $cancelled, true)) {
                continue;
            }

            $found[($invoice['paid_at'] ?? null) !== null ? 'paid' : 'open'][] = ['id' => $id, 'number' => (string) ($invoice['number'] ?? $id)];
        }

        return $found;
    }

    /**
     * `POST /v1/invoices/{id}/cancel` under a key derived from the order's
     * operation id and the invoice id: a run retried after a lost answer
     * gets the stored Stornorechnung back instead of a 422, and two invoices
     * of one order never share a key.
     */
    private function cancel(VorgioClient $client, string $operationId, string $invoiceId, string $reason): void
    {
        $client->request(
            'POST',
            '/invoices/'.rawurlencode($invoiceId).'/cancel',
            ['reason' => $reason],
            [],
            ['Idempotency-Key' => (new OperationDerivation($operationId))->idempotencyKey('invoice.cancel:'.$invoiceId)],
        );
    }

    /**
     * @param  array{id: string, number: string}|null  $invoice  the invoice whose cancel failed; null when the lookup did
     */
    private function retryOrGiveUp(WC_Order $order, int $attempt, ?array $invoice, VorgioException $e): void
    {
        $context = [
            'order_id' => (int) $order->get_id(),
            'invoice_id' => $invoice['id'] ?? null,
            'attempt' => $attempt,
            'status' => $e instanceof VorgioApiException ? $e->statusCode : null,
        ];

        if ($attempt < self::MAX_ATTEMPTS) {
            self::schedule($order, $attempt + 1, self::RETRY_DELAY_SECONDS);
            Logger::error('Orphan check failed; retrying in an hour.', $context);

            return;
        }

        $order->add_order_note($invoice === null
            ? __('Vorgio could not be asked whether a checkout attempt of this failed order created an invoice. Please check in Vorgio and cancel such an invoice by hand.', 'vorgio-for-woocommerce')
            : sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio invoice %s belongs to a checkout attempt of this order whose answer was lost, and the order failed. It could not be cancelled: please cancel it in Vorgio by hand.', 'vorgio-for-woocommerce'),
                $invoice['number'],
            ));
        $order->save();
        Logger::error('Orphan check gave up.', $context);
    }

    /**
     * @return array<int, string>
     */
    private function cancelledIds(WC_Order $order): array
    {
        $stored = (string) $order->get_meta(self::META_CANCELLED_INVOICE_IDS);

        return $stored === '' ? [] : explode(',', $stored);
    }

    private function rememberCancelled(WC_Order $order, string $invoiceId): void
    {
        $order->update_meta_data(self::META_CANCELLED_INVOICE_IDS, implode(',', [...$this->cancelledIds($order), $invoiceId]));
    }
}
