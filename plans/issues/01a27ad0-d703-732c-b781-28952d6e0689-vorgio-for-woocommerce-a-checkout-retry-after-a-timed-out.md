# Plan: vorgio-for-woocommerce: a checkout retry after a timed-out first attempt fails with 409 instead of taking over the invoice already created

- **Issue:** `01a27ad0-d703-732c-b781-28952d6e0689`
- **Type:** bugfix
- **Plan written:** 2026-12-15

## Context

**The trigger.** WooCommerce resumes the same order on a classic-checkout retry when the cart hash matches. It does so even when only the billing address or the shipping method (at the same total) changed. So `CheckoutHandler::handle()` sends a different body under the same `Idempotency-Key` (the order's `_vorgio_operation_id`).

**Why it hits only one case.** The app stores only 2xx responses per key (`../vorgio-app/app/Http/Middleware/Idempotency.php`), and answers a changed body for a stored key with `409`, problem type `idempotency-key-conflict` (`Exceptions/Handler.php`). So the 409 proves that an earlier attempt under this key created the invoice, but the plugin never saw the answer. Today the order is marked `failed`, and the invoice in Vorgio belongs to no order.

**The fix.** It lands in `CheckoutHandler`: remember the payload that went out under the operation id, and on that 409 resend it to obtain the replayed 2xx.

## Design decisions

**D1 — Recover by replaying the stored first payload, not by looking the invoice up.** The API has no lookup by idempotency key or by order metadata. The replay returns the original 2xx body byte for byte, with `Idempotency-Replay: true`.

**D2 — Store the payload in order meta `_vorgio_checkout_payload` (JSON) before the first call, and delete it once an invoice id is on the order.** Re-sending its decoded form re-encodes to the same bytes, because the same SDK encodes the same array. It holds the customer data that is on the order anyway. It is never logged.

**D3 — Only a 409 whose problem type is `idempotency-key-conflict` triggers the replay, and the replay runs once.** Every other error, including `subscription-exists` and a failed replay, fails the order as today.

**D4 — After a replay, the order note says the invoice carries the details of the earlier attempt.** Billing changes made since then are not on the invoice, and the merchant needs to know.

## Acceptance criteria

- [ ] Test: first attempt times out after the server saved it, the retry with a changed billing address gets 409, the plugin replays the stored payload and the order ends `on-hold` with the invoice id, number and url, plus a note.
- [ ] Test: a 409 of another type (`subscription-exists`) or without a stored payload still fails the order as before.
- [ ] Test: the stored payload is removed after success; it is not logged (`Support\Logger` carries ids only).
- [ ] Classic checkout in the local Docker shop still ends `on-hold`.

**Sibling inventory — calls under an idempotency key** (`grep -rn "operationId\|->create(" src`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Checkout/CheckoutHandler.php` `checkouts()->create(…, operationId:)` | yes, the reported one | Step 1 |
| `src/Webhook/WebhookController.php` | no: receives, never posts | — |

## Steps

<!-- Ladder: 2 Behaviour + 4 Docs -->

### Step 1 — Plugin: a 409 idempotency conflict replays the stored first payload and takes over its invoice — ✅ done

- **Goal:**
  - Before the call, `CheckoutHandler::handle()` stores the payload it sends in `_vorgio_checkout_payload`, unless one is already stored for this operation id (D2).
  - On a `VorgioApiException` with status 409 and problem type `idempotency-key-conflict` with a stored payload, it resends the stored payload once under the same operation id (D1, D3).
  - A successful replay goes through the normal success path (meta, `on-hold`, `true`) and adds the D4 note.
  - After any success, `_vorgio_checkout_payload` is deleted.
  - `readme.txt` `= Unreleased =` gains one line.
  - Tests, the first failing first, with a mocked client fed the real API shapes:
    - attempt 1 throws a transport timeout, the billing address changes, attempt 2 gets the 409 problem, and the replay gets the 2xx (asserting the replayed request body equals attempt 1's byte for byte);
    - a 409 `subscription-exists` fails the order;
    - a 409 without a stored payload fails it;
    - a failed replay fails it without looping;
    - the payload meta is gone after success;
    - no log context carries payload fields.
- **Files:** `src/Checkout/CheckoutHandler.php`, `tests/Unit/CheckoutHandlerTest.php`, `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green; classic checkout in the Docker shop ends `on-hold`.
- **Review hardest:**
  - How the SDK exposes the problem type on a 409 (`VorgioApiException` / `VorgioException::$problem`; `VorgioClient.php` maps only `subscription-exists` to its own class).
  - A stored payload from an earlier operation id must never be replayed under a new one. `operationIdFor()` replaces a non-UUIDv7 id, so clear the payload with it.
- **Risks:** the SDK's own retries (5xx/transport, `RetryPolicy`) run inside one `create()` call. The replay must not multiply them into a loop. Payload JSON in order meta grows the order row by a few KB until success.
- **Walkthrough:** short (classic checkout)

### Step 2 — Plugin: drop the stored first payload after an answer the app cannot have stored — ✅ done

- **Goal:** Triage item 1.
  - `CheckoutHandler` deletes `_vorgio_checkout_payload` whenever the call ends in an HTTP answer that the app's idempotency middleware never stores under the key: any non-2xx except `409 idempotency-key-conflict`. Examples: 422 validation, 402 quota, 401/403, 429 and 5xx.
  - After a transport error (no HTTP answer: a timeout, a lost connection) the payload stays, because the outcome is unknown.
  - Tests, failing first:
    - a 422 first attempt, then a fixed retry that times out after the server saved it, then a changed third attempt: the 409 replays the second attempt's body, not the first;
    - a 402 leaves no payload meta;
    - a transport error keeps it.
- **Files:** `src/Checkout/CheckoutHandler.php`, `tests/Unit/CheckoutHandlerTest.php`
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green.
- **Review hardest:** how the SDK separates a transport failure from an HTTP error after its own retries. A 5xx retried to exhaustion is still an HTTP answer, and the app stores none, so dropping is right. The payload must be stored again for the next attempt's body.
- **Risks:** none beyond `CheckoutHandler`.
- **Walkthrough:** none

### Step 3 — App: GET /v1/invoices filters by metadata — ✅ done

- **Goal:** Triage item 2, part 1, in `../vorgio-app` on a new branch `issue/01a27ad0-d703-732c-b781-28952d6e0689` taken from `main`.
  - `InvoiceController::index` accepts `metadata[<key>]=<value>` (one or more keys, string equality on the invoice's JSON `metadata`, keys limited to `[a-z0-9_]{1,40}`). It is combined with the existing `include` and cursor paging, and still scoped to the token's team and mode.
  - The Scribe docblock documents it, and `.scribe/` + `public/api-reference/` are regenerated (`APP_URL=https://vorgio.app php artisan scribe:generate`).
  - Tests, failing first:
    - a filter on `wc_order_id` returns only that invoice;
    - an integer-looking value matches an integer stored in the metadata;
    - two keys are ANDed;
    - an invalid key gives 422;
    - another team's invoice with the same metadata never appears;
    - test and live mode stay separate.
- **Files:** `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php`, `../vorgio-app/tests/Feature/Api/V1/InvoiceMetadataFilterTest.php` (new), `.scribe/`, `public/api-reference/` (generated)
- **Verify:** `cd ../vorgio-app && php artisan test tests/Feature/Api/V1/InvoiceMetadataFilterTest.php && php artisan test tests/Feature/Api/V1/CursorPaginationTest.php && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse app/Http/Controllers/Api/V1/InvoiceController.php --memory-limit=2G --no-progress`: green.
- **Review hardest:** the JSON comparison is portable between MySQL (dev, prod) and the test database, with no SQL injection through the key (whitelist pattern, bindings only). A metadata filter must not bypass `TenantScope` / `ModeScope`.
- **Risks:** no index on `metadata`: a full scan per team. That's acceptable for a team's invoice count; note it in the docblock.
- **Walkthrough:** none

### Step 4 — App: a narrow invoices:cancel ability, granted by the Shop-Checkout preset — ✅ done

- **Goal:** Triage item 2, part 2, same app branch.
  - `POST /v1/invoices/{id}/cancel` accepts a token with `invoices:write` or the new `invoices:cancel`.
  - The ability is listed on the API token page, with EN/DE labels, and the "Shop-Checkout (einmalig)" preset adds it. Existing tokens are unchanged.
  - `../vorgio-php/CHANGELOG.md` `[Unreleased]` gets one "Server:" note naming the metadata filter (Step 3) and `invoices:cancel`.
  - The EN and DE `prezet/content/…/payment-provider/02-getting-started.md` (or wherever the preset's abilities are listed) name it.
  - Tests:
    - a token with only `invoices:cancel` cancels;
    - a token with only `invoices:cancel` gets 403 on PATCH and DELETE;
    - the preset selects it;
    - a token without either ability gets 403 on cancel.
- **Files:** `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php` (cancel check), `../vorgio-app/app/Livewire/Teams/ApiTokens.php`, `../vorgio-app/lang/{de,en}.json`, `../vorgio-app/tests/Feature/Api/V1/CancelInvoiceApiTest.php`, `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/…` (the page listing the preset), `../vorgio-php/CHANGELOG.md`
- **Verify:** `cd ../vorgio-app && php artisan test tests/Feature/Api/V1/CancelInvoiceApiTest.php && php artisan test tests/Feature/Api/V1/AbilityDenialTest.php && php artisan test tests/Feature/LocaleParityTest.php && vendor/bin/pint --dirty --format agent`: green.
- **Review hardest:** `invoices:cancel` grants nothing but cancel. Check every `tokenCan('invoices:write')` site. A Stornorechnung via this ability follows the same rules as with `invoices:write` (drafts, already cancelled, legal retention).
- **Risks:** merchants with existing tokens must create a new token, or edit theirs, to let the plugin cancel. The plugin must treat a 403 as "check by hand" (Step 5).
- **Walkthrough:** none

### Step 5 — Plugin: an order that stayed failed after an unknown outcome gets its orphaned invoice cancelled — ✅ done

- **Goal:** Triage item 2, part 3.
  - When `CheckoutHandler` fails an order after a transport error (payload kept, outcome unknown), it schedules one Action Scheduler action `vorgio_wc_reconcile_order` 15 minutes later, `as_schedule_single_action` with the order id, unique per order.
  - When the action runs, it does nothing if the order is no longer `failed` or holds an invoice id. Otherwise it lists `GET /v1/invoices?metadata[wc_order_id]=<id>&include=drafts`, keeping only invoices whose metadata `source` is `vorgio-for-woocommerce`:
    - none found: the action deletes the payload and stops;
    - found and not yet cancelled: it calls `cancel` with reason "WooCommerce order <number> failed; invoice created by a checkout attempt whose answer was lost", adds an order note naming the invoice number, then deletes `_vorgio_checkout_payload` and `_vorgio_operation_id`, so a later retry of this order creates a fresh invoice instead of replaying the cancelled one;
    - a 403 (token without the ability): it adds an order note asking the merchant to cancel invoice <number> in Vorgio by hand;
    - any other error: it reschedules once, 1 hour later.
  - `readme.txt` gets an Unreleased line and an FAQ sentence.
  - Tests, failing first:
    - a transport failure schedules the action, while a 422 does not;
    - the action cancels the found invoice and clears both metas;
    - an order that recovered (`on-hold`) is left alone;
    - the 403 path adds the note;
    - no invoice found clears the payload;
    - a second run does nothing.
- **Files:** `src/Checkout/CheckoutHandler.php`, `src/Checkout/OrphanReconciler.php` (new), `src/Plugin.php` (hook), `tests/Unit/OrphanReconcilerTest.php` (new), `tests/Unit/CheckoutHandlerTest.php`, `tests/Stubs/wp-functions.php` (`as_schedule_single_action` stub), `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php && vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green. In the Docker shop, with the app on the Step 3–4 branch, a lost-answer order whose cart is then changed ends with the first order's invoice cancelled after running the action by hand (`bin/wp-env.sh wp action-scheduler run --hooks=vorgio_wc_reconcile_order --force`).
- **Review hardest:** the action must never cancel the invoice of an order that recovered in the meantime (re-check status and meta at run time), and never an invoice another order owns (`wc_order_id` plus `source`). Clearing the operation id after a cancel must not open a double-invoice path for an order that is retried while the action runs.
- **Risks:** Action Scheduler is part of WooCommerce. The SDK may lack a `cancel` / list-with-query helper; use the client's request method if so, scoped like other SDK calls. A cancelled invoice still sends the customer a Stornorechnung.
- **Walkthrough:** short (classic checkout)

### Step 6 — Plugin: webhooks touch only an order's own invoice; flag a takeover that raced the cancel — ✅ done

- **Goal:** the two plugin leftovers (latest `Decision`).
  - `WebhookController::resolveOrder()` (or its caller) accepts an order found via `metadata.wc_order_id` only when the order's `_vorgio_invoice_id` equals the event's invoice id.
  - No stored id, or a different one: add one order note ("Vorgio sent <event> for invoice <number>, which is not this order's invoice; the order was left unchanged"), record the event id as handled (so a redelivery adds no second note), and answer 200.
  - The invoice-id meta fallback is unchanged.
  - `OrphanReconciler`: after a successful cancel, re-read the order. If it now holds the cancelled invoice's id, add an order note asking the merchant to check the order (its invoice was cancelled by the clean-up while a retry took it over); never cancel or change anything else.
  - Tests, failing first:
    - `invoice.sent` for an order without an invoice id leaves status and meta unchanged and adds the note once (two deliveries);
    - `invoice.paid` naming a different invoice changes nothing;
    - the matching invoice still works as before;
    - the reconciler race note appears when the order took over the invoice during the cancel.
  - `readme.txt` Unreleased gets one line.
- **Files:** `src/Webhook/WebhookController.php`, `src/Checkout/OrphanReconciler.php`, `tests/Unit/WebhookControllerTest.php`, `tests/Unit/OrphanReconcilerTest.php`, `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/WebhookControllerTest.php && vendor/bin/pest tests/Unit/OrphanReconcilerTest.php && vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && composer stan && composer lint`: green.
- **Review hardest:** the normal path. A checkout that got its answer stores the invoice id before Vorgio's `invoice.sent` can arrive? Check the order of `CheckoutHandler` saving the meta against the webhook's timing. If the webhook can win the race, a fresh order's own `invoice.sent` would be ignored: say what then happens (the later `invoice.paid` must still work).
- **Risks:** an order from before this release that has no invoice id but got webhooks before; it is now left alone.
- **Walkthrough:** none (webhooks cannot reach the local http shop)

### Step 7 — App docs: the Shop-Checkout preset by its real name; a complete ability table — ✅ done

- **Goal:** the docs leftover, in `../vorgio-app` on branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`.
  - Every "Payment-provider integration" / German equivalent preset reference in `prezet/` (EN + DE pages and `SUMMARY*.md`) names the preset as the token page shows it ("Shop checkout (one-shot)" / "Shop-Checkout (einmalig)") and its real abilities. Formal "Sie" in German.
  - Page and section titles that name the integration (not the preset) stay.
  - `README.md` "Public REST API" table lists every `/api/v1` route with its ability, read from `php artisan route:list --path=api/v1`, including `/checkouts` and `/invoices/{id}/cancel` (`invoices:write` or `invoices:cancel`).
- **Files:** `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/{01-overview,02-getting-started,08-error-reference,10-woocommerce,12-going-live}.md`, `../vorgio-app/prezet/SUMMARY.md`, `../vorgio-app/prezet/SUMMARY.de.md`, `../vorgio-app/README.md` (a docs-only rename over 13 files; one Verify proves it)
- **Verify:** docs-only step; `cd ../vorgio-app && grep -rn "Payment-provider integration" prezet README.md` finds no preset reference, and `php artisan test tests/Feature/LocaleParityTest.php` stays green.
- **Review hardest:** no sentence now claims an ability the preset lacks, or the other way round (compare with `ApiTokens::presets()`); the README table against the route list.
- **Risks:** none.
- **Walkthrough:** none

### Step 8 — Plugin: a takeover applies the invoice-sent status the ignored webhook missed — ⬜ todo

- **Goal:** the Step 6 review finding (latest `Decision`).
  - When a retry takes over an earlier attempt's invoice (the 409 replay succeeds), `CheckoutHandler` applies what the `invoice.sent` webhook would have done for the order, through the same code the webhook uses (extract a shared method; no copy of the trigger rules). So with fulfilment trigger `invoice_sent` the order moves on as configured.
  - With another trigger, the status is unchanged.
  - Applying it twice is harmless: a later redelivered `invoice.sent` for the now-own invoice must not add a second note or status change.
  - The takeover order note adds that an earlier "not this order's invoice" note referred to this invoice.
  - `readme.txt` Unreleased line.
  - Tests, failing first:
    - a takeover with trigger `invoice_sent` reaches the configured status;
    - with trigger `invoice_paid` it stays on-hold;
    - a following `invoice.sent` webhook for that invoice changes nothing more;
    - a normal (non-takeover) checkout is unchanged.
- **Files:** `src/Checkout/CheckoutHandler.php`, `src/Webhook/WebhookController.php` (shared method), `tests/Unit/CheckoutHandlerTest.php`, `tests/Unit/WebhookControllerTest.php`, `readme.txt`
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && vendor/bin/pest tests/Unit/WebhookControllerTest.php && composer stan && composer lint`: green.
- **Review hardest:** `process_payment` returns after the takeover and WooCommerce then sets on-hold / redirects. The status change must not be overwritten by the gateway's own on-hold, and it must not mark the order paid.
- **Risks:** fulfilment status set during checkout may fire WooCommerce's processing emails earlier than before for these rare orders.
- **Walkthrough:** none
