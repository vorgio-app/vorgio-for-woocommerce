# Browser test: 01a2644f-6a33-72db-969c-1caa9f270858 — vorgio-for-woocommerce: take the tax rate from the order and refuse orders the single-rate invoice cannot represent

**Date:** 2026-12-16 · **Branch:** main · **Base URL:** http://localhost:8080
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
**Evidence:** label reads "Fallback tax rate (%)"; help tip: "Used only while WooCommerce taxes are turned off … With taxes on, each invoice takes the rate from its order."; no "Tax rate (%)" left; no console errors (screenshot .playwright-mcp/01a2644f-tc-1-settings.png)

---

### TC-2 — Taxes off: the gateway is offered (fallback rate)

**AC:** "Tests: … prices entered including tax …"
**Status:** `PASS`

1. With WooCommerce taxes off, add `VORGIO-TEST-1` to the cart (`/?add-to-cart=12`).
2. Navigate to `/classic-checkout/`.
3. Expect: **Pay by invoice (Vorgio)** is listed as a payment method; no PHP error or console error.

**Expected:** the gateway is offered for a taxes-off cart.
**Evidence:** taxes off, VORGIO-TEST-1: totals €19,99 without a tax line; payment methods: "Pay by invoice" (value vorgio); no console errors

---

### TC-3 — Taxes on, one rate (19 %): the gateway is offered

**AC:** "Tests: 19 % order, 7 % order, 0 % order, …"
**Status:** `PASS`

1. Taxes on, DE 19 % / 7 % rates configured. Empty cart, add `VORGIO-TEST-1` only.
2. Navigate to `/classic-checkout/`, billing country Germany.
3. Expect: the order review shows 19 % VAT; **Pay by invoice (Vorgio)** is listed.
4. Replace the cart with "Vorgio reduced product" only. Expect: 7 % VAT shown; the gateway is listed.

**Expected:** a cart on a single rate is offered the gateway, whatever that rate is.
**Evidence:** billing DE: 19 % cart shows MwSt. 19 % €3,80, total €23,79; 7 % cart shows MwSt. 7 % €0,70, total €10,69; both list "Pay by invoice" (vorgio); no console errors, no 4xx/5xx

---

### TC-4 — Taxes on, mixed rates (19 % + 7 %): the gateway is not offered (negative)

**AC:** "Tests: … mixed order refused …"
**Status:** `PASS`

1. Cart with `VORGIO-TEST-1` and "Vorgio reduced product".
2. Navigate to `/classic-checkout/`, billing country Germany.
3. Expect: both VAT rates in the totals; **Pay by invoice (Vorgio)** is not listed.

**Expected:** the gateway is hidden for a mixed-rate cart.
**Evidence:** billing DE, both products: MwSt. 19 % €3,80 + MwSt. 7 % €0,70, total €34,48; no payment method listed, WooCommerce shows "Sorry, it seems that there are no available payment methods…" (screenshot .playwright-mcp/01a2644f-tc-4-mixed.png)

---

### TC-5 — A mixed-rate order paid on the pay-for-order page is refused before any API call

**AC:** "Tests: … mixed order refused …"
**Status:** `PASS`

1. As admin, create an order (WooCommerce → Orders → Add order) with both products, billing country Germany, recalculate taxes, status "Pending payment", save.
2. Open its customer payment page (`/checkout/order-pay/<id>/?pay_for_order=true&key=…`), pick **Pay by invoice (Vorgio)**, click **Pay for order**.
3. Expect: an error notice (the generic "We could not issue your invoice…"; the plan keeps it unchanged); the order is "Failed" with a note saying why; no Vorgio invoice / no request to the app.

**Expected:** the order is refused with a clear message and note, no invoice is created.
**Evidence:** order #42 (both products, €34,48) on the order-pay page offers "Pay by invoice"; Pay for order → generic notice "We could not issue your invoice…" (the plan leaves the customer notice untouched by design); order Failed, note "Vorgio checkout failed: The order has items on different tax rates, but a Vorgio invoice carries one tax rate for the whole order. No invoice was issued."; no connection error, so no API call was made

---

### TC-6 — A single-rate order creates a Vorgio invoice whose total equals the order total

**AC:** "For each accepted case the test asserts net sum × (1 + rate) equals the order total within rounding."
**Status:** `BLOCKED`

1. Taxes on, cart with `VORGIO-TEST-1` only, classic checkout, billing in Germany, **Pay by invoice (Vorgio)**, place the order.
2. Expect: order received page; the order's "Vorgio invoice" panel shows an invoice; the invoice total in the app equals the order total (23,79 € incl. 19 %).

**Expected:** invoice total = order total.
**Evidence:** the local Vorgio app at :8000 was not running (and the step-4 review reported it answers 402 quota exceeded for local test data). Order #43 (19 %, €23,79) got past the total check: it failed only at the API call ("Could not reach Vorgio … cURL error 7"), so no invoice to compare

---
