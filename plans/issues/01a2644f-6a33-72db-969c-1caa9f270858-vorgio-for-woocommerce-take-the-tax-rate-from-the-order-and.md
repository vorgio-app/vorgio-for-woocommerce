# Plan: vorgio-for-woocommerce: take the tax rate from the order and refuse orders the single-rate invoice cannot represent

- **Issue:** `01a2644f-6a33-72db-969c-1caa9f270858`
- **Type:** improvement
- **Plan written:** 2026-12-16

## Context

`PayloadBuilder` sends `invoice.tax_rate` and `client.vat` from the gateway setting "Tax rate (%)" (default 19), whatever the order's own taxes are. `LineItemMapper` sends net line amounts. The app computes VAT once over the net total with that one rate (`Invoice::recomputeTotals()`: `tax = round(net × rate / 100)`, EUR only). So the Vorgio invoice total differs from the order total whenever the order is not taxed at exactly the configured rate. After this issue the rate comes from the order's own tax lines. An order with more than one rate is refused: the gateway is hidden for such a cart, and `CheckoutHandler` refuses the order. The expected invoice total is checked against `$order->get_total()` before any API call. When WooCommerce taxes are turned off, the setting becomes the fallback: prices are read as gross at that rate. The work lands in `src/Checkout` (a new `OrderTaxRate`, `PayloadBuilder`, `LineItemMapper`, `CheckoutHandler`), `src/Gateway.php`, the stubs and the docs.

## Design decisions

**D1 — One resolver, `Checkout\OrderTaxRate`, decides the rate for an order and for a cart.** A line's rate is the percent of the tax rate ids it carries (`get_taxes()`, rate percent from the order's `WC_Order_Item_Tax::get_rate_percent()`; for a cart, `line_tax_data` and `WC_Tax::get_rate_percent_value()`). A line with no tax counts as 0 %, and lines with a zero net amount are ignored. All lines on one rate → that rate. Different rates, or a line with more than one rate id → mixed (refused).
**D2 — WooCommerce taxes off (`wc_tax_enabled()` false) → the setting is the fallback rate, and prices are gross.** `LineItemMapper` turns every amount into net, `round(gross ÷ (1 + rate/100))`, and the payload carries the fallback rate. With taxes on, the setting is never used.
**D3 — The total check uses the app's own formula.** Expected = `net + round(net × rate / 100)` against `round(get_total() × 100)`. A difference of 0 passes silently. A difference of 1 cent per position or less is logged (ids and cents only) and passes. Anything larger fails the order with a note and makes no API call.
**D4 — Mixed-rate and total refusals happen in `CheckoutHandler::handle()` before the operation id is minted.** The total check needs the position ids, so it runs after the build and before the first payload is stored. A refused order is `failed` with a clear note and nothing is stored to replay.
**D5 — `Gateway::is_available()` checks the cart's computed taxes, not its tax classes.** Tax classes alone don't decide the rate: the rate depends on location, and a "Zero rate" class item mixed with a taxed one must also count as mixed. Without a cart (admin, pay-for-order page), availability is unchanged and `CheckoutHandler` is the defence.

## Acceptance criteria

- [ ] Tests: 19 % order, 7 % order, 0 % order, mixed order refused, prices entered including tax, discount coupon, shipping with tax, total check.
- [ ] For each accepted case the test asserts net sum × (1 + rate) equals the order total within rounding.
- [ ] Docs and readme name the one-rate limit.

## Steps

<!-- Ladder: 2 Behaviour → 2 Behaviour → 2 Behaviour → 3 Admin / checkout UI + 4 Docs -->

### Step 1 — Take the invoice tax rate from the order's own tax lines — ✅ done

- **Goal:** `OrderTaxRate::forOrder()` returns one rate, 0, or "mixed" for an order with taxes on. `PayloadBuilder` sends that rate as `invoice.tax_rate` and `client.vat` instead of the setting. The stubs carry per-line taxes, tax items and `wc_tax_enabled()`.
- **Files:** `src/Checkout/OrderTaxRate.php` (new), `src/Checkout/PayloadBuilder.php`, `tests/Stubs/wc-classes.php` (item `get_taxes()`, `WC_Order_Item_Tax` stub, `get_items('tax')`), `tests/Stubs/wp-functions.php` (`wc_tax_enabled()`, switchable), `tests/Unit/OrderTaxRateTest.php` (new), `tests/Unit/PayloadBuilderTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/OrderTaxRateTest.php tests/Unit/PayloadBuilderTest.php`: 19 %, 7 %, 0 % (no tax lines), taxed shipping, taxed fee, coupon, prices entered incl. tax, a mixed order (7 % + 19 %, and 19 % item + untaxed shipping) detected as mixed, and a line with two rate ids detected as mixed. `composer lint` clean.
- **Review hardest:** which lines count. Zero-amount lines (free shipping, a 100 % coupon) must be ignored, an untaxed non-zero line counts as 0 %, and the rate percent comes from the order's tax items, not from a live `WC_Tax` lookup that may have changed since.
- **Risks:** Existing `PayloadBuilderTest` cases assert `tax_rate` 19 from settings; they change to order-driven expectations. `CheckoutHandler::amounts()` compares `tax_rate`, so an order mid-flight at upgrade won't replay a first payload built with the old rate. It fails safely to the reconciler.
- **Walkthrough:** none

### Step 2 — Read taxes-off prices as gross at the fallback rate — ✅ done

- **Goal:** With `wc_tax_enabled()` false, `OrderTaxRate` returns the setting's rate (default 19). `LineItemMapper` converts items, shipping, fees, discount and the `wc-order` fallback position from gross to net at that rate. `PayloadBuilder` passes the rate through, and taxes-on orders are unchanged.
- **Files:** `src/Checkout/OrderTaxRate.php`, `src/Checkout/LineItemMapper.php`, `src/Checkout/PayloadBuilder.php`, `tests/Unit/LineItemMapperTest.php`, `tests/Unit/PayloadBuilderTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/OrderTaxRateTest.php`: a taxes-off order at fallback 19 and at fallback 0 yields net positions whose `net + round(net × rate/100)` equals the order total within 1 cent per position. Position ids stay unchanged (idempotency). `composer lint` clean.
- **Review hardest:** that the conversion applies to every amount, the negative discount position included, and only when taxes are off. A taxes-on order must map byte-for-byte as before, or the idempotency replay breaks.
- **Risks:** The `LineItemMapper` class docblock describes net subtotals. Update it to name the gross case.
- **Walkthrough:** none

### Step 3 — Refuse mixed-rate orders and check the total before calling Vorgio — ✅ done

- **Goal:** `CheckoutHandler::handle()` fails a mixed-rate order with a clear note before minting an operation id. After the build it compares the expected invoice total with `get_total()` (D3): it logs a rounding difference and fails anything larger, with no API call and no stored payload. The shared fixture `vorgio_test_checkout_order()` gets a consistent total.
- **Files:** `src/Checkout/CheckoutHandler.php`, `src/Checkout/OrderTaxRate.php` (expected-total helper), `tests/Pest.php`, `tests/Unit/CheckoutHandlerTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php tests/Unit/OrphanReconcilerTest.php`. New cases: 19 %, 7 %, 0 %, taxed shipping, coupon, prices incl. tax and taxes-off each accepted, each asserting `net + round(net × rate/100)` equals the order total within rounding. A mixed order is refused with its note and no request in the SDK history. A total off by more than the tolerance is refused, and one off by 1 cent passes and logs. `composer lint` clean.
- **Review hardest:** ordering inside `handle()`. A refusal must happen before `storeFirstPayload()`, `META_CHECKOUT_STARTED_AT` and the API call, and must never schedule the `OrphanReconciler`. A retry of a refused order whose cart was fixed must go through normally.
- **Risks:** Every test that runs `handle()` through the shared fixture depends on its new total: Gateway, Webhook (take-over), OrphanReconciler. The log line must carry no PII (order id, cents, rate only).
- **Walkthrough:** none

**Sibling inventory: where the "one rate per order" rule and the invoice amounts are decided** (`grep -rn "tax_rate\|'vat'\|get_total()\|get_subtotal()\|get_discount_total()\|is_available" src/`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Checkout/PayloadBuilder.php:55` `client.vat` from setting | yes | Step 1 |
| `src/Checkout/PayloadBuilder.php:62` `invoice.tax_rate` from setting | yes, the reported one | Step 1 |
| `src/Checkout/LineItemMapper.php:76,85,111,115,133` amounts | only when taxes are off (gross) | Step 2 |
| `src/Checkout/CheckoutHandler.php` `handle()` (classic, block, pay-for-order via `process_payment`) | no refusal, no total check | Step 3 |
| `src/Checkout/CheckoutHandler.php:311` `amounts()` | no — compares whatever the payload carries | — |
| `src/Gateway.php:198` `is_available()` | offered for mixed carts | Step 4 |
| `src/Gateway.php:134` `tax_rate` field description | promises the rate is always used | Step 4 |

### Step 4 — Hide the gateway for mixed-rate carts, reword the setting, document the one-rate limit — ✅ done

- **Goal:** `Gateway::is_available()` returns false when `WC()->cart` exists and `OrderTaxRate::forCart()` says mixed. The "Tax rate (%)" field is renamed to "Fallback tax rate (%)", and its description says it applies only when WooCommerce taxes are off and prices are read as gross. README.md and the readme.txt FAQ (plus a changelog line) state the limit: one tax rate per order. Mixed carts don't offer the gateway, taxes-off shops use the fallback, and non-EUR orders are not covered yet.
- **Files:** `src/Gateway.php`, `src/Checkout/OrderTaxRate.php` (`forCart()`), `tests/Stubs/wp-rest.php` (`WC()` with a cart stub, `WC_Tax::get_rate_percent_value()`), `tests/Unit/GatewayTest.php`, `README.md`, `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/OrderTaxRateTest.php`: available for a single-rate cart and for no cart, unavailable for a 7 % + 19 % cart and for 19 % + untaxed shipping, and the field key `tax_rate` is kept. `composer lint` clean.
- **Review hardest:** that `is_available()` never fatals without a cart or before totals are calculated (admin, REST, cron). The settings key stays `tax_rate`, so saved values survive.
- **Risks:** The block checkout reads availability through the Store API, and a cart change (a coupon, the shipping method, the address changing the rate) must re-evaluate it. That is checked in the walkthrough. The plugin has no `languages/` directory, so no `.pot` to update.
- **Walkthrough:** full (gateway settings, classic checkout, block checkout)

**Control inventory: gateway settings**

| control | what its label promises | status |
|---|---|---|
| "Tax rate (%)" → "Fallback tax rate (%)" | used only when WC taxes are off | touched |
| Enable / Disable, Title, Description | gateway shown with these texts | untouched — to verify |
| Vorgio API token, Vorgio base URL, Webhook secret | stored; secrets as password fields | untouched — to verify |
| Fulfilment trigger, Status after trigger, Default invoice language | stored select values | untouched — to verify |
| Sender name override, Payment terms (days) | stored | untouched — to verify |
| Email subject, Email body, Debug logging | stored | untouched — to verify |
| "Save changes" | persists every field, defaults written | untouched — to verify |

**Control inventory: classic checkout / block checkout**

| control | what its label promises | status |
|---|---|---|
| "Pay by invoice (Vorgio)" payment option | offered for a single-rate cart | touched |
| same option for a mixed-rate cart | not offered | touched |
| other payment methods | still offered | untouched — to verify |
| coupon field (apply / remove) | totals recalculated, availability re-evaluated | untouched — to verify |
| shipping method choice, billing country / postcode | totals and taxes recalculated | untouched — to verify |
| "Place order" | order placed, invoice issued, redirect to thank-you | untouched — to verify |
| error notice on refused order | "We could not issue your invoice…" | untouched — to verify |
- **Also:** design · S · `src/Gateway.php:134` — the reworded "Fallback tax rate (%)" description should also say that an empty or out-of-range value means 19 % (`OrderTaxRate::fallback()`, Step 2); before Step 2 an empty field cast to 0 %

### Step 5 — Refuse non-EUR orders and hide the gateway for non-EUR carts — ✅ done

- **Goal:** The Vorgio app issues EUR only (`Invoice::recomputeTotals()` uses `Money::ofMinor(…, 'EUR')`), so:
  - `CheckoutHandler::handle()` fails an order whose `get_currency()` is not `EUR`, with a clear note, before the operation id is minted. No API call is made and no payload is stored. (Triage #1)
  - `Gateway::is_available()` returns false when a cart exists and `get_woocommerce_currency()` is not `EUR`.
  - The README.md section on tax rates and the readme.txt FAQ name the EUR-only limit in place of "non-EUR orders are not covered yet".
- **Files:** `src/Checkout/CheckoutHandler.php`, `src/Gateway.php`, `tests/Stubs/wp-rest.php` or `tests/Stubs/wp-functions.php` (a switchable `get_woocommerce_currency()`), `tests/Unit/CheckoutHandlerTest.php`, `tests/Unit/GatewayTest.php`, `README.md` + `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/GatewayTest.php`.
  - A USD order is refused with its note, with no request in the SDK history and no orphan check scheduled.
  - A EUR order goes through as before.
  - A USD cart is unavailable; a EUR cart and no cart are available.
  - `composer lint` is clean.
- **Review hardest:** that the currency refusal sits before `operationIdFor()` and every stored state, like the mixed-rate refusal. Also that the comparison is case-safe and reads the order's own currency, not the shop's current one.
- **Risks:** A shop that runs a currency switcher can offer EUR and other currencies side by side, so the cart check must read the currency active at checkout. The pay-for-order page (no cart) relies on the `CheckoutHandler` refusal.
- **Walkthrough:** short (classic checkout)

### Step 6 — Keep the new WooCommerce functions and classes unscoped in the release build — ✅ done

- **Goal:** The release build no longer prefixes the WooCommerce symbols that steps 1–5 started to use. This was found by the full suite (RED: `ScoperConfigTest`) and confirmed in `build/output/src`.
  - **Functions:** `scoper.inc.php` `exclude-functions` covers `WC`, `get_woocommerce_currency` and `is_checkout_pay_page`. The pattern is case-sensitive, so `wc` does not match `WC`. Today the build rewrites `function_exists('…Vendor\is_checkout_pay_page')`.
  - **Classes:** `exclude-classes` covers `WC_Cart`, `WC_Tax` and `WC_Order_Item_Tax`. Today the build writes `use Vorgio\WooCommerce\Vendor\WC_Cart` and the like into `Gateway.php` and `OrderTaxRate.php`. The `instanceof` checks would then always be false, and `WC_Tax::` calls would be fatal.
  - **Test:** `ScoperConfigTest` gains a class check like the function check. Every global class the plugin source references (`use`, `instanceof`, `new`, static calls, `class_exists`) that PHP itself does not provide must match `exclude-classes`. A missing class then fails the test the way a missing function does.
- **Files:** `scoper.inc.php`, `tests/Unit/ScoperConfigTest.php`
- **Verify:**
  - `vendor/bin/pest tests/Unit/ScoperConfigTest.php` passes.
  - The new class check fails on the old config (seen failing first).
  - After `composer build`, `grep -rn 'Vendor\\\\\(WC\|get_woocommerce_currency\|is_checkout_pay_page\)' build/output/src` prints nothing.
  - `composer lint` is clean.
- **Review hardest:** that the class check reads every way a class is referenced, including `use` imports and docblock-free `instanceof`. It must also not flag the plugin's own namespace or the scoped vendor's.
- **Risks:** A pattern that is too broad could leave a vendor (Guzzle/SDK) symbol unscoped. Prefer exact names over prefixes.
- **Walkthrough:** none
