<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Checkout\OrderTaxRate;
use Vorgio\WooCommerce\Tests\Stubs\WC_FeeItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_TaxItemStub;

/** Rate ids as WooCommerce's tax table numbers them. */
const VORGIO_TEST_RATE_19 = 1;
const VORGIO_TEST_RATE_7 = 2;
const VORGIO_TEST_RATE_CITY = 3;

afterEach(function () {
    unset($GLOBALS['vorgio_wc_test_tax_enabled']);
});

/**
 * An order taxed with the standard (19 %) and reduced (7 %) German rates,
 * each recorded on a tax item as WooCommerce stores it.
 *
 * @param  array<int, WC_OrderItemStub>  $lineItems
 * @param  array<int, WC_OrderItemStub>  $shippingItems
 * @param  array<int, WC_OrderItemStub>  $feeItems
 */
function vorgio_test_rate_order(array $lineItems, array $shippingItems = [], array $feeItems = []): WC_OrderStub
{
    return new WC_OrderStub(
        id: 300,
        lineItems: $lineItems,
        shippingItems: $shippingItems,
        feeItems: $feeItems,
        taxItems: [
            new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_19, ratePercent: 19.0),
            new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_7, ratePercent: 7.0),
            new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_CITY, ratePercent: 1.5),
        ],
    );
}

it('takes the rate of an order taxed at 19 %', function () {
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBe(19.0);
});

it('takes the rate of an order taxed at 7 %', function () {
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
        new WC_OrderItemStub(subtotal: 5.0, total: 5.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '0.35'], 'subtotal' => [VORGIO_TEST_RATE_7 => '0.35']]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBe(7.0);
});

it('returns 0 for an order without any tax lines', function () {
    $order = new WC_OrderStub(
        id: 301,
        lineItems: [new WC_OrderItemStub(subtotal: 10.0, total: 10.0)],
        shippingItems: [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99)],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBe(0.0);
});

it('counts taxed shipping and taxed fees at their own rate', function () {
    $order = vorgio_test_rate_order(
        [new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']])],
        [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99, taxes: ['total' => [VORGIO_TEST_RATE_19 => '0.9481']])],
        [new WC_FeeItemStub(name: 'Gift wrap', total: 2.5, taxes: ['total' => [VORGIO_TEST_RATE_19 => '0.475']])],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBe(19.0);
});

it('reads products by their pre-discount taxes, so a 100 % coupon keeps the rate', function () {
    // The coupon brings the line total and its total tax to 0; the invoice
    // still lists the subtotal (and a discount position) at 7 %.
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 20.0, total: 0.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '0'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBe(7.0);
});

it('takes the rate of an order whose prices were entered including tax', function () {
    // 11,90 € gross at 19 %: WooCommerce stores 10,00 net plus 1,90 tax.
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
        new WC_OrderItemStub(subtotal: 8.4034, total: 8.4034, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.5966'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.5966']]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBe(19.0);
});

it('ignores lines whose amount is zero', function () {
    $order = vorgio_test_rate_order(
        [
            new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
            new WC_OrderItemStub(name: 'Free sample', subtotal: 0.0, total: 0.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '0'], 'subtotal' => [VORGIO_TEST_RATE_7 => '0']]),
        ],
        [new WC_ShippingItemStub(name: 'Free shipping', total: 0.0)],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBe(19.0);
});

it('takes the highest rate of an order taxed at 7 % and 19 %, in either order', function () {
    $standard = new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]);
    $reduced = new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]);

    expect(OrderTaxRate::forOrder(vorgio_test_rate_order([$standard, $reduced]), []))->toBe(19.0)
        ->and(OrderTaxRate::forOrder(vorgio_test_rate_order([$reduced, $standard]), []))->toBe(19.0);
});

it('takes the item rate for a 19 % item with untaxed shipping', function () {
    $order = vorgio_test_rate_order(
        [new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']])],
        [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99)],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBe(19.0);
});

/**
 * A 19 % item of 10,00 €, a 7 % item of 20,00 € and one fee.
 *
 * @param  array<int, string>  $feeTaxes  Rate id => tax amount.
 */
function vorgio_test_mixed_order_with_fee(float $feeTotal, array $feeTaxes): WC_OrderStub
{
    return vorgio_test_rate_order(
        [
            new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
            new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
        ],
        feeItems: [new WC_FeeItemStub(name: 'Fee', total: $feeTotal, taxes: ['total' => $feeTaxes])],
    );
}

it('judges a fee on an order with several rates by what one position can show', function (float $feeTotal, array $feeTaxes, ?float $expected) {
    expect(OrderTaxRate::forOrder(vorgio_test_mixed_order_with_fee($feeTotal, $feeTaxes), []))->toBe($expected);
})->with([
    'fully taxed fee' => [2.0, [VORGIO_TEST_RATE_7 => '0.14'], 19.0],
    'deduction fully taxed at one rate' => [-5.0, [VORGIO_TEST_RATE_19 => '-0.95'], 19.0],
    'deduction down to nothing at its rate' => [-10.0, [VORGIO_TEST_RATE_19 => '-1.9'], 19.0],
    'deduction above what its rate charges' => [-10.01, [VORGIO_TEST_RATE_19 => '-1.9'], null],
    'untaxed deduction without untaxed goods' => [-5.0, [], null],
    'deduction WooCommerce spread over both rates' => [-3.0, [VORGIO_TEST_RATE_19 => '-0.19', VORGIO_TEST_RATE_7 => '-0.14'], null],
    'deduction taxed only for a share' => [-5.0, [VORGIO_TEST_RATE_19 => '-0.4'], null],
]);

it('counts what coupons take off against the net sum of a rate', function () {
    // 10,00 € at 19 %, 5,00 € off by coupon, and a 6,00 € deduction at 19 %: −1,00 € at 19 %.
    $order = vorgio_test_rate_order(
        [
            new WC_OrderItemStub(subtotal: 10.0, total: 5.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '0.95'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
            new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
        ],
        feeItems: [new WC_FeeItemStub(name: 'Voucher', total: -6.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '-1.14']])],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('refuses a rate with more than two decimals only next to another rate', function () {
    $line = static fn (int $rateId, string $tax): WC_OrderItemStub => new WC_OrderItemStub(
        subtotal: 10.0,
        total: 10.0,
        taxes: ['total' => [$rateId => $tax], 'subtotal' => [$rateId => $tax]],
    );
    $taxItems = [new WC_TaxItemStub(rateId: 8, ratePercent: 8.875), new WC_TaxItemStub(rateId: 9, ratePercent: 5.55)];

    expect(OrderTaxRate::forOrder(new WC_OrderStub(id: 304, lineItems: [$line(8, '0.8875')], taxItems: $taxItems), []))->toBe(8.875)
        ->and(OrderTaxRate::forOrder(new WC_OrderStub(id: 305, lineItems: [$line(8, '0.8875'), $line(9, '0.555')], taxItems: $taxItems), []))->toBeNull()
        ->and(OrderTaxRate::forOrder(new WC_OrderStub(id: 306, lineItems: [$line(9, '0.555'), new WC_OrderItemStub(subtotal: 1.0, total: 1.0)], taxItems: $taxItems), []))->toBe(5.55);
});

it('rounds the VAT of an invoice once per rate', function () {
    // 0,13 € and 0,13 € at 19 %: 0,0494 → 5 cents together, 2 + 2 on their own; 0,20 € at 7 % → 1 cent.
    $positions = [
        ['amount_cents' => 13],
        ['amount_cents' => 20, 'tax_rate' => 7.0],
        ['amount_cents' => 13, 'tax_rate' => 19],
        ['amount_cents' => 100, 'tax_rate' => 0.0],
    ];

    expect(OrderTaxRate::invoiceTotalCents($positions, 19.0))->toBe(146 + 5 + 1);
});

it('finds no rate for a line taxed with two rate ids', function () {
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: [
            'total' => [VORGIO_TEST_RATE_19 => '1.9', VORGIO_TEST_RATE_CITY => '0.15'],
            'subtotal' => [VORGIO_TEST_RATE_19 => '1.9', VORGIO_TEST_RATE_CITY => '0.15'],
        ]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('finds no rate when the order records no percent for a line\'s rate', function () {
    // Orders taxed before WooCommerce 3.7 have tax items without a percent.
    $order = new WC_OrderStub(
        id: 302,
        lineItems: [new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']])],
        taxItems: [new WC_TaxItemStub(rateId: VORGIO_TEST_RATE_19, ratePercent: null)],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('takes the configured rate while WooCommerce taxes are off, whatever the order records', function () {
    $GLOBALS['vorgio_wc_test_tax_enabled'] = false;
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
        new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
    ]);

    expect(OrderTaxRate::forOrder($order, ['tax_rate' => '7']))->toBe(7.0)
        ->and(OrderTaxRate::forOrder($order, ['tax_rate' => '0']))->toBe(0.0);
});

it('never reads the setting while WooCommerce taxes are on', function () {
    $order = new WC_OrderStub(id: 303, lineItems: [new WC_OrderItemStub(subtotal: 10.0, total: 10.0)]);

    expect(OrderTaxRate::forOrder($order, ['tax_rate' => '19']))->toBe(0.0);
});

it('falls back to 19 % when the setting holds no percent from 0 to 100', function (array $settings, float $expected) {
    expect(OrderTaxRate::fallback($settings))->toBe($expected);
})->with([
    'not set' => [[], 19.0],
    'empty' => [['tax_rate' => ''], 19.0],
    'not a number' => [['tax_rate' => 'abc'], 19.0],
    'negative' => [['tax_rate' => '-100'], 19.0],
    'over 100' => [['tax_rate' => '150'], 19.0],
    'full 100' => [['tax_rate' => '100'], 100.0],
    'decimal' => [['tax_rate' => '7.7'], 7.7],
    'zero' => [['tax_rate' => '0'], 0.0],
]);

describe('forCart', function () {
    beforeEach(function () {
        $GLOBALS['vorgio_wc_test_tax_rates'] = [
            VORGIO_TEST_RATE_19 => 19.0,
            VORGIO_TEST_RATE_7 => 7.0,
            VORGIO_TEST_RATE_CITY => 1.5,
        ];
    });

    it('takes the rate of a cart whose products, shipping and fees are all taxed at 19 %', function () {
        $cart = new WC_Cart(
            items: [
                'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9]),
                'b' => vorgio_test_cart_item(5.0, [VORGIO_TEST_RATE_19 => 0.95]),
            ],
            shippingTotal: 4.99,
            shippingTaxes: [VORGIO_TEST_RATE_19 => 0.9481],
            fees: [(object) ['total' => 2.5, 'tax_data' => [VORGIO_TEST_RATE_19 => 0.475]]],
        );

        expect(OrderTaxRate::forCart($cart, []))->toBe(19.0);
    });

    it('takes the rate of a cart taxed at 7 %', function () {
        $cart = new WC_Cart(items: ['a' => vorgio_test_cart_item(20.0, [VORGIO_TEST_RATE_7 => 1.4])]);

        expect(OrderTaxRate::forCart($cart, []))->toBe(7.0);
    });

    it('returns 0 for an empty cart and for one whose totals were never calculated', function () {
        expect(OrderTaxRate::forCart(new WC_Cart(), []))->toBe(0.0)
            ->and(OrderTaxRate::forCart(new WC_Cart(items: ['a' => ['quantity' => 1]]), []))->toBe(0.0);
    });

    it('ignores free shipping and zero-amount lines', function () {
        $cart = new WC_Cart(
            items: [
                'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_7 => 0.7]),
                'free' => vorgio_test_cart_item(0.0),
            ],
            shippingTotal: 0.0,
        );

        expect(OrderTaxRate::forCart($cart, []))->toBe(7.0);
    });

    it('takes the highest rate of a cart taxed at 7 % and 19 % with a coupon and untaxed shipping', function () {
        $cart = new WC_Cart(
            items: [
                'a' => vorgio_test_cart_item(20.0, [VORGIO_TEST_RATE_7 => 1.4], total: 18.0),
                'b' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9], total: 9.0),
            ],
            shippingTotal: 4.99,
        );

        expect(OrderTaxRate::forCart($cart, []))->toBe(19.0);
    });

    it('judges a deduction in a mixed cart like in its order', function (float $total, array $taxes, ?float $expected) {
        $cart = new WC_Cart(
            items: [
                'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9], total: 5.0),
                'b' => vorgio_test_cart_item(20.0, [VORGIO_TEST_RATE_7 => 1.4]),
            ],
            fees: [(object) ['total' => $total, 'tax_data' => $taxes]],
        );

        expect(OrderTaxRate::forCart($cart, []))->toBe($expected);
    })->with([
        'covered by its rate' => [-5.0, [VORGIO_TEST_RATE_19 => -0.95], 19.0],
        'more than its rate charges after the coupon' => [-6.0, [VORGIO_TEST_RATE_19 => -1.14], null],
        'spread over both rates' => [-3.0, [VORGIO_TEST_RATE_19 => -0.19, VORGIO_TEST_RATE_7 => -0.14], null],
    ]);

    it('finds no rate for a cart line taxed with two rate ids', function () {
        $cart = new WC_Cart(items: [
            'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9, VORGIO_TEST_RATE_CITY => 0.15]),
        ]);

        expect(OrderTaxRate::forCart($cart, []))->toBeNull();
    });

    it('takes the configured rate while WooCommerce taxes are off, whatever the cart computed', function () {
        $GLOBALS['vorgio_wc_test_tax_enabled'] = false;
        $cart = new WC_Cart(items: [
            'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9]),
            'b' => vorgio_test_cart_item(20.0, [VORGIO_TEST_RATE_7 => 1.4]),
        ]);

        expect(OrderTaxRate::forCart($cart, ['tax_rate' => '7']))->toBe(7.0);
    });
});
