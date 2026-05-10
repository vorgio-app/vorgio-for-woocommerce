<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;

uses()->beforeEach(function () {
    $GLOBALS['vorgio_wc_test_options'] = [];
    $GLOBALS['vorgio_wc_test_filters'] = [];
    $GLOBALS['vorgio_wc_test_actions'] = [];
    WC_OrderStub::resetRegistry();
})->in('Unit');

function vorgio_test_set_settings(array $settings): void
{
    $GLOBALS['vorgio_wc_test_options']['woocommerce_vorgio_settings'] = $settings;
}
