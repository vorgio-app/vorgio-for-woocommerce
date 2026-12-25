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
 * The tax rates a Vorgio invoice for an order carries.
 *
 * The app taxes each position at its own `tax_rate`, or at the invoice's
 * when it has none, and rounds the VAT once per rate. The invoice's rate is
 * the highest of the order's lines; {@see LineItemMapper} gives a line on
 * another rate its own. A line's rate is the percent of the tax rate id it
 * carries (`get_taxes()`); the percent is read from the order's own tax items
 * (`WC_Order_Item_Tax::get_rate_percent()`), which record it as it stood when
 * the order was taxed, never from the live tax table. Products count by their
 * subtotal (pre-discount, as {@see LineItemMapper} invoices them), shipping
 * and fees by their total. A line with no tax counts as 0 %; a line whose
 * amount is zero (free shipping, a free product) is ignored.
 *
 * With WooCommerce taxes off the order carries no taxes to read: the gateway
 * setting "tax_rate" is the rate instead ({@see self::fallback()}), and the
 * order's prices are read as gross at that rate ({@see LineItemMapper}).
 *
 * @phpstan-type TaxedLine array{amount: float, taxes: array<int|string, mixed>, discount: float}
 */
final class OrderTaxRate
{
    /** Decimals two rate percents are compared at. */
    private const PERCENT_PRECISION = 4;

    /** Decimals the app accepts in a position's own `tax_rate`. */
    private const POSITION_RATE_PRECISION = 2;

    /** The fallback rate in percent while the setting holds no percent from 0 to 100. */
    private const DEFAULT_FALLBACK_PERCENT = 19.0;

    /**
     * The rate in percent the order's invoice carries: the highest of its
     * lines, 0 for an untaxed order. Null when an invoice cannot show the
     * order's taxes ({@see self::invoiceRate()}). With WooCommerce taxes off
     * it is always the fallback rate.
     *
     * @param  array<string, mixed>  $settings  Gateway settings array.
     */
    public static function forOrder(WC_Order $order, array $settings): ?float
    {
        if (! wc_tax_enabled()) {
            return self::fallback($settings);
        }

        return self::invoiceRate(
            self::lineTaxes($order),
            self::recordedPercent(self::ratePercents($order)),
        );
    }

    /**
     * The rate in percent the invoice of a cart's order would carry, or null
     * when it could not be invoiced — decided like {@see self::forOrder()},
     * from the taxes the cart last computed. Products count by their
     * pre-discount subtotal, shipping by its total over all packages, fees by
     * their total. The percent of a rate id comes from the live tax table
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

        return self::invoiceRate(
            self::cartLineTaxes($cart),
            static function (int $rateId) use (&$percents): float {
                return $percents[$rateId] ??= (float) WC_Tax::get_rate_percent_value($rateId);
            },
        );
    }

    /**
     * The rate in percent of one order line, or null when it has none of its
     * own: a line whose amount is zero, or one {@see self::forOrder()} finds
     * no invoice rate for.
     *
     * @param  array<int, float>  $percents  The order's {@see self::ratePercents()}.
     */
    public static function ofItem(WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $item, array $percents): ?float
    {
        $line = self::itemLine($item);

        return self::isZero($line) ? null : self::lineRate($line, self::recordedPercent($percents));
    }

    /**
     * A rate as an array key or part of a position id, so that `7`, `7.0`
     * and `7.00001` are one rate.
     */
    public static function key(float $ratePercent): string
    {
        return (string) round($ratePercent, self::PERCENT_PRECISION);
    }

    /**
     * The total in cents the app computes for an invoice of these positions:
     * the net sum plus the VAT, rounded once per rate over that rate's net
     * like `Invoice::recomputeTotals()` does.
     *
     * @param  list<array<string, mixed>>  $positions
     * @param  float  $invoiceRate  The rate of a position without its own `tax_rate`.
     */
    public static function invoiceTotalCents(array $positions, float $invoiceRate): int
    {
        /** @var array<int|string, int> $netCents Net sums by rate key. */
        $netCents = [];

        foreach ($positions as $position) {
            $key = self::key((float) ($position['tax_rate'] ?? $invoiceRate));
            $netCents[$key] = ($netCents[$key] ?? 0) + (int) ($position['amount_cents'] ?? 0);
        }

        $totalCents = 0;
        foreach ($netCents as $rate => $cents) {
            $totalCents += $cents + (int) round($cents * ((float) $rate / 100));
        }

        return $totalCents;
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
     * The highest rate of the lines (0 when none adds to the total), or null
     * when an invoice cannot show their taxes:
     *
     * - a line with more than one rate id (compound taxes, or a negative fee
     *   WooCommerce spread over the rates of the products), or
     * - a rate id `$percentOf` knows no percent for, or
     * - with several rates, one the app would refuse or misread: more than
     *   two decimals, a net sum below zero, or a deduction taxed only in part.
     *
     * @param  list<TaxedLine>  $lines
     * @param  callable(int): ?float  $percentOf  A rate id's percent, null when unknown.
     */
    private static function invoiceRate(array $lines, callable $percentOf): ?float
    {
        /** @var array<int|string, float> $rates Distinct rates seen, by {@see self::key()}. */
        $rates = [];
        /** @var array<int|string, float> $nets Net sums after discounts, by the same keys. */
        $nets = [];
        $hasPartlyTaxedDeduction = false;

        foreach ($lines as $line) {
            if (self::isZero($line)) {
                continue;
            }

            $rate = self::lineRate($line, $percentOf);
            if ($rate === null) {
                return null;
            }

            $key = self::key($rate);
            $rates[$key] = $rate;
            $nets[$key] = ($nets[$key] ?? 0.0) + $line['amount'] - $line['discount'];
            $hasPartlyTaxedDeduction = $hasPartlyTaxedDeduction || self::isPartlyTaxedDeduction($line, $rate);
        }

        if (count($rates) <= 1) {
            return $rates === [] ? 0.0 : (float) reset($rates);
        }

        if ($hasPartlyTaxedDeduction) {
            return null;
        }

        foreach ($rates as $key => $rate) {
            $isPrecise = self::key($rate) === self::key(round($rate, self::POSITION_RATE_PRECISION));
            if (! $isPrecise || (int) round($nets[$key] * 100) < 0) {
                return null;
            }
        }

        return max($rates);
    }

    /**
     * The one rate a line is taxed at (0 without tax), or null for a line
     * with more than one rate id or one `$percentOf` knows no percent for.
     *
     * @param  TaxedLine  $line
     * @param  callable(int): ?float  $percentOf
     */
    private static function lineRate(array $line, callable $percentOf): ?float
    {
        $rateIds = array_keys(self::chargedTaxes($line));

        return match (count($rateIds)) {
            0 => 0.0,
            1 => $percentOf((int) $rateIds[0]),
            default => null,
        };
    }

    /**
     * Whether a negative line carries less or more tax than its rate gives.
     * WooCommerce spreads a negative fee over the products: with untaxed
     * products among them only a share of it is taxed, which one position
     * cannot show.
     *
     * @param  TaxedLine  $line
     */
    private static function isPartlyTaxedDeduction(array $line, float $rate): bool
    {
        if ($line['amount'] >= 0) {
            return false;
        }

        $taxed = array_sum(array_map(static fn ($tax): float => (float) $tax, self::chargedTaxes($line)));

        return abs((int) round($taxed * 100) - (int) round($line['amount'] * $rate)) > 1;
    }

    /**
     * The line's taxes by rate id, without the empty entries WooCommerce
     * keeps for rates that do not apply to it.
     *
     * @param  TaxedLine  $line
     * @return array<int|string, mixed>
     */
    private static function chargedTaxes(array $line): array
    {
        return array_filter($line['taxes'], static fn ($tax): bool => (string) $tax !== '');
    }

    /**
     * @param  TaxedLine  $line
     */
    private static function isZero(array $line): bool
    {
        return (int) round($line['amount'] * 100) === 0;
    }

    /**
     * @param  array<int, float>  $percents
     * @return callable(int): ?float
     */
    private static function recordedPercent(array $percents): callable
    {
        return static fn (int $rateId): ?float => $percents[$rateId] ?? null;
    }

    /**
     * Each line of a cart: its products, its shipping (all packages as one
     * line) and its fees.
     *
     * @return list<TaxedLine>
     */
    private static function cartLineTaxes(WC_Cart $cart): array
    {
        $lines = [];

        foreach ($cart->get_cart() as $item) {
            if (is_array($item)) {
                $subtotal = (float) ($item['line_subtotal'] ?? 0);
                $lines[] = self::line(
                    $subtotal,
                    self::taxesOf($item['line_tax_data'] ?? [], 'subtotal'),
                    $subtotal - (float) ($item['line_total'] ?? $subtotal),
                );
            }
        }

        $shippingTaxes = $cart->get_shipping_taxes();
        $lines[] = self::line((float) $cart->get_shipping_total(), is_array($shippingTaxes) ? $shippingTaxes : []);

        foreach ($cart->get_fees() as $fee) {
            if (is_object($fee)) {
                $feeTaxes = $fee->tax_data ?? [];
                $lines[] = self::line((float) ($fee->total ?? 0), is_array($feeTaxes) ? $feeTaxes : []);
            }
        }

        return $lines;
    }

    /**
     * Each invoiced line of an order.
     *
     * @return list<TaxedLine>
     */
    private static function lineTaxes(WC_Order $order): array
    {
        $lines = [];

        foreach ($order->get_items() as $item) {
            if ($item instanceof WC_Order_Item_Product) {
                $lines[] = self::itemLine($item);
            }
        }

        foreach ($order->get_items('shipping') as $shipping) {
            if ($shipping instanceof WC_Order_Item_Shipping) {
                $lines[] = self::itemLine($shipping);
            }
        }

        foreach ($order->get_items('fee') as $fee) {
            if ($fee instanceof WC_Order_Item_Fee) {
                $lines[] = self::itemLine($fee);
            }
        }

        return $lines;
    }

    /**
     * @return TaxedLine
     */
    private static function itemLine(WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $item): array
    {
        if ($item instanceof WC_Order_Item_Shipping || $item instanceof WC_Order_Item_Fee) {
            return self::line((float) $item->get_total(), self::taxesOf($item->get_taxes(), 'total'));
        }

        $subtotal = (float) $item->get_subtotal();

        return self::line($subtotal, self::taxesOf($item->get_taxes(), 'subtotal'), $subtotal - (float) $item->get_total());
    }

    /**
     * @param  array<int|string, mixed>  $taxes  Tax amounts by rate id.
     * @param  float  $discount  What coupons take off the amount.
     * @return TaxedLine
     */
    private static function line(float $amount, array $taxes, float $discount = 0.0): array
    {
        return ['amount' => $amount, 'taxes' => $taxes, 'discount' => $discount];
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
    public static function ratePercents(WC_Order $order): array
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
