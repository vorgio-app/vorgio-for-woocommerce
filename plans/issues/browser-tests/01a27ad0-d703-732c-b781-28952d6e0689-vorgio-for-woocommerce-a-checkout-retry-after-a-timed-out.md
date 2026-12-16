# Browser test: 01a27ad0-d703-732c-b781-28952d6e0689 — a checkout retry after a timed-out first attempt fails with 409 instead of taking over the invoice already created

**Date:** 2026-12-16 · **Branch:** main · **Base URL:** http://localhost:8080 (app: http://localhost:8000)
**AC source:** plan + snapshot 2026-12-15 (snapshot fresh). AC 1–3 are unit-test criteria ("Test: …"); TC-2 and TC-3 prove their behaviour end to end in the real shop against the real local app, AC 4 is TC-1.

## Preconditions

- **Role / user:** guest for the checkout; `admin` (conventions) for the order screen; `dev@example.com` in the app (conventions), topbar mode **Test**.
- **Test data:** product `VORGIO-TEST-1` (id 12) in the cart via `/?add-to-cart=12`. Team `studio-becker` is on the free plan with its quota used up, so `teams.plan` is raised to `studio` for this run and restored to `free` afterwards (app conventions allow it for walkthroughs).
- **Lost answer (TC-2, TC-3):** cannot be clicked. A temporary mu-plugin `wp-content/mu-plugins/vorgio-test-drop-answer.php` (copied into the shop's volume from the scratchpad, removed afterwards) hooks `vorgio_wc_sdk_client`: while the option `vorgio_test_drop_next` is set (`bin/wp-env.sh wp option update vorgio_test_drop_next 1`), the next request reaches the app, then its answer is dropped (ConnectException, SDK retries off), one shot.

## Test cases

### TC-1 — A plain classic checkout still ends on-hold with the invoice, payload meta gone

**AC:** "Classic checkout in the local Docker shop still ends `on-hold`." (and "the stored payload is removed after success")
**Status:** `PASS`

1. Navigate to `/?add-to-cart=12`, then `/classic-checkout/`.
2. Fill the billing fields, pick **Rechnungskauf / Pay by invoice (Vorgio)**, click **Bestellung aufgeben / Place order**.
3. Expect: order-received page.
4. Open the order in the admin order screen. Expect: status **On hold** ("In Wartestellung"), the **Vorgio invoice** panel shows an invoice number and link; `_vorgio_checkout_payload` empty (WP-CLI read-back).

**Expected:** order on-hold with invoice id/number/url, payload meta deleted.
**Evidence:** Order 24 → order-received, admin: On hold, panel "Number: TEST-15" + "View in Vorgio →" (?mode=test), `_vorgio_invoice_id/number/url` set, `_vorgio_checkout_payload` empty; console 0 errors.

---

### TC-2 — Retry after a lost answer with a changed billing address takes over the first invoice

**AC:** "first attempt times out after the server saved it, the retry with a changed billing address gets 409, the plugin replays the stored payload and the order ends `on-hold` with the invoice id, number and url, plus a note."
**Status:** `PASS`

1. Set `vorgio_test_drop_next`. Navigate to `/?add-to-cart=12`, then `/classic-checkout/`, fill billing, pick the Vorgio method, click **Place order**.
2. Expect: error notice on the checkout (invoice could not be issued), the order exists as **Failed**, and the app already holds one invoice with this order's `wc_order_id`.
3. Change **Straße / Street address** to another value, click **Place order** again (same cart, so WooCommerce resumes the same order).
4. Expect: order-received page for the same order number.
5. Admin order screen. Expect: **On hold**, Vorgio invoice panel with number and link, an order note that the invoice carries the details of the earlier attempt; payload meta empty.
6. App: exactly one invoice for this `wc_order_id`, its number equals the panel's.

**Expected:** the same order takes over the invoice of the lost first attempt; no second invoice; D4 note present.
**Evidence:** Order 25: first Place order → notice "We could not issue your invoice…", order Failed ("simulated lost answer"), app already held TEST-16 (wc_order_id 25). Street changed to "Zweite Straße 2", Place order → order-received/25, On hold, panel TEST-16, D4 note "This order took over the Vorgio invoice of an earlier checkout attempt…", payload meta empty; app: exactly 1 invoice for order 25, total invoice count unchanged (682).

---

### TC-3 — Negative: a retry whose amounts changed does not take over the first invoice (derived from "One order never gets two invoices" and the review guard)

**AC:** "An attempt that never reached Vorgio gets no 409, so a changed cart is still sent normally. One order never gets two invoices." (issue description) — **derived** as a negative case
**Status:** `PASS`

1. Set `vorgio_test_drop_next`, classic checkout with 1 × `VORGIO-TEST-1`, **Place order** → failed order, one invoice in the app.
2. Add a second `VORGIO-TEST-1` to the cart (`/?add-to-cart=12`), return to `/classic-checkout/`, **Place order**.
3. Expect: the cart hash changed, so WooCommerce creates a new order or the changed body is refused; in either case no order shows an invoice whose total differs from the order total, and no order holds two invoices.

**Expected:** no wrong invoice is taken over; each order has at most one invoice and its total matches.
**Evidence:** Order 26 failed (lost answer, TEST-17 in app); 2nd item added (total €39,98) → WooCommerce created new order 27, on-hold with its own TEST-18 (amount 2× of TEST-17); order 26 stays failed without an invoice — no order took over an invoice with other amounts. TEST-17 stays orphaned in the app (changed-cart case, outside this issue's scope).

---
