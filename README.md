# Vorgio for WooCommerce

Pay-by-invoice gateway for WooCommerce, backed by [Vorgio](https://vorgio.app).

When a customer picks **Pay by invoice (Vorgio)** at checkout, the plugin:

1. Calls the Vorgio API server-to-server to find-or-create the customer (keyed on the WC customer ID).
2. Issues a numbered invoice from the WC line items.
3. Emails the invoice to the customer in the configured language.
4. Moves the WC order to **on-hold** until Vorgio confirms send (and optionally payment) via webhooks.

The method is offered in both checkouts: the classic `[woocommerce_checkout]` shortcode and the Cart and Checkout blocks. Both place the order through the same gateway code, so the invoice, the one-invoice-per-order guarantee and the EUR and tax rules below are identical. In the block checkout the method shows the gateway's **Title** and **Description** settings.

Subscribe the Vorgio webhook endpoint (`https://your-shop.example/wp-json/vorgio/v1/webhook`) to all four events the plugin handles:

- `invoice.sent` — moves the order to the configured status when the fulfilment trigger is "On invoice sent"; otherwise adds an order note.
- `invoice.paid` — marks the order paid and moves it to the configured status, unless it is already `processing` or `completed`.
- `invoice.cancelled` — moves an order still `on-hold` or `pending` to `cancelled`; any other status only gets a private order note (no refund).
- `invoice.reminder_sent` — adds a private order note about the payment reminder, with its pay-by date when sent. Nothing else changes.

## Limits to know

- **Cancellations and refunds in WooCommerce do not reach Vorgio.** The gateway supports no refunds and hooks into no status change. Cancel the invoice in Vorgio; see "Cancel and refund" in the [handbook](https://vorgio.app/docs/integrations/payment-provider/10-woocommerce).
- **Plan limits show only at checkout.** Vorgio answers 402 when the team's plan is out of invoices or clients (Free: 5 invoices per month, 10 clients), and the order fails. Every guest order creates its own Vorgio client (`wc_order_<id>`).
- **Token and webhook secret** are stored unencrypted in the option `woocommerce_vorgio_settings`; `uninstall.php` deletes it.
- **Invoice language:** taken from the order meta `wp_user_locale` or `_locale`, which WooCommerce itself does not set; otherwise the setting "Default invoice language" applies. Email subject and body exist only once, for both languages.

## Tax rates

A Vorgio invoice carries a tax rate per position, and Vorgio computes the VAT once per rate:

- **WooCommerce taxes on:** the rates come from the order's own tax lines (19 %, 7 %, 0 %, …). Products, shipping and fees each keep their rate, and a coupon becomes one "Discount" position per rate it lowers. The invoice's own rate is the highest one in the order.
- **Not supported:** a line with several taxes at once (compound taxes), a rate the order records no percentage for and, on an order with several rates, a rate with more than two decimals or a negative fee that exceeds the items at its rate or that WooCommerce spreads over several rates. Such a cart is not offered **Pay by invoice (Vorgio)**, and such an order placed another way (e.g. the pay-for-order page) is refused with an order note.
- **WooCommerce taxes off:** the setting **Fallback tax rate (%)** (default 19 %) is the rate, and the shop's prices are read as including tax at that rate.
- Before calling Vorgio, the plugin checks that the invoice total will equal the order total; an order that would differ by more than rounding is refused with an order note.
- **Kleinunternehmer team:** Vorgio computes the invoice total itself, and for a team that charges no VAT (Kleinunternehmerregelung) it drops the VAT, so the invoice comes out lower than an order with tax. After the checkout the plugin compares the total of the returned invoice with the order total. On a difference the invoice stands (it is already on its way to the customer), the order stays on-hold, also after `invoice.sent`, and gets a private order note with both totals. For such a team, switch WooCommerce taxes off and set **Fallback tax rate (%)** to 0.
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

`composer build` fails instead of producing an incomplete ZIP when `LICENSE`, `readme.txt`, `uninstall.php` or a compiled translation (`languages/*.mo` for `de_DE`, `de_DE_formal`, `de_AT`, `de_CH` and `de_CH_informal`) is missing from the source tree or the finished ZIP.

### Translations

```bash
bin/i18n.sh             # extract strings into the .pot, merge them into the de_DE .po, write the copies, compile the .mo files
bin/i18n.sh --check     # change nothing; fail when anything in languages/ is stale or incomplete
```

German is written once, in formal "Sie", in `languages/vorgio-for-woocommerce-de_DE.po`. WordPress has no locale fallback, so the script writes a generated copy for every other German locale: `de_DE_formal`, `de_AT`, `de_CH` and `de_CH_informal` (the Swiss ones with "ss" instead of "ß"). Edit the `de_DE` file and run the script, never a copy. A string with placeholders needs a `/* translators: … */` comment on the line above the call (Plugin Check reports a missing one as an error). The script runs wp-cli's `i18n` commands with a pinned wp-cli version: a matching `wp` on `PATH`, otherwise a checksum-verified phar fetched into the gitignored `.cache/`.

### Plugin Check

Run the official [Plugin Check](https://wordpress.org/plugins/plugin-check/) against the built plugin, not the source tree, in the local shop below. Set `VORGIO_WC_PLUGIN_SRC` for every command, because `wp` runs in its own container that mounts the same folder:

```bash
composer build
export VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce
bin/wp-env.sh up
bin/wp-env.sh wp plugin install plugin-check --activate
bin/wp-env.sh wp plugin check vorgio-for-woocommerce
```

It must report no errors, and no warnings except the two accepted ones named in [Releasing to wordpress.org](#releasing-to-wordpressorg). Fix a finding in `src/` and rebuild; never edit `build/output/` or `dist/`.

### CI and releases

`.github/workflows/ci.yml` runs on every push to `main` and every pull request against it: `composer test` on PHP 8.2, 8.3, 8.4 and 8.5, `composer stan`, `composer lint`, `bin/i18n.sh --check`, and `composer build`, whose ZIP is uploaded as the workflow artifact `vorgio-for-woocommerce-zip`. The `e2e` job installs that ZIP in the Docker shop and runs the [end-to-end suite](#end-to-end-suite) against the stub; on a failure it uploads the Playwright report as `e2e-report`.

`.github/workflows/release.yml` runs only when a maintainer pushes a tag `v<version>`; it never creates a tag itself. It fails unless the tag matches the plugin header `Version`, `VORGIO_WC_VERSION` and the `Stable tag` in `readme.txt`. Then it runs the tests, builds the ZIP and attaches `vorgio-for-woocommerce-<version>.zip` to the GitHub release for that tag, with generated release notes.

`.github/workflows/wporg-deploy.yml` commits the same tag to the plugin's wordpress.org SVN: the same version check, tests and build, then the built plugin folder `dist/vorgio-for-woocommerce/` goes to `trunk/` and `tags/<version>/`, and `.wordpress-org/` to `assets/`. It stays off until the repository variable `WPORG_DEPLOY` is `true`: until then a tag push skips the job instead of failing it. See [Releasing to wordpress.org](#releasing-to-wordpressorg).

Before tagging, make these changes and merge them to `main`:

1. Bump the version in the three places `release.yml` checks: the `Version:` header and `VORGIO_WC_VERSION` in `vorgio-for-woocommerce.php`, and `Stable tag:` in `readme.txt`.
2. Move the entries under `## [Unreleased]` in `CHANGELOG.md` into `## [<version>] - <YYYY-MM-DD>`, dated with the day you push the tag, and give the `== Changelog ==` section of `readme.txt` the same entries under `= <version> =`. Its entries carry no date.
3. Run `bin/i18n.sh` and commit what it changes in `languages/`; `bin/i18n.sh --check` must pass.

Then run the [smoke test](#smoke-test-before-a-release) on the ZIP that `composer build` makes from that `main`, and push the tag once every scenario passes:

```bash
git tag v1.0.0 && git push origin v1.0.0
```

#### Smoke test before a release

The unit tests run against stubs; the smoke test proves the built ZIP in a real shop against the Vorgio API, in test mode.

1. Build the ZIP and install it in a fresh local shop (ZIP mode, see [Local WordPress](#local-wordpress)):

   ```bash
   composer build
   bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-<version>.zip bin/wp-env.sh up
   ```

2. Expose the webhook endpoint with a tunnel and keep it running: `cloudflared tunnel --url http://localhost:8080`.
3. In Vorgio on https://vorgio.app, switch the team to test mode, create a test-mode API token (preset "Shop checkout (one-shot)") and register `<tunnel URL>/wp-json/vorgio/v1/webhook` for `invoice.sent`, `invoice.paid`, `invoice.cancelled` and `invoice.reminder_sent`. Use a team that charges VAT: on a Kleinunternehmer team Vorgio drops the VAT, so no invoice total matches its order total.
4. Put the values into `.env` and write them into the gateway:

   ```bash
   VORGIO_WC_BASE_URL=https://vorgio.app
   VORGIO_WC_API_TOKEN=act_…
   VORGIO_WC_WEBHOOK_SECRET=…
   ```

   Then run `bin/wp-env.sh gateway`.

5. Walk through the scenarios in the browser (classic checkout at `/classic-checkout/`, block checkout at `/checkout/`) and record the results without customer data:

   - [ ] 1. Classic checkout as `customer`: order `on-hold`, invoice in Vorgio test mode with the order's total, mail in the mail history, `invoice.sent` moves the order per "Fulfilment trigger".
   - [ ] 2. Block checkout as a guest: the same, with the gateway's title and description shown.
   - [ ] 3. Mark the invoice paid in Vorgio: `invoice.paid` adds a note; with the trigger "On invoice paid" the order waits for it and only then moves on.
   - [ ] 4. With the trigger "On invoice paid", cancel the unpaid invoice of an `on-hold` order in Vorgio: order note, order `cancelled`.
   - [ ] 5. Wrong token: the customer sees a notice, the order is `failed`, no invoice in Vorgio.
   - [ ] 6. Reload or retry the same order: still one invoice per order.
   - [ ] 7. `VORGIO-TEST-7` alone: invoiced at 7 %. With `VORGIO-TEST-1` in the same cart (19 % + 7 %), a coupon and shipping, the gateway is offered in both checkouts and the invoice has the order's total, with the VAT per rate.
   - [ ] 8. Scenarios 1 and 2 again with `bin/wp-env.sh hpos off` (the "Vorgio invoice" panel shows on the legacy `post.php?post=<id>&action=edit` screen), then with `bin/wp-env.sh hpos on` and `bin/wp-env.sh lang en`: gateway texts, notices and order notes in English.
   - [ ] 9. Plugins screen: "Deactivate" keeps the settings; "Delete" removes `woocommerce_vorgio_settings` and the plugin files (`bin/wp-env.sh wp option get woocommerce_vorgio_settings` reports that it does not exist, `bin/wp-env.sh wp plugin is-installed vorgio-for-woocommerce` exits 1).

#### End-to-end suite

`tests/e2e/` automates the nine scenarios above with [Playwright](https://playwright.dev), one spec per scenario (`01-…` to `09-…`, run in that order), plus `00-webhook-signature.spec.ts`, which proves that the plugin accepts only correctly signed webhooks. It drives the shop in ZIP mode through both checkouts and the admin, and checks each scenario's outcome: order status, order notes, transaction id, and the invoices and checkout requests the backend received.

By default it runs against a stub of the Vorgio API (`tests/e2e/stub/server.mjs`, port `8099`, override with `E2E_STUB_PORT`). The stub answers `POST /api/v1/checkouts`, the invoice list and cancel the way the app does (`data` envelope, Bearer auth, the `Idempotency-Key` replay and conflict rules), refuses an `/api/v1` POST without an `Idempotency-Key` with `400` as the app does, and sends webhooks only when a spec asks for one. It signs them like the app does, with a webhook secret made up for each run, and the shop checks them with its real verification. No tunnel and no real token are needed:

```bash
npm ci && npx playwright install chromium
composer build
bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-<version>.zip bin/wp-env.sh up
npm run test:e2e
```

The suite changes the shop: it places orders, switches HPOS and the language back and forth (it ends on HPOS on and `en_US`), and deletes and reinstalls the plugin ZIP in scenario 9. At the end it runs `bin/wp-env.sh gateway`, so the gateway points at the backend in `.env` again. In `bin/wp-env.sh gateway`, a `VORGIO_WC_*` variable set in the environment takes precedence over its line in `.env`. That is how the suite points the gateway at the stub. Without Docker the specs are skipped, not failed.

`E2E_TARGET=vorgio npm run test:e2e` runs the same specs against the backend in `.env` (vorgio.app test mode, set up as in steps 2–4 above, with the tunnel running). Vorgio then sends the webhooks itself. Marking an invoice paid and cancelling it go through the API with the `.env` token, and a spec skips with a reason when the token lacks the ability to do so. Never run this mode in CI.

### Releasing to wordpress.org

The plugin is submitted to the wordpress.org plugin directory once; after approval, every release tag can also deploy to the plugin's SVN. Nothing here happens without the maintainer's go-ahead.

**Directory assets.** `.wordpress-org/` holds only finished files; the deploy replaces the SVN `assets/` folder with it, so a file deleted here disappears from the listing. The icon and banners are rendered from `tools/wporg-assets/icon.svg` and `tools/wporg-assets/banner.html` with `node tools/wporg-assets/render.mjs`. The four screenshots that `readme.txt` describes under `== Screenshots ==` come from the Docker shop against the API stub, in ZIP mode as for the [end-to-end suite](#end-to-end-suite): `npx playwright test --config=tools/wporg-screenshots/playwright.config.ts` (spec `tools/wporg-screenshots/screenshots.spec.ts`). Commit the changed files before the tag; an asset change reaches wordpress.org with the next deployed version.

**Submitting:**

1. Log in to wordpress.org as `vorgio`, the account named under `Contributors:` in `readme.txt`. wordpress.org accepts only real account names there, and the submitting account owns the plugin.
2. Submit the release ZIP of a tag from its GitHub release, never a local build. The `v1.0.0` ZIP predates the Plugin Check fixes and the `readme.txt` installation text, so with the maintainer's go-ahead release `1.0.1` first (the steps under [CI and releases](#ci-and-releases)) and submit `vorgio-for-woocommerce-1.0.1.zip`.
3. Run [Plugin Check](#plugin-check) on that ZIP in ZIP mode:

   ```bash
   bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=<path to the downloaded release ZIP> bin/wp-env.sh up
   bin/wp-env.sh wp plugin install plugin-check --activate
   bin/wp-env.sh wp plugin check vorgio-for-woocommerce
   ```

   It must report no errors and only these two warnings: `PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound` in `src/Plugin.php` and `vorgio-for-woocommerce.php`. Both are accepted: these calls register the plugin's own `languages/` folder, so the bundled German translations load. Without them a shop shows English until translate.wordpress.org has German language packs, and a ZIP install never gets German. Name this in the reply if the review asks about it.
4. Upload the ZIP at https://wordpress.org/plugins/developers/add/ and check the slug in the confirmation mail: it must be `vorgio-for-woocommerce`, the slug the deploy workflow uses.
5. Answer the review mails from the `vorgio` account's address. Release each fix as a normal `1.0.x` tag and send its release ZIP as the mail asks. `WPORG_DEPLOY` stays unset during the review, so these tags only create GitHub releases.

**After approval:** wordpress.org opens the SVN repository `https://plugins.svn.wordpress.org/vorgio-for-woocommerce/`.

1. In the GitHub repository under **Settings → Secrets and variables → Actions**, add the secrets `SVN_USERNAME` (`vorgio`) and `SVN_PASSWORD` (the SVN password set in the `vorgio` profile on wordpress.org), and the variable `WPORG_DEPLOY` with the value `true`.
2. Under **Actions → Deploy to wordpress.org → Run workflow**, pick the approved tag and keep `dry_run` on. The log lists the files staged for `trunk/`, `tags/<version>/` and `assets/` without committing them.
3. Run it again on the same tag with `dry_run` off. That is the first deploy; the tag already exists, so pushing it again would not start the workflow.

From then on, pushing a tag `v<version>` runs `release.yml` and `wporg-deploy.yml`. A version already under `tags/` in SVN is left alone, and setting `WPORG_DEPLOY` to anything but `true` switches the deploy off again.

### Local WordPress

A Docker stack runs WordPress + WooCommerce with this checkout as the plugin:

```bash
bin/wp-env.sh up        # boot and provision (safe to re-run)
bin/wp-env.sh wp …      # WP-CLI, e.g. bin/wp-env.sh wp plugin list
bin/wp-env.sh logs      # follow wp-content/debug.log
bin/wp-env.sh down      # stop, keep data (reset: wipe it)
bin/wp-env.sh hpos on   # order storage: on = HPOS, off = posts
bin/wp-env.sh lang en   # site language: de = de_DE, en = en_US
```

Shop at <http://localhost:8080>, admin at <http://localhost:8080/wp-admin> (`admin` / `password`). The script installs WooCommerce, sets up a German EUR store with the test product `VORGIO-TEST-1` and a classic-checkout page next to the block checkout, and enables the gateway.

To place orders, put a **test-mode** API token from a local Vorgio app (preset "Shop checkout (one-shot)") into `.env` as `VORGIO_WC_API_TOKEN=…` and run `bin/wp-env.sh gateway`. The gateway talks to `http://host.docker.internal:8000` (override with `VORGIO_WC_BASE_URL`), so run the app with `php artisan serve`. `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up` runs the scoped build from `composer build` instead of the source tree.

For the end-to-end smoke test, ZIP mode installs a plugin ZIP with WP-CLI, the way a shop owner would, and adds the smoke-test fixtures: a customer account (`customer` / `password`), taxes on with DE 19 % and 7 % rates, and the 7 % product `VORGIO-TEST-7`. The mode lasts until the next `reset`, so later commands need no variable:

```bash
bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up
```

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
