# Browser test: 01a2644f-69c7-73ac-9bcc-6f6c83f2c99f — vorgio-for-woocommerce: default base URL is the placeholder app.vorgio.example and the "View in Vorgio" link is always empty

**Date:** 2026-12-15 (re-run) · **Branch:** main (plugin) / issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f (vorgio-app) · **Base URL:** http://localhost:8080
**Re-run (2nd, after steps 9–10):** TC-5, TC-6 — blocked last run; TC-3 — classic checkout surface changed in step 9 (position ids; step 9 review holds no walkthrough table); TC-4 — invoice link changed in step 10 (`?mode=`; review walkthrough n/a). TC-1, TC-2, TC-7 — PASS carried from 2026-12-15 (steps 9–10 changed no settings field, plugin header or `OrderAdmin`). Note: the shop's token is test-mode, so the browser sees only `?mode=test` links; the live-mode link is covered by `ModeFromInvoiceLinkTest` / `InvoiceUrlApiTest`.
**AC source:** plan + snapshot 2026-12-15 (the snapshot carries the title only; criteria from the plan). The grep and unit-test criteria (AC 1, AC 2) are not browser-visible; TC-1/TC-2 check their browser-visible side (derived).

## Preconditions

- **Role / user:** shop admin `admin` (declared in the conventions); guest for checkout; local app user `dev@example.com` (declared), topbar mode **Test**
- **Test data:** product `VORGIO-TEST-1` (id 12) from `bin/wp-env.sh up`; gateway token set; local app on http://localhost:8000 on the issue branch. Orders are created through the checkout UI by the test itself.
- **Webhook (TC-6):** a test-mode webhook registered in the local app UI (Webhooks page) pointing at `http://localhost:8080/wp-json/vorgio/v1/webhook`, its secret in `.env` as `VORGIO_WC_WEBHOOK_SECRET`, then `bin/wp-env.sh gateway`; delivery via `php artisan queue:work --once` in ../vorgio-app.

## Test cases

### TC-1 — Gateway settings show the new base URL help text and no placeholder host (derived)

**AC:** "`grep -r "vorgio.example" .` in the plugin repo (outside `vendor`, `dist`, `build/output`) finds only shop placeholders like `your-shop.example`." (browser-visible side; D6 wording)
**Status:** PASS

1. Navigate to `/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio` as admin.
2. Hover the help tip next to **Vorgio base URL**.
3. Expect: help text "Change only for testing against another Vorgio instance."; the page source contains no `vorgio.example`.

**Expected:** new help text visible, no placeholder host anywhere on the settings page.
**Evidence:** Tooltip on hover reads "Change only for testing against another Vorgio instance."; page HTML has no `vorgio.example`. The field holds the dev value `http://host.docker.internal:8000` from `bin/wp-env.sh`, so the empty-field default itself is not visible here (covered by `SdkFactoryTest` / `GatewayTest`).

---

### TC-2 — Plugins list links to vorgio.app, not the placeholder (derived)

**AC:** same as TC-1 (plugin header, `vorgio-for-woocommerce.php:5,9`)
**Status:** PASS

1. Navigate to `/wp-admin/plugins.php`.
2. Expect: the **Vorgio for WooCommerce** row's author / "Visit plugin site" links point at `https://vorgio.app…`; no `vorgio.example` on the page.

**Expected:** plugin row links point at vorgio.app.
**Evidence:** Author link "Vorgio" goes to `https://vorgio.app/`, **Visit plugin site** to `https://vorgio.app/docs/integrations/payment-provider/10-woocommerce`. No `vorgio.example` on the page.

---

### TC-3 — Checkout with Vorgio stores the invoice url and the order panel shows "View in Vorgio"

**AC:** "Plugin: a test proves `_vorgio_invoice_url` is stored and the "View in Vorgio" link renders in `OrderAdmin`."
**Status:** BLOCKED

1. As guest, open `/?add-to-cart=12`, then `/classic-checkout/`.
2. Fill the billing fields; **Pay by invoice** is the only (preselected) method; click **Place order**.
3. As admin, open the order at `/wp-admin/admin.php?page=wc-orders&action=edit&id=<order id>`.
4. Expect: the **Vorgio invoice** panel under the billing address shows the invoice number and a **View in Vorgio** link.

**Expected:** panel shows number + "View in Vorgio" link.
**Evidence:** Re-run 2: the fresh guest classic checkout (order #21) was refused by the local app with "Quota exceeded: monthly_invoices quota exceeded on the free plan (5 / 5 used). (402)". The plugin handled that correctly: the customer saw "We could not issue your invoice…", the order is Failed, and the panel shows the error with no link. The quota is local test data, not a failure of this issue. Supporting evidence: order #20, placed with the step 9 code by the step 9 review walkthrough, is On hold, has the note "Vorgio invoice TEST-12 issued…" and shows **View in Vorgio →** (`target=_blank`). No console errors.
---

### TC-4 — The link points at the team-scoped invoice page and opens it in the app

**AC:** "App: feature tests prove `url` in the invoice resource (`GET /v1/invoices/{id}`, `POST /v1/checkouts`) and in the webhook payload, pointing at the team-scoped invoice page; …"
**Status:** PASS

1. Read the **View in Vorgio** link target from TC-3's order.
2. Expect: `http://localhost:8000/studio-becker/invoices/<id>` (team slug in the path, not `/invoices/<id>`).
3. Open it logged in as `dev@example.com` (mode **Test**).
4. Expect: the app shows the invoice with the number from the WooCommerce panel; no 404.

**Expected:** link is team-scoped and opens the matching invoice.
**Evidence:** Re-run 2 (after step 10): order #20's link is `http://host.docker.internal:8000/studio-becker/invoices/01a27aa1-63e6-7175-96b1-80c87f1926be?mode=test`, which is team-scoped and carries `?mode=test`. The same path on localhost:8000 returned 200 and showed "Rechnung TEST-12" in Test-Modus for Order 20, with no 404. Screenshot: `.playwright-mcp/01a2644f-tc-4-invoice-test-12.png`. The shop token is test-mode, so a `?mode=live` link cannot be produced here; `ModeFromInvoiceLinkTest` covers it.
---

### TC-5 — Block checkout stores the link too

**AC:** same as TC-3 (checkout path, `CheckoutHandler`)
**Status:** BLOCKED

1. As guest, add the product and open `/checkout/`; pick **Pay by invoice** and place the order.
2. As admin, open the new order and check the **Vorgio invoice** panel.

**Expected:** same as TC-3/TC-4 on the block checkout.
**Evidence:** Re-run 2: unchanged. `/checkout/` shows "There are no payment methods available" and `wcBlocksRegistry.getPaymentMethods()` is empty. Owned by open issue 01a2644f-69f8-72ed-87f8-d5aea884f97f.
---

### TC-6 — Webhook event carries the url; an order without a stored url gets the link (D5)

**AC:** "App: … and in the webhook payload, pointing at the team-scoped invoice page" / D5
**Status:** BLOCKED

1. Register the test-mode webhook (Preconditions), deliver an `invoice.sent` / `invoice.paid` event for an order via the queue.
2. Expect: the order gets the Vorgio order note, and the **View in Vorgio** link (team-scoped) is present on the order; for an order that had no stored url before, the link appears after the event.

**Expected:** webhook delivery keeps / backfills the team-scoped link.
**Evidence:** Re-run 2: unchanged. `Teams\Webhooks::create()` still validates `url:https` (line 114), and the local shop is http, so no webhook can be registered. Covered by `WebhookControllerTest`.
---

### TC-7 — Negative: an order without an invoice url shows no (wrong) link (derived, D4)

**AC:** derived from D4 ("Without a stored `url`, the panel shows the number and no link")
**Status:** PASS

1. As admin, open order #15 (failed Vorgio checkout, no invoice url).
2. Expect: the **Vorgio invoice** panel shows the checkout error, with no **View in Vorgio** link and no `/invoices/<id>` link anywhere on the page.

**Expected:** no link without a stored url.
**Evidence:** The panel shows "Checkout failed: Validation failed: …". The panel has 0 links, and the page has 0 `a[href*="/invoices/"]`. No console errors. This does not exercise the removed id-based fallback, because the order has no invoice id either.

---
