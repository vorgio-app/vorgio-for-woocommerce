# Vorgio for WooCommerce

Pay-by-invoice gateway for WooCommerce, backed by [Vorgio](https://app.vorgio.example).

When a customer picks **Pay by invoice (Vorgio)** at checkout, the plugin:

1. Calls the Vorgio API server-to-server to find-or-create the customer (keyed on the WC customer ID).
2. Issues a numbered invoice from the WC line items.
3. Emails the invoice to the customer in the configured language.
4. Moves the WC order to **on-hold** until Vorgio confirms send (and optionally payment) via webhooks.

## Development

```bash
composer install
composer test           # Pest unit tests
composer stan           # PHPStan
composer format         # PHP-CS-Fixer
composer build          # Produce dist/vorgio-for-woocommerce-<version>.zip with PHP-Scoped vendor
```

The plugin bundles the [`vorgio-app/vorgio-php`](https://github.com/vorgio-app/vorgio-php) SDK. To avoid namespace collisions with other plugins that may bundle a different SDK version, the `composer build` step runs **PHP-Scoper** to prefix all bundled vendor namespaces under `Vorgio\WooCommerce\Vendor\…` before packaging.

For local development the unscoped vendor is used. Scoping only happens at build time.

## Project layout

```
vorgio-for-woocommerce.php   Plugin bootstrap (WP entry point)
src/                         Plugin classes (namespace Vorgio\WooCommerce\…)
  Plugin.php                 Boot orchestrator
  Gateway.php                WC_Payment_Gateway implementation
  Checkout/CheckoutHandler.php
  Checkout/LineItemMapper.php
  Webhook/WebhookController.php
  Admin/OrderAdmin.php
  Support/Logger.php
  Support/SdkFactory.php
tests/Unit/                  Pest unit tests
build/                       Scoper config + build scripts
```

## License

GPL-2.0-or-later.
