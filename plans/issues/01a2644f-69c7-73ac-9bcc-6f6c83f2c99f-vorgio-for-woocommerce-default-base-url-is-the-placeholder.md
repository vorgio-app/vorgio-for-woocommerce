# Plan: vorgio-for-woocommerce: default base URL is the placeholder app.vorgio.example and the "View in Vorgio" link is always empty

- **Issue:** `01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`
- **Type:** bugfix
- **Plan written:** 2026-12-15

## Context

There are two defects. (1) The gateway setting `api_base_url` defaults to `https://app.vorgio.example` (`src/Gateway.php:78`), and `src/Support/SdkFactory.php:31` falls back to the same host. A merchant who leaves the field alone sends every checkout to a host that does not exist. The placeholder also appears in the plugin header, in `composer.json` and in `README.md`. (2) `CheckoutHandler` stores `data.invoice.url` as `_vorgio_invoice_url`, but the app's `InvoiceResource` has no `url`, so the "View in Vorgio" link in `Admin\OrderAdmin` never shows. Its fallback builds `<base>/invoices/<id>`, which is not the app's route: that route is team-scoped (`/{current_team}/invoices/{invoice}`, name `invoices.show`, team bound by `slug`). The maintainer decided on 2026-12-11 that the app adds a read-only absolute `url` to `InvoiceResource`, and with it to the webhook invoice payload (`WebhookInvoicePayload::from()` resolves the resource). That additive contract change is noted in the vorgio-php changelog. By the user's decision (2026-12-15), this plan also carries the app part (`../vorgio-app`) and the SDK changelog (`../vorgio-php`). Each step commits in the repo its files live in.

## Design decisions

**D1 — App and SDK work are planned here, with each step committing in its own repo.** This is the user's decision. The app steps come first, because the app must be deployed before the plugin release.

**D2 — `url` = `route('invoices.show', ['current_team' => $this->team->slug, 'invoice' => $this->id])`, absolute.** The API collections (`InvoiceController::index`, `RecurringController::index`) eager-load `team`, so lists get no N+1.

**D3 — The app's user docs and the vorgio-php changelog get their own step (Step 2), right after the contract.** The app commit stays deployable on its own, Step 1 is already at the file budget, and the plugin's last step cannot commit in two other repos.

**D4 — `OrderAdmin` drops the `<base>/invoices/<id>` fallback.** It points at a route the app does not have. Without a stored `url`, the panel shows the number and no link.

**D5 — The webhook handler stores `data.invoice.url` as `_vorgio_invoice_url` when it is present and differs from the stored value.** Orders placed before the app change get the link with their next `invoice.sent` / `invoice.paid` event. A repeated delivery writes nothing.

**D6 — The new field description is "Change only for testing against another Vorgio instance."** (wording from the issue). `languages/` is empty, so there is no `.pot` or `de_DE` to update.

## Acceptance criteria

- [ ] `grep -r "vorgio.example" .` in the plugin repo (outside `vendor`, `dist`, `build/output`) finds only shop placeholders like `your-shop.example`.
- [ ] Test: `SdkFactory::client()` uses `https://vorgio.app` when the setting is empty.
- [ ] App: feature tests prove `url` in the invoice resource (`GET /v1/invoices/{id}`, `POST /v1/checkouts`) and in the webhook payload, pointing at the team-scoped invoice page; API reference regenerated; deployed before the plugin release.
- [ ] Plugin: a test proves `_vorgio_invoice_url` is stored and the "View in Vorgio" link renders in `OrderAdmin`.

**Sibling inventory — invoice links / placeholder host** (`grep -rn "vorgio.example\|/invoices/\|_vorgio_invoice_url\|META_INVOICE_URL\|invoice\['url'\]" src tests vorgio-for-woocommerce.php composer.json README.md readme.txt`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Gateway.php:78` default | yes, reported | Step 3 |
| `src/Support/SdkFactory.php:31` fallback | yes, reported | Step 3 |
| `vorgio-for-woocommerce.php:5,9`, `composer.json:7,9,16`, `README.md:3` | yes, reported | Step 3 |
| `tests/Unit/WebhookControllerTest.php:35` fixture `app.vorgio.example/invoices/…` | yes: placeholder host, wrong path | Step 3 |
| `src/Checkout/CheckoutHandler.php:101` reads `data.invoice.url` | no: correct, server sent nothing | Step 4 pins it |
| `src/Admin/OrderAdmin.php:68-77` `fallbackInvoiceUrl()` | yes: not team-scoped, 404s | Step 4 (D4) |
| `src/Webhook/WebhookController.php` ignores `invoice.url` | yes: old orders never get the link | Step 4 (D5) |
| `../vorgio-app/app/Http/Resources/InvoiceResource.php` no `url` | yes, root cause | Step 1 |
| `../vorgio-app/app/Listeners/WebhookInvoicePayload.php` | inherits from the resource | Step 1 proves it |

## Steps

<!-- Ladder: (app) 2 Contract → 4 Docs · (plugin) 2 Behaviour → 2 Behaviour + 3 Admin UI → 4 Docs -->

### Step 1 — App: InvoiceResource and webhook payload carry the team-scoped invoice url — ✅ done

- **Goal:** In `../vorgio-app`, `InvoiceResource` returns `url` (D2), the absolute link to `invoices.show` for the invoice's team. `WebhookInvoicePayload::from()` carries it through the resource. The two API collections eager-load `team`. A new test, seen failing first, proves `url` on `GET /v1/invoices/{id}`, on `POST /v1/checkouts` (`data.invoice.url`) and in `WebhookInvoicePayload::from()`, each equal to `route('invoices.show', …)` with the team's slug. It also proves that `GET /v1/invoices` with three invoices costs no extra query per invoice. The pinned key list in `InvoicePaymentMethodApiTest` gains `url`. Scribe is regenerated (`APP_URL=https://vorgio.app php artisan scribe:generate`), and `.scribe/` + `public/api-reference/` are committed whole.
- **Files:** `../vorgio-app/app/Http/Resources/InvoiceResource.php` — `url`; `…/Api/V1/InvoiceController.php`, `…/Api/V1/RecurringController.php` — `with('team')`; `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php` — new; `../vorgio-app/tests/Feature/Api/V1/InvoicePaymentMethodApiTest.php` — key list; `.scribe/`, `public/api-reference/` (generated)
- **Verify:** `cd ../vorgio-app && php artisan test tests/Feature/Api/V1/InvoiceUrlApiTest.php tests/Feature/Api/V1/InvoicePaymentMethodApiTest.php tests/Feature/Api/V1/OpenApiDocsTest.php tests/Feature/Api/ScribeDeterministicExamplesTest.php && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php app/Http/Controllers/Api/V1/InvoiceController.php app/Http/Controllers/Api/V1/RecurringController.php --memory-limit=2G --no-progress`: all green. The Scribe diff covers only the added `url` in invoice examples.
- **Review hardest:** the URL must be built from the invoice's own team, not the token's or the resolver's. A queued webhook listener has no request team, so the test must also build the payload outside a request. `route()` must yield `https://vorgio.app/…` under the Scribe `APP_URL`, not a localhost leak.
- **Risks:** Every resource consumer gets a new key: `Handler.php:104` (template refusal), `CheckoutIntentController`, `RecurringController`, and the SDK's Laravel mirror. Unknown keys must be ignored there. A test-mode invoice opens only in a test-mode session (`ResolveWebTenantFromUrl` uses the session's mode), see the carry-forward. Factories without a team would throw on `->slug`.
- **Walkthrough:** none

### Step 2 — App docs and SDK changelog name the new invoice url field — ✅ done

- **Goal:** The sample invoice payloads in `prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md` and `04-webhooks.md` show `url`, with one sentence each saying it opens the invoice in Vorgio for a signed-in team member. `../vorgio-php/CHANGELOG.md` `[Unreleased]` gets a "Server" note under `### Changed`: invoices in API responses and webhook payloads now carry a read-only `url`, additive, no SDK change needed.
- **Files:** `../vorgio-app/prezet/content/en/integrations/payment-provider/03-checkouts-endpoint.md`, `…/04-webhooks.md`, `../vorgio-app/prezet/content/de/integrations/payment-provider/03-checkouts-endpoint.md`, `…/04-webhooks.md`, `../vorgio-php/CHANGELOG.md`
- **Verify:** `grep -c '"url"' ../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/0{3-checkouts-endpoint,4-webhooks}.md && grep -n "url" ../vorgio-php/CHANGELOG.md | head -3`: each of the four pages ≥ 1, and the changelog line sits under `[Unreleased]`. This is a docs-only step: the reviewer reads the prose and skips the walkthrough.
- **Review hardest:** the German text uses formal "Sie" and matches the English content. The sample `url` uses the team-scoped shape `https://vorgio.app/<team>/invoices/<id>`.
- **Risks:** a local `prezet:index --fresh` must not commit a sitemap with a localhost port. Two commits, one in `../vorgio-app` and one in `../vorgio-php`.
- **Walkthrough:** none
- **Also:** design · S · `../vorgio-app/app/Http/Resources/InvoiceResource.php:69` — `url` is `null` when the invoice team is soft-deleted; the docs sentence and the SDK changelog note should say `string|null`

### Step 3 — Plugin: default and fallback host is https://vorgio.app, no placeholder host left — ✅ done

- **Goal:** `Gateway` field `api_base_url` defaults to `https://vorgio.app`, with the description "Change only for testing against another Vorgio instance." (D6). `SdkFactory::client()` falls back to `https://vorgio.app` for an empty or whitespace-only setting. The plugin header uses `https://vorgio.app/docs/integrations/payment-provider/10-woocommerce` (Plugin URI) and `https://vorgio.app` (Author URI), and so do `composer.json` (`homepage`, `support.docs`, author homepage) and `README.md`. The `WebhookControllerTest` fixture uses `https://vorgio.app/acme/invoices/<id>`. A new `tests/Unit/SdkFactoryTest.php`, seen failing first, asserts `->baseUrl === 'https://vorgio.app'` for a missing, an empty and a blank setting, and that a set value wins. `GatewayTest` asserts the default.
- **Files:** `src/Gateway.php`, `src/Support/SdkFactory.php`, `vorgio-for-woocommerce.php`, `composer.json`, `README.md`, `tests/Unit/SdkFactoryTest.php` (new), `tests/Unit/GatewayTest.php`, `tests/Unit/WebhookControllerTest.php` (fixture line)
- **Verify:** `vendor/bin/pest tests/Unit/SdkFactoryTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php && composer validate --strict && composer lint && ! grep -rn "vorgio.example" . --exclude-dir={vendor,dist,output,.git,node_modules,plans}`: green, and the grep finds nothing (only `your-shop.example`-style placeholders may remain).
- **Review hardest:** the `vorgio_wc_sdk_client` filter must not leak between tests (reset the stub filter state). The no-token path must still return `null` before the host matters.
- **Risks:** Shops that saved the settings form keep `https://app.vorgio.example` in the stored option, because WC writes defaults on save. That is a migration question, see the carry-forward. The scoped build is unaffected (no dependency change).
- **Walkthrough:** none

### Step 4 — Plugin: View in Vorgio link comes from invoice.url (checkout and webhook), wrong fallback gone, changelog — ✅ done

- **Goal:** `CheckoutHandlerTest` pins that `data.invoice.url` is stored as `_vorgio_invoice_url`, and that a response without `url` stores nothing. `OrderAdmin` drops `fallbackInvoiceUrl()` (D4). A new `tests/Unit/OrderAdminTest.php`, its fallback case seen failing first, renders the panel and covers every row of the inventory below. `WebhookController` stores `data.invoice.url` on `invoice.sent` / `invoice.paid` when it is present and differs (D5). `WebhookControllerTest` covers the backfill, an absent `url` (meta untouched) and a repeated delivery (no second write, no second note). `readme.txt` `== Changelog ==` gets an `= Unreleased =` entry naming the default host and the link.
- **Files:** `src/Admin/OrderAdmin.php`, `src/Webhook/WebhookController.php`, `tests/Unit/OrderAdminTest.php` (new), `tests/Unit/CheckoutHandlerTest.php`, `tests/Unit/WebhookControllerTest.php`, `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/OrderAdminTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php && composer stan && composer lint`: all green.
- **Review hardest:** the link goes through `esc_url` with `target="_blank" rel="noopener"`. Without the fallback, an order with only an invoice id shows "ID:" and no link, and the "No invoice has been issued" branch still shows only when number, id and error are all empty. The webhook meta write must not add a status change or a note.
- **Risks:** other gateways' orders must stay untouched (the `Gateway::ID` guard in `render()` and `resolveOrder()`). HPOS: meta goes through `update_meta_data` + `save()` only.
- **Walkthrough:** none

**Control inventory — WC order edit screen, "Vorgio invoice" panel** (`src/Admin/OrderAdmin.php`)

| control | what its label promises | status |
|---|---|---|
| "View in Vorgio →" link | opens the invoice in Vorgio in a new tab | touched: from `_vorgio_invoice_url` only |
| "Number:" line | shows the invoice number | untouched: to verify |
| "ID:" line (no number) | shows the invoice id | untouched: to verify, now without a link |
| "Checkout failed:" block | shows the stored error | untouched: to verify |
| "No invoice has been issued for this order yet." | empty state | untouched: to verify |
| panel on another gateway's order | not rendered | untouched: to verify |

**Control inventory — gateway settings, field "Vorgio base URL"** (`Gateway::init_form_fields()`)

| control | what its label promises | status |
|---|---|---|
| text field `api_base_url` | the Vorgio host; default `https://vorgio.app` | touched (Step 3) |
| tooltip description | "Change only for testing against another Vorgio instance." | touched (Step 3) |
| other fields (title, description, token, secret, trigger, status) | unchanged | untouched: `GatewayTest` keys |
- **Also:** design · S · `../vorgio-app/app/Http/Resources/InvoiceResource.php:69` — the server sends `url: null` (soft-deleted team), not only an absent key: CheckoutHandler/WebhookController must treat null like absent (no meta write, no link), with a test case each

### Step 5 — Plugin: checkout positions carry id, date, description and the line total the app requires — ✅ done

- **Goal:** Triage item 1. `LineItemMapper` sends each position in the app's shape (`InvoicePositionData::rules()`, docs `03-checkouts-endpoint`): `id`, `date`, `mode: fixed`, `description`, `amount_cents`. There is no `name` and no `quantity`.
  - `amount_cents` is the line subtotal, not a unit price, so quantity 2 is invoiced twice.
  - `description` reads "<qty>× <name>" for products, and keeps the shipping, fee, discount and "Order N" labels.
  - `date` is the order's created date (`Y-m-d`).
  - `id` is a UUIDv5 from the order's operation id plus the WC item id (plus a fixed key for discount and fallback). The same order always yields the same body: the app's idempotency middleware hashes the body, and a retry with new ids would be refused.
  - The mapper takes the operation id from the caller (`PayloadBuilder` → `CheckoutHandler::operationIdFor()`), so the id exists before the payload.
  - Tests, failing first:
    - every position passes the app's rule set (required keys, `uuid`, `date`);
    - quantity 3 × 10,00 € gives `amount_cents` 3000;
    - two builds of the same order give identical positions;
    - the position sum equals the order total for an order with shipping, fee and discount.
  - `CheckoutHandlerTest` asserts that the request body sent twice for one order is byte-identical.
- **Files:** `src/Checkout/LineItemMapper.php`, `src/Checkout/PayloadBuilder.php`, `src/Checkout/CheckoutHandler.php` (hand the operation id to the builder), `tests/Unit/LineItemMapperTest.php`, `tests/Unit/PayloadBuilderTest.php`, `tests/Unit/CheckoutHandlerTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green.
- **Review hardest:** the invoice total must equal the WC order total in integer cents, with the discount as a negative row and no rounding drift from per-unit math ("A wrong invoice is worse than none"). The ids must be stable across retries and must not collide between orders.
- **Risks:** `PayloadBuilder`'s other keys stay unchanged. A UUIDv5 helper must exist in the bundled `symfony/uid` (check `Uuid::v5`, or write a namespaced sha1 by hand), and the scoped build must still find it.
- **Walkthrough:** short (classic checkout)

### Step 6 — Plugin: repeated webhooks change nothing, and a stored placeholder base URL falls back to vorgio.app — ✅ done

- **Goal:** Triage items 2 and 3.
  - `WebhookController` records each handled event id in order meta `_vorgio_webhook_events` (the last 20). An event id already recorded returns 200 before any status change, note or meta write.
  - `SdkFactory::client()` treats a stored `api_base_url` of exactly `https://app.vorgio.example` (trailing slash or not) as empty, so it falls back to `https://vorgio.app`.
  - Tests, failing first:
    - a repeated `invoice.sent` with trigger `invoice.paid` adds one note, not two;
    - a repeated `invoice.paid` on a `processing` order adds one note;
    - a new event id after a repeated one is still handled;
    - the stored placeholder resolves to `https://vorgio.app`, and another custom host is kept.
- **Files:** `src/Webhook/WebhookController.php`, `tests/Unit/WebhookControllerTest.php`, `src/Support/SdkFactory.php`, `tests/Unit/SdkFactoryTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/WebhookControllerTest.php tests/Unit/SdkFactoryTest.php && composer stan && composer lint`: green.
- **Review hardest:** the dedupe check runs after signature verification and order resolution, and before any change. The id list is saved in the same `save()` as the change it guards.
- **Risks:** events without an id (malformed) keep working, without dedupe. The meta list must not grow without bound.
- **Walkthrough:** none

### Step 7 — App: a test-mode invoice's url switches the session to test mode — ✅ done

- **Goal:** Triage item 4, in `../vorgio-app` on branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`.
  - `InvoiceResource::url` gets `?mode=test` for a test-mode invoice (`$this->mode === Mode::Test`); live invoices keep the bare URL.
  - `ResolveWebTenantFromUrl` honours a valid `mode` query parameter on a GET by an authenticated team member. It writes the mode into the session before `setMode()`, so the bound invoice resolves in that mode. An invalid value is ignored.
  - The EN and DE `03-checkouts-endpoint.md` gain one clause each: a test-mode invoice's link opens the app in test mode.
  - Tests, failing first:
    - the resource url carries `?mode=test` only for test invoices;
    - a signed-in member in a live session opens a test invoice via that url and gets 200, and the session is now `test`;
    - a non-member gets no session change and the same refusal as before;
    - `?mode=bogus` changes nothing;
    - a live invoice's url doesn't change the mode.
- **Files:** `../vorgio-app/app/Http/Resources/InvoiceResource.php`, `../vorgio-app/app/Http/Middleware/ResolveWebTenantFromUrl.php`, `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php`, `../vorgio-app/tests/Feature/Mode/ModeFromInvoiceLinkTest.php` (new), `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md`
- **Verify:** `cd ../vorgio-app && php artisan test tests/Feature/Api/V1/InvoiceUrlApiTest.php tests/Feature/Mode/ModeFromInvoiceLinkTest.php tests/Feature/Mode/ModeScopeTest.php && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php app/Http/Middleware/ResolveWebTenantFromUrl.php --memory-limit=2G --no-progress`: green.
- **Review hardest:** the mode switch is limited to members of the URL's team and to GET. It must not let anyone see a record of another team or mode they could not already reach by the topbar toggle.
- **Risks:** a cross-site link can flip a member's session into test mode. That is visible (amber badge) and harmless, since it is the same as the toggle, but name it in the docblock. `Scribe` is unchanged, since the field and its type stay the same.
- **Walkthrough:** none

### Step 8 — Plugin: a Vorgio order stays unpaid on-hold, because the invoice is issued in process_payment, not before it — ✅ done

- **Goal:** Pre-existing defect from the Step 5 walkthrough (user decision 2026-12-15).
  - **Today:** `CheckoutHandler` runs on `woocommerce_checkout_order_processed` and sets `on-hold` before WooCommerce asks `needs_payment()`. That check is true only for `pending` / `failed`. Core then calls `process_order_without_payment()` → `payment_complete()`, so every Vorgio order is marked paid and goes to `processing` at checkout.
  - **After:** `Gateway::process_payment()` calls `CheckoutHandler::handle()` for the order (one place, both checkouts), and the hook registration goes. On success: `on-hold`, `success` plus the return URL, and no `payment_complete()`. On failure: the order is `failed` with its note, `failure` plus the customer notice.
  - The operation-id replay (`_vorgio_operation_id`) still makes a repeated `process_payment` (customer retries) replay instead of creating a second invoice.
  - Tests, failing first:
    - `process_payment` on a pending order calls Vorgio once, leaves the order `on-hold`, `is_paid()` false and no paid date;
    - a failed call returns `failure` with the notice;
    - a second `process_payment` after a failure replays with the same `Idempotency-Key`;
    - no `woocommerce_checkout_order_processed` hook is registered.
- **Files:** `src/Gateway.php`, `src/Checkout/CheckoutHandler.php`, `src/Plugin.php` (registration, if it lives there), `tests/Unit/GatewayTest.php`, `tests/Unit/CheckoutHandlerTest.php`, `tests/Stubs/wc-classes.php` (if `is_paid` / paid date need it)
- **Verify:** `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green. In the Docker shop, a classic checkout ends `on-hold` with no "Payment complete." note.
- **Review hardest:** WooCommerce's own `process_checkout` flow, read from the installed WooCommerce (`bin/wp-env.sh wp eval` or the plugin source in the container): with `success` returned for an `on-hold` order, nothing else may call `payment_complete()`. The webhook `invoice.paid` path stays the only place that marks the order paid.
- **Risks:** the block checkout has no integration yet (owned by 01a2644f-69f8-72ed-87f8-d5aea884f97f), but the Store API also ends in `process_payment`, so this step must not block that issue. `readme.txt` FAQ wording about the order status must still hold.
- **Walkthrough:** full (classic checkout)

### Step 9 — Plugin: position ids stay the same when WooCommerce recreates the line items on a retry — ✅ done

- **Goal:** A defect in Step 5's ids (user decision 2026-12-15, found in Step 8's review).
  - **Today:** `LineItemMapper` derives each position id from the WC line-item id (`wc-item:<id>`). On a checkout retry, WooCommerce resumes the order and recreates its items (`woocommerce_resume_order` → `remove_order_items()`), so the ids change. A retry after an attempt that did reach Vorgio (a timeout, or a 5xx after save) would send a different body under the same `Idempotency-Key`.
  - **After:** ids derive from the operation id plus a stable per-order key:
    - products: `product:<product id>:<variation id>:<n>`, with `n` the occurrence of that product/variation within the order;
    - shipping: `shipping:<method id>:<n>`;
    - fees: `fee:<n>`;
    - the existing fixed keys for discount and fallback stay.
  - Tests, failing first:
    - an order whose items are removed and re-added with new item ids (same cart) yields byte-identical positions;
    - two lines of the same product with different variations get different ids;
    - the same product on two lines gets distinct ids.
- **Files:** `src/Checkout/LineItemMapper.php`, `tests/Unit/LineItemMapperTest.php`, `tests/Unit/CheckoutHandlerTest.php`, `tests/Stubs/wc-classes.php` (product/variation id on the item stub, if missing)
- **Verify:** `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green.
- **Review hardest:** stability must not depend on the item ids or on WooCommerce's iteration order beyond what a recreated cart keeps. A different cart must yield a different body, and the app then refuses it, which is correct. Look at how `CheckoutHandler` reports the app's 409 idempotency conflict to the customer.
- **Risks:** a product deleted between attempts (product id 0). Positions without a product fall back to the occurrence index.
- **Walkthrough:** short (classic checkout)

### Step 10 — App: a live invoice's url opens the app in live mode — ⬜ todo

- **Goal:** Found in Step 7's review (user decision 2026-12-15). `InvoiceResource::url` adds `?mode=live` for live invoices too, so a member whose session is in test mode no longer gets a 404 from a live order's link. `ResolveWebTenantFromUrl` already accepts `live`.
  - Tests:
    - a live invoice's `url` ends in `?mode=live`;
    - a member in a test session opens it, gets 200, and the session is now `live`.
  - The EN and DE `03-checkouts-endpoint.md` sentences say "opens the app in the invoice's mode", and the samples in `03` and `04` show `?mode=live`.
- **Files:** `../vorgio-app/app/Http/Resources/InvoiceResource.php`, `../vorgio-app/tests/Feature/Mode/ModeFromInvoiceLinkTest.php`, `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php`, `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md`, `…/04-webhooks.md`
- **Verify:** `cd ../vorgio-app && php artisan test tests/Feature/Mode/ModeFromInvoiceLinkTest.php tests/Feature/Api/V1/InvoiceUrlApiTest.php && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php --memory-limit=2G --no-progress`: green.
- **Review hardest:** every test or fixture that pins the bare live url (search for `invoices.show` / `/invoices/` in the API tests) is updated, not left asserting the old shape.
- **Risks:** the plugin stores whatever `url` says, so nothing changes there.
- **Walkthrough:** none
