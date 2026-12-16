# Vorgio for WooCommerce

Pay-by-invoice gateway for WooCommerce, backed by [Vorgio](https://vorgio.app).

When a customer picks **Pay by invoice (Vorgio)** at checkout, the plugin:

1. Calls the Vorgio API server-to-server to find-or-create the customer (keyed on the WC customer ID).
2. Issues a numbered invoice from the WC line items.
3. Emails the invoice to the customer in the configured language.
4. Moves the WC order to **on-hold** until Vorgio confirms send (and optionally payment) via webhooks.

The method is offered in both checkouts: the classic `[woocommerce_checkout]` shortcode and the Cart and Checkout blocks. Both place the order through the same gateway code, so the invoice, the one-invoice-per-order guarantee and the EUR and one-rate rules below are identical. In the block checkout the method shows the gateway's **Title** and **Description** settings.

Subscribe the Vorgio webhook endpoint (`https://your-shop.example/wp-json/vorgio/v1/webhook`) to all four events the plugin handles:

- `invoice.sent` — moves the order to the configured status when the fulfilment trigger is "On invoice sent"; otherwise adds an order note.
- `invoice.paid` — marks the order paid and moves it to the configured status, unless it is already `processing` or `completed`.
- `invoice.cancelled` — moves an order still `on-hold` or `pending` to `cancelled`; any other status only gets a private order note (no refund).
- `invoice.reminder_sent` — adds a private order note about the payment reminder, with its pay-by date when sent. Nothing else changes.

## Tax rates: one rate per order

A Vorgio invoice carries a single tax rate, so the plugin invoices an order only when all of it is taxed at one rate:

- **WooCommerce taxes on:** the invoice takes the rate from the order's own tax lines (19 %, 7 %, 0 %, …). A cart that mixes rates — products at 7 % and 19 %, or taxed products with untaxed shipping or fees — is not offered **Pay by invoice (Vorgio)** at checkout, and such an order placed another way (e.g. the pay-for-order page) is refused with an order note.
- **WooCommerce taxes off:** the setting **Fallback tax rate (%)** (default 19 %) is the rate, and the shop's prices are read as including tax at that rate.
- Before calling Vorgio, the plugin checks that the invoice total will equal the order total; an order that would differ by more than rounding is refused with an order note.
- **EUR only:** Vorgio issues invoices in EUR. A cart in another currency (e.g. one a currency switcher shows in USD) is not offered **Pay by invoice (Vorgio)**, and an order in another currency is refused with an order note.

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

### Local WordPress

A Docker stack runs WordPress + WooCommerce with this checkout as the plugin:

```bash
bin/wp-env.sh up        # boot and provision (safe to re-run)
bin/wp-env.sh wp …      # WP-CLI, e.g. bin/wp-env.sh wp plugin list
bin/wp-env.sh logs      # follow wp-content/debug.log
bin/wp-env.sh down      # stop, keep data (reset: wipe it)
```

Shop at <http://localhost:8080>, admin at <http://localhost:8080/wp-admin> (`admin` / `password`). The script installs WooCommerce, sets up a German EUR store with the test product `VORGIO-TEST-1` and a classic-checkout page next to the block checkout, and enables the gateway.

To place orders, put a **test-mode** API token from a local Vorgio app (preset "Shop-Checkout") into `.env` as `VORGIO_WC_API_TOKEN=…` and run `bin/wp-env.sh gateway`. The gateway talks to `http://host.docker.internal:8000` (override with `VORGIO_WC_BASE_URL`), so run the app with `php artisan serve`. `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up` runs the scoped build from `composer build` instead of the source tree.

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
  Blocks/PaymentMethodType.php
  Support/Logger.php
  Support/SdkFactory.php
assets/js/blocks-checkout.js Block-checkout payment method script (no build step)
tests/Unit/                  Pest unit tests
build/                       Scoper config + build scripts
```

## License

GPL-2.0-or-later.
