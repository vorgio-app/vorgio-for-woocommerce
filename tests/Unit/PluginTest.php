<?php

declare(strict_types=1);

use Vorgio\WooCommerce\Plugin;

if (! defined('VORGIO_WC_PLUGIN_FILE')) {
    define('VORGIO_WC_PLUGIN_FILE', '/var/www/html/wp-content/plugins/vorgio-for-woocommerce/vorgio-for-woocommerce.php');
}

it('loads the text domain from the bundled languages folder on init', function () {
    (new Plugin())->boot();

    expect($GLOBALS['vorgio_wc_test_textdomains'])->toBe([]);

    do_action('init');

    expect($GLOBALS['vorgio_wc_test_textdomains'])->toBe([
        ['domain' => 'vorgio-for-woocommerce', 'path' => 'vorgio-for-woocommerce/languages'],
    ]);
});

it('translates nothing while booting on plugins_loaded, before init', function () {
    (new Plugin())->boot();

    expect($GLOBALS['vorgio_wc_test_translated'])->toBe([]);
});
