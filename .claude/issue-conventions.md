# Issue conventions

## Non-negotiables

<!-- vorgio-for-woocommerce: the WordPress plugin "Vorgio for WooCommerce", a
     pay-by-invoice gateway on top of the Vorgio API. Authoritative detail:
     README.md, readme.txt. Issues are filed in the Snagio project "Vorgio" (shared
     with the app and the other packages); an issue for this repo names
     `vorgio-for-woocommerce` in its title. -->

- **Server contract.** The Vorgio app (`../vorgio-app`, `/api/v1`) is the source of
  truth. Responses are wrapped in `data` (`POST /v1/checkouts` →
  `data.invoice`, `data.mail_event_id`); webhooks are `{id, type, created_at, data:
  {invoice}, metadata}`. Never assume a field the server does not send; check the
  API Resource or the SDK (`../vorgio-php`) first.
- **One order, one invoice.** Every Vorgio call for an order carries the UUIDv7
  operation id stored in order meta `_vorgio_operation_id`; hook re-fires, reloads
  and retries must replay, never create a second invoice. Webhook handlers are
  idempotent: a delivery repeated must not change the order twice.
- **A wrong invoice is worse than none.** Amounts are integer cents; the invoice
  total must equal the WooCommerce order total. An order the plugin cannot represent
  correctly is refused with a clear order note.
- **Secrets/PII.** The API token and webhook secret live only in the gateway
  settings (`woocommerce_vorgio_settings`), are rendered as password fields and
  never logged (`Support\Logger`), echoed or sent to the browser. Customer data goes
  to Vorgio only; logs carry ids, never names, addresses or emails.
- **Webhook endpoint** (`/wp-json/vorgio/v1/webhook`) accepts nothing without a
  valid signature (`Webhooks::constructEvent`, both secrets during rotation).
- **WordPress rules.** Escape on output (`esc_html`, `esc_attr`, `esc_url`),
  sanitize on input, nonces and capability checks on admin actions, every string
  through `__()` with text domain `vorgio-for-woocommerce`, no direct SQL, orders
  only through the `WC_Order` CRUD API (HPOS-safe, never post meta functions).
- **Scoped vendor.** The SDK and Guzzle are bundled under
  `Vorgio\WooCommerce\Vendor\…` by PHP-Scoper (`scoper.inc.php`, `composer build`).
  Never edit `build/output/` or `dist/`; change the source and rebuild. A change to
  dependencies needs the build and the classmap check to pass.
- **Default host is `https://vorgio.app`.** No placeholder hosts in code or docs.
- **Releases:** never tag, attach a ZIP or submit to wordpress.org without the
  maintainer's explicit go-ahead.

## Framework correctness

- `declare(strict_types=1);` in every PHP file; PHP 8.2 is the floor (no newer syntax).
- Hooks are registered in `Plugin::boot()`; classes expose `register()`. Nothing
  runs at file load except the bootstrap in `vorgio-for-woocommerce.php`.
- The gateway must work in the classic and the block-based checkout and with HPOS on
  and off; compatibility is declared via `FeaturesUtil::declare_compatibility`.
- Use WooCommerce APIs (`wc_get_order`, `$order->update_status`, `payment_complete`,
  `wc_add_notice`) rather than re-implementing them.

## UI / template rules

- UI exists only as WooCommerce settings fields (`Gateway::init_form_fields()`), the
  order admin panel (`Admin\OrderAdmin`) and the block-checkout payment method
  script. Texts are translated in `languages/` (German: formal "Sie"); a new or
  changed string updates the `.pot` and `de_DE` files.
- Behaviour is proven by unit tests against `tests/Stubs`; a step that changes one of
  the surfaces below also gets its walkthrough in the local Docker shop
  (`## UI walkthrough`). The release smoke test on a real shop stays separate.

## UI walkthrough

Protocol: `.claude/ui-walkthrough.md`. Host-specific inputs:

- **Browser tooling:** Playwright MCP (registered in `.mcp.json` as `playwright`):
  `mcp__playwright__browser_navigate` / `_click` / `_type` / `_fill_form` /
  `_snapshot` / `_evaluate` / `_console_messages` / `_press_key` / `_wait_for`.
  `browser_snapshot` is the default read. Snapshots land in `.playwright-mcp/`
  (gitignored).
- **Boot:** `bin/wp-env.sh up` — Docker (WordPress on PHP 8.2, MariaDB, WP-CLI),
  idempotent: installs WordPress and WooCommerce, configures a German EUR store,
  creates the product `VORGIO-TEST-1` (19,99 €), a classic-checkout page and the
  gateway settings from `.env` (`VORGIO_WC_API_TOKEN`, a **test-mode** token of the
  local app's team `studio-becker`; optional `VORGIO_WC_WEBHOOK_SECRET`,
  `VORGIO_WC_BASE_URL`). The plugin dir is this checkout, mounted read-only, so
  changes show on reload; `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce
  bin/wp-env.sh up` runs the scoped build instead. A checkout needs the local app:
  `php artisan serve` in `../vorgio-app` (reached from the container as
  `http://host.docker.internal:8000`); for an app-side change, check out the issue's
  app branch there and run `php artisan migrate:status` first. WP-CLI:
  `bin/wp-env.sh wp …`; PHP errors: `bin/wp-env.sh logs`. Stop the stack when done:
  `bin/wp-env.sh down` (keeps data; `reset` wipes it).
- **Base URL / login:** shop `http://localhost:8080`, admin
  `http://localhost:8080/wp-admin` as `admin` / `password`. The local app's invoices:
  `http://localhost:8000/studio-becker/invoices/…`, `dev@example.com` / `password`,
  switch the topbar mode to **Test** to see test-mode invoices.
- **Surfaces:**

  | surface | url | role | how to open |
  |---|---|---|---|
  | gateway settings | `/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio` | admin | routed; fields from `Gateway::init_form_fields()`, "Save changes" at the bottom; WooCommerce writes every field's default on save |
  | block checkout | `/checkout/` | guest | add `VORGIO-TEST-1` to the cart (`/?add-to-cart=<product id>`, id via `bin/wp-env.sh wp wc product list --user=admin --sku=VORGIO-TEST-1 --field=id`), then open; pick "Pay by invoice (Vorgio)" |
  | classic checkout | `/classic-checkout/` | guest | same cart, shortcode `[woocommerce_checkout]` |
  | order edit screen, "Vorgio invoice" panel | `/wp-admin/admin.php?page=wc-orders&action=edit&id=<order id>` (HPOS, the default) | admin | from WooCommerce → Orders; the panel (`Admin\OrderAdmin`) sits under the billing address, only on orders paid with the Vorgio gateway |

## Tests & hygiene

- New behaviour has a Pest test in `tests/Unit`, using the stubs in `tests/Stubs`
  (extend a stub rather than mocking around it) and the `vorgio_wc_sdk_client` filter
  to inject a mocked `VorgioClient`. Feed responses in the real API shape (with the
  `data` envelope).
- Scoped runs: `vendor/bin/pest tests/Unit/<File>Test.php` or `--filter='…'`.
- Format changed files: `composer format` (PHP-CS-Fixer); `composer lint` must be clean.

## Static analysis

- Command: `composer stan`
- Green: `[OK] No errors` (the first run after a stub update takes a few minutes; WordPress and
  WooCommerce symbols come from `php-stubs/*`, listed under `scanFiles` in `phpstan.neon.dist`)

## Full suite

- Command: `composer test`
- Green: `Tests: … passed`, no failures

## Step order

1. Dependencies / build — `composer.json`, `scoper.inc.php`, `build/` — `composer build`
2. Behaviour — `src/Checkout`, `src/Webhook`, `src/Gateway.php`, `src/Support` — `vendor/bin/pest tests/Unit/<File>Test.php`
3. Admin / checkout UI — `src/Admin`, block script, `languages/`
4. Docs — README.md, readme.txt, CHANGELOG.md

## Commit

- Stage: `all`

## Deploy tasks

- Deploy runs automatically: none — a plugin, released by tagging a version (ZIP on the GitHub release) and later via wordpress.org SVN
- Kinds: `auto` the deploy script runs it (say where) · `check` run a command and read its result first (dry runs) · `manual` only a person can do it
- Gate: none — `bash .claude/scripts/deploy-tasks.sh list` is read before every release

## Reconciliation steps (run when resolving an issue)

- Keep the version in step in three places: plugin header and `VORGIO_WC_VERSION`
  in `vorgio-for-woocommerce.php`, `Stable tag` in `readme.txt`.
- Add the change to the `== Changelog ==` of `readme.txt` (and CHANGELOG.md once it exists).
- Update README.md / readme.txt where behaviour or settings changed; the app's docs
  page `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md`
  must say the same (file an issue there rather than editing the app from here).
- Run `composer build` and check the ZIP loads its scoped autoloader.
