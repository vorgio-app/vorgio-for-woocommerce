<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

/**
 * PHP-Scoper config.
 *
 * The plugin's own classes live under `Vorgio\WooCommerce\…` and are NOT
 * scoped — they're the public surface, addressed by WC core via the
 * `woocommerce_payment_gateways` filter.
 *
 * Bundled vendor namespaces (the SDK's `Vorgio\…` plus Guzzle / PSR-7 /
 * PSR-18) get prefixed under `Vorgio\WooCommerce\Vendor\…`. WordPress
 * sites with a competing plugin that bundles a different vorgio-php
 * version will end up with two non-conflicting class trees.
 */
return [
    'prefix' => 'Vorgio\\WooCommerce\\Vendor',

    'finders' => [
        // Plugin source — namespace declarations stay (excluded below) but
        // `use Vorgio\…` imports get rewritten to point at the scoped SDK.
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('*.php')
            ->in('src'),

        // The SDK minus its Laravel integration (`src/Laravel`): the plugin
        // never loads it, and it references `Illuminate\…` classes that a
        // WordPress site does not have.
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('*.php')
            ->notPath('#^Laravel/#')
            ->in('vendor/vorgio-app/vorgio-php/src'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('*.php')
            ->in('vendor/guzzlehttp'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('*.php')
            ->in('vendor/psr'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('*.php')
            ->name('LICENSE*')
            ->name('composer.json')
            ->in('vendor/composer'),
    ],

    // Plugin code stays in the original namespace; only `vendor/` is scoped.
    // WooCommerce's own namespaced classes (e.g. the blocks payment API) are
    // loaded by WooCommerce at runtime, never bundled: a prefixed reference
    // to one of them names a class nobody defines.
    'exclude-namespaces' => [
        'Vorgio\\WooCommerce',
        'Automattic\\WooCommerce',
    ],

    // Don't scope class symbols loaded by WordPress core / WC at runtime.
    'exclude-classes' => [
        'WC_Payment_Gateway',
        'WC_Cart',
        'WC_Order',
        'WC_Order_Item_Product',
        'WC_Order_Item_Shipping',
        'WC_Order_Item_Fee',
        'WC_Order_Item_Tax',
        'WC_Tax',
        '/^WP_/',
    ],

    // Global WordPress / WooCommerce / Action Scheduler functions. A call or
    // a `function_exists()` check left out here is rewritten to the prefixed
    // name, which no plugin defines. The pattern is case-sensitive: `wc` does
    // not cover `WC()`, so that one is listed by its exact name.
    'exclude-functions' => [
        '/^(as_|get_bloginfo$|wp|wc|do_action|apply_filters|add_action|add_filter|esc_|__|_e|_x|register_|sanitize_|get_option|update_option|delete_option|plugin_dir_|home_url|admin_url|wp_die|current_user_can|wp_send_json|wp_nonce_|wp_verify_)/',
        'WC',
        'get_woocommerce_currency',
        'is_checkout_pay_page',
        'load_plugin_textdomain',
        'plugin_basename',
    ],

    'exclude-constants' => [
        'ABSPATH',
        'WPINC',
        'VORGIO_WC_VERSION',
        'VORGIO_WC_PLUGIN_FILE',
        'VORGIO_WC_PLUGIN_DIR',
        'VORGIO_WC_PLUGIN_URL',
    ],
];
