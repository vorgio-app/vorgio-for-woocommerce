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
 * `description`, `amount_cents`.
 *
 * Vorgio computes totals server-side from per-position `amount_cents`
 * (mode `fixed`), which is the row's total — the app has no quantity. We use
 * the line **subtotal** (pre-tax, pre-discount) because Vorgio applies a
 * single `tax_rate` over the whole invoice — using WC's tax-inclusive line
 * totals would double-count tax.
 *
 * Discounts on the WC side are flattened into a negative-amount position
 * named "Discount" rather than mutating each line item, because it keeps
 * the line-by-line invoice readable.
 *
 * The same order and operation id always yield the same positions: the
 * app's idempotency middleware hashes the request body, so a retry with
 * fresh ids or a drifted date would be refused instead of replayed. Ids are
 * UUIDv5 over the operation id plus the WC item id; the date is the order's
 * created date.
 */
final class LineItemMapper
{
    /** The app's limit for `positions.*.description`. */
    private const DESCRIPTION_MAX_LENGTH = 1000;

    /**
     * @param  string  $operationId  The order's UUIDv7 operation id (order meta `_vorgio_operation_id`).
     * @return list<array{id: string, date: string, mode: string, description: string, amount_cents: int}>
     */
    public static function map(WC_Order $order, string $operationId): array
    {
        $date = self::positionDate($order, $operationId);
        $positions = [];

        foreach ($order->get_items() as $item) {
            if (! $item instanceof WC_Order_Item_Product) {
                continue;
            }

            $name = (string) $item->get_name();
            $positions[] = self::position(
                $operationId,
                'wc-item:'.(int) $item->get_id(),
                $date,
                sprintf(
                    /* translators: 1: quantity, 2: product name */
                    __('%1$d× %2$s', 'vorgio-for-woocommerce'),
                    max(1, (int) $item->get_quantity()),
                    $name !== '' ? $name : __('Item', 'vorgio-for-woocommerce'),
                ),
                max(0, self::moneyToCents((float) $item->get_subtotal())),
            );
        }

        foreach ($order->get_items('shipping') as $shipping) {
            if (! $shipping instanceof WC_Order_Item_Shipping) {
                continue;
            }

            $totalCents = self::moneyToCents((float) $shipping->get_total());
            if ($totalCents <= 0) {
                continue;
            }

            $positions[] = self::position(
                $operationId,
                'wc-item:'.(int) $shipping->get_id(),
                $date,
                /* translators: %s: shipping method name */
                sprintf(__('Shipping (%s)', 'vorgio-for-woocommerce'), (string) $shipping->get_name()),
                $totalCents,
            );
        }

        foreach ($order->get_items('fee') as $fee) {
            if (! $fee instanceof WC_Order_Item_Fee) {
                continue;
            }

            $name = (string) $fee->get_name();
            $positions[] = self::position(
                $operationId,
                'wc-item:'.(int) $fee->get_id(),
                $date,
                $name !== '' ? $name : __('Fee', 'vorgio-for-woocommerce'),
                self::moneyToCents((float) $fee->get_total()),
            );
        }

        $discountCents = self::moneyToCents((float) $order->get_discount_total());
        if ($discountCents > 0) {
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
                self::moneyToCents((float) $order->get_subtotal()),
            );
        }

        return $positions;
    }

    /**
     * @return array{id: string, date: string, mode: string, description: string, amount_cents: int}
     */
    private static function position(string $operationId, string $key, string $date, string $description, int $amountCents): array
    {
        return [
            'id' => Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, $operationId.':'.$key),
            'date' => $date,
            'mode' => 'fixed',
            'description' => mb_substr($description, 0, self::DESCRIPTION_MAX_LENGTH),
            'amount_cents' => $amountCents,
        ];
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

    private static function moneyToCents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
