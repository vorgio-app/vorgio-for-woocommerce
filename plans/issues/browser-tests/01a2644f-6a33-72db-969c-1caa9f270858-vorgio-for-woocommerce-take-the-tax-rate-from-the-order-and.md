# Browser test: 01a2644f-6a33-72db-969c-1caa9f270858 — vorgio-for-woocommerce: take the tax rate from the order and refuse orders the single-rate invoice cannot represent

**Date:** 2026-12-16 · **Branch:** main · **Base URL:** http://localhost:8080
**Re-run (2026-12-16, after step 6):** TC-6 — blocked last run. Step 6 changed only `scoper.inc.php` and `tests/Unit/ScoperConfigTest.php` (release build config, no browser surface; wp-env runs the unscoped checkout), so TC-1 to TC-5 and TC-7 are carried from the previous run.
**Previous re-run (2026-12-16, after step 5):** TC-6 — blocked last run; TC-2, TC-3, TC-4 — classic checkout availability changed in step 5 (`Gateway::is_available()`); TC-5 — `CheckoutHandler::handle()` changed in step 5; TC-7 — new, **derived** from the issue's out-of-scope note on non-EUR orders that step 5 implemented. TC-1 — gateway settings untouched by step 5, carried from 2026-12-16.
**AC source:** plan + snapshot 2026-12-16. The three criteria are about the unit tests and the docs; the cases below test their browser-visible outcomes (gateway offered or hidden, refusal of a mixed order, settings wording, invoice total) — every case maps to a criterion, none adds one.

## Preconditions

- **Role / user:** guest (shop) and `admin` (wp-admin, credentials from the conventions)
- **Test data:** product `VORGIO-TEST-1` (19,99 €, standard class) from the boot recipe. For TC-3 to TC-5, set up through the admin UI of the throwaway wp-env shop: turn on "Enable tax rates and calculations" (WooCommerce → Settings → General), add a DE 19 % standard rate and a DE 7 % reduced rate (WooCommerce → Settings → Tax), and create a product "Vorgio reduced product" (9,99 €, tax class "Reduced rate"). TC-6 needs the local Vorgio app at `http://localhost:8000` accepting a checkout **(user)**.

## Test cases

### TC-1 — The gateway setting is reworded as the fallback rate

**AC:** "Docs and readme name the one-rate limit."
**Status:** `PASS`

1. Navigate to `/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio` as admin.
2. Expect: the field is labelled **Fallback tax rate (%)**; its help text says it is used only while WooCommerce taxes are off and that with taxes on each invoice takes the rate from its order.

**Expected:** no field still called "Tax rate (%)" claiming Vorgio computes totals from it.
**Evidence:** (carried from 2026-12-16) label "Fallback tax rate (%)", help text says it applies only with taxes off

---

### TC-2 — Taxes off: the gateway is offered (fallback rate)

**AC:** "Tests: … prices entered including tax …"
**Status:** `PASS`

1. With WooCommerce taxes off, add `VORGIO-TEST-1` to the cart (`/?add-to-cart=12`).
2. Navigate to `/classic-checkout/`.
3. Expect: **Pay by invoice (Vorgio)** is listed as a payment method; no PHP error or console error.

**Expected:** the gateway is offered for a taxes-off cart.
**Evidence:** re-run: taxes off, VORGIO-TEST-1 ×2, totals €39,98 without a tax line; payment methods ["vorgio"] ("Pay by invoice"); no console errors

---

### TC-3 — Taxes on, one rate (19 %): the gateway is offered

**AC:** "Tests: 19 % order, 7 % order, 0 % order, …"
**Status:** `PASS`

1. Taxes on, DE 19 % / 7 % rates configured. Empty cart, add `VORGIO-TEST-1` only.
2. Navigate to `/classic-checkout/`, billing country Germany.
3. Expect: the order review shows 19 % VAT; **Pay by invoice (Vorgio)** is listed.
4. Replace the cart with "Vorgio reduced product" only. Expect: 7 % VAT shown; the gateway is listed.

**Expected:** a cart on a single rate is offered the gateway, whatever that rate is.
**Evidence:** re-run: billing DE, fresh guest session per cart: 19 % cart MwSt. 19 % €3,80, total €23,79 → ["vorgio"]; 7 % cart MwSt. 7 % €0,70, total €10,69 → ["vorgio"]; update_order_review 200, no console errors

---

### TC-4 — Taxes on, mixed rates (19 % + 7 %): the gateway is not offered (negative)

**AC:** "Tests: … mixed order refused …"
**Status:** `PASS`

1. Cart with `VORGIO-TEST-1` and "Vorgio reduced product".
2. Navigate to `/classic-checkout/`, billing country Germany.
3. Expect: both VAT rates in the totals; **Pay by invoice (Vorgio)** is not listed.

**Expected:** the gateway is hidden for a mixed-rate cart.
**Evidence:** re-run: both products, MwSt. 19 % €3,80 + 7 % €0,70, total €34,48 → no payment method, "Sorry, it seems that there are no available payment methods…" (.playwright-mcp/01a2644f-tc-4-mixed-rerun.png)

---

### TC-5 — A mixed-rate order paid on the pay-for-order page is refused before any API call

**AC:** "Tests: … mixed order refused …"
**Status:** `PASS`

1. As admin, create an order (WooCommerce → Orders → Add order) with both products, billing country Germany, recalculate taxes, status "Pending payment", save.
2. Open its customer payment page (`/checkout/order-pay/<id>/?pay_for_order=true&key=…`), pick **Pay by invoice (Vorgio)**, click **Pay for order**.
3. Expect: an error notice (the generic "We could not issue your invoice…"; the plan keeps it unchanged); the order is "Failed" with a note saying why; no Vorgio invoice / no request to the app.

**Expected:** the order is refused with a clear message and note, no invoice is created.
**Evidence:** re-run: order #42 set back to Pending payment in the order edit screen; order-pay page (guest, email verified) offers "Pay by invoice"; Pay for order → generic notice; order Failed, new note 21:34 "Vorgio checkout failed: The order has items on different tax rates… No invoice was issued."; app request log shows no new request (.playwright-mcp/01a2644f-tc-5-pay-for-order.png)

---

### TC-6 — A single-rate order creates a Vorgio invoice whose total equals the order total

**AC:** "For each accepted case the test asserts net sum × (1 + rate) equals the order total within rounding."
**Status:** `BLOCKED`

1. Taxes on, cart with `VORGIO-TEST-1` only, classic checkout, billing in Germany, **Pay by invoice (Vorgio)**, place the order.
2. Expect: order received page; the order's "Vorgio invoice" panel shows an invoice; the invoice total in the app equals the order total (23,79 € incl. 19 %).

**Expected:** invoice total = order total.
**Evidence:** re-run after step 6: taxes on via admin UI, guest checkout €19,99 + MwSt. 19 % €3,80 = €23,79, methods ["vorgio"]; order #45 passed the plugin's total check, POST /api/v1/checkouts answered "Quota exceeded: clients quota exceeded on the free plan (22 / 10 used). (402)" → generic notice, order Failed, no invoice to compare; app data not altered; taxes turned off again (.playwright-mcp/01a2644f-tc-6-order-rerun2.png). Earlier run: order #44, same 402.

---

### TC-7 — A non-EUR cart is not offered the gateway (negative, derived)

**AC:** derived — the issue's Out of scope: "refuse non-EUR orders if the app only issues EUR" (implemented in step 5)
**Status:** `PASS`

1. As admin, WooCommerce → Settings → General, set **Currency** to US Dollar, save.
2. As guest, cart with `VORGIO-TEST-1`, open `/classic-checkout/`, billing country Germany.
3. Expect: **Pay by invoice** is not listed.
4. Set the currency back to Euro, reload the checkout. Expect: **Pay by invoice** is listed again.

**Expected:** the gateway is hidden for a non-EUR cart and back for EUR.
**Evidence:** USD: total $23,79, payment methods [] and "Sorry, it seems that there are no available payment methods…" (.playwright-mcp/01a2644f-tc-7-usd.png); back to EUR: total €23,79, ["vorgio"]; no console errors

---
