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

it('finds no single rate for an order taxed at 7 % and 19 %', function () {
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']]),
        new WC_OrderItemStub(subtotal: 20.0, total: 20.0, taxes: ['total' => [VORGIO_TEST_RATE_7 => '1.4'], 'subtotal' => [VORGIO_TEST_RATE_7 => '1.4']]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('finds no single rate for a 19 % item with untaxed shipping', function () {
    $order = vorgio_test_rate_order(
        [new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: ['total' => [VORGIO_TEST_RATE_19 => '1.9'], 'subtotal' => [VORGIO_TEST_RATE_19 => '1.9']])],
        [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99)],
    );

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('finds no single rate for a line taxed with two rate ids', function () {
    $order = vorgio_test_rate_order([
        new WC_OrderItemStub(subtotal: 10.0, total: 10.0, taxes: [
            'total' => [VORGIO_TEST_RATE_19 => '1.9', VORGIO_TEST_RATE_CITY => '0.15'],
            'subtotal' => [VORGIO_TEST_RATE_19 => '1.9', VORGIO_TEST_RATE_CITY => '0.15'],
        ]),
    ]);

    expect(OrderTaxRate::forOrder($order, []))->toBeNull();
});

it('finds no single rate when the order records no percent for a line\'s rate', function () {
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

    it('finds no single rate for a cart taxed at 7 % and 19 %', function () {
        $cart = new WC_Cart(items: [
            'a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9]),
            'b' => vorgio_test_cart_item(20.0, [VORGIO_TEST_RATE_7 => 1.4]),
        ]);

        expect(OrderTaxRate::forCart($cart, []))->toBeNull();
    });

    it('finds no single rate for 19 % products with untaxed shipping', function () {
        $cart = new WC_Cart(
            items: ['a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9])],
            shippingTotal: 4.99,
        );

        expect(OrderTaxRate::forCart($cart, []))->toBeNull();
    });

    it('finds no single rate for a 19 % cart with a 7 % fee', function () {
        $cart = new WC_Cart(
            items: ['a' => vorgio_test_cart_item(10.0, [VORGIO_TEST_RATE_19 => 1.9])],
            fees: [(object) ['total' => 2.0, 'tax_data' => [VORGIO_TEST_RATE_7 => 0.14]]],
        );

        expect(OrderTaxRate::forCart($cart, []))->toBeNull();
    });

    it('finds no single rate for a cart line taxed with two rate ids', function () {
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
