<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Admin\OrderAdmin;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Gateway;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;

const ORDER_ADMIN_INVOICE_ID = '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b';
const ORDER_ADMIN_INVOICE_URL = 'https://vorgio.app/acme/invoices/0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b';
const ORDER_ADMIN_EMPTY_STATE = 'No invoice has been issued for this order yet.';

/**
 * @param  array<string, string>  $meta
 */
function vorgio_test_admin_order(array $meta, string $paymentMethod = Gateway::ID): WC_OrderStub
{
    $order = new WC_OrderStub(id: 700, paymentMethod: $paymentMethod);
    foreach ($meta as $key => $value) {
        $order->update_meta_data($key, $value);
    }

    return $order;
}

function vorgio_test_render_panel(WC_OrderStub $order): string
{
    ob_start();
    (new OrderAdmin())->render($order);

    return (string) ob_get_clean();
}

it('links to the stored invoice url in a new tab', function () {
    $html = vorgio_test_render_panel(vorgio_test_admin_order([
        CheckoutHandler::META_INVOICE_ID => ORDER_ADMIN_INVOICE_ID,
        CheckoutHandler::META_INVOICE_NUMBER => '2026-0042',
        CheckoutHandler::META_INVOICE_URL => ORDER_ADMIN_INVOICE_URL,
    ]));

    expect($html)->toContain('<a href="'.ORDER_ADMIN_INVOICE_URL.'" target="_blank" rel="noopener">View in Vorgio →</a>')
        ->and($html)->toContain('<strong>Number:</strong> 2026-0042')
        ->and($html)->not->toContain('ID:')
        ->and($html)->not->toContain(ORDER_ADMIN_EMPTY_STATE);
});

it('shows the invoice id without a link when no invoice url is stored, even with a base url configured', function () {
    vorgio_test_set_settings(['api_base_url' => 'https://vorgio.app']);

    $html = vorgio_test_render_panel(vorgio_test_admin_order([
        CheckoutHandler::META_INVOICE_ID => ORDER_ADMIN_INVOICE_ID,
    ]));

    expect($html)->toContain('<strong>ID:</strong> '.ORDER_ADMIN_INVOICE_ID)
        ->and($html)->not->toContain('<a ')
        ->and($html)->not->toContain('View in Vorgio')
        ->and($html)->not->toContain(ORDER_ADMIN_EMPTY_STATE);
});

it('shows the stored checkout error and no empty state', function () {
    $html = vorgio_test_render_panel(vorgio_test_admin_order([
        CheckoutHandler::META_CHECKOUT_ERROR => 'Vorgio API token is not configured.',
    ]));

    expect($html)->toContain('<strong>Checkout failed:</strong><br>Vorgio API token is not configured.')
        ->and($html)->not->toContain('View in Vorgio')
        ->and($html)->not->toContain(ORDER_ADMIN_EMPTY_STATE);
});

it('shows the empty state when number, id and error are all empty', function () {
    $html = vorgio_test_render_panel(vorgio_test_admin_order([]));

    expect($html)->toContain('<h4 style="margin: 0 0 0.5em;">Vorgio invoice</h4>')
        ->and($html)->toContain(ORDER_ADMIN_EMPTY_STATE)
        ->and($html)->not->toContain('Number:')
        ->and($html)->not->toContain('ID:')
        ->and($html)->not->toContain('Checkout failed:')
        ->and($html)->not->toContain('View in Vorgio');
});

it('renders nothing for an order paid with another payment method', function () {
    $html = vorgio_test_render_panel(vorgio_test_admin_order([
        CheckoutHandler::META_INVOICE_ID => ORDER_ADMIN_INVOICE_ID,
        CheckoutHandler::META_INVOICE_URL => ORDER_ADMIN_INVOICE_URL,
    ], paymentMethod: 'bacs'));

    expect($html)->toBe('');
});
