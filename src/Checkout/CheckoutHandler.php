<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use Vorgio\Exception\VorgioApiException;
use Vorgio\Exception\VorgioException;
use Vorgio\Exception\VorgioRateLimitedException;
use Vorgio\Exception\VorgioValidationException;
use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Support\Logger;
use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Order;

/**
 * Issues the Vorgio invoice for an order placed against the {@see Gateway}.
 * Called from {@see Gateway::process_payment()}, the one point both the
 * classic and the block checkout pass through. Stashes the resulting Vorgio
 * invoice ID + number on order meta and moves the order to `on-hold`; a
 * failure moves it to `failed` with a note.
 *
 * It must not run earlier (e.g. on `woocommerce_checkout_order_processed`):
 * an order that is no longer `pending` when WooCommerce asks
 * `needs_payment()` is completed without payment, i.e. marked paid.
 */
final class CheckoutHandler
{
    public const META_INVOICE_ID = '_vorgio_invoice_id';
    public const META_INVOICE_NUMBER = '_vorgio_invoice_number';
    public const META_INVOICE_URL = '_vorgio_invoice_url';
    public const META_MAIL_EVENT_ID = '_vorgio_mail_event_id';
    public const META_CHECKOUT_ERROR = '_vorgio_checkout_error';
    public const META_OPERATION_ID = '_vorgio_operation_id';

    /** Canonical UUIDv7: version nibble 7, RFC 9562 variant (10xx). */
    private const UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    /**
     * @return bool true once the invoice is issued and the order is `on-hold`;
     *              false when the order is not a Vorgio order or the checkout
     *              failed (the order is then `failed` with a note)
     */
    public function handle(WC_Order $order): bool
    {
        if ($order->get_payment_method() !== Gateway::ID) {
            return false;
        }

        $client = SdkFactory::client();
        if ($client === null) {
            $this->markFailed($order, __('Vorgio API token is not configured.', 'vorgio-for-woocommerce'));

            return false;
        }

        // The operation id comes first: the payload's position ids derive from it.
        $operationId = $this->operationIdFor($order);

        $payload = PayloadBuilder::build($order, SdkFactory::settings(), $operationId);

        try {
            $response = $client->checkouts()->create($payload, operationId: $operationId);
        } catch (VorgioValidationException $e) {
            $this->markFailed($order, $this->formatValidationErrors($e), $e);

            return false;
        } catch (VorgioRateLimitedException $e) {
            $this->markFailed(
                $order,
                sprintf(__('Vorgio rate limit exceeded. Retry after %d seconds.', 'vorgio-for-woocommerce'), $e->retryAfter),
                $e,
            );

            return false;
        } catch (VorgioApiException $e) {
            $this->markFailed(
                $order,
                sprintf('%s (%d)', $e->getMessage(), $e->statusCode),
                $e,
            );

            return false;
        } catch (VorgioException $e) {
            $this->markFailed($order, $e->getMessage(), $e);

            return false;
        }

        // The API wraps the result in `data`: {data: {client_id, invoice: {…}, mail_event_id}}.
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $invoice = is_array($data['invoice'] ?? null) ? $data['invoice'] : [];
        $invoiceId = (string) ($invoice['id'] ?? '');
        $invoiceNumber = (string) ($invoice['number'] ?? '');
        $invoiceUrl = (string) ($invoice['url'] ?? '');
        $mailEventId = (string) ($data['mail_event_id'] ?? '');

        if ($invoiceId === '') {
            $this->markFailed($order, __('Vorgio response did not include an invoice ID.', 'vorgio-for-woocommerce'));

            return false;
        }

        $order->update_meta_data(self::META_INVOICE_ID, $invoiceId);
        if ($invoiceNumber !== '') {
            $order->update_meta_data(self::META_INVOICE_NUMBER, $invoiceNumber);
        }
        if ($invoiceUrl !== '') {
            $order->update_meta_data(self::META_INVOICE_URL, $invoiceUrl);
        }
        if ($mailEventId !== '') {
            $order->update_meta_data(self::META_MAIL_EVENT_ID, $mailEventId);
        }

        $order->delete_meta_data(self::META_CHECKOUT_ERROR);

        $note = $invoiceNumber !== ''
            ? sprintf(__('Vorgio invoice %s issued and queued for delivery.', 'vorgio-for-woocommerce'), $invoiceNumber)
            : __('Vorgio invoice issued and queued for delivery.', 'vorgio-for-woocommerce');

        $order->update_status('on-hold', $note);
        $order->save();

        Logger::info('Checkout succeeded.', [
            'order_id' => (int) $order->get_id(),
            'invoice_id' => $invoiceId,
            'invoice_number' => $invoiceNumber,
        ]);

        return true;
    }

    /**
     * The order's Vorgio operation id: read from order meta, or generated as
     * a fresh UUIDv7 and saved before any request goes out, so a customer
     * retry after a failure or a crash mid-request replays the same
     * `Idempotency-Key` instead of creating a second invoice.
     *
     * A stored value that is not a UUIDv7 can never have reached the API (the
     * SDK refuses it before sending), so it is replaced rather than reused.
     */
    private function operationIdFor(WC_Order $order): string
    {
        $stored = (string) $order->get_meta(self::META_OPERATION_ID);
        if (preg_match(self::UUID_V7_PATTERN, $stored) === 1) {
            return $stored;
        }

        $operationId = Uuid::v7();
        $order->update_meta_data(self::META_OPERATION_ID, $operationId);
        $order->save();

        return $operationId;
    }

    private function markFailed(WC_Order $order, string $reason, ?\Throwable $exception = null): void
    {
        $order->update_meta_data(self::META_CHECKOUT_ERROR, $reason);
        $order->update_status('failed', sprintf(__('Vorgio checkout failed: %s', 'vorgio-for-woocommerce'), $reason));
        $order->save();

        Logger::error('Checkout failed.', [
            'order_id' => (int) $order->get_id(),
            'reason' => $reason,
            'exception' => $exception?->getMessage(),
        ]);
    }

    private function formatValidationErrors(VorgioValidationException $e): string
    {
        $messages = [];
        foreach ($e->errors as $field => $errs) {
            $errs = is_array($errs) ? $errs : [$errs];
            foreach ($errs as $err) {
                $messages[] = $field.': '.$err;
            }
        }

        return $messages === []
            ? $e->getMessage()
            : __('Validation failed: ', 'vorgio-for-woocommerce').implode('; ', $messages);
    }
}
