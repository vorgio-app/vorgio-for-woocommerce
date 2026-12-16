# Work log — 01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and

- **Issue:** `01a2644f-6a33-72db-969c-1caa9f270858`

## Issue snapshot (2026-12-16)

- **Id:** `01a2644f-6a33-72db-969c-1caa9f270858`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: take the tax rate from the order and refuse orders the single-rate invoice cannot represent

## Today
`~/workspace/vorgio-for-woocommerce/src/Checkout/PayloadBuilder.php` sends `invoice.tax_rate` and `client.vat` from the gateway setting "Tax rate (%)" (default 19), whatever the order's own taxes are. `LineItemMapper` sends net line subtotals. Vorgio computes VAT once on the invoice total with that one rate (`Invoice::recomputeTotals()`; the API has no per-position rate). So the Vorgio invoice total differs from the WooCommerce order total whenever the order is not taxed at exactly the configured rate: reduced-rate goods (7 %), mixed carts, tax-exempt or reverse-charge customers, shops in another country.

## Instead
- The rate comes from the order: if all taxed lines (items, shipping, fees) share one rate, send that rate; an untaxed order sends 0.
- An order with more than one tax rate cannot be invoiced correctly: the gateway is not offered for such a cart (`Gateway::is_available()` checks the cart's tax classes), and `CheckoutHandler` refuses such an order with a clear failure note as a second line of defence.
- After building the payload, compare the expected gross total (net positions × rate) with `$order->get_total()`; a difference of more than 1 cent per line is logged and, if larger than rounding, fails the checkout instead of issuing a wrong invoice.
- The setting "Tax rate (%)" becomes the fallback for orders without tax data, with a description that says so.
- `readme.txt` FAQ and the docs page state the limitation: one tax rate per order.

## Why
A legally wrong invoice is worse than no invoice. Vorgio's selling point is correct e-invoices.

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`; `src/Checkout/PayloadBuilder.php`, `src/Checkout/LineItemMapper.php`, `src/Gateway.php`, tests in `tests/Unit`

## Acceptance criteria
- [ ] Tests: 19 % order, 7 % order, 0 % order, mixed order refused, prices entered including tax, discount coupon, shipping with tax, total check.
- [ ] For each accepted case the test asserts net sum × (1 + rate) equals the order total within rounding.
- [ ] Docs and readme name the one-rate limit.

## Out of scope
- Several tax rates on one Vorgio invoice (needs per-position VAT in the app; file separately if wanted).
- Currencies other than EUR: check what the app does with `metadata.wc_currency` and refuse non-EUR orders if the app only issues EUR.

## Decision (2026-12-16)

**D1 — One resolver (`Checkout\OrderTaxRate`) for order and cart.** Alternatives: compare `get_total_tax()/net` (can't tell a 7 %+19 % mix whose blend happens to look like one rate, and rounding blurs it), or read tax classes only (the class doesn't decide the rate: location does, and a "Zero rate" item next to a taxed one would slip through). Per-line rate ids are exact. A line with two rate ids (stacked or compound rates, e.g. outside the EU) is refused rather than summed: it is rare for EUR shops and summing compound rates is wrong. The rate percent comes from the order's own tax items (frozen at checkout), not a live `WC_Tax` lookup.

**D2 — Taxes off → fallback rate, prices read as gross (user decision, 2026-12-16).** Asked: with WC taxes off the order total is just the sum of the prices, so adding the fallback rate on top would fail every such order at the total check. Options: prices gross at the fallback rate (chosen), always 0 % and drop the setting, refuse taxes-off shops. The chosen option keeps the setting meaningful for the typical small shop entering prices incl. VAT. A Kleinunternehmer sets the fallback to 0. Cost: `LineItemMapper` gets a gross→net conversion for that case only, and per-position rounding is covered by the total check.

**D3 — Total check with the app's formula** (`Invoice::recomputeTotals()`: `tax = round(net × rate/100)`, totals from the sum of `amount_cents`). Tolerance is 1 cent per position, as the issue words it: a difference within it is logged and the invoice issued, a larger one fails the order. Residual: a rounding difference of a few cents can remain on a valid invoice. The issue accepts this ("within rounding"), but it sits next to the non-negotiable "invoice total must equal the order total". It is logged, and no order note is added for it.

**D4 — Refuse before any state.** The mixed-rate refusal runs before the operation id is minted. The total check runs after the build (it needs position ids) but before the first payload is stored and before `META_CHECKOUT_STARTED_AT`. So a refused order leaves nothing to replay and never schedules the OrphanReconciler.

**D5 — Gateway availability reads the cart's computed taxes**, not the tax classes the issue mentions, for the same reason as D1. Without a cart (admin, pay-for-order) availability is unchanged, and `CheckoutHandler` stays the second line of defence for every path through `process_payment`.

**Scope.** The setting key stays `tax_rate` (saved values survive); only label and description change. There is no `languages/` directory, so no `.pot` to update. Currency is out of scope per the issue. Finding: the app is EUR-only (`Money::ofMinor(..., 'EUR')` in `Invoice::recomputeTotals()`), see Carry forward.

## Carry forward

- design · S · `src/Checkout/CheckoutHandler.php`, `src/Gateway.php` — refuse non-EUR orders and hide the gateway for non-EUR carts — the app issues EUR only (`Invoice::recomputeTotals()`), so a USD order gets a EUR invoice for the same digits; out of scope per the issue
- design · L · vorgio-app — per-position VAT so mixed-rate carts can be invoiced — needs an app API change; out of scope per the issue

## Mode (2026-12-16)

- **Mode:** auto

## Step 1 — started (2026-12-16)

base_sha: 3a741d16596c84177806c65285f9bec0a1a19042
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 1 — implemented (2026-12-16)

base_sha: 3a741d16596c84177806c65285f9bec0a1a19042

### Changed
- `src/Checkout/OrderTaxRate.php` (new) — `forOrder(WC_Order): ?float`: the one rate of a taxes-on order (0.0 when no counted line is taxed), null when there is no single rate (lines on different rates, a line with more than one rate id, or a rate id without a recorded percent). Products count by subtotal and `get_taxes()['subtotal']` (as LineItemMapper invoices them, so a 100 % coupon keeps the rate), shipping and fees by total and `['total']`. Lines with a zero amount are ignored, and an untaxed non-zero line counts as 0 %. Percents come from the order's `WC_Order_Item_Tax::get_rate_percent()`, never from `WC_Tax`.
- `src/Checkout/PayloadBuilder.php` — `invoice.tax_rate` and `client.vat` come from the new `resolveTaxRate()`: `OrderTaxRate::forOrder()` with taxes on, the setting (default 19) with taxes off (Step 2 moves that fallback into OrderTaxRate). A null rate throws `\DomainException` (documented with `@throws` on `build()`). Step 3 refuses such orders in CheckoutHandler before the build.
- `tests/Stubs/wc-classes.php` — `WC_OrderItemStub` gets `taxes` + `get_taxes()` (shipping passes it through, fee inherits it). New `WC_TaxItemStub` (`get_rate_id()`, `get_rate_percent()` nullable) aliased to `WC_Order_Item_Tax`. The order stub gets `taxItems`, `get_items('tax')`, `add_item`/`remove_order_items` for tax.
- `tests/Stubs/wp-functions.php` — `wc_tax_enabled()`, on unless `$GLOBALS['vorgio_wc_test_tax_enabled']` is false.
- `tests/Unit/OrderTaxRateTest.php` (new) — 19 %, 7 %, 0 % (no tax lines), taxed shipping + fee, 100 % coupon, prices entered incl. tax, zero-amount lines ignored, mixed 7 %+19 %, 19 % item + untaxed shipping, two rate ids on one line, and a tax item without a percent.
- `tests/Unit/PayloadBuilderTest.php` — the old "tax_rate 7 from settings" assertion is removed from the metadata test. New: an order-driven rate (19 %/7 % dataset, setting 12 ignored) for `tax_rate` and `vat`, with `net + round(net × rate/100)` equal to `get_total()` in cents. Also 0 % for an order without tax lines, the setting kept while taxes are off, and the DomainException for a mixed order. An `afterEach` resets the tax switch.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/OrderTaxRateTest.php tests/Unit/PayloadBuilderTest.php → Tests:    22 passed (45 assertions)
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    49 passed (238 assertions)   (consumer of PayloadBuilder; fixture orders are untaxed, so they now send 0 instead of 19, and nothing asserts on it)
composer lint → {"files":[], ...}  (clean)
composer stan → [OK] No errors
```
tree: bb05c3ff0e22568d1693a371dc68e0eaccb22e95

### Self-critique
- `forOrder()` returns `?float` with null meaning "no single rate" instead of a value object or enum. It is the smallest shape that Step 3 (refusal) and Step 4 (`forCart`) can share, and the docblock names all three null causes.
- I chose to throw `\DomainException` in PayloadBuilder over silently falling back to the setting for a mixed order ("a wrong invoice is worse than none"). Until Step 3 lands, a mixed order reaching `handle()` throws out of `process_payment`. WooCommerce's classic checkout catches it as an error notice, and the order stays pending. That window exists only between commits of this issue.
- Rate ids are taken from the tax array keys whose value is not `''`. A rate with an amount of `0` still counts, so a configured 0 % rate row resolves to 0 %, the same as untaxed.
- Least sure: a tax item without a percent (orders taxed before WC 3.7) makes the order unrepresentable. Such orders only reach the gateway via the pay-for-order page. I preferred refusing them to a live `WC_Tax` lookup, as the plan asks.
- Fixture orders in CheckoutHandler/Gateway/Webhook tests are untaxed, so their payloads now carry `tax_rate` 0. Step 3 gives the shared fixture a consistent total.

### Pressure-test questions for the reviewer
1. Do products have to count by `subtotal` taxes rather than `total` taxes? LineItemMapper invoices the subtotal and a separate discount position, so a 100 % coupon (total tax 0) must keep the rate. Is there a WC case where `subtotal` taxes are missing but `total` taxes are present on a product line?
2. A negative fee (WooCommerce splits its tax across the cart's rates) in a single-rate cart carries one rate id and counts normally. In a mixed cart it carries several ids, so the order is mixed either way. Is that right?
3. `amounts()` in CheckoutHandler compares `tax_rate`, so an order mid-flight at upgrade (first payload sent with 19 from the setting, now 0/7) won't replay. This is the documented risk; the order fails safely to the reconciler.

## Step 1 — reviewed (2026-12-16)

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
Goal met: `OrderTaxRate::forOrder()` returns one rate / 0.0 / null; `PayloadBuilder` sends it as `invoice.tax_rate` and `client.vat` (setting only with taxes off); stubs carry `get_taxes()`, `WC_Order_Item_Tax`, `get_items('tax')`, switchable `wc_tax_enabled()` · Verify run (tree MATCH): `vendor/bin/pest tests/Unit/OrderTaxRateTest.php tests/Unit/PayloadBuilderTest.php` → 22 passed (45 assertions); `composer lint` → files [] (clean) · `composer stan` → [OK] No errors · every Verify case present (19 %, 7 %, 0 %, taxed shipping + fee, 100 % coupon, incl.-tax prices, 7+19 mixed, 19 % item + untaxed shipping, two rate ids) plus zero-amount and missing-percent cases · Review-hardest: zero-amount lines skipped by cents (`round($amount*100) === 0`), untaxed non-zero line counts 0 %, percent read only from the order's tax items (no `WC_Tax` anywhere in the diff) · line sources match `LineItemMapper` exactly (products by `get_subtotal()`, shipping and fees by `get_total()`, same `instanceof` guards) · conventions: Non-negotiables (one-rate invoice, refusal instead of wrong invoice), Framework correctness (strict_types, PHP 8.2 syntax, WC APIs), Tests & hygiene (stubs extended, not mocked), Static analysis · self-critique claims verified: null shape documented with all three causes; DomainException documented via `@throws` on `build()` and `resolveTaxRate()`; `'0'` amounts kept as a rate id (filter only drops `''`); untaxed fixtures in other tests now send 0 · scope: only the six listed files · walkthrough n/a (none).

### Answers to the pressure-test questions
1. Yes, subtotal taxes are the right source for products: `LineItemMapper.php:76` invoices `get_subtotal()` with a separate discount position, so the 100 % coupon case (total tax 0, subtotal tax 1.4) must keep 7 %, and the test pins it. WooCommerce's `WC_Order_Item_Product::set_taxes()` keeps taxes only when both `total` and `subtotal` are present (and raises a smaller `subtotal` to `total`), so a product line with only `total` taxes is stored with neither; in either case `taxesOf()` would then read `[]` and count the line as 0 %, which errs toward "mixed" (refusal), the safe side.
2. Yes. A negative fee has a non-zero amount, so it counts; with one rate id it resolves to that rate, and in a mixed cart the order is already mixed through its product lines (and the fee's several ids return null on their own). Both outcomes are correct.
3. Confirmed: `CheckoutHandler.php:311` puts `invoice.tax_rate` into the `amounts()` fingerprint, so an order whose first payload carried the old setting rate won't replay with a new rate and falls to the reconciler, as the plan's Risks line states. Nothing to fix in this step.

## Step 1 — approved (2026-12-16)

snagio: ticked
commit: 80bdfc4

## Step 2 — started (2026-12-16)

base_sha: 80bdfc45a90547c3d67e810890b7297679dbeed3
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 2 — implemented (2026-12-16)

base_sha: 80bdfc4

### Changed
- `src/Checkout/OrderTaxRate.php` — `forOrder()` now takes the gateway settings and returns the fallback rate while `wc_tax_enabled()` is false; new public `fallback(array $settings)`: the `tax_rate` setting, 19 when it holds no percent from 0 to 100 (an empty string used to cast to 0, an out-of-range value would divide by zero in the gross→net conversion). Class docblock names the taxes-off case.
- `src/Checkout/LineItemMapper.php` — `map()` takes an optional `?float $grossRate`; `moneyToCents()` became `netCents()`, which converts `round(cents × 100 / (100 + rate))` per amount when a rate is given (items, shipping, fees, discount, `wc-order` fallback) and is byte-identical to before when null. Class docblock names the gross case (plan risk).
- `src/Checkout/PayloadBuilder.php` — `resolveTaxRate()` delegates the taxes-off decision to `OrderTaxRate::forOrder($order, $settings)`; positions are mapped with `wc_tax_enabled() ? null : $taxRate`.
- `tests/Unit/OrderTaxRateTest.php` — existing calls pass `[]`; new: taxes off → setting (7, 0) even on a mixed order, taxes on never reads the setting, `fallback()` dataset (unset, empty, non-numeric, negative, >100, 100, 7.7, 0); `afterEach` resets the tax flag.
- `tests/Unit/LineItemMapperTest.php` — gross at 19 % → `[2101, 419, 210, -420]` (discount included), negative fee and `wc-order` fallback converted, 0 % equals the net mapping, ids/descriptions/dates unchanged under conversion.
- `tests/Unit/PayloadBuilderTest.php` — replaced the old "keeps the configured rate while taxes are off" (it used a taxed order) with a taxes-off shop order (items, shipping, fee, coupon, total 27,49): fallback 19/7/0 → rate + vat + positions = gross mapping, `net + round(net×rate/100)` within 1 cent per position of `get_total()`; unset/empty setting → 19 % and exactly 2749; ids equal taxes-on vs taxes-off; taxes-on order maps byte-for-byte as the net mapper (`[1000, 499]`).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/OrderTaxRateTest.php → Tests:    54 passed (152 assertions)
composer lint → "files":[] (clean)
composer stan → [OK] No errors
```
tree: 5bf201784d16e7c3771ffa01695cc5bee962b308

### Self-critique
- Put the taxes-off switch in `OrderTaxRate::forOrder()` (as the goal says) and passed settings explicitly rather than a default arg; Step 3's `CheckoutHandler` refusal will call `forOrder($order, $settings)` and gets the fallback for free (never null with taxes off).
- `LineItemMapper::map()`'s `$grossRate` defaults to null so every existing caller/test stays on the net path; PayloadBuilder decides gross vs net with a second `wc_tax_enabled()` call — same option read in the same request, so it cannot disagree with the one inside `forOrder()`.
- Each amount is converted on its own (as the plan says), not the net total split back; the per-position rounding error is ≤ 0.5 cent net, hence the "≤ 1 cent per position" tolerance Step 3's total check (D3) must allow.
- Behaviour change: an empty or out-of-range `tax_rate` setting now means 19 instead of `(float) ''` = 0. Least sure whether a shop deliberately saving an empty field meant 0 %; the field's default is 19 and Step 4 rewords it, so 19 looked the safer reading.
- The shipping skip (`<= 0`) is evaluated on the converted cents; a 1-cent gross shipping stays 1 cent net, so no line disappears that was kept before.

### Pressure-test questions for the reviewer
1. Taxes-on byte-for-byte: `netCents($amount, null)` is exactly the old `moneyToCents()` — confirm no taxes-on caller passes a rate (only PayloadBuilder passes one, and only when `wc_tax_enabled()` is false).
2. Is the 19-for-invalid fallback (empty / <0 / >100) the right call versus failing the order?
3. Negative amounts (discount, negative fee) round half away from zero symmetrically — check `-420` / `-200` expectations.

## Step 2 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `src/Checkout/PayloadBuilder.php:136` — `resolveTaxRate()` docblock now points to `OrderTaxRate::fallback()` for the taxes-off case (the setting is no longer read raw; invalid values mean 19) — `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/OrderTaxRateTest.php` → 54 passed (152 assertions); `composer lint` clean; `composer stan` [OK] No errors

### Fixed alongside
- none

### Carry forward
- design · S · `src/Gateway.php:134` — field description should say an empty / out-of-range value means 19 % → attached to Step 4

### Checked
Goal: taxes off → `forOrder()` returns `fallback($settings)`; every amount (items, shipping, fees, discount, `wc-order` fallback) goes through `netCents()` with the rate; PayloadBuilder passes the rate only when `wc_tax_enabled()` is false; ids/dates/descriptions untouched · Verify run after the review edit (fast; tree MATCH before it): 3 Pest files → 54 passed; `composer lint` clean; `composer stan` [OK] No errors · Verify's "within 1 cent per position" is asserted as total deviation ≤ count(positions), which is the same bound summed — acceptable · conventions: Non-negotiables (integer cents, idempotent ids, strict_types, `__()` untouched), Framework correctness, Tests & hygiene (Pest in tests/Unit, stubs, tax flag reset in afterEach of both files), Static analysis · callers: only `PayloadBuilder` calls `forOrder()` and `LineItemMapper::map()` in src · self-critique claims verified · UI walkthrough n/a (none).

### Answers to the pressure-test questions
1. Confirmed: `grep` finds `LineItemMapper::map(` in src only at `PayloadBuilder.php:69`, passing `wc_tax_enabled() ? null : $taxRate`; with null, `netCents()` returns `(int) round($amount * 100)`, identical to the removed `moneyToCents()`. Test "maps a taxes-on order exactly as the net mapper does" compares JSON byte-for-byte and pins `[1000, 499]`.
2. Reasonable: the field's default is `'19'` and its bounds (0–100) are only enforced in the browser, so an empty/out-of-range value is a misconfiguration, not a deliberate 0 %; a deliberate 0 still yields 0 (dataset `zero`). Refusing the order would block every taxes-off checkout on a cleared field. The behaviour change (empty used to mean 0 %) should be visible to the admin — attached to Step 4's description rewording.
3. Correct: discount 500 → `round(500×100/119)` = `round(420.17)` = 420, emitted negated as -420; fee -238 → `round(-23800/119)` = -200 exactly; PHP `round()` is half away from zero for negatives, so symmetric with positives.

## Step 2 — approved (2026-12-16)

snagio: ticked
commit: deb04ee

## Step 3 — started (2026-12-16)

base_sha: deb04eee6c64be0920fc67d9cc75ca2e665e117e
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 3 — implemented (2026-12-16)

base_sha: deb04eee6c64be0920fc67d9cc75ca2e665e117e

### Changed
- `src/Checkout/CheckoutHandler.php` — `handle()` refuses a mixed-rate order (`OrderTaxRate::forOrder() === null`) right after the token check, before `operationIdFor()`; after `PayloadBuilder::build()` and before `firstPayload()`/`storeFirstPayload()`/`META_CHECKOUT_STARTED_AT`/the API call it runs the new private `totalMismatch()` (D3): diff 0 passes silently, diff ≤ 1 cent per position logs `Logger::info` (order id, both totals in cents, rate) and passes, anything larger fails via `markFailed()` with a note naming both totals. Neither refusal schedules the `OrphanReconciler`. Class docblock names the refusals; settings read once and passed to the build.
- `src/Checkout/OrderTaxRate.php` — new `invoiceTotalCents(list<int>, float)`: net sum + `(int) round(net * (rate / 100))`, the exact formula of `Invoice::recomputeTotals()` in vorgio-app.
- `tests/Pest.php` — shared fixture `vorgio_test_checkout_order()` gets `total: 10.0` (untaxed Widget, 0 %, so consistent); global `beforeEach` unsets `vorgio_wc_test_tax_enabled` so a taxes-off test cannot leak into the next file.
- `tests/Stubs/wc-classes.php` — `WC_OrderStub::set_total()` (not in the step's Files list; needed so tests that add an item between attempts keep a consistent total, conventions say extend the stub).
- `tests/Unit/CheckoutHandlerTest.php` — the two existing tests that add a Gadget between attempts now `set_total(15.0)` (they test the replay amount guard, not the total check). New: dataset "issues an invoice whose total matches the order total" (19 %, 7 %, 0 %, taxed shipping, discount coupon, prices entered including tax, taxes off → fallback 19 % gross), each asserting rate, net cents and `|net + round(net×rate/100) − total| ≤ positions`; mixed order refused (note, no operation id, no payload/started-at in the saved meta, no request, nothing scheduled); retry after the cart is down to one rate goes through; total off by 2 cents refused before storing/sending, nothing scheduled; retry after the total matches goes through; 1-cent diff passes and logs ids/cents only (no PII); exact match logs nothing.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php tests/Unit/OrphanReconcilerTest.php → Tests:    134 passed (629 assertions)
vendor/bin/pest tests/Unit/OrderTaxRateTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/LineItemMapperTest.php → Tests:    54 passed (152 assertions)   (extra: Pest.php beforeEach changed)
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[],…}
composer stan → [OK] No errors
```
tree: ac01c6eca93ccc7a389dc2c0f0e655231bd365e2

### Self-critique
- The total refusal runs after `operationIdFor()`, so a freshly minted operation id is saved by `markFailed()`. Considered computing the total before minting (amounts don't depend on ids), but D4 places it after the build; a saved id with nothing sent under it is harmless, and the retry reuses it (test "issues the invoice on a retry once the order total matches again").
- The rounding log uses `Logger::info`, i.e. only with debug logging on. D3 says "logged"; an always-on `error` felt wrong for an expected rounding case. Reviewer may disagree.
- The total note formats amounts with `number_format(…, 2, '.', '')` plus the currency code, not `wc_price()` (HTML) or locale decimals — plain and safe in an order note, but not localised.
- Least sure: tolerance = number of positions in cents also counts the discount position; with taxes off a gross→net conversion per position can drift by up to 0.5 cent each plus VAT rounding, so n cents is the plan's bound but not a proven upper bound for every n.

### Pressure-test questions for the reviewer
1. Ordering in `handle()`: mixed refusal before `operationIdFor()`; total refusal before `firstPayload()`/`storeFirstPayload()`/`META_CHECKOUT_STARTED_AT`/`create()`; no `OrphanReconciler::schedule()` on either path — confirm against the diff.
2. A retry of an order that earlier timed out (payload stored, orphan check scheduled) and is now refused for its total: the stored payload stays and the scheduled orphan check still runs — is that the intended outcome?
3. `invoiceTotalCents()` matches `Invoice::recomputeTotals()` (`round($net * ($rate / 100))`) byte for byte?

## Step 3 — reviewed (2026-12-16)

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
Goal: mixed-rate refusal sits after the token check and before `operationIdFor()`; total check (D3) sits after `PayloadBuilder::build()` and before `firstPayload()`/`storeFirstPayload()`/`META_CHECKOUT_STARTED_AT`/`create()`; neither path calls `OrphanReconciler::schedule()`; fixture total consistent · Verify (tree MATCH, re-run anyway, all fast): `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php tests/Unit/OrphanReconcilerTest.php` → 134 passed (629 assertions); `composer lint` → files [] · `composer stan` → [OK] No errors · conventions: Non-negotiables (refusal with clear translated note, integer cents, no PII in the log line — test pins it), Framework correctness (strict types, WC CRUD), Tests & hygiene (stub extended with `set_total()` rather than mocked; `tests/Stubs/wc-classes.php` is outside the Files list but is the stub extension the conventions ask for — accepted), Static analysis · self-critique: saved operation id on a total refusal is harmless and reused on retry (test "issues the invoice on a retry once the order total matches again" passes); `Logger::info` for rounding is acceptable (D3 only says "logged", rounding is expected); plain `number_format` amounts in the note are safe text, not HTML · walkthrough n/a (Walkthrough: none).

### Answers to the pressure-test questions
1. Confirmed from the diff of `src/Checkout/CheckoutHandler.php` `handle()`: client check → `OrderTaxRate::forOrder()===null` → `markFailed`+return (before `operationIdFor()`); `operationIdFor()` → `build()` → `totalMismatch()` → `markFailed`+return, all before `firstPayload()`, `storeFirstPayload()`, `update_meta_data(META_CHECKOUT_STARTED_AT)` and `create()`. `markFailed()` (l. 427) only sets the error meta, deletes STARTED_AT, sets status and logs — no schedule. Tests assert `vorgio_wc_test_scheduled === []` and empty SDK history on both refusals.
2. Yes, intended: the earlier timed-out attempt may have created an invoice on the server; the order now stays `failed`, so the already scheduled orphan check is exactly what cancels that invoice, and the stored first payload stays available for a replay if the cart is later fixed. Refusing must not undo that safety net.
3. Yes: `../vorgio-app/app/Models/Invoice.php:653` sums `(int) amount_cents`, `$taxCents = (int) round($netCents * ($taxRate / 100))`, total `net + tax`; `OrderTaxRate::invoiceTotalCents()` is the same expression. On the tolerance doubt: the n-cent bound is the plan's D3 choice and errs toward refusal (no wrong invoice), so it is not a defect here.

## Step 3 — approved (2026-12-16)

snagio: ticked
commit: 1ed86fb

## Step 4 — started (2026-12-16)

base_sha: 1ed86fb6ef6d148f78bbc4f7463f35be0d97da32
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 4 — implemented (2026-12-16)

base_sha: 1ed86fb6ef6d148f78bbc4f7463f35be0d97da32

### Changed
- `src/Checkout/OrderTaxRate.php` — new `forCart(WC_Cart, settings)`: same decision as `forOrder()` over the cart's computed taxes (products by `line_subtotal` + `line_tax_data['subtotal']`, shipping by `get_shipping_total()` + `get_shipping_taxes()` as one line, fees by `total` + `tax_data`), percents from `WC_Tax::get_rate_percent_value()` memoised per call; taxes off → `fallback()`. The line loop moved into a shared private `commonRate(lines, percentOf)` so order and cart cannot drift; `forOrder()` behaviour unchanged.
- `src/Gateway.php` — `is_available()` = old checks `&& cartHasOneTaxRate()`; that returns true without a `WC_Cart` (admin, REST, cron) and on the pay-for-order page (session cart is not the order; `CheckoutHandler` stays the defence), otherwise `forCart() !== null`. Field `tax_rate` (key kept, default '19') retitled "Fallback tax rate (%)", description says taxes-off only, prices read as gross, empty/out-of-range means 19 % (the **Also** line from Step 2), with taxes on the rate comes from the order.
- `tests/Stubs/wp-rest.php` — `WC_Cart` (items, shipping total/taxes, fees), `WC_Tax::get_rate_percent_value()` reading `$GLOBALS['vorgio_wc_test_tax_rates']` (0 for unknown, like WC), `WC()` carrying `$GLOBALS['vorgio_wc_test_cart']`, `is_checkout_pay_page()` on `$GLOBALS['vorgio_wc_test_pay_page']`.
- `tests/Pest.php` — resets the three new globals per test; `vorgio_test_cart_item()` helper.
- `tests/Unit/OrderTaxRateTest.php` — `forCart` block: 19 % incl. shipping+fee, 7 %, empty / never-calculated cart → 0, zero-amount lines ignored, 7+19 → null, 19 + untaxed shipping → null, 19 + 7 % fee → null, two rate ids → null, taxes off → fallback.
- `tests/Unit/GatewayTest.php` — field retitle/description/default with key `tax_rate`; available without cart, for single-rate cart, on pay page with mixed cart, for mixed cart with taxes off; unavailable for 7+19, for 19 + untaxed shipping, and when disabled.
- `README.md` — new section "Tax rates: one rate per order" (taxes on/off, mixed carts not offered/refused, total check, EUR only).
- `readme.txt` — FAQ "Which tax rates does the plugin support?" and one Unreleased changelog line for the whole issue (steps 1–3 had added none).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/OrderTaxRateTest.php → Tests:    46 passed (76 assertions)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
UI walkthrough: deferred to the review's full pass
tree: 9059d0183bbdf63379cb46908ffb61cc0e8eec84

### Self-critique
- Shipping over several packages is one line (`get_shipping_taxes()` is summed by rate id). A cart with one taxed and one untaxed package at a non-zero total reads as single-rate; `CheckoutHandler` (order shipping items, per item) still refuses such an order. Considered reading `WC()->shipping()->get_packages()` + chosen rates; rejected as far more WC surface for a rare case.
- Cart percents come from the live tax table, the order's from its tax items; an unknown rate id gives 0 % in the cart (WC's own behaviour), so it would read as mixed against a taxed line — safe direction (gateway hidden), not unsafe.
- `is_checkout_pay_page()` is called only once a cart exists, to avoid conditional-tag calls in admin/cron; with a cart in a REST Store API request it returns false, so the cart is checked there as intended.
- Not sure whether the block checkout re-requests payment methods after a coupon/shipping/address change re-taxes the cart — that is the walkthrough's job (plan Risks).
- The diff of `OrderTaxRate.php` looks like `invoiceTotalCents()`/`fallback()` moved; they did not change — git paired the new `forCart()`/helpers against them.

### Pressure-test questions for the reviewer
1. Block checkout: switch a single-rate cart to mixed (add a 7 % item, or pick a shipping method with no tax) and back — does "Pay by invoice (Vorgio)" disappear/reappear without reload, and does a mixed order placed via a stale UI still get refused by `CheckoutHandler`?
2. Does `is_available()` ever fatal or emit a notice on the gateway settings screen, the Payments list, or Store API requests (WC()->cart null or not yet totals-calculated)?
3. Saved value of `tax_rate` survives a save of the settings form (key unchanged).

## Step 4 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- bug · M · `src/Plugin.php` — the plugin registers no block-checkout payment method (no `AbstractPaymentMethodType`, no `woocommerce_blocks_payment_method_type_registration`, no script): at `/checkout/` "Pay by invoice" is never shown, even for a single-rate cart ("There are no payment methods available"), while the Store API lists `vorgio` in `payment_methods`. Predates this issue (no such code in git history); conventions (`Framework correctness`, `UI / template rules`) assume it exists — unrelated to this step, needs design (block integration script + build)

### Checked
Goal + Also line: `is_available()` = old checks && `cartHasOneTaxRate()` (true without `WC_Cart` and on the pay page), field `tax_rate` key/default kept, retitled, description names taxes-off/gross/empty-or-out-of-range = 19 %; README + readme.txt FAQ + changelog state one rate per order, mixed carts not offered, fallback, EUR only · Verify (tree MATCH, run myself): `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/OrderTaxRateTest.php` → 46 passed (76 assertions); `composer lint` → `{"files":[]}` · `composer stan` → [OK] No errors · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis, UI / template rules (`languages/` is empty — no .pot/de_DE to update) · self-critique: shipping summed over packages (accepted; `CheckoutHandler` still refuses per shipping item), unknown rate id → 0 % hides the gateway (safe direction), `is_checkout_pay_page()` only after a cart exists — all confirmed in the diff · walkthrough full (Playwright MCP, tier 1; probes: visible/raf fired, scrollY 500, click delivered via form submit) on the local Docker shop with temporary fixtures (19 % + 7 % DE rates, a 7 % product, taxed/untaxed flat rates, coupon), all removed afterwards; stack and app server stopped

### Answers to the pressure-test questions
1. Block checkout UI cannot show the gateway at all (carry forward above). Its data source re-evaluates on every cart change: Store API `payment_methods` was `[]` for 19 %+7 %, `["vorgio"]` after `cart/remove-item`, `[]` after `select-shipping-rate` to untaxed shipping, `["vorgio"]` back on taxed shipping, `[]` after `add-item` of the 7 % product. Classic checkout re-evaluates on shipping change without reload (below). A mixed order via a stale UI is refused by `CheckoutHandler` (Step 3 tests).
2. No fatal or notice: settings screen and Store API requests rendered fine; last 15 lines of `debug.log` (WP_DEBUG on) carry no vorgio/fatal/warning/notice; no-cart path pinned by `GatewayTest` › "is available without a cart…".
3. Yes: saved `tax_rate` = 7.5 via "Save changes" read back from `woocommerce_vorgio_settings['tax_rate']` and from the field after reload; key unchanged.

#### UI walkthrough — gateway settings (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Fallback tax rate (%)" | rate used only with taxes off | — | label + help tip render the new text; value 19 → saved 7.5 | …section=vorgio | ✓ |
| "Save changes" | persists every field | WT-4c9e1 (Sender name override) + 7.5 | option holds `sender_override: WT-4c9e1`, `tax_rate: '7.5'`; every other key written with its default | …section=vorgio | ✓ |
| leave without saving (reload) | changes discarded, browser warns | WT-b27d0 | beforeunload dialog shown; after accept field shows WT-4c9e1 | …section=vorgio | ✓ |
| Enable, Title, Description, API token, base URL, webhook secret, trigger, status, language, terms, email subject/body, debug | stored | — | all render stored values; token/secret are `type=password` | — | ✓ inventory |

#### UI walkthrough — classic checkout (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Pay by invoice" for 19 % product + 7 % product | not offered | — | no payment method listed; tax rows MwSt 19 €4,12 / MwSt 7 €0,65 | /classic-checkout/ | ✓ |
| same, single 19 % cart, taxed shipping | offered | — | ["Pay by invoice"] | /classic-checkout/ | ✓ |
| shipping radio → "WT versand steuerfrei" | totals recalculated | — | gateway gone without reload | /classic-checkout/ | ✓ |
| shipping radio → "WT versand 19" | totals recalculated | — | gateway back | /classic-checkout/ | ✓ |
| coupon apply `wt10` / remove | totals recalculated | — | −€1,68, total €23,82, gateway kept; removed → €25,82, gateway kept | /classic-checkout/ | ✓ |
| "Place order" (single-rate) | invoice issued | — | order 39 passed the tax checks, app answered 402 quota exceeded (local team data) → order failed with note | /classic-checkout/ | not verifiable (env) |
| error notice on refused order | "We could not issue your invoice…" | — | "We could not issue your invoice. Please try again or contact us if the problem persists." | /classic-checkout/ | ✓ |
| billing country / postcode | taxes recalculated | — | not driven (shop zone is DE only) | — | to-verify |

#### UI walkthrough — block checkout (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Pay by invoice (Vorgio)" for single-rate cart | offered | — | "There are no payment methods available."; `wcSettings.paymentMethodData` empty, no vorgio script; Store API `payment_methods: ["vorgio"]` | /checkout/ | ✗ pre-existing, carried forward |
| availability on cart changes | re-evaluated | — | Store API toggles `[]`/`["vorgio"]` on remove-item, select-shipping-rate, add-item (answer 1) | /wp-json/wc/store/v1/cart | ✓ |

No nonce on checkout surfaces: they hold no discardable state the step touches.
Console: settings — `JQMIGRATE: Migrate is installed, version 3.6.0`; `[DOM] Multiple forms should be contained in their own form elements…` (verbose). Block checkout — `[WooCommerce] Dependency detection enabled…`; `JQMIGRATE…`; WARNING `An inline or unknown script accessed wc.wcBlocksRegistry without proper dependency declaration…`. Classic checkout — `JQMIGRATE…`. No errors.
Divergence: predicted the block checkout would show "Pay by invoice (Vorgio)" for a single-rate cart (plan inventory, surface map); it shows no payment method at all, because the plugin has no block integration.

## Step 4 — approved (2026-12-16)

snagio: ticked
commit: 51ca446

## Browser test (2026-12-16)

- **Result:** BLOCKED — TC-1 to TC-5 pass; TC-6 (invoice total = order total) could not run because the local Vorgio app was not available
- **Guide:** plans/issues/browser-tests/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md
- **Base URL / roles:** http://localhost:8080 · guest, admin
- **AC source:** plan + snapshot 2026-12-16 (the criteria name tests and docs; the cases test their browser-visible outcomes)
- **Tested by:** Claude (Playwright MCP)

Test data was set up through the admin UI of the throwaway wp-env shop: taxes on, DE 19 % standard and 7 % reduced rates, product "Vorgio reduced product" (#41, reduced rate). The boot recipe turns taxes off again on the next `up`. Orders #42 (mixed, refused) and #43 (19 %, failed at the unreachable app) are left in the shop.

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | docs name the one-rate limit (setting reworded) | PASS | label "Fallback tax rate (%)", help text says it applies only with taxes off and that otherwise the rate comes from the order |
| TC-2 | prices including tax (taxes off → fallback) | PASS | taxes off, cart €19,99: "Pay by invoice" offered |
| TC-3 | 19 % / 7 % orders accepted | PASS | DE billing: 19 % cart (€23,79) and 7 % cart (€10,69) both offer "Pay by invoice" |
| TC-4 | mixed order refused: gateway hidden | PASS | 19 % + 7 % cart (€34,48): no payment method offered |
| TC-5 | mixed order refused on pay-for-order page | PASS | order #42 → Failed, note "The order has items on different tax rates…No invoice was issued."; no API call; customer sees the generic notice (unchanged by design) |
| TC-6 | invoice total = order total | BLOCKED | app at :8000 was not running (and the step-4 review reported it answers 402 quota exceeded); order #43 (€23,79) passed the total check and failed only at the connection |

### Carry forward
- none

## Triage (2026-12-16)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | design · `src/Checkout/CheckoutHandler.php`, `src/Gateway.php` — refuse non-EUR orders (failed + note, no API call) and hide the gateway for non-EUR carts | Plan cut scope | fix | the app issues EUR only (`Invoice::recomputeTotals()`), so a USD order gets a EUR invoice with the same digits — a wrong invoice; same two files and the same refusal path as steps 3–4; default: compare `get_currency()` / `get_woocommerce_currency()` with `EUR` · S |

Already done / elsewhere: 2 owned by open issues — block-checkout payment method (Step 4 review) by 01a2644f-69f8-72ed-87f8-d5aea884f97f, per-position VAT by 01a26452-d71f-734d-9bbd-d8f274619a26. Browser test TC-6 BLOCKED: local app not running / quota — environment, not code.
Planning signal: none

## Step 5 — started (2026-12-16)

base_sha: 51ca44628c06222881c842e41e9aee08e3d8f51b
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md
dirty: plans/issues/browser-tests/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 5 — implemented (2026-12-16)

base_sha: 51ca44628c06222881c842e41e9aee08e3d8f51b

### Changed
- `src/Gateway.php` — new `CURRENCY = 'EUR'` and `isSupportedCurrency()` (trim + strtoupper, so case-safe); `is_available()` now returns false when a checkout cart exists and `get_woocommerce_currency()` (the currency active for the request, i.e. a switcher's choice) is not EUR. `cartHasOneTaxRate()` became `checkoutCart(): ?WC_Cart` so the no-cart / pay-for-order exemptions apply to both checks.
- `src/Checkout/CheckoutHandler.php` — `handle()` refuses an order whose own `get_currency()` is not EUR with the note "The order is in %1$s, but Vorgio issues invoices in %2$s only. No invoice was issued.", right after the token check and before the mixed-rate check, `operationIdFor()` and every stored state. Class docblock lists the currency refusal.
- `tests/Stubs/wp-rest.php` — `get_woocommerce_currency()` stub, `EUR` unless `$GLOBALS['vorgio_wc_test_currency']` is set; `tests/Pest.php` resets it.
- `tests/Unit/CheckoutHandlerTest.php` — USD order refused (note, no operation id, no payload/started-at saved, 0 requests, nothing scheduled); EUR order accepted while the shop's current currency is USD (reads the order's own currency); `eur` lower-case accepted.
- `tests/Unit/GatewayTest.php` — USD cart unavailable; EUR / `eur` cart available; no cart with shop currency USD available; pay-for-order page ignores the shop currency.
- `README.md`, `readme.txt` (FAQ + Unreleased changelog) — "Only EUR orders are covered so far" replaced by the EUR-only limit and what happens to non-EUR carts and orders.
- No `.pot` / `de_DE` update: `languages/` holds no translation files in this repo (empty directory), same as the earlier steps' new strings.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php → Tests:    86 passed (378 assertions)
composer lint → {"files":[]} (clean)
composer format → no files changed
composer stan → [OK] No errors
```
tree: 1bc81b9b52a197180cb2d66a270be3131d604341

### Self-critique
- Put the currency refusal after the "token not configured" check, not before it: a shop without a token fails every order anyway, and the token message is the more actionable one there. Before the tax check, since a non-EUR order's tax rate question is moot.
- The pay-for-order page keeps the gateway visible for any shop currency (consistent with the tax-rate check); a non-EUR order paid there relies on the `CheckoutHandler` refusal, as the plan's Risks state.
- Least sure: whether every currency switcher filters `woocommerce_currency` (what `get_woocommerce_currency()` reads) at the time `is_available()` runs; the common ones (WPML/WCML, Aelia, CURCY) do. A switcher that does not would still be caught by the order-side refusal.
- The block checkout's payment method registration was not touched; it asks `is_available()` through WooCommerce's own gateway list, as for the mixed-rate check in Step 4.

### Pressure-test questions for the reviewer
1. Is the currency refusal really before `operationIdFor()` and every `update_meta_data` (test asserts no operation id and no payload/started-at in the last save)?
2. Does `isSupportedCurrency()` read only the order's currency in `CheckoutHandler` (test: EUR order accepted while shop currency is USD)?
3. Is skipping the currency check on the pay-for-order page acceptable, given the order-side refusal?

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Pay by invoice" radio, shop currency EUR | offered for a EUR cart | — | `payment_method` inputs: `["vorgio"]`, Total €19,99 | /classic-checkout/ | ✓ |
| same, after `wp option update woocommerce_currency USD`, reload | not offered for a non-EUR cart | — | `payment_method` inputs: `[]`, Total $19,99 | /classic-checkout/ | ✓ |
| same, currency back to EUR, reload | offered again | — | `payment_method` inputs: `["vorgio"]`, Total €19,99 | /classic-checkout/ | ✓ |

Nonce: not applicable — availability is computed, the surface holds no free-text state this step adds.
Console: `[LOG] JQMIGRATE: Migrate is installed, version 3.6.0 @ http://localhost:8080/wp-includes/js/jquery/jquery-migrate.min.js?ver=3.6.0:2` (×4), no errors, no warnings.
Divergence: predicted WooCommerce's "no available payment methods" text in the USD case; the check read only the radio list (empty), not that notice. The local shop was booted for this pass (`bin/wp-env.sh up`) and stopped again (`down`); the currency option is back on EUR.

## Step 5 — reviewed (2026-12-16)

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
Goal: `handle()` refuses non-EUR orders before `operationIdFor()` and every stored state; `is_available()` false for a non-EUR checkout cart, true without a cart / on pay-for-order; README.md + readme.txt FAQ and changelog name the EUR-only limit — all three bullets met · Verify (tree MATCH, re-run): `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php` → 86 passed (378 assertions); `composer lint` → `"files":[]` · `composer stan` → [OK] No errors, no baseline/ignore added · conventions: Non-negotiables (refusal with clear order note, no API call, string via `__()` with text domain and translators comment), Framework correctness (strict_types kept, WC APIs `get_currency()` / `get_woocommerce_currency()`), Tests & hygiene (stub extended in `tests/Stubs/wp-rest.php`, reset in `tests/Pest.php`, responses via existing mocked SDK helpers), Static analysis · self-critique claims verified (refusal after token check, before tax check; pay-for-order exemption shared through `checkoutCart()`; block checkout reads `is_available()`) · short walkthrough in log reads as evidence (radio list `["vorgio"]` → `[]` → `["vorgio"]`, console clean).

### Answers to the pressure-test questions
1. Yes. `src/Checkout/CheckoutHandler.php` handle(): the currency check returns right after the token check and before `SdkFactory::settings()`, the tax check, `operationIdFor()`, `storeFirstPayload()` and `META_CHECKOUT_STARTED_AT`. The USD test asserts empty operation id meta, none of the three keys in the last save, 0 SDK requests and nothing scheduled — green.
2. Yes. `CheckoutHandler` passes only `$order->get_currency()` to `Gateway::isSupportedCurrency()`; `get_woocommerce_currency()` appears only in `Gateway::is_available()`. Test "judges the order by its own currency" (shop USD, order EUR → on-hold, 1 request) is green; case-safety via `strtoupper(trim())`, covered by the `eur` tests on both sides.
3. Acceptable. It matches the Step 4 mixed-rate exemption (the pay-for-order order is not the session cart, so `get_woocommerce_currency()` would be the wrong source), the plan's Risks name this, and the order-side refusal leaves the order `failed` with a note, no invoice issued.

## Step 5 — approved (2026-12-16)

snagio: ticked
commit: dd68ea8

## Browser test (2026-12-16)

- **Result:** BLOCKED — TC-1 to TC-5 and TC-7 pass; TC-6 (invoice total = order total) could not run because the local Vorgio app refuses the checkout with 402 quota exceeded
- **Guide:** plans/issues/browser-tests/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md
- **Base URL / roles:** http://localhost:8080 · guest, admin
- **AC source:** plan + snapshot 2026-12-16 (TC-7 derived from the issue's out-of-scope note on non-EUR orders)
- **Tested by:** Claude (Playwright MCP)

Re-run after step 5: TC-6 (blocked last run), TC-2–TC-5 (surfaces step 5 changed), TC-7 new; TC-1 carried. Shop booted with `bin/wp-env.sh up` and the app with `php artisan serve` (both stopped again). Taxes turned on through the admin UI for TC-3–TC-7 and off again afterwards; the currency went to USD for TC-7 and back to EUR. Order #42 was set back to Pending payment through the order edit screen for TC-5; order #44 is new (failed at the app's quota).

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | setting reworded as fallback rate | PASS (carried from 2026-12-16) | gateway settings untouched by step 5 |
| TC-2 | taxes off → fallback, gateway offered | PASS | totals without tax line, methods ["vorgio"] |
| TC-3 | 19 % / 7 % carts offered the gateway | PASS | DE: €23,79 (19 %) and €10,69 (7 %), both ["vorgio"] |
| TC-4 | mixed cart: gateway hidden | PASS | €34,48 with 19 % + 7 % lines → no payment method |
| TC-5 | mixed order refused on pay-for-order | PASS | order #42 → Failed, note "…different tax rates… No invoice was issued.", no request to the app |
| TC-6 | invoice total = order total | BLOCKED | order #44 (€23,79) passed the plugin's total check; app answered 402 "clients quota exceeded on the free plan (22 / 10 used)"; app data not altered |
| TC-7 | non-EUR cart: gateway hidden (derived) | PASS | USD: no payment method; back to EUR: ["vorgio"] |

### Carry forward
- none

## Full suite (2026-12-16)

- **Result:** RED — Tests: 1 failed, 228 passed (853 assertions). ScoperConfigTest: 'WC', 'get_woocommerce_currency', 'is_checkout_pay_page' (new calls in steps 4–5) are scoped by the release build.

## Step 6 — started (2026-12-16)

base_sha: 088e3b9eb0a9052a8b2a4856d98b44b4c7f53885
mode: fresh
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.log.md
dirty: plans/issues/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md

## Step 6 — implemented (2026-12-16)

base_sha: 088e3b9eb0a9052a8b2a4856d98b44b4c7f53885

### Changed
- `scoper.inc.php` — `exclude-classes` gains `WC_Cart`, `WC_Order_Item_Tax`, `WC_Tax` (exact names); `exclude-functions` gains exact `WC`, `get_woocommerce_currency`, `is_checkout_pay_page`, with a comment that the regex is case-sensitive (`wc` ≠ `WC`). Exact names, no prefixes, so no vendor symbol can slip out of scoping.
- `tests/Unit/ScoperConfigTest.php` — new class check: every global class `src` references (top-level `use` imports incl. aliases and comma lists, fully qualified `\Foo` in `new`/`instanceof`/static call/`extends`/`implements`/param, return and catch types, `class_exists()`/`interface_exists()` string literals) that PHP does not provide must match `exclude-classes`. Shared helpers `vorgio_test_scoper_config()` and `vorgio_test_scoper_entry_matches()` (regex entries as written, exact entries case-insensitive like PHP-Scoper's `SymbolRegistry`); the function check now uses the same matcher, so exact-name entries no longer go to `preg_match`.
- `tests/Unit/ScoperConfigTest.php` — fixture test for the scanner itself: proves it reads each reference form above and skips namespaced imports (plugin and vendor), `use function`/`use const`, a trait `use`, a closure `use (…)`, unqualified local classes, namespaced `class_exists()` strings, `\sprintf(` and `\PHP_EOL`.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/ScoperConfigTest.php (old config, new class check) → FAILED … +[0 => 'WC_Cart', 1 => 'WC_Order_Item_Tax', 2 => 'WC_Tax'] (function check also RED: WC, get_woocommerce_currency, is_checkout_pay_page)
vendor/bin/pest tests/Unit/ScoperConfigTest.php → Tests:    3 passed (3 assertions)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
composer build → ==> Built …/dist/vorgio-for-woocommerce-0.1.0.zip; then grep -rn 'Vendor\\\(WC\|get_woocommerce_currency\|is_checkout_pay_page\)' build/output/src → no output (exit 1); build/output/src/Gateway.php and Checkout/OrderTaxRate.php show `use WC_Cart;` / `use WC_Tax;` / `WC()` / `is_checkout_pay_page()` unprefixed · tree eacebdf44de6dc69e696cb0001b0c8b3484fca75
tree: eacebdf44de6dc69e696cb0001b0c8b3484fca75

Note: `scoper.inc.php` lies outside the php-cs-fixer finder (`src`, `tests`), so `composer lint` covers only the test file; the config change is three list entries and a comment.

### Self-critique
- First draft counted every single-segment fully qualified name as a class; `\sprintf(` and `\PHP_EOL` would have been flagged. Now a FQN followed by `(` (not after `new`) is a call, and an ALL-CAPS FQN not after `new`/`instanceof` and not followed by `::` is a constant. Least sure: an all-caps global class name (e.g. `\WC` as a class) used only as a type would be skipped — none exists in WordPress/WooCommerce class names the plugin uses.
- Unqualified class names in a namespaced file resolve to that namespace and are intentionally not read; `src` has no file in the global namespace. A future global-namespace file under `src` would need the unqualified form added.
- Considered a broader `/^WC_/` regex for classes (simpler); rejected per the step's risk note — exact names keep the list honest and the test now forces each new one to be added.
- Did not extend the function scanner to fully qualified calls (`\WC()`); out of scope, and `src` uses none.

### Pressure-test questions for the reviewer
1. Does the fixture in "reads every way the source can reference a global class" cover a form `src` could plausibly use that the scanner still misses (e.g. `static fn (): \Foo`, attributes `#[\Foo]`)? Attributes are FQN tokens and would be read as classes.
2. Is the case-insensitive exact-name match right for both lists? Confirmed in `vendor/humbug/php-scoper/src/Symbol/SymbolRegistry.php` (`strtolower` for classes and functions, not constants).
3. Does anything in the scoped vendor tree define or call a global named `WC_Cart`/`WC_Tax`/`WC_Order_Item_Tax`/`WC`/`get_woocommerce_currency`/`is_checkout_pay_page` that should have stayed prefixed? (grep of the vendor sources: none.)

## Step 6 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `tests/Unit/ScoperConfigTest.php:200` — the top-level `use` scanner read group imports wrong: `use Vorgio\Grouped\{First, Second}` reported `Second` as global, `use Single\{A}` reported `Single` (a false RED, not a miss; `src` has no group import today). A `{` in the import now discards the statement; fixture gains both forms (`:67-68`). +12/−2 lines — `vendor/bin/pest tests/Unit/ScoperConfigTest.php` → 3 passed; `composer lint` clean; `composer stan` → [OK] No errors

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal: `exclude-classes` has exact `WC_Cart`, `WC_Order_Item_Tax`, `WC_Tax`; `exclude-functions` has exact `WC`, `get_woocommerce_currency`, `is_checkout_pay_page` (no prefix patterns, so no vendor symbol unscoped) · `vendor/bin/pest tests/Unit/ScoperConfigTest.php` → 3 passed; same file against the base `scoper.inc.php` (088e3b9) → 2 failed (`WC`; `WC_Cart`, `WC_Order_Item_Tax`, `WC_Tax`), config restored · `composer build` + grep (logged, unaffected: only deploy/pending/…md changed) · `composer lint` clean · `composer stan` [OK] No errors · conventions: Non-negotiables (scoped vendor: source changed, not build output), Tests & hygiene, Static analysis · self-critique: FQN-call and ALL-CAPS-constant heuristics confirmed in the scanner and fixture; unqualified names correctly ignored in namespaced files · walkthrough n/a (`none`)

### Answers to the pressure-test questions
1. `static fn (): \Foo` and `#[\Foo]` are both `T_NAME_FULLY_QUALIFIED` not followed by `(` (an attribute with args, `#[\Foo(…)]`, would be skipped as a "call" — `src` has no attributes, accepted). The one real gap was group `use` imports, fixed in review above.
2. Yes: `vendor/humbug/php-scoper/src/Symbol/SymbolRegistry.php:97` lowercases the symbol for exact matching, `:104` runs the regex on the original symbol — matches `vorgio_test_scoper_entry_matches()` (exact = `strcasecmp`, regex as written).
3. No: grep of `vendor/vorgio`, `vendor/guzzlehttp`, `vendor/psr` for the six names (and `function WC`) → no hits.

## Step 6 — approved (2026-12-16)

snagio: ticked
commit: 3735fd7

## Browser test (2026-12-16)

- **Result:** BLOCKED — TC-1 to TC-5 and TC-7 pass (carried); TC-6 (invoice total = order total) still cannot run because the local Vorgio app refuses the checkout with 402 quota exceeded
- **Guide:** plans/issues/browser-tests/01a2644f-6a33-72db-969c-1caa9f270858-vorgio-for-woocommerce-take-the-tax-rate-from-the-order-and.md
- **Base URL / roles:** http://localhost:8080 · guest, admin
- **AC source:** plan + snapshot 2026-12-16 (TC-7 derived from the issue's out-of-scope note on non-EUR orders)
- **Tested by:** Claude (Playwright MCP)

Re-run after step 6: TC-6 only (blocked last run). Step 6 touched only `scoper.inc.php` and `tests/Unit/ScoperConfigTest.php` (release build config; no browser surface, wp-env runs the unscoped checkout), so every other case is carried. Shop booted with `bin/wp-env.sh up` and the app with `php artisan serve` (both stopped again). Taxes turned on through the admin UI for TC-6 and off again afterwards; order #45 is new (failed at the app's quota).

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | setting reworded as fallback rate | PASS (carried from 2026-12-16) | gateway settings untouched by step 6 |
| TC-2 | taxes off → fallback, gateway offered | PASS (carried from 2026-12-16) | no surface changed in step 6 |
| TC-3 | 19 % / 7 % carts offered the gateway | PASS (carried from 2026-12-16) | no surface changed in step 6 |
| TC-4 | mixed cart: gateway hidden | PASS (carried from 2026-12-16) | no surface changed in step 6 |
| TC-5 | mixed order refused on pay-for-order | PASS (carried from 2026-12-16) | no surface changed in step 6 |
| TC-6 | invoice total = order total | BLOCKED | order #45 (€19,99 + 19 % €3,80 = €23,79, methods ["vorgio"]) passed the plugin's total check; app answered 402 "clients quota exceeded on the free plan (22 / 10 used)"; app data not altered |
| TC-7 | non-EUR cart: gateway hidden (derived) | PASS (carried from 2026-12-16) | no surface changed in step 6 |

### Carry forward
- none

## Full suite (2026-12-16)

- **Result:** GREEN — composer test after Step 6, reported by the user
