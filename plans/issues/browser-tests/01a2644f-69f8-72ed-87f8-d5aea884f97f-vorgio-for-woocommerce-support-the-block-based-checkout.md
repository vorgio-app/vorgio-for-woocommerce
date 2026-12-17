# Browser test: 01a2644f-69f8-72ed-87f8-d5aea884f97f — vorgio-for-woocommerce: support the block-based checkout

**Date:** 2026-12-16 · **Branch:** main · **Base URL:** http://localhost:8080
**AC source:** plan + snapshot 2026-12-16 (snapshot carries no description; the plan's criteria are the source)

Not browser-testable, covered by the steps' Verify instead: AC "`build/build.sh` copies the new asset directory into the ZIP" (build + `unzip -l` in step 3) and AC "Unit tests for the single-call guarantee and the failure path" (Pest, step 2). The boot runs the unscoped checkout, not the ZIP.

## Preconditions

- **Role / user:** guest for the shop; `admin` (credentials from the conventions) for settings and orders
- **Test data:** product `VORGIO-TEST-1` (id 12) from `bin/wp-env.sh up`; gateway enabled with the `.env` test token. Local app `php artisan serve` on :8000. Known environment limit: the app's test team `studio-becker` is over its free-plan clients quota (402), so a successful Vorgio checkout cannot be driven locally; app data is not changed to work around it.

## Test cases

### TC-1 — The block checkout lists "Pay by invoice (Vorgio)" with its title and description

**AC:** "A payment method type extending `Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType` is registered on `woocommerce_blocks_payment_method_type_registration`, with a plain-JS script (`wc.wcBlocksRegistry.registerPaymentMethod`, `wc.wcSettings`) that shows the gateway's title and description."
**Status:** PASS

1. As guest, open `/?add-to-cart=12`, then `/checkout/`.
2. Expect: a payment option labelled with the gateway's **Title** setting; its **Description** shows under it when selected.
3. Expect: the browser-side payment data (`wc.wcSettings.getSetting('vorgio_data')`) holds only `title`, `description`, `supports` — no token, secret or base URL.
4. Expect: no console error from `blocks-checkout.js`.

**Expected:** the method is listed with the settings' title and description, and only those three keys reach the browser.
**Evidence:** `/checkout/` loads `vorgio-for-woocommerce/assets/js/blocks-checkout.js?ver=0.1.0`; radio `vorgio` labelled "Pay by invoice" (= Title setting), description = Description setting; `getSetting('vorgio_data')` keys exactly `title, description, supports` (`["products"]`); 0 console errors (only warning: WooCommerce dependency detection flagging the test's own evaluate on `wc.wcSettings`, inline `checkout/:7`)

---

### TC-2 — Disabled gateway is not listed in the block checkout (negative)

**AC:** (same as TC-1 — the integration is active only when the gateway is enabled and has a token, D3)
**Status:** PASS

1. As admin, open the gateway settings, untick **Enable**, **Save changes**.
2. As guest, reload `/checkout/` with the cart.
3. Expect: no "Pay by invoice" option.
4. Re-enable the gateway and save; reload the checkout; the option is back.

**Expected:** the method disappears while disabled and returns when re-enabled.
**Evidence:** Enable unticked + saved → checkout shows "There are no payment methods available…", no `vorgio` radio; re-enabled + saved → "Pay by invoice" back

---

### TC-3 — WooCommerce treats the plugin as compatible with the Cart and Checkout blocks

**AC:** "`FeaturesUtil::declare_compatibility('cart_checkout_blocks', …)` next to the `custom_order_tables` declaration in `vorgio-for-woocommerce.php`."
**Status:** PASS

1. As admin, open the Checkout page in the block editor and select the Checkout block (or the Payment options block).
2. Expect: no "incompatible extensions" notice naming Vorgio for WooCommerce.
3. Open **Plugins**; expect no incompatibility warning under Vorgio for WooCommerce.

**Expected:** no incompatibility notice for the plugin anywhere.
**Evidence:** Checkout page (id 7) in the block editor, Payment options block selected: sidebar lists "Pay by invoice (Vorgio)" under "You currently have the following payment integrations active", the canvas renders title + description (edit view); no "incompatible" text in editor or canvas; Plugins page: no incompatibility notice under the plugin row

---

### TC-4 — A block-checkout order gets exactly one Vorgio invoice (success path)

**AC:** "The invoice is created for block-checkout orders too, exactly one per order (operation id guard), and a failure returns a failure result with the existing customer notice."
**Status:** BLOCKED

1. As guest with the cart, fill the billing form on `/checkout/`, pick "Pay by invoice", click **Place Order**.
2. Expect: order-received page; order on-hold with one Vorgio invoice note.

**Expected:** one invoice per order, order-received page.
**Evidence:** environment: the local app answers `Quota exceeded: clients quota exceeded on the free plan (22 / 10 used). (402)` for team `studio-becker`, so no successful Vorgio checkout can be driven locally; app data not changed

---

### TC-5 — A Vorgio failure in the block checkout shows the existing notice and keeps the customer on the checkout

**AC:** (same as TC-4, failure part)
**Status:** PASS

1. As guest with the cart, fill the billing form, pick "Pay by invoice", click **Place Order** while the app refuses the checkout.
2. Expect: notice "We could not issue your invoice. Please try again or contact us if the problem persists."; still on `/checkout/`.
3. Click **Place Order** again.
4. As admin, open the order: status failed, payment method Vorgio, created via Store API; the retry reused the same order.

**Expected:** failure notice, no redirect, one failed order (no duplicate) with a failure note per attempt.
**Evidence:** Place Order twice → Store API 400 `woocommerce_rest_checkout_process_payment_error` each time, banner "We could not issue your invoice. Please try again or contact us if the problem persists.", URL stayed `/checkout/`; admin: one new order #48 (failed, "Payment via Pay by invoice", Vorgio invoice panel present) with two "Vorgio checkout failed: … (402)" notes — the retry reused the order

---

### TC-6 — A non-EUR cart does not offer the method in the block checkout (negative)

**AC:** (same as TC-1 — per-cart availability stays in `Gateway::is_available()`, D3)
**Status:** PASS

1. As admin, set the shop currency to USD, save.
2. As guest, reload `/checkout/`.
3. Expect: no "Pay by invoice" option.
4. Restore EUR.

**Expected:** method hidden for USD, back for EUR.
**Evidence:** currency USD saved → checkout total `$39,98`, "There are no payment methods available…", no `vorgio` radio; EUR restored → "Pay by invoice" back
