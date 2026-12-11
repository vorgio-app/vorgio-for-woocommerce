<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;

/**
 * Convert a WooCommerce order's line items, fees, and shipping lines into
 * Vorgio invoice positions.
 *
 * Vorgio computes totals server-side from per-position `amount_cents`
 * (mode `fixed`). We use the line **subtotal** (pre-tax, pre-discount)
 * because Vorgio applies a single `tax_rate` over the whole invoice — using
 * WC's tax-inclusive line totals would double-count tax.
 *
 * Discounts on the WC side are flattened into a negative-amount position
 * named "Discount" rather than mutating each line item, because it keeps
 * the line-by-line invoice readable.
 */
final class LineItemMapper
{
    /**
     * @return list<array{name: string, mode: string, amount_cents: int, quantity?: int, description?: string}>
     */
    public static function map(WC_Order $order): array
    {
        $positions = [];

        foreach ($order->get_items() as $item) {
            if (! $item instanceof WC_Order_Item_Product) {
                continue;
            }

            $name = (string) $item->get_name();
            $quantity = (int) $item->get_quantity();
            $subtotalCents = self::moneyToCents((float) $item->get_subtotal());
            $unitCents = $quantity > 0 ? (int) round($subtotalCents / $quantity) : $subtotalCents;

            $positions[] = [
                'name' => $name !== '' ? $name : __('Item', 'vorgio-for-woocommerce'),
                'mode' => 'fixed',
                'amount_cents' => max(0, $unitCents),
                'quantity' => max(1, $quantity),
            ];
        }

        foreach ($order->get_items('shipping') as $shipping) {
            if (! $shipping instanceof WC_Order_Item_Shipping) {
                continue;
            }

            $totalCents = self::moneyToCents((float) $shipping->get_total());
            if ($totalCents <= 0) {
                continue;
            }

            $positions[] = [
                'name' => sprintf(__('Shipping (%s)', 'vorgio-for-woocommerce'), (string) $shipping->get_name()),
                'mode' => 'fixed',
                'amount_cents' => $totalCents,
                'quantity' => 1,
            ];
        }

        foreach ($order->get_items('fee') as $fee) {
            if (! $fee instanceof WC_Order_Item_Fee) {
                continue;
            }

            $totalCents = self::moneyToCents((float) $fee->get_total());
            $positions[] = [
                'name' => (string) $fee->get_name(),
                'mode' => 'fixed',
                'amount_cents' => $totalCents,
                'quantity' => 1,
            ];
        }

        $discountCents = self::moneyToCents((float) $order->get_discount_total());
        if ($discountCents > 0) {
            $positions[] = [
                'name' => __('Discount', 'vorgio-for-woocommerce'),
                'mode' => 'fixed',
                'amount_cents' => -$discountCents,
                'quantity' => 1,
            ];
        }

        if ($positions === []) {
            $positions[] = [
                'name' => sprintf(__('Order %s', 'vorgio-for-woocommerce'), (string) $order->get_order_number()),
                'mode' => 'fixed',
                'amount_cents' => self::moneyToCents((float) $order->get_subtotal()),
                'quantity' => 1,
            ];
        }

        return $positions;
    }

    private static function moneyToCents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
