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
 * Hooks `woocommerce_checkout_order_processed` to call Vorgio when an
 * order is placed against the {@see Gateway}. Stashes the resulting Vorgio
 * invoice ID + number on order meta and moves the order to `on-hold`.
 *
 * The hook fires *after* the order row is persisted but *before*
 * `process_payment()` returns, which means a thrown exception here causes
 * the customer-facing checkout to fail cleanly.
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

    public function register(): void
    {
        add_action('woocommerce_checkout_order_processed', [$this, 'handle'], 20, 3);
    }

    /**
     * @param  array<string, mixed>  $posted_data
     */
    public function handle(int $orderId, array $posted_data, mixed $order): void
    {
        $order = $order instanceof WC_Order ? $order : wc_get_order($orderId);
        if (! $order instanceof WC_Order) {
            return;
        }

        if ($order->get_payment_method() !== Gateway::ID) {
            return;
        }

        $client = SdkFactory::client();
        if ($client === null) {
            $this->markFailed($order, __('Vorgio API token is not configured.', 'vorgio-for-woocommerce'));

            return;
        }

        // The operation id comes first: the payload's position ids derive from it.
        $operationId = $this->operationIdFor($order);

        $payload = PayloadBuilder::build($order, SdkFactory::settings(), $operationId);

        try {
            $response = $client->checkouts()->create($payload, operationId: $operationId);
        } catch (VorgioValidationException $e) {
            $this->markFailed($order, $this->formatValidationErrors($e), $e);

            return;
        } catch (VorgioRateLimitedException $e) {
            $this->markFailed(
                $order,
                sprintf(__('Vorgio rate limit exceeded. Retry after %d seconds.', 'vorgio-for-woocommerce'), $e->retryAfter),
                $e,
            );

            return;
        } catch (VorgioApiException $e) {
            $this->markFailed(
                $order,
                sprintf('%s (%d)', $e->getMessage(), $e->statusCode),
                $e,
            );

            return;
        } catch (VorgioException $e) {
            $this->markFailed($order, $e->getMessage(), $e);

            return;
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

            return;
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
    }

    /**
     * The order's Vorgio operation id: read from order meta, or generated as
     * a fresh UUIDv7 and saved before any request goes out, so a hook re-fire
     * or a crash mid-request replays the same `Idempotency-Key` instead of
     * creating a second invoice.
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
