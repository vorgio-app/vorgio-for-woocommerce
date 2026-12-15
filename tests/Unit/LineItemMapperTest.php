<?php

declare(strict_types=1);

use Vorgio\Support\OperationDerivation;
use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Checkout\LineItemMapper;
use Vorgio\WooCommerce\Tests\Stubs\WC_FeeItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;

const VORGIO_TEST_OPERATION_ID = '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e';

/**
 * Assert one position against the app's rule set for a fixed row
 * (`App\Data\InvoicePositionData::rules()`): `id` a UUID, `date` a date,
 * `mode` fixed, `description` a string of at most 1000 characters,
 * `amount_cents` an integer, and no key the app does not know.
 *
 * @param  array<string, mixed>  $position
 */
function vorgio_test_expect_app_position(array $position): void
{
    expect(array_keys($position))->toBe(['id', 'date', 'mode', 'description', 'amount_cents'])
        ->and($position['id'])->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and(DateTimeImmutable::createFromFormat('!Y-m-d', $position['date'])?->format('Y-m-d'))->toBe($position['date'])
        ->and($position['mode'])->toBe('fixed')
        ->and($position['description'])->toBeString()->not->toBe('')
        ->and(mb_strlen($position['description']))->toBeLessThanOrEqual(1000)
        ->and($position['amount_cents'])->toBeInt();
}

/**
 * An order with a product line, shipping, a fee and a discount, whose net
 * total (total minus tax) is 27,49 €: 25,00 + 4,99 + 2,50 − 5,00.
 */
function vorgio_test_full_order(int $id = 110): WC_OrderStub
{
    return new WC_OrderStub(
        id: $id,
        discount: 5.00,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 2, subtotal: 25.00, total: 20.00, id: 11)],
        shippingItems: [new WC_ShippingItemStub(name: 'DHL', total: 4.99, id: 12)],
        feeItems: [new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, id: 13)],
        dateCreated: new DateTimeImmutable('2026-12-14 23:30:00', new DateTimeZone('Europe/Berlin')),
        total: 32.71,
        totalTax: 5.22,
    );
}

it('maps a product line to the app position shape with the line subtotal as amount', function () {
    $order = new WC_OrderStub(
        id: 100,
        lineItems: [new WC_OrderItemStub(name: 'T-Shirt', quantity: 3, subtotal: 30.00, total: 30.00, id: 7)],
        dateCreated: new DateTimeImmutable('2026-12-14 10:00:00'),
    );

    $positions = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID);

    expect($positions)->toHaveCount(1)
        ->and($positions[0])->toBe([
            'id' => Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':wc-item:7'),
            'date' => '2026-12-14',
            'mode' => 'fixed',
            'description' => '3× T-Shirt',
            'amount_cents' => 3000,
        ]);
});

it('takes the line subtotal as it is, without per-unit rounding drift', function () {
    $order = new WC_OrderStub(
        id: 101,
        lineItems: [new WC_OrderItemStub(name: 'Pen', quantity: 3, subtotal: 10.00, total: 10.00, id: 8)],
    );

    expect(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID)[0]['amount_cents'])->toBe(1000);
});

it('gives every position the shape the app validates', function () {
    $positions = LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID);

    expect($positions)->toHaveCount(4);
    foreach ($positions as $position) {
        vorgio_test_expect_app_position($position);
    }
});

it('labels shipping, fee and discount rows and dates them with the order date', function () {
    $positions = LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID);

    expect(array_column($positions, 'description'))->toBe(['2× Mug', 'Shipping (DHL)', 'Gift wrap', 'Discount'])
        ->and(array_column($positions, 'amount_cents'))->toBe([2500, 499, 250, -500])
        ->and(array_unique(array_column($positions, 'date')))->toBe(['2026-12-14']);
});

it('makes the position sum equal the order net total with shipping, fee and discount', function () {
    $order = vorgio_test_full_order();

    $sum = array_sum(array_column(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID), 'amount_cents'));

    expect($sum)->toBe((int) round(($order->get_total() - $order->get_total_tax()) * 100))
        ->and($sum)->toBe(2749);
});

it('builds identical positions for the same order and operation id', function () {
    $order = vorgio_test_full_order();

    expect(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID))
        ->toBe(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID));
});

it('gives positions ids that differ between rows and between orders', function () {
    $first = array_column(LineItemMapper::map(vorgio_test_full_order(110), VORGIO_TEST_OPERATION_ID), 'id');
    $second = array_column(LineItemMapper::map(vorgio_test_full_order(111), Uuid::v7()), 'id');

    expect(array_unique($first))->toHaveCount(4)
        ->and(array_intersect($first, $second))->toBe([]);
});

it('skips zero-cost shipping lines', function () {
    $order = new WC_OrderStub(
        id: 102,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 12.00, total: 12.00, id: 1)],
        shippingItems: [new WC_ShippingItemStub(name: 'Pickup', total: 0.0, id: 2)],
    );

    expect(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID))->toHaveCount(1);
});

it('falls back to a single order-line position when WC has no items', function () {
    $order = new WC_OrderStub(id: 105, subtotal: 7.50);

    $positions = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID);

    expect($positions)->toHaveCount(1)
        ->and($positions[0]['description'])->toBe('Order 105')
        ->and($positions[0]['amount_cents'])->toBe(750)
        ->and($positions[0]['id'])->toBe(Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':wc-order'));
    vorgio_test_expect_app_position($positions[0]);
});

it('dates positions with the operation id day when the order has no created date', function () {
    $order = new WC_OrderStub(
        id: 106,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 12.00, total: 12.00, id: 1)],
    );

    expect(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID)[0]['date'])
        ->toBe((new OperationDerivation(VORGIO_TEST_OPERATION_ID))->snapshotDateString());
});
