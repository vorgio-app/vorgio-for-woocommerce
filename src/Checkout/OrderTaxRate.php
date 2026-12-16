<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use WC_Cart;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Order_Item_Tax;
use WC_Tax;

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
 *
 * With WooCommerce taxes off the order carries no taxes to read: the gateway
 * setting "tax_rate" is the rate instead ({@see self::fallback()}), and the
 * order's prices are read as gross at that rate ({@see LineItemMapper}).
 */
final class OrderTaxRate
{
    /** Decimals two rate percents are compared at. */
    private const PERCENT_PRECISION = 4;

    /** The fallback rate in percent while the setting holds no percent from 0 to 100. */
    private const DEFAULT_FALLBACK_PERCENT = 19.0;

    /**
     * The rate in percent (0 for an untaxed order) the order's invoice
     * carries, or null when the invoice cannot carry one: lines on
     * different rates, a line with more than one rate id (compound taxes),
     * or a rate id the order has no tax item with a percent for. With
     * WooCommerce taxes off it is always the fallback rate.
     *
     * @param  array<string, mixed>  $settings  Gateway settings array.
     */
    public static function forOrder(WC_Order $order, array $settings): ?float
    {
        if (! wc_tax_enabled()) {
            return self::fallback($settings);
        }

        $percents = self::ratePercents($order);

        return self::commonRate(
            self::lineTaxes($order),
            static fn (int $rateId): ?float => $percents[$rateId] ?? null,
        );
    }

    /**
     * The rate in percent a cart's order would be invoiced at, or null when
     * the cart mixes rates — decided like {@see self::forOrder()}, from the
     * taxes the cart last computed. Products count by their pre-discount
     * subtotal, shipping by its total over all packages, fees by their
     * total. The percent of a rate id comes from the live tax table
     * (`WC_Tax::get_rate_percent_value()`), since a cart has no tax items
     * yet. A cart whose totals were never calculated carries no taxes and
     * counts as untaxed.
     *
     * @param  array<string, mixed>  $settings  Gateway settings array.
     */
    public static function forCart(WC_Cart $cart, array $settings): ?float
    {
        if (! wc_tax_enabled()) {
            return self::fallback($settings);
        }

        /** @var array<int, float> $percents Rate percents looked up so far, by rate id. */
        $percents = [];

        return self::commonRate(
            self::cartLineTaxes($cart),
            static function (int $rateId) use (&$percents): float {
                return $percents[$rateId] ??= (float) WC_Tax::get_rate_percent_value($rateId);
            },
        );
    }

    /**
     * The total in cents the app computes for an invoice of these position
     * amounts at this rate: the net sum plus its VAT, rounded once over the
     * whole net like `Invoice::recomputeTotals()` does.
     *
     * @param  list<int>  $amountsCents  The positions' `amount_cents`.
     */
    public static function invoiceTotalCents(array $amountsCents, float $ratePercent): int
    {
        $netCents = array_sum($amountsCents);

        return $netCents + (int) round($netCents * ($ratePercent / 100));
    }

    /**
     * The gateway setting "tax_rate" in percent, which the invoice carries
     * while WooCommerce taxes are off; 19 when the setting holds no percent
     * from 0 to 100 (the field's bounds are only enforced in the browser).
     *
     * @param  array<string, mixed>  $settings  Gateway settings array.
     */
    public static function fallback(array $settings): float
    {
        $percent = $settings['tax_rate'] ?? null;

        if (! is_numeric($percent) || (float) $percent < 0 || (float) $percent > 100) {
            return self::DEFAULT_FALLBACK_PERCENT;
        }

        return (float) $percent;
    }

    /**
     * The one rate all lines share (0 when none adds to the total), or null:
     * lines on different rates, a line with more than one rate id, or a
     * rate id `$percentOf` knows no percent for.
     *
     * @param  list<array{0: float, 1: array<int|string, mixed>}>  $lines  `[amount, taxes by rate id]` per line.
     * @param  callable(int): ?float  $percentOf  A rate id's percent, null when unknown.
     */
    private static function commonRate(array $lines, callable $percentOf): ?float
    {
        /** @var array<string, float> $rates Distinct rates seen, keyed by their rounded percent. */
        $rates = [];

        foreach ($lines as [$amount, $taxes]) {
            if ((int) round($amount * 100) === 0) {
                continue;
            }

            $rateIds = array_keys(array_filter($taxes, static fn ($tax): bool => (string) $tax !== ''));
            if (count($rateIds) > 1) {
                return null;
            }

            $rate = 0.0;
            if ($rateIds !== []) {
                $rate = $percentOf((int) $rateIds[0]);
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
     * Each line of a cart as `[amount, taxes by rate id]`: its products,
     * its shipping (all packages as one line) and its fees.
     *
     * @return list<array{0: float, 1: array<int|string, mixed>}>
     */
    private static function cartLineTaxes(WC_Cart $cart): array
    {
        $lines = [];

        foreach ($cart->get_cart() as $item) {
            if (is_array($item)) {
                $lines[] = [(float) ($item['line_subtotal'] ?? 0), self::taxesOf($item['line_tax_data'] ?? [], 'subtotal')];
            }
        }

        $shippingTaxes = $cart->get_shipping_taxes();
        $lines[] = [(float) $cart->get_shipping_total(), is_array($shippingTaxes) ? $shippingTaxes : []];

        foreach ($cart->get_fees() as $fee) {
            if (is_object($fee)) {
                $feeTaxes = $fee->tax_data ?? [];
                $lines[] = [(float) ($fee->total ?? 0), is_array($feeTaxes) ? $feeTaxes : []];
            }
        }

        return $lines;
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
