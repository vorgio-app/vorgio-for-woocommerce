<?php

declare(strict_types=1);

use Vorgio\Util\Uuid;
use Vorgio\WooCommerce\Checkout\LineItemMapper;
use Vorgio\WooCommerce\Checkout\PayloadBuilder;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_ShippingItemStub;
use Vorgio\WooCommerce\Tests\Stubs\WC_TaxItemStub;

const VORGIO_TEST_PAYLOAD_OPERATION_ID = '0193f7b0-4e6f-7a81-8b9c-3d4e5f6a7b8c';

afterEach(function () {
    unset($GLOBALS['vorgio_wc_test_tax_enabled']);
});

/**
 * An order of one 10,00 € item, plus 4,99 € shipping, both taxed with rate
 * id 1 at `$percent`, whose total is what WooCommerce charges for it.
 */
function vorgio_test_taxed_payload_order(int $id, float $percent): WC_OrderStub
{
    $itemTax = round(10.0 * $percent / 100, 4);
    $shippingTax = round(4.99 * $percent / 100, 4);

    return new WC_OrderStub(
        id: $id,
        address1: 'X',
        postcode: '1',
        city: 'X',
        lineItems: [new WC_OrderItemStub(name: 'X', subtotal: 10.0, total: 10.0, taxes: ['total' => [1 => (string) $itemTax], 'subtotal' => [1 => (string) $itemTax]])],
        shippingItems: [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99, taxes: ['total' => [1 => (string) $shippingTax]])],
        total: round(10.0 + 4.99 + $itemTax + $shippingTax, 2),
        taxItems: [new WC_TaxItemStub(rateId: 1, ratePercent: $percent)],
    );
}

/**
 * The invoice total the app computes from a payload: one VAT over the net
 * sum (`Invoice::recomputeTotals()`), in cents.
 *
 * @param  array<string, mixed>  $payload
 */
function vorgio_test_invoice_total_cents(array $payload): int
{
    $net = array_sum(array_column($payload['invoice']['positions'], 'amount_cents'));

    return $net + (int) round($net * $payload['invoice']['tax_rate'] / 100);
}

it('builds external_id from the WC customer when logged in', function () {
    $order = new WC_OrderStub(
        id: 200,
        email: 'jane@example.test',
        firstName: 'Jane',
        lastName: 'Doe',
        address1: 'Main 1',
        postcode: '10115',
        city: 'Berlin',
        customerId: 42,
    );

    $payload = PayloadBuilder::build($order, ['tax_rate' => '19', 'due_offset_days' => '14'], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['client']['external_id'])->toBe('wc_customer_42');
});

it('falls back to wc_order_<id> for guest checkouts', function () {
    $order = new WC_OrderStub(
        id: 201,
        email: 'guest@example.test',
        firstName: 'Guest',
        lastName: 'Buyer',
        address1: 'Street 7',
        postcode: '20095',
        city: 'Hamburg',
        customerId: 0,
    );

    $payload = PayloadBuilder::build($order, [], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['client']['external_id'])->toBe('wc_order_201');
});

it('uses billing company as primary name and personal name as addition', function () {
    $order = new WC_OrderStub(
        id: 202,
        firstName: 'Alex',
        lastName: 'Schmidt',
        company: 'ACME GmbH',
        address1: 'Office 1',
        postcode: '50667',
        city: 'Köln',
    );

    $payload = PayloadBuilder::build($order, [], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['client']['name'])->toBe('ACME GmbH')
        ->and($payload['client']['name_addition'])->toBe('Alex Schmidt');
});

it('forwards required invoice fields plus checkout metadata', function () {
    $order = new WC_OrderStub(
        id: 203,
        email: 'a@b.com',
        firstName: 'A',
        lastName: 'B',
        address1: 'X 1',
        postcode: '10115',
        city: 'Berlin',
        currency: 'EUR',
        lineItems: [new WC_OrderItemStub(name: 'X', quantity: 1, subtotal: 10.0, total: 10.0)],
    );

    $payload = PayloadBuilder::build($order, [
        'due_offset_days' => '30',
        'email_subject_template' => 'Invoice {order_number}',
        'email_body_template' => 'Hello {customer_name}',
    ], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['invoice']['due_offset_days'])->toBe(30)
        ->and($payload['invoice']['positions'])->toHaveCount(1)
        ->and($payload['send']['subject'])->toBe('Invoice 203')
        ->and($payload['send']['body'])->toBe('Hello A B')
        ->and($payload['metadata'])->toMatchArray([
            'wc_order_id' => 203,
            'wc_order_number' => '203',
            'wc_currency' => 'EUR',
            'source' => 'vorgio-for-woocommerce',
        ]);
});

it('honours the configured default language when no order locale is present', function () {
    $order = new WC_OrderStub(id: 204, address1: 'X', postcode: '1', city: 'X');

    $payloadDe = PayloadBuilder::build($order, ['default_language' => 'de'], VORGIO_TEST_PAYLOAD_OPERATION_ID);
    $payloadEn = PayloadBuilder::build($order, ['default_language' => 'en'], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payloadDe['client']['language'])->toBe('de')
        ->and($payloadEn['client']['language'])->toBe('en');
});

it('fills invoice positions from the mapper with ids derived from the operation id', function () {
    $order = new WC_OrderStub(
        id: 205,
        address1: 'X',
        postcode: '1',
        city: 'X',
        lineItems: [new WC_OrderItemStub(name: 'X', quantity: 2, subtotal: 10.0, total: 10.0, id: 9, productId: 90)],
    );

    $payload = PayloadBuilder::build($order, [], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['invoice']['positions'])->toBe(LineItemMapper::map($order, VORGIO_TEST_PAYLOAD_OPERATION_ID))
        ->and($payload['invoice']['positions'][0]['id'])
        ->toBe(Uuid::v5(Uuid::NAMESPACE_VORGIO_OP, VORGIO_TEST_PAYLOAD_OPERATION_ID.':product:90:0:1'))
        ->and($payload['invoice']['positions'][0]['amount_cents'])->toBe(1000);
});

it('sends the order\'s own tax rate as invoice tax rate and client VAT, whatever the setting', function (float $percent) {
    $order = vorgio_test_taxed_payload_order(206, $percent);

    $payload = PayloadBuilder::build($order, ['tax_rate' => '12'], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['invoice']['tax_rate'])->toBe($percent)
        ->and($payload['client']['vat'])->toBe($percent)
        ->and(vorgio_test_invoice_total_cents($payload))->toBe((int) round($order->get_total() * 100));
})->with([
    '19 %' => [19.0],
    '7 %' => [7.0],
]);

it('sends 0 for an order without tax lines', function () {
    $order = new WC_OrderStub(
        id: 207,
        address1: 'X',
        postcode: '1',
        city: 'X',
        lineItems: [new WC_OrderItemStub(name: 'X', subtotal: 10.0, total: 10.0)],
        total: 10.0,
    );

    $payload = PayloadBuilder::build($order, ['tax_rate' => '19'], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['invoice']['tax_rate'])->toBe(0.0)
        ->and($payload['client']['vat'])->toBe(0.0)
        ->and(vorgio_test_invoice_total_cents($payload))->toBe(1000);
});

it('keeps the configured rate while WooCommerce taxes are off', function () {
    $GLOBALS['vorgio_wc_test_tax_enabled'] = false;
    $order = vorgio_test_taxed_payload_order(208, 19.0);

    $payload = PayloadBuilder::build($order, ['tax_rate' => '7'], VORGIO_TEST_PAYLOAD_OPERATION_ID);

    expect($payload['invoice']['tax_rate'])->toBe(7.0)
        ->and($payload['client']['vat'])->toBe(7.0);
});

it('refuses to build a payload for an order with no single tax rate', function () {
    $order = new WC_OrderStub(
        id: 209,
        lineItems: [new WC_OrderItemStub(name: 'X', subtotal: 10.0, total: 10.0, taxes: ['total' => [1 => '1.9'], 'subtotal' => [1 => '1.9']])],
        shippingItems: [new WC_ShippingItemStub(name: 'Flat rate', total: 4.99)],
        taxItems: [new WC_TaxItemStub(rateId: 1, ratePercent: 19.0)],
    );

    PayloadBuilder::build($order, ['tax_rate' => '19'], VORGIO_TEST_PAYLOAD_OPERATION_ID);
})->throws(DomainException::class, 'Order 209 has no single tax rate one invoice can carry.');
