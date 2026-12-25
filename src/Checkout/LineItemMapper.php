<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use Vorgio\Support\OperationDerivation;
use Vorgio\Util\Uuid;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;

/**
 * Convert a WooCommerce order's line items, fees, and shipping lines into
 * Vorgio invoice positions in the app's shape
 * (`App\Data\InvoicePositionData::rules()`): `id`, `date`, `mode`,
 * `description`, `amount_cents` and, for a line on another rate than the
 * invoice's, `tax_rate`.
 *
 * Vorgio computes totals server-side from per-position `amount_cents`
 * (mode `fixed`), which is the row's total — the app has no quantity. We use
 * the line **subtotal** (pre-tax, pre-discount) because Vorgio adds the VAT
 * itself — using WC's tax-inclusive line totals would double-count tax.
 *
 * With WooCommerce taxes off the order records no tax, so its amounts are
 * the prices the customer pays: they are read as gross at the invoice's
 * fallback rate ({@see OrderTaxRate::fallback()}) and every amount — items,
 * shipping, fees, the discount and the order fallback position — is turned
 * into net cents, `round(gross / (1 + rate / 100))`, each on its own. With
 * taxes on the amounts are net already and go through unchanged.
 *
 * Discounts on the WC side are flattened into a negative-amount position
 * named "Discount" rather than mutating each line item, because it keeps
 * the line-by-line invoice readable. On an order with several tax rates it
 * is one such position per rate, since each lowers the VAT of its own rate.
 *
 * The same order and operation id always yield the same positions: the
 * app's idempotency middleware hashes the request body, so a retry with
 * fresh ids or a drifted date would be refused instead of replayed. Ids are
 * UUIDv5 over the operation id plus a key that survives WooCommerce
 * recreating the items of an unchanged cart on a checkout retry
 * (`woocommerce_resume_order` deletes them and saves new ones with new item
 * ids): `product:<product id>:<variation id>:<n>`, `shipping:<method id>:<n>`
 * and `fee:<n>`, where `n` counts the lines with that same prefix in order
 * (from 1). A line whose product was deleted keys as product `0`, numbered
 * among the other such lines. The discount keys as `wc-discount`, one of
 * several as `wc-discount:<rate in percent>`. The date is the order's created
 * date.
 */
final class LineItemMapper
{
    /** The app's limit for `positions.*.description`. */
    private const DESCRIPTION_MAX_LENGTH = 1000;

    /**
     * @param  string  $operationId  The order's UUIDv7 operation id (order meta `_vorgio_operation_id`).
     * @param  float|null  $grossRate  The rate in percent the order's amounts include (WooCommerce
     *                                 taxes off), or null when they are net (taxes on).
     * @param  float|null  $invoiceRate  The invoice's rate in percent ({@see OrderTaxRate::forOrder()}):
     *                                   a line on another one carries its own. Null leaves every
     *                                   line on the invoice's rate.
     * @return list<array{id: string, date: string, mode: string, description: string, amount_cents: int, tax_rate?: float}>
     */
    public static function map(WC_Order $order, string $operationId, ?float $grossRate = null, ?float $invoiceRate = null): array
    {
        $percents = $invoiceRate === null ? [] : OrderTaxRate::ratePercents($order);
        $ownRate = static function (WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $item) use ($invoiceRate, $percents): ?float {
            $rate = $invoiceRate === null ? null : OrderTaxRate::ofItem($item, $percents);

            return $rate === null || OrderTaxRate::key($rate) === OrderTaxRate::key((float) $invoiceRate) ? null : $rate;
        };
        $date = self::positionDate($order, $operationId);
        $positions = [];
        /** @var array<string, int> $occurrences Lines seen so far per key prefix. */
        $occurrences = [];

        foreach ($order->get_items() as $item) {
            if (! $item instanceof WC_Order_Item_Product) {
                continue;
            }

            $name = (string) $item->get_name();
            $positions[] = self::position(
                $operationId,
                self::occurrenceKey(
                    $occurrences,
                    'product:'.(int) $item->get_product_id().':'.(int) $item->get_variation_id(),
                ),
                $date,
                sprintf(
                    /* translators: 1: quantity, 2: product name */
                    __('%1$d× %2$s', 'vorgio-for-woocommerce'),
                    max(1, (int) $item->get_quantity()),
                    $name !== '' ? $name : __('Item', 'vorgio-for-woocommerce'),
                ),
                self::productCents($item, $grossRate),
                $ownRate($item),
            );
        }

        foreach ($order->get_items('shipping') as $shipping) {
            if (! $shipping instanceof WC_Order_Item_Shipping) {
                continue;
            }

            $totalCents = self::netCents((float) $shipping->get_total(), $grossRate);
            if ($totalCents <= 0) {
                continue;
            }

            $positions[] = self::position(
                $operationId,
                self::occurrenceKey($occurrences, 'shipping:'.(string) $shipping->get_method_id()),
                $date,
                /* translators: %s: shipping method name */
                sprintf(__('Shipping (%s)', 'vorgio-for-woocommerce'), (string) $shipping->get_name()),
                $totalCents,
                $ownRate($shipping),
            );
        }

        foreach ($order->get_items('fee') as $fee) {
            if (! $fee instanceof WC_Order_Item_Fee) {
                continue;
            }

            $name = (string) $fee->get_name();
            $positions[] = self::position(
                $operationId,
                self::occurrenceKey($occurrences, 'fee'),
                $date,
                $name !== '' ? $name : __('Fee', 'vorgio-for-woocommerce'),
                self::netCents((float) $fee->get_total(), $grossRate),
                $ownRate($fee),
            );
        }

        $discountCents = self::netCents((float) $order->get_discount_total(), $grossRate);
        if ($invoiceRate !== null && array_column($positions, 'tax_rate') !== []) {
            foreach (self::discountCentsByRate($order, $percents, $discountCents) as $rate => $rateDiscountCents) {
                $positions[] = self::position(
                    $operationId,
                    'wc-discount:'.$rate,
                    $date,
                    __('Discount', 'vorgio-for-woocommerce'),
                    -$rateDiscountCents,
                    (string) $rate === OrderTaxRate::key($invoiceRate) ? null : (float) $rate,
                );
            }
        } elseif ($discountCents > 0) {
            $positions[] = self::position(
                $operationId,
                'wc-discount',
                $date,
                __('Discount', 'vorgio-for-woocommerce'),
                -$discountCents,
            );
        }

        if ($positions === []) {
            $positions[] = self::position(
                $operationId,
                'wc-order',
                $date,
                /* translators: %s: order number */
                sprintf(__('Order %s', 'vorgio-for-woocommerce'), (string) $order->get_order_number()),
                self::netCents((float) $order->get_subtotal(), $grossRate),
            );
        }

        return $positions;
    }

    /**
     * The order's discount split over the rates of the products it lowers,
     * highest rate first; a rate without a discount is left out.
     *
     * Each rate gets what coupons took off its products (subtotal minus
     * total), in whole cents. The cents rounding adds or loses against the
     * order's discount go to the rates it cost the most, but never past what
     * a rate's products cost: the app refuses a rate whose positions sum to
     * less than zero. A discount the products do not account for is not
     * spread; {@see CheckoutHandler} refuses the order over its total.
     *
     * @param  array<int, float>  $percents  The order's {@see OrderTaxRate::ratePercents()}.
     * @return array<int|string, int> Positive cents by {@see OrderTaxRate::key()}.
     */
    private static function discountCentsByRate(WC_Order $order, array $percents, int $orderDiscountCents): array
    {
        $exact = [];
        $limits = [];

        foreach ($order->get_items() as $item) {
            $rate = $item instanceof WC_Order_Item_Product ? OrderTaxRate::ofItem($item, $percents) : null;
            if ($rate === null) {
                continue;
            }

            $key = OrderTaxRate::key($rate);
            $exact[$key] = ($exact[$key] ?? 0.0) + ((float) $item->get_subtotal() - (float) $item->get_total()) * 100;
            $limits[$key] = ($limits[$key] ?? 0) + self::productCents($item);
        }

        $cents = [];
        foreach ($exact as $key => $amount) {
            $cents[$key] = max(0, min($limits[$key], (int) round($amount)));
        }

        $missing = $orderDiscountCents - array_sum($cents);
        if ($missing !== 0 && abs($missing) <= count($cents)) {
            $step = $missing <=> 0;
            $adjustable = array_filter(
                array_keys($cents),
                static fn ($key): bool => $exact[$key] > 0 && $cents[$key] + $step >= 0 && $cents[$key] + $step <= $limits[$key],
            );
            usort($adjustable, static fn ($a, $b): int => ($exact[$b] - $cents[$b]) * $step <=> ($exact[$a] - $cents[$a]) * $step);

            foreach (array_slice($adjustable, 0, abs($missing)) as $key) {
                $cents[$key] += $step;
            }
        }

        krsort($cents, SORT_NUMERIC);

        return array_filter($cents);
    }

    /**
     * A product line's amount in net cents, before discounts.
     */
    private static function productCents(WC_Order_Item_Product $item, ?float $grossRate = null): int
    {
        return max(0, self::netCents((float) $item->get_subtotal(), $grossRate));
    }

    /**
     * @param  float|null  $taxRate  The position's own rate in percent, null for the invoice's.
     * @return array{id: string, date: string, mode: string, description: string, amount_cents: int, tax_rate?: float}
     */
    private static function position(string $operationId, string $key, string $date, string $description, int $amountCents, ?float $taxRate = null): array
    {
        $position = [
            'id' => Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, $operationId.':'.$key),
            'date' => $date,
            'mode' => 'fixed',
            'description' => mb_substr($description, 0, self::DESCRIPTION_MAX_LENGTH),
            'amount_cents' => $amountCents,
        ];

        // Left out rather than sent as null: an order with one rate keeps the
        // body it was first sent with, so its retry still replays.
        return $taxRate === null ? $position : [...$position, 'tax_rate' => $taxRate];
    }

    /**
     * `<prefix>:<n>`, `n` being how often the prefix has come up so far,
     * counting this call (from 1).
     *
     * @param  array<string, int>  $occurrences
     */
    private static function occurrenceKey(array &$occurrences, string $prefix): string
    {
        $occurrences[$prefix] = ($occurrences[$prefix] ?? 0) + 1;

        return $prefix.':'.$occurrences[$prefix];
    }

    /**
     * The order's created date in the site's timezone. An order that has none
     * (never saved) takes the day its operation id was minted, which is just
     * as stable across retries.
     */
    private static function positionDate(WC_Order $order, string $operationId): string
    {
        $created = $order->get_date_created();
        if ($created !== null) {
            return $created->format('Y-m-d');
        }

        return (new OperationDerivation($operationId))->snapshotDateString();
    }

    /**
     * An amount in net cents: as it is for a net amount (`$grossRate` null),
     * else taken out of the gross at that rate, rounded half away from zero
     * like the app rounds its VAT.
     */
    private static function netCents(float $amount, ?float $grossRate): int
    {
        $cents = (int) round($amount * 100);
        if ($grossRate === null) {
            return $cents;
        }

        return (int) round($cents * 100 / (100 + $grossRate));
    }
}
