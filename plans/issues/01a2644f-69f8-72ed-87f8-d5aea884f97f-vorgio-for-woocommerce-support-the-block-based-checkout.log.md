# Work log — 01a2644f-69f8-72ed-87f8-d5aea884f97f-vorgio-for-woocommerce-support-the-block-based-checkout

- **Issue:** `01a2644f-69f8-72ed-87f8-d5aea884f97f`

## Issue snapshot (2026-12-16)

- **Id:** `01a2644f-69f8-72ed-87f8-d5aea884f97f`
- **Type:** feature
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: support the block-based checkout

## Capability
"Pay by invoice (Vorgio)" is offered and works in WooCommerce's block-based checkout (Cart and Checkout blocks), the default checkout of new WooCommerce shops, as well as in the classic shortcode checkout.

## User goal
A merchant installs the plugin on a current WooCommerce shop and the payment method shows up without switching the checkout page back to the shortcode.

## Acceptance criteria
- [ ] A payment method type extending `Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType` is registered on `woocommerce_blocks_payment_method_type_registration`, with a small script (no build step needed: plain JS using `wc.wcBlocksRegistry.registerPaymentMethod` and `wc.wcSettings`) that shows the gateway's title and description.
- [ ] `FeaturesUtil::declare_compatibility('cart_checkout_blocks', …)` next to the existing `custom_order_tables` declaration in `vorgio-for-woocommerce.php`.
- [ ] The invoice is created for block-checkout orders too. Today `CheckoutHandler::register()` hooks only `woocommerce_checkout_order_processed`, which the Store API checkout does not fire. Move the Vorgio call into `Gateway::process_payment()` (it runs in both checkouts) or add the Store API hook; either way exactly one invoice per order (the operation id from the issue with external ref `sdk-int-05` guards a double call), and a failure returns a failure result with the existing customer notice.
- [ ] `build/build.sh` copies the new asset directory into the ZIP.
- [ ] Unit tests for the single-call guarantee and the failure path; a manual check on a real shop is part of the release smoke test (external ref `sdk-int-11`).

## Scope
- Repo: `~/workspace/vorgio-for-woocommerce`. No app change.

## Related places
- `src/Gateway.php`, `src/Checkout/CheckoutHandler.php`, `src/Plugin.php`, `assets/` (empty today)

## Out of scope
- Express payment buttons, saved payment methods, subscriptions.

## Decision (2026-12-16)

**D1 — Invoice creation stays in `process_payment()`; no Store API hook.** The issue offered two options (move the call into `process_payment()`, or add a Store API hook). The move already happened in an earlier issue: `Gateway::process_payment()` calls `CheckoutHandler::handle()` and the `woocommerce_checkout_order_processed` hook is gone (`GatewayTest` pins that). The Store API's legacy payment processing calls `process_payment()` and turns `wc_add_notice` errors into the checkout error, so the existing customer notice reaches the block checkout too. A Store API hook (`woocommerce_store_api_checkout_order_processed`) would also run before WooCommerce's `needs_payment()` check, the trap `CheckoutHandler`'s docblock describes. Cost: none; Step 2 only adds tests.

**D2 — `exclude-namespaces` gains `Automattic\WooCommerce`; the scoper test covers namespaced foreign references.** Without the exclusion the release build rewrites `extends AbstractPaymentMethodType` to `Vorgio\WooCommerce\Vendor\Automattic\…`, which is fatal when the class loads, but only in the ZIP; unit tests run unscoped and would stay green. Listing the single class in `exclude-classes` was rejected: that list matches global names, and future references (`PaymentMethodRegistry`, `FeaturesUtil` if moved into `src/`) would slip through again. The test change is what makes the next one fail loudly. Cost: one helper in `tests/Pest.php`.

**D3 — Integration active when enabled with a token; per-cart rules stay in `is_available()`.** The Checkout block shows only methods the Store API lists as available for the cart, and that list comes from `get_available_payment_gateways()`, i.e. `Gateway::is_available()`. Duplicating the EUR / one-rate checks in JS (`canMakePayment`) would create a second source of truth. Cost: none.

**D4 — No own strings in the script; text rendering only.** The title and description are merchant settings, already passed through `__()` defaults in PHP. A JS-side string would need `wp_set_script_translations` and a JSON translation file in `languages/` (empty today). Rendering via text nodes after `decodeEntities` matches what WooCommerce's own gateways do and rules out HTML injection from the description field.

**D5 — Payment method data: `title`, `description`, `supports` only.** Spreading `$this->settings` into the data (a common pattern in tutorials) would publish the API token and webhook secret in every checkout page's HTML. Explicit allowlist, with a test that fills every setting with a marker and asserts none of the secret markers appear in the output.

**Cut.** Three steps: build config (scoper), PHP integration + tests, script + ZIP + docs. Step 1 stays separate because Step 2 already uses six files. The block-checkout walkthrough is `full` in Step 3; classic checkout is unchanged code-wise and gets none.

## Mode (2026-12-16)

- **Mode:** auto

## Step 1 — started (2026-12-16)

base_sha: 90737a36c59b9a8fd7f32f5c88c796f1493fd816
mode: fresh
dirty: plans/issues/01a2644f-69f8-72ed-87f8-d5aea884f97f-vorgio-for-woocommerce-support-the-block-based-checkout.log.md
dirty: plans/issues/01a2644f-69f8-72ed-87f8-d5aea884f97f-vorgio-for-woocommerce-support-the-block-based-checkout.md

## Step 1 — implemented (2026-12-16)

base_sha: 90737a3

### Changed
- `scoper.inc.php` — `exclude-namespaces` gains `Automattic\\WooCommerce` (exact namespace + sub-namespaces, not `Automattic` as a whole), with a comment on why (D2).
- `tests/Unit/ScoperConfigTest.php` — new test "leaves every namespaced class the source references from outside the bundle unscoped" (scans `src`), a test pinning the two Step 2 classes (`AbstractPaymentMethodType`, `PaymentMethodRegistry`) as unscoped — this is the one that fails without the exclusion today, since `src` references no `Automattic\…` class yet — and a sample-file test for the reader and the filter.
- `tests/Unit/ScoperConfigTest.php` — helpers `vorgio_test_namespaced_class_references()` (top-level `use` incl. aliases and group imports, fully qualified names in class positions incl. `::class`, `class_exists`/`interface_exists` literals), `vorgio_test_bundled_namespaces()` (`Vorgio`, `GuzzleHttp`, `Psr` — the `vendor/` finders), `vorgio_test_namespace_covers()` (sub-namespace match on a `\` boundary, case-insensitive, regex entries) and `vorgio_test_unbundled_scoped_classes()`. Placed next to `vorgio_test_global_class_references`, which lives in this file, not in `tests/Pest.php` as the plan's Files line says.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/ScoperConfigTest.php → Tests: 6 passed (8 assertions)
same run with the `Automattic\\WooCommerce` line removed from scoper.inc.php → ⨯ it leaves the WooCommerce block-checkout payment API unscoped — Tests: 1 failed, 5 passed (restored afterwards)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
tree: 31ec72e6ca0f13aca944bdb07a910693d2a25a05

### Self-critique
- The `src` scan passes with or without the exclusion today, because no `src` file references `Automattic\…` yet; the explicit class-list test carries the "fails without it" until Step 2 adds the real reference. Kept both: the scan catches any future foreign namespace, the list documents what the exclusion is for.
- Relative names (`Sub\Foo`) are not resolved: they land in the file's own `Vorgio\WooCommerce\…` namespace or go through an import that is already listed. An import used as a namespace alias (`use Automattic\WooCommerce; WooCommerce\Foo`) shows up as the import name, which is still caught.
- Bundled namespaces are a hard-coded list, not derived from the finders; a new bundled package must be added there too (the test would flag its references until then, which fails safe).
- `class_exists('…')` literals: only `\\` is unescaped, matching single-quoted PHP; a double-quoted literal with other escapes would be read as written. None exist.

### Pressure-test questions for the reviewer
1. Does PHP-Scoper's `exclude-namespaces` really match `Automattic\WooCommerce\Blocks\Payments\Integrations` by the sub-namespace rule the helper models (`vorgio_test_namespace_covers`), so the test's verdict equals the build's?
2. Is excluding the whole `Automattic\WooCommerce` namespace too broad — could any bundled package ever live there? (None is bundled today.)
3. Does the sample file exercise every token shape the reader claims (group import with sub-namespace + alias, leading-backslash import, `::class`, constants and function calls excluded)?

## Step 1 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `tests/Unit/ScoperConfigTest.php` (`vorgio_test_namespace_covers`, `vorgio_test_unbundled_scoped_classes`, sample-file test) — the helper modelled `exclude-namespaces` as a prefix match on a `\` boundary and its docblock claimed that is how PHP-Scoper compares; PHP-Scoper 0.18.20 (`vendor/humbug/php-scoper/src/Symbol/NamespaceRegistry.php:99`, `str_contains` on the lowercased namespace) matches by substring. Exclusions now match as Scoper does (`$asScoper`), bundled namespaces keep the boundary-prefix rule (they come from directory finders); the sample assertion now expects `Automattic\WooCommerceBlocks\Foo` to be covered, plus one assertion that `PsrExtra\…` is not bundled. +~20 lines, test-only — `vendor/bin/pest tests/Unit/ScoperConfigTest.php` → 6 passed (9 assertions); with the `Automattic\\WooCommerce` line removed → 1 failed (the block-payment API test), restored; `composer lint` clean.

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal (exclusion added, scan + class-list tests) met · tree MATCH; ran `vendor/bin/pest tests/Unit/ScoperConfigTest.php` → 6 passed before and after my change, and the fails-without-exclusion check myself · `composer stan` → [OK] No errors · `composer lint` clean · Non-negotiables (scoped vendor: only exclude list changed, no build output edited), Framework correctness, Tests & hygiene · self-critique claims verified (src has no `Automattic\…` reference yet; the only closure `use` in src, `src/Checkout/OrderTaxRate.php:87`, sits inside a class so the depth-0 import reader skips it; a top-level closure `use` would make the reader scan into the body, which can only add names and so fails safe) · helper placed in the test file next to `vorgio_test_global_class_references` instead of `tests/Pest.php` — that is where the sibling helper lives, accepted · walkthrough n/a.

### Answers to the pressure-test questions
1. Not as modelled: PHP-Scoper's `NamespaceRegistry::isRegisteredNamespace` lowercases and trims the entry and returns true when `str_contains($namespace, $entry)` — a substring match, so `Automattic\WooCommerce\Blocks\Payments\Integrations` is covered (as the test said) but so are `Automattic\WooCommerceBlocks\…` and `X\Automattic\WooCommerce\…`. The helper was stricter (fail-safe, never a false pass); fixed in review so the test's verdict equals the build's.
2. Bundled namespaces are `Vorgio`, `GuzzleHttp`, `Psr` (the `vendor/` finders); none contains `automattic\woocommerce`, so the exclusion leaves nothing bundled unscoped. Substring matching makes it broader than a prefix rule; the risk stays theoretical until a package in such a namespace is bundled.
3. Yes: group import with a sub-namespace and alias (`Foreign\Grouped\{First, Sub\Second as Aliased}` → `Foreign\Grouped\Sub\Second`), leading-backslash import (`\GuzzleHttp\Client`), `::class` (`FeaturesUtil::class`), static call, `new`, `instanceof`, `catch`, types, `extends`/`implements`, `class_exists`/`interface_exists` literals incl. escaped backslashes; `use function`/`use const`, `\Foreign\helper_call(…)` and `\Foreign\CONSTANT_VALUE` are absent from the expected list, trait `use` and closure `use` too.

## Step 1 — approved (2026-12-16)

snagio: ticked
commit: 25b509a

## Step 2 — started (2026-12-16)

base_sha: 25b509a8dee23f0e023014afc527d81b8c92ac3f
mode: fresh
dirty: plans/issues/01a2644f-69f8-72ed-87f8-d5aea884f97f-vorgio-for-woocommerce-support-the-block-based-checkout.log.md
dirty: plans/issues/01a2644f-69f8-72ed-87f8-d5aea884f97f-vorgio-for-woocommerce-support-the-block-based-checkout.md

## Step 2 — implemented (2026-12-16)

base_sha: 25b509a8dee23f0e023014afc527d81b8c92ac3f

### Changed
- `src/Blocks/PaymentMethodType.php` (new) — `AbstractPaymentMethodType` named `vorgio`; `initialize()` reads `SdkFactory::settings()`; `is_active()` = enabled `yes` + non-blank token (D3); `get_payment_method_data()` returns exactly `title`, `description`, `supports` (D5), non-scalar settings become `''`; `get_payment_method_script_handles()` registers `vorgio-blocks-checkout` → `assets/js/blocks-checkout.js` with `wc-blocks-registry`, `wc-settings`, `wp-element`, `wp-html-entities`, plugin version, in footer. Plugin file and version are constructor-injected so the class reads no global constant.
- `src/Plugin.php` — `boot()` hooks `woocommerce_blocks_payment_method_type_registration` behind `class_exists(AbstractPaymentMethodType::class)`; `registerBlocksPaymentMethod(PaymentMethodRegistry)` registers the type with `VORGIO_WC_PLUGIN_FILE` / `VORGIO_WC_VERSION`.
- `src/Gateway.php` — `SUPPORTS = ['products']` constant, used by the gateway and the blocks type (one list for both checkouts).
- `vorgio-for-woocommerce.php` — `FeaturesUtil::declare_compatibility('cart_checkout_blocks', …)` next to `custom_order_tables`.
- `phpstan.neon.dist` — `vorgio-for-woocommerce.php` added to `scanFiles` so PHPStan discovers the `VORGIO_WC_*` constants `Plugin` now reads (fix at cause, no ignore).
- `tests/Stubs/wc-classes.php` — `AbstractPaymentMethodTypeStub` / `PaymentMethodRegistryStub`, aliased to their WooCommerce namespaced names (the file is unbracketed-namespace, so class_alias like the other stubs).
- `tests/Stubs/wp-functions.php`, `tests/Pest.php` — `wp_register_script` stub recording into `vorgio_wc_test_scripts`, reset per test.
- `tests/Unit/BlocksPaymentMethodTypeTest.php` (new) — name, is_active matrix, D3 (stays active for a cart `is_available()` refuses), D5 with every form-field key set to a sentinel, non-text title/description, supports, script registration.
- `tests/Unit/GatewayTest.php` — new: two successful `process_payment()` calls send the same `Idempotency-Key`; the hook test now pins no `woocommerce_checkout_order_processed`, no `woocommerce_store_api_*`, no `woocommerce_rest_checkout_*` action/filter, and the blocks registration hook present. Failure path already covered by the existing "returns failure with the customer notice…" case — not duplicated.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/GatewayTest.php tests/Unit/ScoperConfigTest.php → Tests:    41 passed (81 assertions)
composer lint → "files":[] (clean)
composer stan → [OK] No errors
```
tree: f865b1282cfe5c5743e8a9e53c0d38d1401100e4

### Self-critique
- `Plugin::registerBlocksPaymentMethod()` itself is not executed in a test: it reads `VORGIO_WC_PLUGIN_FILE` / `VORGIO_WC_VERSION`, and defining them in a test would leak into `PayloadBuilder`'s `source_version` for the rest of the run. The tests construct `PaymentMethodType` directly and register it in the registry stub; the hook registration is asserted in GatewayTest.
- The `class_exists` guard's false branch (WooCommerce without Blocks) cannot be tested — the stub defines the class for the whole process.
- Title/description are not given a fallback to the gateway form-field defaults (as WooCommerce's own cheque/BACS integrations do): `is_active()` needs `enabled=yes`, and enabling the gateway stores all settings incl. defaults. A missing title would render an empty label — Step 3's script may want a fallback.
- Considered reading title/description from a `Gateway` instance instead of settings; rejected because the Gateway constructor adds an admin-save action, and the integration is initialised on every request.
- `assets/js/blocks-checkout.js` does not exist yet (Step 3); the handle points at it.

### Pressure-test questions for the reviewer
1. D5: can any path put the token, webhook secret or base URL into `get_payment_method_data()` — check the sentinel test covers every settings key.
2. Is `scanFiles: vorgio-for-woocommerce.php` an acceptable way to give PHPStan the constants (it only parses the file), or would a dedicated phpstan bootstrap be preferred?
3. Do the stub signatures (untyped `$name`/`$settings`, `get_setting` default `''`) match WooCommerce closely enough that the real parent behaves the same?

## Step 2 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal: `PaymentMethodType` (name `vorgio`, `is_active` = enabled + non-blank token per D3, data = title/description/supports per D5, script handle `vorgio-blocks-checkout` with WP/WC deps, version, footer) registered from `Plugin::boot()` behind `class_exists(AbstractPaymentMethodType::class)`; `cart_checkout_blocks` declared on `before_woocommerce_init`; D1 hook test and same-Idempotency-Key test added; failure result covered by the existing GatewayTest case (line 57), not duplicated · Verify: `vendor/bin/pest tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/GatewayTest.php tests/Unit/ScoperConfigTest.php` → 41 passed (81 assertions), re-run here (tree MATCH); `composer lint` → `"files":[]` · static analysis: `composer stan` → [OK] No errors, no baseline entry or ignore added (constants solved via `scanFiles`, parse-only) · conventions: Non-negotiables (no secret reaches the browser; no new invoice path), Framework correctness (strict_types, hook in `boot()`, `declare_compatibility`), Tests & hygiene (stubs extended, not mocked around), Static analysis · self-critique: all five claims checked — unexecuted `registerBlocksPaymentMethod()` is a one-liner, its hook registration asserted in GatewayTest; untestable guard false-branch accepted; missing title fallback noted for Step 3 (enabling via the settings form stores every field incl. defaults, so not a defect here); script file arrives in Step 3 as the plan says · walkthrough: n/a (Walkthrough: none).

### Answers to the pressure-test questions
1. No. `get_payment_method_data()` builds a literal three-key array from `textSetting('title')`, `textSetting('description')` and `Gateway::SUPPORTS`; no other key of `$this->settings` is read on that path. The sentinel test sets every key from `(new Gateway())->form_fields` (so api_token, webhook secret(s), base URL included) to `sentinel-<key>` and asserts the JSON-encoded data contains no `sentinel-`; the array test shows a non-scalar title/description holding secret-like values becomes `''`.
2. Acceptable. `scanFiles` only parses the bootstrap for symbol discovery (it is never executed, unlike `bootstrapFiles`), so the `define()`d `VORGIO_WC_VERSION` / `VORGIO_WC_PLUGIN_FILE` become known without an ignore; `composer stan` is clean. A dedicated phpstan bootstrap would duplicate the constants.
3. Yes. WooCommerce's `AbstractPaymentMethodType` declares untyped `protected $name = ''` / `$settings = []`, abstract `initialize()`, `get_setting($name, $default = '')` returning `isset($this->settings[$name]) ? … : $default` (same result as the stub's `??`, incl. null → default), `is_active()` true, empty script handles, `['products']` supported features, `[]` data. The subclass's added return types (`: void`, `: bool`, `: array`) are legal covariant narrowing against the untyped real parent, so behaviour matches.

## Step 2 — approved (2026-12-16)

snagio: ticked
