# Browser test: 01a2644f-6a6f-71b7-a03b-88cebfe6f589 — vorgio-for-woocommerce: end-to-end smoke test on a real shop against test mode, then tag 1.0.0 with the release ZIP

**Date:** 2026-12-20 · **Branch:** main (tag `v1.0.0` = bc7b4d1) · **Base URL:** http://localhost:8080
**AC source:** plan + snapshot 2026-12-20 (the nine scenarios come from the issue's "Instead" list, which the criterion "All nine scenarios pass" refers to)

Shop under test: the reset local Docker shop in ZIP mode running the **release ZIP** of `v1.0.0` (sha256 2680842ab95d54df66554c816ec6bd92238f5a0a68c7d79da055e6eb4de9835e), gateway on https://vorgio.app test mode from `.env`, webhooks through the maintainer's cloudflared tunnel. The vorgio.app team is a Kleinunternehmer (`vat_exempt`): since Step 3b the plugin's answer to a lower returned invoice total is "order stays on-hold with a private note" — that is the expected behaviour below, not a failure.

**Bridge:** Playwright MCP (probes passed; TC-1–TC-5 reads and the first checkouts) and, once its clicks on the checkout and login stopped reaching the page, throwaway headless Playwright scripts (tier 2, project `node_modules/playwright`) for TC-6–TC-9.

## Preconditions

- **Role / user:** guest; `customer` / `password` (smoke fixture); admin `admin` / `password` (declared in the conventions)
- **Test data:** products VORGIO-TEST-1 (19,99 €, 19 %) and VORGIO-TEST-7 (10,00 €, 7 %) from the smoke fixtures; no orders yet (fresh shop)
- **Vorgio side:** "mark paid" via the test token's API (`POST /api/v1/invoices/{id}/mark-paid`, as Step 2 and the e2e suite do); **cancel needs the vorgio.app UI** (the token lacks `invoices:cancel`, `01a2930c-8354-7007-a7b2-46061bb98d8c`) — Claude does not sign in there

## Test cases

### TC-1 — The release ZIP is published, installed and active

**AC:** "Tag `v1.0.0` pushed only after the maintainer's explicit go-ahead; `gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce` lists the ZIP; the ZIP from the release installs and activates on a clean shop."
**Status:** PASS

1. (read-only) `gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce --json assets` lists `vorgio-for-woocommerce-1.0.0.zip`.
2. As admin, open **Plugins** (`/wp-admin/plugins.php`).
3. Expect: row **Vorgio for WooCommerce**, version 1.0.0, active (action **Deactivate**).

**Expected:** the release lists the ZIP and the shop runs it, active, version 1.0.0.
**Evidence:** `gh release view` → one asset `vorgio-for-woocommerce-1.0.0.zip` (379916 bytes), not draft/prerelease; Plugins page row `active`, "Version 1.0.0", action Deactivate; local ZIP sha256 = release ZIP

---

### TC-2 — Scenario 1: classic checkout, logged-in customer (HPOS on, English)

**AC:** "All nine scenarios pass" — 1. "Classic checkout, logged-in customer → order `on-hold`, invoice in Vorgio test mode, email in the mail history, `invoice.sent` webhook moves the order per "Fulfilment trigger"."
**Status:** PASS

1. Log in as `customer`, add 1× VORGIO-TEST-1, open `/classic-checkout/`.
2. Expect: **Pay by invoice** with its description; choose it, click **Place order**.
3. Expect: order-received page; in Vorgio (API) one test-mode invoice for the order.
4. As admin, open the order: panel **Vorgio invoice / Number: TEST-…**; notes "…issued and queued for delivery…", the returned-total note (19,99 € vs 23,79 €, Kleinunternehmer hint), and after `invoice.sent` "Vorgio confirmed invoice … was sent." plus "The order stays on hold because the invoice total differs from the order total."

**Expected:** order on-hold with invoice, the mismatch note and the `invoice.sent` note arrive through the tunnel (status held by design on this team).
**Evidence:** order 16 (customer, classic, en_US, HPOS on): label "Pay by invoice" + default description, total €23,79; on-hold, invoice TEST-2026-12-19 (Vorgio API: one invoice, 1999 cents, `vat_exempt`); panel "Vorgio invoice / Number: TEST-2026-12-19"; notes issued → mismatch note (19.99 vs 23.79 EUR, Kleinunternehmer hint) → "Vorgio confirmed invoice … was sent. The order stays on hold …" via the tunnel. Mail history (E-Mail-Verlauf) not checked here: needs the vorgio.app UI. Console clean

---

### TC-3 — Scenario 2: block checkout, guest; label falls back to the defaults

**AC:** "All nine scenarios pass" — 2. "Block checkout, guest → same."
**Status:** PASS

1. As guest, add 1× VORGIO-TEST-1, open `/checkout/`.
2. Expect: payment option labelled **Pay by invoice**, with the default description (the stored settings hold no title/description).
3. Fill the address, pick it, click **Place order**.
4. Expect: order-received page; order on-hold with invoice, notes as TC-2.

**Expected:** non-empty default label/description, order on-hold with one invoice and the `invoice.sent` note.
**Evidence:** order 17 (guest, block): option "Pay by invoice" with the default description although the stored settings had no title/description (fix #2); on-hold, one invoice TEST-2026-12-20, same notes as TC-2; no console errors, no 4xx/5xx

---

### TC-4 — Scenario 3: invoice paid → order paid, transaction id stored

**AC:** "All nine scenarios pass" — 3. "Mark the invoice paid in Vorgio → `invoice.paid` → order paid."
**Status:** PASS

1. Mark TC-2's invoice paid (API `mark-paid`).
2. As admin, reload the order.
3. Expect: note "Vorgio marked invoice TEST-… as paid. Order status changed from On hold to Processing."; transaction id = invoice number.

**Expected:** order processing (paid) with the invoice number as transaction id.
**Evidence:** `mark-paid` on TEST-2026-12-19 → note "Vorgio marked invoice TEST-2026-12-19 as paid. Order status changed from On hold to Processing."; "Payment via Pay by invoice (TEST-2026-12-19). Paid on …" (transaction id stored, fix #3). Note: vorgio.app now answers 400 "Idempotency-Key header is required for POST requests" without that header (first attempt)

---

### TC-5 — Scenario 4: invoice cancelled in Vorgio → order cancelled

**AC:** "All nine scenarios pass" — 4. "Cancel the invoice in Vorgio → order note / status per external ref `sdk-int-08`."
**Status:** BLOCKED

1. Cancel TC-3's invoice in vorgio.app test mode.
2. Expect: order cancelled with note "Vorgio invoice TEST-… was cancelled."

**Expected:** order cancelled with the note.
**Evidence:** needs the vorgio.app UI: the test token lacks `invoices:cancel` (01a2930c-8354-7007-a7b2-46061bb98d8c) and Claude does not sign in there; passed on the source ZIP in Step 2 (order 19)

---

### TC-6 — Scenarios 5 + 6: wrong token → notice, failed, no invoice; retry → one invoice

**AC:** "All nine scenarios pass" — 5. "Wrong token → customer notice, order `failed`, no invoice." 6. "Reload / retry of the same order → still one invoice (operation id)."
**Status:** PASS

1. As admin, in **Vorgio** gateway settings enter a wrong **API token**, **Save changes**.
2. As `customer`, classic checkout with VORGIO-TEST-1, **Place order**.
3. Expect: notice "We could not issue your invoice. …"; order failed with a 401 note; no invoice in Vorgio for it.
4. Restore the token from `.env`; on the same checkout click **Place order** again.
5. Expect: same order number gets exactly one invoice (Vorgio lists one for the order).

**Expected:** failure handled without an invoice; the retry of the same order yields one invoice.
**Evidence:** wrong token saved through the settings form (token field empty, placeholder "Stored — leave empty to keep"): order 19 → notice "We could not issue your invoice. Please try again or contact us if the problem persists.", failed, note "… Unauthenticated (401)", no invoice (order 18 likewise, no invoice in Vorgio); token restored (`bin/wp-env.sh gateway`), **Place order** again on the same page → 2nd `wc-ajax=checkout`, same order 19 → one invoice TEST-2026-12-21

---

### TC-7 — Scenario 7: 7 % product invoiced; mixed cart hides the gateway

**AC:** "All nine scenarios pass" — 7. "7 % product and a mixed cart → correct rate / gateway hidden."
**Status:** PASS

1. Guest, classic checkout with 1× VORGIO-TEST-7: **Pay by invoice** offered, totals show 7 % VAT; place the order.
2. Expect: order on-hold with invoice; the plugin sent rate 7 (Vorgio returns 10,00 € net on this team → mismatch note).
3. Cart VORGIO-TEST-1 + VORGIO-TEST-7: classic and block checkout.
4. Expect: **Pay by invoice** not offered (negative case).

**Expected:** 7 % order invoiced with the 7 % rate sent; mixed cart has no Vorgio option on either checkout.
**Evidence:** order 20 (guest, 1× VORGIO-TEST-7): option offered, "MwSt. 7 % €0,70", total €10,70; plugin rate for the order 7.0; invoice TEST-2026-12-22 = 1000 cents (`vat_exempt`) → mismatch note, on-hold. Mixed cart: classic "Sorry, it seems that there are no available payment methods…", block "There are no payment methods available…", no Vorgio option on either

---

### TC-8 — Scenario 8: HPOS off and German shop language

**AC:** "All nine scenarios pass" — 8. "HPOS on and off; German and English shop language."
**Status:** PASS

1. As admin switch HPOS off and the site language to Deutsch.
2. Guest, classic checkout with VORGIO-TEST-1: German texts ("Kauf auf Rechnung" or the plugin's German default), place the order.
3. Expect: order stored in the posts table, on-hold with invoice; panel "Vorgio-Rechnung" on `post.php?post=<id>&action=edit`; notes in German.

**Expected:** checkout and webhook work with HPOS off; texts, notes and panel in German (English covered by TC-2/TC-3).
**Evidence:** HPOS off (`bin/wp-env.sh hpos off`, data store `WC_Order_Data_Store_CPT`), site language Deutsch via Settings → General: order 21 opens on `post.php?post=21&action=edit`, panel "Vorgio-Rechnung / Nummer: TEST-2026-12-23", plugin notes in German ("…ausgestellt und zum Versand vorgemerkt", mismatch and sent notes). Checkout label read "Pay by invoice": the stored title, saved in English by TC-6's form save, not a missing translation; WooCommerce's own strings stay English (no WC de_DE pack after the reset)

---

### TC-9 — Scenario 9: deactivate keeps, delete removes the settings

**AC:** "All nine scenarios pass" — 9. "Deactivate and uninstall → settings removed."
**Status:** PASS

1. Plugins → **Deactivate** on Vorgio for WooCommerce. Expect: inactive, settings still stored.
2. Plugins → **Delete**, confirm. Expect: success notice, row gone, `woocommerce_vorgio_settings` gone, plugin files gone.
3. Afterwards: reinstall the release ZIP (`bin/wp-env.sh up`) and put the gateway back on vorgio.app.

**Expected:** deactivation keeps the settings, deletion removes settings and files.
**Evidence:** "Deaktivieren" → "Das Plugin wurde deaktiviert.", row inactive, settings kept (rechecked after reinstall: "Plugin deactivated.", settings present); "Löschen" + confirm "Möchtest du Vorgio for WooCommerce und die dazugehörigen Daten wirklich löschen?" → "Vorgio for WooCommerce wurde erfolgreich gelöscht.", row gone, `woocommerce_vorgio_settings` absent, `is-installed` exit 1, plugins dir akismet, hello.php, index.php, woocommerce. Release ZIP reinstalled with `bin/wp-env.sh up`, gateway on vorgio.app

---
