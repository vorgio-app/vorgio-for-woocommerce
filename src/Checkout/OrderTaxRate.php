<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Order_Item_Tax;

/**
 * The one tax rate a Vorgio invoice for an order carries.
 *
 * The app computes VAT once over the invoice's net total with a single
 * `tax_rate`, so an order can be invoiced only when every line that adds to
 * the total is taxed at the same rate. A line's rate is the percent of the
 * tax rate id it carries (`get_taxes()`); the percent is read from the
 * order's own tax items (`WC_Order_Item_Tax::get_rate_percent()`), which
 * record it as it stood when the order was taxed, never from the live tax
 * table. Products count by their subtotal (pre-discount, as
 * {@see LineItemMapper} invoices them), shipping and fees by their total.
 * A line with no tax counts as 0 %; a line whose amount is zero (free
 * shipping, a free product) is ignored.
 */
final class OrderTaxRate
{
    /** Decimals two rate percents are compared at. */
    private const PERCENT_PRECISION = 4;

    /**
     * The rate in percent (0 for an untaxed order) of an order with
     * WooCommerce taxes on, or null when the invoice cannot carry it: lines
     * on different rates, a line with more than one rate id (compound
     * taxes), or a rate id the order has no tax item with a percent for.
     */
    public static function forOrder(WC_Order $order): ?float
    {
        $percents = self::ratePercents($order);
        /** @var array<string, float> $rates Distinct rates seen, keyed by their rounded percent. */
        $rates = [];

        foreach (self::lineTaxes($order) as [$amount, $taxes]) {
            if ((int) round($amount * 100) === 0) {
                continue;
            }

            $rateIds = array_keys(array_filter($taxes, static fn ($tax): bool => (string) $tax !== ''));
            if (count($rateIds) > 1) {
                return null;
            }

            $rate = 0.0;
            if ($rateIds !== []) {
                $rate = $percents[(int) $rateIds[0]] ?? null;
                if ($rate === null) {
                    return null;
                }
            }

            $rates[(string) round($rate, self::PERCENT_PRECISION)] = $rate;
        }

        if (count($rates) > 1) {
            return null;
        }

        return $rates === [] ? 0.0 : (float) reset($rates);
    }

    /**
     * Each invoiced line as `[amount, taxes by rate id]`.
     *
     * @return list<array{0: float, 1: array<int|string, mixed>}>
     */
    private static function lineTaxes(WC_Order $order): array
    {
        $lines = [];

        foreach ($order->get_items() as $item) {
            if ($item instanceof WC_Order_Item_Product) {
                $lines[] = [(float) $item->get_subtotal(), self::taxesOf($item->get_taxes(), 'subtotal')];
            }
        }

        foreach ($order->get_items('shipping') as $shipping) {
            if ($shipping instanceof WC_Order_Item_Shipping) {
                $lines[] = [(float) $shipping->get_total(), self::taxesOf($shipping->get_taxes(), 'total')];
            }
        }

        foreach ($order->get_items('fee') as $fee) {
            if ($fee instanceof WC_Order_Item_Fee) {
                $lines[] = [(float) $fee->get_total(), self::taxesOf($fee->get_taxes(), 'total')];
            }
        }

        return $lines;
    }

    /**
     * @param  mixed  $taxes  An item's `get_taxes()`: `['total' => [rate id => amount], 'subtotal' => …]`.
     * @return array<int|string, mixed>
     */
    private static function taxesOf(mixed $taxes, string $key): array
    {
        $byRate = is_array($taxes) ? ($taxes[$key] ?? []) : [];

        return is_array($byRate) ? $byRate : [];
    }

    /**
     * The percent of every rate the order was taxed with, by rate id. A tax
     * item without a percent (orders taxed before WooCommerce 3.7) is left
     * out, so a line on that rate makes the order unrepresentable.
     *
     * @return array<int, float>
     */
    private static function ratePercents(WC_Order $order): array
    {
        $percents = [];

        foreach ($order->get_items('tax') as $taxItem) {
            if (! $taxItem instanceof WC_Order_Item_Tax) {
                continue;
            }

            $percent = $taxItem->get_rate_percent();
            if (is_numeric($percent)) {
                $percents[(int) $taxItem->get_rate_id()] = (float) $percent;
            }
        }

        return $percents;
    }
}
