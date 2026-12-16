# Plan: vorgio-for-woocommerce: support the block-based checkout

- **Issue:** `01a2644f-69f8-72ed-87f8-d5aea884f97f`
- **Type:** feature
- **Plan written:** 2026-12-16

## Context

New WooCommerce shops use the Cart and Checkout blocks, which list only payment
methods that register a blocks integration; today the plugin has none, so "Pay by
invoice (Vorgio)" is missing there. The issue asks for an
`AbstractPaymentMethodType` integration with a small build-free script, the
`cart_checkout_blocks` compatibility declaration, invoice creation for Store API
orders, and the asset directory in the release ZIP. The invoice part already holds:
an earlier issue moved the Vorgio call into `Gateway::process_payment()`
(`src/Gateway.php:183`), which the Store API calls too, and removed the
`woocommerce_checkout_order_processed` hook; the plan pins that with tests instead
of re-implementing it. The new PHP class extends a namespaced WooCommerce class,
which PHP-Scoper would prefix today, so the build config comes first.

## Design decisions

**D1 — Invoice creation stays in `process_payment()`; no Store API hook.** It is already the single entry point for both checkouts; a second hook could only add a second call.

**D2 — `exclude-namespaces` gains `Automattic\WooCommerce`, and the scoper test learns namespaced foreign references.** The existing test checks global classes only, so it cannot see the new parent class being scoped.

**D3 — The integration is active when the gateway is enabled and has a token; per-cart availability stays in `Gateway::is_available()`.** The Store API lists only available gateways, so the EUR / one-rate rules carry over without JS logic.

**D4 — The script has no strings of its own and renders text, never HTML.** Title and description come from the settings (already translated server-side) through `wc.wcSettings`, are decoded with `wp.htmlEntities.decodeEntities` and rendered as text nodes; no `.pot` change.

**D5 — Payment method data sends `title`, `description`, `supports` only.** Never the token, webhook secret, base URL or any other setting.

## Acceptance criteria

- [ ] A payment method type extending `Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType` is registered on `woocommerce_blocks_payment_method_type_registration`, with a plain-JS script (`wc.wcBlocksRegistry.registerPaymentMethod`, `wc.wcSettings`) that shows the gateway's title and description.
- [ ] `FeaturesUtil::declare_compatibility('cart_checkout_blocks', …)` next to the `custom_order_tables` declaration in `vorgio-for-woocommerce.php`.
- [ ] The invoice is created for block-checkout orders too, exactly one per order (operation id guard), and a failure returns a failure result with the existing customer notice.
- [ ] `build/build.sh` copies the new asset directory into the ZIP.
- [ ] Unit tests for the single-call guarantee and the failure path; the manual check on a real shop stays in the release smoke test (`sdk-int-11`).

**Sibling inventory — where an invoice can be issued for an order** (`grep -rn "CheckoutHandler()\|->handle(\|checkouts()->create\|woocommerce_checkout_order_processed\|woocommerce_rest_checkout\|woocommerce_store_api" src`)

| call site | same rule? | handled in |
|---|---|---|
| `src/Gateway.php:185` `process_payment()` → `CheckoutHandler::handle()` | yes — the one entry point, classic + Store API + pay-for-order | Step 2 (tests) |
| `src/Checkout/CheckoutHandler.php:139,155` `checkouts()->create` | yes — under the stored operation id | existing tests; Step 2 asserts the same key |
| Store API / `woocommerce_checkout_order_processed` hooks | none registered | Step 2 pins their absence |

## Steps

<!-- Ladder: 1 Dependencies / build → 2 Behaviour → 3 Checkout UI → 4 Docs -->

### Step 1 — Keep WooCommerce's namespaced classes unscoped in the release build — ✅ done

- **Goal:** `scoper.inc.php` excludes the `Automattic\WooCommerce` namespace, and `ScoperConfigTest` fails for any namespaced class the source references outside `Vorgio\…` that no `exclude-namespaces` entry covers (D2).
- **Files:** `scoper.inc.php` — add `Automattic\\WooCommerce` to `exclude-namespaces`; `tests/Unit/ScoperConfigTest.php` — new test plus a sample-file case for namespaced references; `tests/Pest.php` — the helper that collects namespaced class references (next to `vorgio_test_global_class_references`).
- **Verify:** `vendor/bin/pest tests/Unit/ScoperConfigTest.php` — the new test fails without the exclusion and passes with it; `composer lint` clean.
- **Review hardest:** the helper must not count the plugin's own `Vorgio\WooCommerce\…` names or the SDK's `Vorgio\…` / `GuzzleHttp\…` / `Psr\…` names, which are meant to be scoped.
- **Risks:** an over-broad exclusion (e.g. `Automattic`) would leave a bundled package unscoped; none is bundled today.
- **Walkthrough:** none

### Step 2 — Register the block payment method type and declare block-checkout compatibility — ⬜ todo

- **Goal:** `src/Blocks/PaymentMethodType.php` (name `vorgio`) is registered from `Plugin::boot()` on `woocommerce_blocks_payment_method_type_registration`; `is_active()` follows D3, `get_payment_method_data()` follows D5, `get_payment_method_script_handles()` registers `assets/js/blocks-checkout.js` with its WP/WC dependencies; the bootstrap declares `cart_checkout_blocks`. Tests pin that the plugin hooks neither `woocommerce_checkout_order_processed` nor a Store API checkout action (D1), and that a second `process_payment()` for the same order sends the same `Idempotency-Key`, plus the failure result (extend the existing GatewayTest cases rather than duplicate).
- **Files:** `src/Blocks/PaymentMethodType.php` (new); `src/Plugin.php` — the hook; `vorgio-for-woocommerce.php` — the declaration; `tests/Stubs/wc-classes.php` — stubs for `AbstractPaymentMethodType` and the registry, in their WooCommerce namespace; `tests/Unit/BlocksPaymentMethodTypeTest.php` (new); `tests/Unit/GatewayTest.php`.
- **Verify:** `vendor/bin/pest tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/GatewayTest.php tests/Unit/ScoperConfigTest.php` — new tests pass, scoper test still green with the new class; `composer lint` clean.
- **Review hardest:** `get_payment_method_data()` — no token, secret or base URL reaches the browser, for any settings content.
- **Risks:** the registration callback must not load the class when WooCommerce Blocks is absent (old WC) — hook only fires when it exists, but the `class_exists` guard belongs in `boot()`; the script file only lands in Step 3, so the handle points at a file that does not exist yet (no walkthrough here).
- **Walkthrough:** none

### Step 3 — Show the gateway in the block checkout, ship the asset in the ZIP, document it — ⬜ todo

- **Goal:** `assets/js/blocks-checkout.js` registers the method with `wc.wcBlocksRegistry.registerPaymentMethod` (label = title, content = description, `canMakePayment` → true, D4); `build/build.sh` copies `assets/`; README.md and readme.txt (Description, FAQ, Changelog) say both checkouts are supported.
- **Files:** `assets/js/blocks-checkout.js` (new); `build/build.sh`; `README.md`; `readme.txt`.
- **Verify:** `bash build/build.sh && unzip -l dist/vorgio-for-woocommerce-0.1.0.zip | grep 'assets/js/blocks-checkout.js'` — the file is in the ZIP; `vendor/bin/pest tests/Unit/BlocksPaymentMethodTypeTest.php` still green; walkthrough below.
- **Review hardest:** no `dangerouslySetInnerHTML`/`RawHTML`: a merchant-entered description with `<script>` renders as text.
- **Risks:** a missing script dependency (`wp-element`, `wp-html-entities`) leaves the block checkout blank for every method, not only Vorgio — check the console in the walkthrough.
- **Walkthrough:** full (block checkout)

**Control inventory — block checkout** (from the Checkout block as rendered in the Docker shop; only the payment section and the submit path are touched)

| control | what its label promises | status |
|---|---|---|
| "Pay by invoice (Vorgio)" radio — label from the Title setting | selects invoice payment | touched |
| description under the radio — Description setting | tells the customer an invoice follows by email | touched |
| other payment method radios (e.g. bank transfer, cash on delivery) | select that method | untouched — to verify |
| "Place order" with Vorgio selected | order on-hold, invoice issued, order-received page | touched |
| "Place order" after a Vorgio failure | error notice "We could not issue your invoice…", stays on checkout | touched |
| method hidden for a USD or mixed-rate cart | not offered | untouched — to verify |
| "Return to cart" link | back to the cart | untouched — to verify |
| contact / address / shipping fields, order notes, coupon | unchanged | untouched — to verify |

The classic checkout is not changed (same `process_payment()`); it gets no walkthrough in this issue.
