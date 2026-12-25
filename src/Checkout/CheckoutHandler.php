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
use Vorgio\WooCommerce\Webhook\WebhookController;
use WC_Order;

/**
 * Issues the Vorgio invoice for an order placed against the {@see Gateway}.
 * Called from {@see Gateway::process_payment()}, the one point both the
 * classic and the block checkout pass through. Stashes the resulting Vorgio
 * invoice ID + number on order meta and moves the order to `on-hold`; a
 * failure moves it to `failed` with a note. An order one Vorgio invoice
 * cannot represent (a currency other than EUR, taxes it cannot show, or an
 * invoice total that would differ from the order total) is refused the
 * same way, before anything is stored or sent. An invoice Vorgio returns
 * with a different total than the order's is kept, with a note, and the
 * order stays `on-hold`.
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

    /**
     * The payload first sent under the order's operation id, as JSON
     * `{operation_id, payload}`; deleted once an invoice id is on the order,
     * or once an answer proves the app stored nothing under the key (see
     * {@see self::provesNothingStored()}). It holds the customer data the
     * order holds anyway and is never logged.
     */
    public const META_CHECKOUT_PAYLOAD = '_vorgio_checkout_payload';

    /**
     * Unix time the current checkout request went out, set in the save
     * before the call and deleted once the order is `on-hold` or `failed`.
     * While it is fresh, a webhook for the order's not yet stored invoice
     * asks Vorgio to deliver again ({@see \Vorgio\WooCommerce\Webhook\WebhookController}).
     */
    public const META_CHECKOUT_STARTED_AT = '_vorgio_checkout_started_at';

    /**
     * The invoice total in cents when the invoice Vorgio returned differs from
     * the order total (e.g. a Kleinunternehmer team, whose invoices carry no
     * VAT); absent otherwise. While it is set, `invoice.sent` leaves the order
     * `on-hold` ({@see WebhookController}).
     */
    public const META_TOTAL_MISMATCH = '_vorgio_total_mismatch';

    /** Problem type of a known `Idempotency-Key` sent with a different body. */
    private const PROBLEM_IDEMPOTENCY_CONFLICT = 'https://vorgio.app/problems/idempotency-key-conflict';

    /**
     * 4xx answers that can come before the app's idempotency lookup ran
     * (authentication, the token's abilities, throttling): they prove nothing
     * about what is stored under the key.
     */
    private const STATUSES_BEFORE_LOOKUP = [401, 403, 429];

    /** The SDK's body encoding: stored payloads must re-encode to the same bytes. */
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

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

        // Refused before an operation id is minted or a payload stored, so a
        // retry with a fixed cart starts like a first attempt.
        $currency = (string) $order->get_currency();
        if (! Gateway::isSupportedCurrency($currency)) {
            $this->markFailed($order, sprintf(
                /* translators: 1: the order's currency code, 2: the one currency Vorgio invoices in (EUR) */
                __('The order is in %1$s, but Vorgio issues invoices in %2$s only. No invoice was issued.', 'vorgio-for-woocommerce'),
                $currency,
                Gateway::CURRENCY,
            ));

            return false;
        }

        $settings = SdkFactory::settings();
        if (OrderTaxRate::forOrder($order, $settings) === null) {
            $this->markFailed($order, __('Vorgio cannot invoice the taxes of this order: a line is taxed at several rates at once or only in part, a tax rate is unknown or has more than two decimals, or the amounts at one tax rate add up to less than zero. No invoice was issued.', 'vorgio-for-woocommerce'));

            return false;
        }

        // The operation id comes first: the payload's position ids derive from it.
        $operationId = $this->operationIdFor($order);

        $payload = PayloadBuilder::build($order, $settings, $operationId);
        // Before anything is stored or sent: a wrong invoice is worse than none.
        $totalMismatch = $this->totalMismatch($order, $payload);
        if ($totalMismatch !== null) {
            $this->markFailed($order, $totalMismatch);

            return false;
        }

        $firstPayload = $this->firstPayload($order, $operationId);
        if ($firstPayload === null) {
            $firstPayload = $payload;
            $this->storeFirstPayload($order, $operationId, $payload);
        }
        $order->update_meta_data(self::META_CHECKOUT_STARTED_AT, (string) time());
        // One save before the call: a new operation id, the first payload and
        // the in-flight marker.
        $order->save();

        $replayed = false;

        try {
            try {
                $response = $client->checkouts()->create($payload, operationId: $operationId);
            } catch (VorgioApiException $e) {
                // An earlier attempt under this key created the invoice but its
                // answer never arrived, and this attempt's body differs (e.g. a
                // new billing address). The API replays its stored 2xx only for
                // the same bytes, so resend the first payload, once. Whatever
                // the replay throws goes to the catches below.
                // Never take over an invoice whose amounts differ from the
                // order's now (a wrong invoice is worse than none).
                if (! $this->isIdempotencyConflict($e) || $firstPayload === $payload
                    || self::amounts($firstPayload) !== self::amounts($payload)) {
                    throw $e;
                }

                // Set before the call: a failed replay keeps the payload too.
                $replayed = true;
                $response = $client->checkouts()->create($firstPayload, operationId: $operationId);
            }
        } catch (VorgioApiException $e) {
            if (! $replayed && $this->provesNothingStored($e)) {
                // The next attempt stores its own body as the one to replay.
                $order->delete_meta_data(self::META_CHECKOUT_PAYLOAD);
            }

            $this->failOnApiError($order, $e);
            if ($replayed || $this->leavesOutcomeUnknown($e)) {
                OrphanReconciler::schedule($order);
            }

            return false;
        } catch (VorgioException $e) {
            // No HTTP answer (e.g. a timeout): the server may have stored the
            // attempt, so its payload stays for a replay, and an invoice it
            // created is cancelled if the order stays failed.
            $this->markFailed($order, $e->getMessage(), $e);
            OrphanReconciler::schedule($order);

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
        $order->delete_meta_data(self::META_CHECKOUT_PAYLOAD);
        $order->delete_meta_data(self::META_CHECKOUT_STARTED_AT);

        // Set before the takeover below applies the invoice's sending.
        $returnedTotalCents = $this->returnedTotalMismatch($order, $invoice, $payload);
        if ($returnedTotalCents === null) {
            $order->delete_meta_data(self::META_TOTAL_MISMATCH);
        } else {
            $order->update_meta_data(self::META_TOTAL_MISMATCH, (string) $returnedTotalCents);
        }

        $note = $invoiceNumber !== ''
            ? sprintf(
                /* translators: %s: Vorgio invoice number */
                __('Vorgio invoice %s issued and queued for delivery.', 'vorgio-for-woocommerce'),
                $invoiceNumber,
            )
            : __('Vorgio invoice issued and queued for delivery.', 'vorgio-for-woocommerce');

        $order->update_status('on-hold', $note);
        if ($returnedTotalCents !== null) {
            $this->noteReturnedTotalMismatch($order, $invoiceId, $returnedTotalCents, $invoice['vat_exempt'] ?? null);
        }
        if ($replayed) {
            $this->applyTakeover($order, $invoiceId, $invoiceNumber);
        }
        $order->save();

        Logger::info('Checkout succeeded.', [
            'order_id' => (int) $order->get_id(),
            'invoice_id' => $invoiceId,
            'invoice_number' => $invoiceNumber,
            'replayed' => $replayed,
        ]);

        return true;
    }

    /**
     * Tells the merchant that `$order` took over an earlier attempt's invoice
     * and applies that invoice's sending, which the checkout always triggers:
     * its `invoice.sent` may have reached the order before as a foreign
     * invoice and changed nothing. The caller saves the order.
     */
    private function applyTakeover(WC_Order $order, string $invoiceId, string $invoiceNumber): void
    {
        $invoiceLabel = $invoiceNumber !== '' ? $invoiceNumber : $invoiceId;

        // One literal: the i18n tools extract no concatenated strings.
        $order->add_order_note(sprintf(
            /* translators: %s: Vorgio invoice number, or its id when it has none */
            __('This order took over the Vorgio invoice of an earlier checkout attempt. The invoice carries the details of that attempt; changes made since, such as a new billing address, are not on it. If an earlier note called invoice %s not this order\'s invoice, that note is outdated: the order holds it now.', 'vorgio-for-woocommerce'),
            $invoiceLabel,
        ));

        WebhookController::applyTakenOverInvoiceSent(
            $order,
            $invoiceId,
            sprintf(
                /* translators: %s: Vorgio invoice number, or its id when it has none */
                __('Vorgio invoice %s was sent with an earlier checkout attempt.', 'vorgio-for-woocommerce'),
                $invoiceLabel,
            ),
            SdkFactory::settings(),
        );
    }

    /**
     * Why the invoice `$payload` describes cannot stand for the order, or
     * null when it can: the total the app will compute
     * ({@see OrderTaxRate::invoiceTotalCents()}) must match the order total.
     * Each position's amount is rounded to whole cents on its own, so a
     * difference of up to one cent per position is rounding; it is logged
     * (ids and cents only) and passes. Anything larger refuses the order.
     *
     * @param  array<string, mixed>  $payload
     */
    private function totalMismatch(WC_Order $order, array $payload): ?string
    {
        $invoice = is_array($payload['invoice'] ?? null) ? $payload['invoice'] : [];
        $positions = is_array($invoice['positions'] ?? null) ? $invoice['positions'] : [];
        $taxRate = (float) ($invoice['tax_rate'] ?? 0);

        $invoiceCents = OrderTaxRate::invoiceTotalCents(array_values(array_filter($positions, 'is_array')), $taxRate);
        $orderCents = self::orderTotalCents($order);
        $difference = abs($invoiceCents - $orderCents);

        if ($difference === 0) {
            return null;
        }

        if ($difference <= count($positions)) {
            Logger::info('Invoice total differs from the order total by rounding.', [
                'order_id' => (int) $order->get_id(),
                'invoice_total_cents' => $invoiceCents,
                'order_total_cents' => $orderCents,
                'tax_rate' => $taxRate,
            ]);

            return null;
        }

        return sprintf(
            /* translators: 1: invoice total, 2: order total, 3: currency code */
            __('The Vorgio invoice total would be %1$s %3$s, but the order total is %2$s %3$s. No invoice was issued.', 'vorgio-for-woocommerce'),
            number_format($invoiceCents / 100, 2, '.', ''),
            number_format($orderCents / 100, 2, '.', ''),
            (string) $order->get_currency(),
        );
    }

    /**
     * The total in cents of the invoice Vorgio returned, when it differs from
     * the order total by more than rounding (the tolerance of
     * {@see self::totalMismatch()}: one cent per position); null when it
     * matches or the answer carries no integer `amount_total`. The app
     * computes the total itself and may differ from what the payload implies,
     * e.g. for a Kleinunternehmer team, whose invoices drop the VAT.
     *
     * @param  array<string, mixed>  $invoice  The returned invoice
     * @param  array<string, mixed>  $payload  The payload sent
     */
    private function returnedTotalMismatch(WC_Order $order, array $invoice, array $payload): ?int
    {
        $invoiceCents = $invoice['amount_total'] ?? null;
        if (! is_int($invoiceCents)) {
            return null;
        }

        $sent = is_array($payload['invoice'] ?? null) ? $payload['invoice'] : [];
        $positions = is_array($sent['positions'] ?? null) ? count($sent['positions']) : 0;
        $orderCents = self::orderTotalCents($order);

        return abs($invoiceCents - $orderCents) <= $positions ? null : $invoiceCents;
    }

    /**
     * Tells the merchant that the issued invoice's total differs from the
     * order total. The invoice stands (it is already on its way to the
     * customer) and the order stays `on-hold`; the merchant settles the
     * difference. The note is private and carries amounts only.
     */
    private function noteReturnedTotalMismatch(WC_Order $order, string $invoiceId, int $invoiceCents, mixed $vatExempt): void
    {
        $orderCents = self::orderTotalCents($order);
        $currency = (string) $order->get_currency();

        $order->add_order_note(sprintf(
            /* translators: 1: invoice total, 2: order total, 3: currency code, 4: the label of the gateway setting "Fallback tax rate (%)" */
            __('The Vorgio invoice total is %1$s %3$s, but the order total is %2$s %3$s. The invoice was issued and sent as it is; the order stays on hold until you settle the difference. Kleinunternehmer team: switch WooCommerce taxes off and set "%4$s" to 0.', 'vorgio-for-woocommerce'),
            number_format($invoiceCents / 100, 2, '.', ''),
            number_format($orderCents / 100, 2, '.', ''),
            $currency,
            __('Fallback tax rate (%)', 'vorgio-for-woocommerce'),
        ));

        Logger::warning('Invoice total returned by Vorgio differs from the order total.', [
            'order_id' => (int) $order->get_id(),
            'invoice_id' => $invoiceId,
            'invoice_total_cents' => $invoiceCents,
            'order_total_cents' => $orderCents,
            'vat_exempt' => is_bool($vatExempt) ? $vatExempt : null,
        ]);
    }

    private static function orderTotalCents(WC_Order $order): int
    {
        return (int) round((float) $order->get_total() * 100);
    }

    /**
     * The order's Vorgio operation id: read from order meta, or generated as
     * a fresh UUIDv7 and saved before any request goes out, so a customer
     * retry after a failure or a crash mid-request replays the same
     * `Idempotency-Key` instead of creating a second invoice.
     *
     * A stored value that is not a UUIDv7 can never have reached the API (the
     * SDK refuses it before sending), so it is replaced rather than reused,
     * and a payload stored with it goes too. The caller saves the order.
     */
    private function operationIdFor(WC_Order $order): string
    {
        $stored = (string) $order->get_meta(self::META_OPERATION_ID);
        if (self::isOperationId($stored)) {
            return $stored;
        }

        $operationId = Uuid::v7();
        $order->update_meta_data(self::META_OPERATION_ID, $operationId);
        $order->delete_meta_data(self::META_CHECKOUT_PAYLOAD);

        return $operationId;
    }

    /**
     * Whether `$value` can be an operation id that reached the API: the SDK
     * refuses anything but a canonical UUIDv7 before sending.
     */
    public static function isOperationId(string $value): bool
    {
        return preg_match(self::UUID_V7_PATTERN, $value) === 1;
    }

    /**
     * The payload stored for `$operationId` by an earlier attempt, or null
     * when none is stored, it belongs to another operation id or it is
     * unreadable.
     *
     * @return array<string, mixed>|null
     */
    private function firstPayload(WC_Order $order, string $operationId): ?array
    {
        $json = (string) $order->get_meta(self::META_CHECKOUT_PAYLOAD);
        if ($json === '') {
            return null;
        }

        try {
            $stored = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (! is_array($stored) || ($stored['operation_id'] ?? null) !== $operationId || ! is_array($stored['payload'] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        $payload = $stored['payload'];

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeFirstPayload(WC_Order $order, string $operationId, array $payload): void
    {
        $order->update_meta_data(self::META_CHECKOUT_PAYLOAD, json_encode([
            'operation_id' => $operationId,
            'payload' => $payload,
        ], self::JSON_FLAGS));
    }

    /**
     * What decides the invoice total, the tax rates and the position amounts,
     * as JSON: a stored `19.0` comes back as `19`, the same on the wire.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function amounts(array $payload): string
    {
        $invoice = is_array($payload['invoice'] ?? null) ? $payload['invoice'] : [];
        $positions = is_array($invoice['positions'] ?? null) ? $invoice['positions'] : [];

        return json_encode([
            $invoice['tax_rate'] ?? null,
            array_map(
                static fn ($position) => is_array($position) ? [$position['amount_cents'] ?? null, $position['tax_rate'] ?? null] : null,
                array_values($positions),
            ),
        ], self::JSON_FLAGS);
    }

    private function isIdempotencyConflict(VorgioApiException $e): bool
    {
        return $e->statusCode === 409 && $e->problemType() === self::PROBLEM_IDEMPOTENCY_CONFLICT;
    }

    /**
     * Whether `$e` is an answer the app gives only after its idempotency
     * lookup found nothing stored under the key: a 4xx other than an
     * idempotency conflict and the statuses in
     * {@see self::STATUSES_BEFORE_LOOKUP}. A 5xx proves nothing (maintenance
     * and a failing lookup query answer one), so it keeps the payload.
     */
    private function provesNothingStored(VorgioApiException $e): bool
    {
        return $e->statusCode >= 400 && $e->statusCode < 500
            && ! in_array($e->statusCode, self::STATUSES_BEFORE_LOOKUP, true)
            && ! $this->isIdempotencyConflict($e);
    }

    /**
     * Whether `$e` leaves open that an attempt under the key created an
     * invoice: a 5xx (a proxy timeout or a crash after the commit answers
     * one) or an idempotency conflict, which proves an earlier attempt did.
     */
    private function leavesOutcomeUnknown(VorgioApiException $e): bool
    {
        return $e->statusCode >= 500 || $this->isIdempotencyConflict($e);
    }

    private function failOnApiError(WC_Order $order, VorgioApiException $e): void
    {
        $reason = match (true) {
            $e instanceof VorgioValidationException => $this->formatValidationErrors($e),
            $e instanceof VorgioRateLimitedException => sprintf(
                /* translators: %d: seconds until the Vorgio API accepts requests again */
                __('Vorgio rate limit exceeded. Retry after %d seconds.', 'vorgio-for-woocommerce'),
                $e->retryAfter,
            ),
            default => sprintf('%s (%d)', $e->getMessage(), $e->statusCode),
        };

        $this->markFailed($order, $reason, $e);
    }

    private function markFailed(WC_Order $order, string $reason, ?\Throwable $exception = null): void
    {
        $order->update_meta_data(self::META_CHECKOUT_ERROR, $reason);
        $order->delete_meta_data(self::META_CHECKOUT_STARTED_AT);
        /* translators: %s: why the checkout failed, e.g. the API's error message */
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
