<?php

declare(strict_types=1);

use Vorgio\Support\OperationDerivation;
use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Checkout\LineItemMapper;
use Vorgio\WooCommerce\Tests\Stubs\WC_FeeItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_TaxItemStub;

const VORGIO_TEST_OPERATION_ID = '0193f7b0-1b8a-7b7d-9ad0-0c7b5b1d5f3e';

/**
 * Assert one position against the app's rule set for a fixed row
 * (`App\Data\InvoicePositionData::rules()`): `id` a UUID, `date` a date,
 * `mode` fixed, `description` a string of at most 1000 characters,
 * `amount_cents` an integer, `tax_rate` (only on a line with its own rate) a
 * percent from 0 to 100, and no key the app does not know.
 *
 * @param  array<string, mixed>  $position
 */
function vorgio_test_expect_app_position(array $position): void
{
    expect(array_keys($position))->toBe([
        'id', 'date', 'mode', 'description', 'amount_cents', ...(isset($position['tax_rate']) ? ['tax_rate'] : []),
    ])
        ->and($position['id'])->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and(DateTimeImmutable::createFromFormat('!Y-m-d', $position['date'])?->format('Y-m-d'))->toBe($position['date'])
        ->and($position['mode'])->toBe('fixed')
        ->and($position['description'])->toBeString()->not->toBe('')
        ->and(mb_strlen($position['description']))->toBeLessThanOrEqual(1000)
        ->and($position['amount_cents'])->toBeInt()
        ->and($position['tax_rate'] ?? 0.0)->toBeFloat()->toBeBetween(0.0, 100.0);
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
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 2, subtotal: 25.00, total: 20.00, id: 11, productId: 31)],
        shippingItems: [new WC_ShippingItemStub(name: 'DHL', total: 4.99, id: 12, methodId: 'flat_rate')],
        feeItems: [new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, id: 13)],
        dateCreated: new DateTimeImmutable('2026-12-14 23:30:00', new DateTimeZone('Europe/Berlin')),
        total: 32.71,
        totalTax: 5.22,
    );
}

it('maps a product line to the app position shape with the line subtotal as amount', function () {
    $order = new WC_OrderStub(
        id: 100,
        lineItems: [new WC_OrderItemStub(name: 'T-Shirt', quantity: 3, subtotal: 30.00, total: 30.00, id: 7, productId: 70)],
        dateCreated: new DateTimeImmutable('2026-12-14 10:00:00'),
    );

    $positions = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID);

    expect($positions)->toHaveCount(1)
        ->and($positions[0])->toBe([
            'id' => Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':product:70:0:1'),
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

it('keeps every position id when WooCommerce recreates the items of the same cart with new item ids', function () {
    $order = vorgio_test_full_order();
    $before = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID);

    $order->remove_order_items();
    $order->add_item(new WC_OrderItemStub(name: 'Mug', quantity: 2, subtotal: 25.00, total: 20.00, id: 911, productId: 31));
    $order->add_item(new WC_ShippingItemStub(name: 'DHL', total: 4.99, id: 912, methodId: 'flat_rate'));
    $order->add_item(new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, id: 913));

    expect(json_encode(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID), JSON_THROW_ON_ERROR))
        ->toBe(json_encode($before, JSON_THROW_ON_ERROR));
});

it('derives ids from product, variation, shipping method and occurrence, not from item ids', function () {
    $order = new WC_OrderStub(
        id: 107,
        lineItems: [
            new WC_OrderItemStub(name: 'Shirt S', quantity: 1, subtotal: 10.00, id: 1, productId: 5, variationId: 51),
            new WC_OrderItemStub(name: 'Shirt M', quantity: 1, subtotal: 10.00, id: 2, productId: 5, variationId: 52),
            new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 8.00, id: 3, productId: 6),
            new WC_OrderItemStub(name: 'Mug', quantity: 2, subtotal: 16.00, id: 4, productId: 6),
            new WC_OrderItemStub(name: 'Deleted product', quantity: 1, subtotal: 3.00, id: 5),
        ],
        shippingItems: [
            new WC_ShippingItemStub(name: 'DHL', total: 4.99, id: 6, methodId: 'flat_rate'),
            new WC_ShippingItemStub(name: 'DHL Express', total: 9.99, id: 7, methodId: 'flat_rate'),
        ],
        feeItems: [
            new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, id: 8),
            new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, id: 9),
        ],
    );

    $expected = array_map(
        static fn (string $key): string => Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':'.$key),
        [
            'product:5:51:1',
            'product:5:52:1',
            'product:6:0:1',
            'product:6:0:2',
            'product:0:0:1',
            'shipping:flat_rate:1',
            'shipping:flat_rate:2',
            'fee:1',
            'fee:2',
        ],
    );

    $ids = array_column(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID), 'id');

    expect($ids)->toBe($expected)
        ->and(array_unique($ids))->toHaveCount(9);
});

it('reads every amount as gross at the given rate and turns it into net cents', function () {
    // 25,00 / 1,19 = 21,0084 · 4,99 / 1,19 = 4,1933 · 2,50 / 1,19 = 2,1008 · 5,00 / 1,19 = 4,2017
    $positions = LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID, 19.0);

    expect(array_column($positions, 'amount_cents'))->toBe([2101, 419, 210, -420]);
});

it('turns a negative fee and the order fallback position into net cents too', function () {
    $withFee = new WC_OrderStub(
        id: 108,
        lineItems: [new WC_OrderItemStub(name: 'Mug', quantity: 1, subtotal: 11.90, id: 1)],
        feeItems: [new WC_FeeItemStub(name: 'Loyalty', total: -2.38, id: 2)],
    );
    $empty = new WC_OrderStub(id: 109, subtotal: 11.90);

    expect(array_column(LineItemMapper::map($withFee, VORGIO_TEST_OPERATION_ID, 19.0), 'amount_cents'))->toBe([1000, -200])
        ->and(LineItemMapper::map($empty, VORGIO_TEST_OPERATION_ID, 19.0)[0]['amount_cents'])->toBe(1000);
});

it('leaves gross amounts at a 0 % rate as they are', function () {
    expect(LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID, 0.0))
        ->toBe(LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID));
});

it('keeps every position id, description and date when the amounts are read as gross', function () {
    $net = LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID);
    $gross = LineItemMapper::map(vorgio_test_full_order(), VORGIO_TEST_OPERATION_ID, 19.0);

    foreach (['id', 'date', 'mode', 'description'] as $key) {
        expect(array_column($gross, $key))->toBe(array_column($net, $key));
    }
});

/**
 * An order on several tax rates. Each product is `[rate, subtotal, total]`,
 * taxed like WooCommerce does; its rate in percent doubles as the rate id. The
 * order's discount is what the coupons took off all products, in whole cents.
 *
 * @param  list<array{0: int, 1: float, 2: float}>  $products
 * @param  array<int, WC_OrderItemStub>  $shippingItems
 * @param  array<int, WC_OrderItemStub>  $feeItems
 */
function vorgio_test_order_at_rates(array $products, array $shippingItems = [], array $feeItems = []): WC_OrderStub
{
    $lineItems = [];
    foreach ($products as $index => [$rate, $subtotal, $total]) {
        $lineItems[] = new WC_OrderItemStub(name: 'Item '.$index, subtotal: $subtotal, total: $total, id: $index + 1, productId: $index + 1, taxes: $rate === 0 ? [] : [
            'total' => [$rate => (string) ($total * $rate / 100)],
            'subtotal' => [$rate => (string) ($subtotal * $rate / 100)],
        ]);
    }

    return new WC_OrderStub(
        id: 120,
        discount: round(array_sum(array_column($products, 1)) - array_sum(array_column($products, 2)), 2),
        lineItems: $lineItems,
        shippingItems: $shippingItems,
        feeItems: $feeItems,
        dateCreated: new DateTimeImmutable('2026-12-14 10:00:00'),
        taxItems: array_map(static fn (int $rate): WC_TaxItemStub => new WC_TaxItemStub(rateId: $rate, ratePercent: (float) $rate), [19, 7, 5]),
    );
}

/**
 * The discount positions of `$order` as rate => cents, 19 % being the invoice's rate.
 *
 * @return array<string, int>
 */
function vorgio_test_discounts_by_rate(WC_OrderStub $order): array
{
    $discounts = [];
    foreach (LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0) as $position) {
        if ($position['description'] === 'Discount') {
            $discounts[($position['tax_rate'] ?? 19.0).' %'] = $position['amount_cents'];
        }
    }

    return $discounts;
}

it('gives each line on another rate its own and splits the discount by rate', function () {
    // 10 % off 10,00 € at 19 % and 20,00 € at 7 %.
    $order = vorgio_test_order_at_rates(
        [[7, 20.0, 18.0], [19, 10.0, 9.0], [0, 3.0, 3.0]],
        [new WC_ShippingItemStub(name: 'DHL', total: 4.99, methodId: 'flat_rate', taxes: ['total' => [7 => '0.35']])],
        [new WC_FeeItemStub(name: 'Gift wrap', total: 2.50, taxes: ['total' => [19 => '0.475']])],
    );

    $positions = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0);

    array_walk($positions, vorgio_test_expect_app_position(...));
    expect(array_map(static fn (array $p): array => [$p['description'], $p['amount_cents'], $p['tax_rate'] ?? null], $positions))->toBe([
        ['1× Item 0', 2000, 7.0],
        ['1× Item 1', 1000, null],
        ['1× Item 2', 300, 0.0],
        ['Shipping (DHL)', 499, 7.0],
        ['Gift wrap', 250, null],
        ['Discount', -100, null],
        ['Discount', -200, 7.0],
    ])
        ->and($positions[5]['id'])->toBe(Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':wc-discount:19'))
        ->and($positions[6]['id'])->toBe(Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_OPERATION_ID.':wc-discount:7'))
        ->and(array_unique(array_column($positions, 'id')))->toHaveCount(7);
});

it('leaves a free line on the invoice\'s rate', function () {
    $positions = LineItemMapper::map(vorgio_test_order_at_rates([[19, 10.0, 10.0], [7, 0.0, 0.0], [0, 5.0, 5.0]]), VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0);

    expect(array_map(static fn (array $p): ?float => $p['tax_rate'] ?? null, $positions))->toBe([null, null, 0.0]);
});

it('splits a discount to the cent without lowering a rate below zero', function (array $products, array $expected) {
    expect(vorgio_test_discounts_by_rate(vorgio_test_order_at_rates($products)))->toBe($expected);
})->with([
    'coupon on the 7 % product only' => [[[19, 10.0, 10.0], [7, 20.0, 15.0]], ['7 %' => -500]],
    // 0,335 + 0,335 = 0,67, but 0,34 + 0,34 = 0,68.
    'one cent too many' => [[[19, 1.0, 0.665], [7, 1.0, 0.665]], ['19 %' => -33, '7 %' => -34]],
    // 0,333 + 0,333 + 0,334 = 1,00, but 3 × 0,33 = 0,99: the cent goes where rounding took most.
    'one cent missing' => [[[19, 1.0, 0.667], [7, 1.0, 0.667], [5, 1.0, 0.666]], ['19 %' => -33, '7 %' => -33, '5 %' => -34]],
    // The two 7 % lines of 1,004 € are invoiced as 1,00 € each, so 2,00 € is all that can go;
    // the cent left over from 2,008 € moves to the 19 % product.
    'fully discounted rate' => [[[19, 10.0, 9.0], [7, 1.004, 0.0], [7, 1.004, 0.0]], ['19 %' => -101, '7 %' => -200]],
]);

it('sums the discounts to the order\'s and keeps every rate at or above zero for any coupon', function () {
    mt_srand(20261225);

    for ($run = 0; $run < 500; $run++) {
        $products = [[19, 5.0, 5.0], [7, 5.0, 5.0]];
        for ($i = mt_rand(1, 5); $i > 0; $i--) {
            $subtotal = mt_rand(10_000, 500_000) / 10_000;
            $products[] = [[19, 7, 5, 0][mt_rand(0, 3)], $subtotal, $subtotal * [1.0, 0.9, 0.667, 0.0][mt_rand(0, 3)]];
        }
        $order = vorgio_test_order_at_rates($products);

        $nets = [];
        foreach (LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0) as $position) {
            $rate = (string) ($position['tax_rate'] ?? 19.0);
            $nets[$rate] = ($nets[$rate] ?? 0) + $position['amount_cents'];
        }

        expect(array_sum(vorgio_test_discounts_by_rate($order)))->toBe(-(int) round($order->get_discount_total() * 100))
            ->and(min($nets))->toBeGreaterThanOrEqual(0);
    }
});

it('does not spread a discount the products do not account for', function () {
    $order = new WC_OrderStub(
        id: 121,
        discount: 5.0,
        lineItems: vorgio_test_order_at_rates([[19, 10.0, 10.0], [7, 20.0, 20.0]])->get_items(),
        taxItems: [new WC_TaxItemStub(rateId: 19, ratePercent: 19.0), new WC_TaxItemStub(rateId: 7, ratePercent: 7.0)],
    );

    expect(vorgio_test_discounts_by_rate($order))->toBe([]);
});

it('keeps a mixed order\'s positions when WooCommerce recreates its items', function () {
    $products = [[7, 20.0, 18.0], [19, 10.0, 9.0]];
    $order = vorgio_test_order_at_rates($products);
    $before = LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0);

    $order->remove_order_items('line_item');
    foreach ($products as $index => [$rate, $subtotal, $total]) {
        $order->add_item(new WC_OrderItemStub(name: 'Item '.$index, subtotal: $subtotal, total: $total, id: 900 + $index, productId: $index + 1, taxes: [
            'total' => [$rate => (string) ($total * $rate / 100)],
            'subtotal' => [$rate => (string) ($subtotal * $rate / 100)],
        ]));
    }

    expect(json_encode(LineItemMapper::map($order, VORGIO_TEST_OPERATION_ID, invoiceRate: 19.0), JSON_THROW_ON_ERROR))
        ->toBe(json_encode($before, JSON_THROW_ON_ERROR));
});
