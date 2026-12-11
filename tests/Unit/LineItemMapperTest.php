<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Checkout\LineItemMapper;
use Vorgio\WooCommerce\Tests\Stubs\WC_FeeItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;

it('maps a single line item to a fixed position with per-unit cents', function () {
    $order = new WC_OrderStub(
        id: 100,
        lineItems: [new WC_OrderItemStub(name: 'T-Shirt', quantity: 2, subtotal: 30.00, total: 30.00)],
    );

    $positions = LineItemMapper::map($order);

    expect($positions)->toHaveCount(1)
        ->and($positions[0])->toMatchArray([
            'name' => 'T-Shirt',
            'mode' => 'fixed',
            'amount_cents' => 1500,
            'quantity' => 2,
        ]);
});

it('appends shipping as its own position when shipping cost is positive', function () {
    $order = new WC_OrderStub(
        id: 101,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 12.00, total: 12.00)],
        shippingItems: [new WC_ShippingItemStub(name: 'DHL', quantity: 1, subtotal: 0.0, total: 4.99)],
    );

    $positions = LineItemMapper::map($order);

    expect($positions)->toHaveCount(2)
        ->and($positions[1]['name'])->toContain('Shipping')
        ->and($positions[1]['amount_cents'])->toBe(499);
});

it('skips zero-cost shipping lines', function () {
    $order = new WC_OrderStub(
        id: 102,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 12.00, total: 12.00)],
        shippingItems: [new WC_ShippingItemStub(name: 'Pickup', quantity: 1, subtotal: 0.0, total: 0.0)],
    );

    expect(LineItemMapper::map($order))->toHaveCount(1);
});

it('appends fees as positions', function () {
    $order = new WC_OrderStub(
        id: 103,
        lineItems: [new WC_OrderItemStub(name: 'Item', quantity: 1, subtotal: 10.00, total: 10.00)],
        feeItems: [new WC_FeeItemStub(name: 'Gift wrap', quantity: 1, subtotal: 0.0, total: 2.50)],
    );

    $positions = LineItemMapper::map($order);

    expect($positions)->toHaveCount(2)
        ->and($positions[1]['name'])->toBe('Gift wrap')
        ->and($positions[1]['amount_cents'])->toBe(250);
});

it('flattens discounts into a single negative-amount position', function () {
    $order = new WC_OrderStub(
        id: 104,
        discount: 5.00,
        lineItems: [new WC_OrderItemStub(name: 'Item', quantity: 1, subtotal: 20.00, total: 20.00)],
    );

    $positions = LineItemMapper::map($order);

    expect($positions)->toHaveCount(2)
        ->and($positions[1]['name'])->toBe('Discount')
        ->and($positions[1]['amount_cents'])->toBe(-500);
});

it('falls back to a single order-line position when WC has no items', function () {
    $order = new WC_OrderStub(id: 105, subtotal: 7.50);

    $positions = LineItemMapper::map($order);

    expect($positions)->toHaveCount(1)
        ->and($positions[0]['amount_cents'])->toBe(750);
});
