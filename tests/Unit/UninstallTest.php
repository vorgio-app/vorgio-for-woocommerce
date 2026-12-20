<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    define('WP_UNINSTALL_PLUGIN', 'vorgio-for-woocommerce/vorgio-for-woocommerce.php');
}

it('deletes the gateway settings and no option the plugin never writes', function () {
    vorgio_test_set_settings(['enabled' => 'yes', 'api_token' => 'act_test']);
    // Not the plugin's: no code writes it, so uninstalling must not touch it.
    update_option('vorgio_wc_db_version', 'kept');

    (static function (): void {
        require dirname(__DIR__, 2).'/uninstall.php';
    })();

    expect($GLOBALS['vorgio_wc_test_options'])->toBe(['vorgio_wc_db_version' => 'kept']);
});
