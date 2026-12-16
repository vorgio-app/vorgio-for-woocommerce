# Work log — 01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out

- **Issue:** `01a27ad0-d703-732c-b781-28952d6e0689`

## Issue snapshot (2026-12-15)

- **Id:** `01a27ad0-d703-732c-b781-28952d6e0689`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** open
- **Title:** vorgio-for-woocommerce: a checkout retry after a timed-out first attempt fails with 409 instead of taking over the invoice already created

## What happens
In `vorgio-for-woocommerce`, a classic-checkout retry reuses the same WooCommerce order, and with it the order's operation id (`_vorgio_operation_id`), whenever the cart hash still matches. The cart hash covers only cart contents and total. When the customer changes only the billing address, or picks another shipping method at the same total, the retry sends a different body under the same `Idempotency-Key`.

The app stores only 2xx responses under a key (`App\Http\Middleware\Idempotency`). So this only bites when an earlier attempt really did create the invoice but the plugin never saw the answer (a timeout, or a lost connection after the invoice was saved). Every retry then gets `409` with problem type `idempotency-key-conflict`. `CheckoutHandler` marks the order `failed` with "<msg> (409)" and the customer sees the generic "We could not issue your invoice" notice, until the cart changes. Meanwhile an invoice exists in Vorgio that no order knows about.

Found in the review of Step 9 of issue 01a2644f-69c7-73ac-9bcc-6f6c83f2c99f (2026-12-15).

## What should happen
The order takes over the invoice the earlier attempt created:
- the first attempt's exact request payload is stored on the order, together with the operation id;
- on a `409 idempotency-key-conflict`, the plugin resends the stored payload under the same key. The app replays its stored 2xx answer, and the order gets that invoice: id, number, url, `on-hold`, and checkout success;
- the order note says the invoice was issued with the details of the earlier attempt;
- the stored payload is deleted once an invoice is on the order.

An attempt that never reached Vorgio gets no 409, so a changed cart is still sent normally. One order never gets two invoices.

## Acceptance criteria
- [ ] Test: first attempt times out after the server saved it, the retry with a changed billing address gets 409, the plugin replays the stored payload and the order ends `on-hold` with the invoice id, number and url, plus a note.
- [ ] Test: a 409 of another type (`subscription-exists`) or without a stored payload still fails the order as before.
- [ ] Test: the stored payload is removed after success; it is not logged (`Support\Logger` carries ids only).
- [ ] Classic checkout in the local Docker shop still ends `on-hold`.

## Decision (2026-12-15)

**Fix now (user, 2026-12-15).** The user asked to fix this right after resolving 01a2644f-69c7. Plan written by the orchestrating session (one step). D1 replay over lookup: the API has no invoice lookup by idempotency key or order metadata; rotating the operation id on a changed body was rejected because, when the first attempt did save, it creates a second invoice for one order. D4: the merchant must learn that the invoice carries the first attempt's details.

## Mode (2026-12-15)

- **Mode:** auto

## Step 1 — started (2026-12-15)

base_sha: 2dbc1e6ad972ebcf99f04288ab04027e0289e031
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 1 — implemented (2026-12-15)

base_sha: 2dbc1e6ad972ebcf99f04288ab04027e0289e031

### Changed
- `src/Checkout/CheckoutHandler.php` — stores the first payload sent under the operation id in `_vorgio_checkout_payload` as JSON `{operation_id, payload}` (SDK's json flags) before the call, unless one is stored for this operation id (D2). On a `VorgioApiException` with status 409 and problem type `https://vorgio.app/problems/idempotency-key-conflict`, it resends that payload once under the same operation id (D1, D3) via a nested try, so whatever the replay throws goes to the existing catches and fails the order. No replay when the stored payload equals the one just sent: identical bytes would get the same 409 again. A successful replay takes the normal success path, adds the D4 note and logs `replayed: true`. The payload meta is deleted on every success. `operationIdFor()` no longer saves by itself: a replaced (non-UUIDv7) id also drops the stored payload, and `handle()` saves once before the call (new id plus payload).
- `tests/Unit/CheckoutHandlerTest.php` — 7 new tests (written first, 6 failed before the change): timeout → changed billing → 409 → byte-identical replay → on-hold with id/number/url + D4 note; 409 `subscription-exists` fails without replay; 409 without a stored earlier payload fails; refused replay fails after exactly one replay (a queued 7th response stays unused); payload stored with its op id before the call and gone after success; replaced op id drops a stale payload; no customer data in any log line. The "reuses an operation id" test now expects one save before the call (for the payload) that keeps the stored id.
- `tests/Stubs/wc-classes.php` — `WC_OrderStub::set_billing_address_1()` (the customer changes the address before the retry).
- `tests/Stubs/wp-functions.php`, `tests/Pest.php` — `wc_get_logger()` stub records lines in `$GLOBALS['vorgio_wc_test_logs']`, which is reset in `beforeEach`. Before, it returned null, so no test could see the logs.
- `readme.txt` — one `= Unreleased =` line for the fix.

### Fixed alongside
- none

### Carry forward
- design · S · `src/Checkout/CheckoutHandler.php` firstPayload/storeFirstPayload — the first stored payload is kept for the operation id even when that attempt got a definitive 422 (the app validates after the Idempotency middleware, so nothing was stored under the key). If the customer then fixes the data, a second attempt times out after the server saved it, and a third attempt changes the body again, the replay sends the rejected first payload and gets 409 again. The order then fails as it did before this fix: no wrong invoice, no loop. Dropping the stored payload on a `VorgioValidationException` would close this, but it relies on the app's middleware order and was not in the plan — decision.

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    22 passed (120 assertions)
composer stan → [OK] No errors
composer lint → {"about":"PHP CS Fixer 3.95.1 ...","files":[],"time":{"total":0.961},"memory":44}
```
Classic checkout in the Docker shop (browser, order 22) → `on-hold`, invoice TEST-13, `_vorgio_checkout_payload` empty after success · tree c00d52bc842ab434e8fc937e8f99faa6b7b0782d
Replay against the real local app (`wp eval-file`, order 23): the first attempt reached the server, and a Guzzle middleware then threw a ConnectException (answer lost). The order went `failed` ("Could not reach Vorgio … simulated lost answer"). Billing address_1 changed. The retry body differed and got 409, and the replay was byte-identical to the first body → `on-hold`, TEST-14, D4 note, payload meta empty. 3 requests. The app holds exactly 1 invoice with `metadata.wc_order_id = 23`. The billing name with `"` and `\` survived the meta round trip through real WC (HPOS) after a reload · tree c00d52bc842ab434e8fc937e8f99faa6b7b0782d
tree: c00d52bc842ab434e8fc937e8f99faa6b7b0782d
(Team `studio-becker` `teams.plan` raised free → studio for the walkthrough, restored to `free` afterwards.)

### Self-critique
- Kept the JSON in one string meta rather than an array meta: an array would be PHP-serialized by WC and decode the same way. JSON keeps the stub honest (it casts to string) and was checked against real WC with quotes and a backslash (WC slashes string meta on the CPT store; HPOS was on in the shop, so the CPT path was not exercised).
- `$firstPayload === $payload` compares decoded arrays, not bytes. If a float or int type differed after the round trip while the bytes matched, the replay would run once more and get the same 409: one wasted call, still no loop.
- Least sure: whether storing the payload before *every* first attempt (a few KB per order until success) is acceptable for orders that stay `failed` forever. The meta is never cleaned up on those.
- The D4 note is a separate `add_order_note` after the status note. Folding it into the status note would hide it when the status does not change (an order already `on-hold`).

### Pressure-test questions for the reviewer
1. Is the problem type the SDK exposes on the app's 409 exactly `https://vorgio.app/problems/idempotency-key-conflict`? (`Handler::problem()` prefixes `PROBLEM_BASE`; the real-app run above took the replay branch, which only that type reaches.)
2. Can a stored payload ever be replayed under another operation id? `firstPayload()` checks `operation_id`, and `operationIdFor()` drops the meta when it replaces an id (test "drops a stored payload together with an operation id it replaces").
3. Does the nested try really bound the replay to one call? The SDK retries (`RetryPolicy`) stay inside each `create()`. The test "fails the order after one replay when the replay is refused as well" leaves a 201 queued and asserts 6 requests.
4. Does the changed `wc_get_logger` stub (now recording) alter any other test file? It is loaded by all of them; only this file's tests ran (scoped runs).

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Place order" with "Pay by invoice (Vorgio)" | order placed, invoice issued | WC checkout nonce (form) | order 22 `on-hold`, invoice TEST-13, url meta set, payload meta empty (read back via WP-CLI after reload) | `/checkout/order-received/22/?key=…` | ✅ |
| retry after lost answer (no browser control; driven via WP-CLI against the real app) | takes over the first invoice | — | order 23 `failed` → `on-hold`, TEST-14, D4 note, 1 invoice in the app | — | ✅ |

Console: Total messages: 4 (Errors: 0, Warnings: 0)

## Step 1 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- `src/Checkout/CheckoutHandler.php:94-97, 243-260` — the replay took over the first attempt's invoice even when the order's amounts had changed since then (e.g. the merchant edits a `failed` order and the customer pays it on the order-pay page; same operation id, different positions → 409 → replay → invoice total ≠ order total, against "A wrong invoice is worse than none"). The replay now runs only when tax rate and position `amount_cents` of the stored payload equal the current ones (`amounts()`, compared as JSON because a stored `19.0` decodes as int `19`); otherwise the 409 fails the order as before. +20/−1 lines, plus test "fails the order without a replay when the order amounts changed since the first attempt" (fails without the guard: 1 failed) — `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php` → 23 passed (124 assertions); `composer stan` → [OK] No errors; `composer lint` → files: []

### Carry forward
- none (the implementer's carry-forward on a 422-rejected first payload stays in the implementer's log for triage)

### Checked
Goal: every bullet of Step 1 holds in the diff (store before call unless stored for this op id, 409 `https://vorgio.app/problems/idempotency-key-conflict` → one replay under the same op id, D4 note, payload meta deleted on success, readme line, 7 tests) · `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php` → 23 passed after the review fix (22 passed before) · stub change: `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/LineItemMapperTest.php tests/Unit/OrderAdminTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/SdkFactoryTest.php tests/Unit/WebhookControllerTest.php` → 61 passed (213 assertions) · `composer stan` → [OK] No errors · `composer lint` clean · Docker classic checkout and real-app replay (logged, tree match; the review fix does not touch the success path or the replay of an unchanged-amount order — the logged real-app run changed only address_1) · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · self-critique: JSON in one string meta OK (SDK encodes with the same flags; app hashes the raw body, `Idempotency.php:45`); `$firstPayload === $payload` is in practice never true for an integral `tax_rate` (19.0 round-trips as int 19), so a retry with an unchanged body that gets a 409 replays once more and gets the same 409 — one wasted call, no loop, no wrong invoice; left as is · Verify narrowed: n/a · walkthrough: short pass is in the log and reads as evidence (order 22 on-hold, TEST-13; order 23 replay, 1 invoice in the app).

### Answers to the pressure-test questions
1. Yes. `vorgio-app/app/Exceptions/Handler.php:27` `PROBLEM_BASE = 'https://vorgio.app/problems/'`, line 89 `type: 'idempotency-key-conflict'`, prefixed at line 230; the SDK exposes it via `VorgioApiException::problemType()` (`vorgio-php/src/Exception/VorgioApiException.php:35`), which reads `$problem['type']`.
2. No. `firstPayload()` returns null unless `operation_id` equals the current id; `operationIdFor()` deletes the meta whenever it mints a new id; covered by "drops a stored payload together with an operation id it replaces".
3. Yes. The replay sits inside the inner `catch`; whatever it throws goes to the outer catches (a rethrow from an inner catch is caught by the enclosing try). "fails the order after one replay when the replay is refused as well" asserts 6 requests with a 201 still queued.
4. No other file depends on `wc_get_logger()` returning null: all six other unit test files run green (61 passed); `$GLOBALS['vorgio_wc_test_logs']` is reset in `beforeEach`.

## Step 1 — approved (2026-12-15)

snagio: ticked
commit: 14377cb

## Browser test (2026-12-16)

- **Result:** PASSED — classic checkout ends on-hold, and a retry with a changed address after a lost first answer takes over the first invoice with the note
- **Guide:** plans/issues/browser-tests/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md
- **Base URL / roles:** http://localhost:8080 · guest (classic checkout), admin (order screen); app checked through its DB (`accounting_local`)
- **AC source:** plan + snapshot 2026-12-15 (fresh); TC-3 derived from the description
- **Tested by:** Claude (Playwright MCP)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | classic checkout still ends on-hold, payload meta removed | PASS | order 24 On hold, panel TEST-15 + "View in Vorgio →", payload meta empty |
| TC-2 | lost first answer + changed billing → replay → on-hold with invoice + note | PASS | order 25 Failed (lost answer, TEST-16 already in app) → street changed → order-received/25, On hold, TEST-16, D4 note, payload meta empty, 1 invoice for order 25 in the app |
| TC-3 | derived negative: changed amounts never take over the first invoice | PASS | cart 1→2 items: WooCommerce created order 27 (TEST-18, own amounts); order 26 stays failed without invoice; TEST-17 orphaned in the app (changed cart, not this issue's case) |

Setup: the lost answer came from a temporary mu-plugin in the shop volume (hooks `vorgio_wc_sdk_client`, drops one answer after it reached the app, SDK retries off), removed afterwards. Team `studio-becker` `teams.plan` raised free → studio for the run, restored to `free`.

### Carry forward
- none

## Triage (2026-12-16)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | design · `src/Checkout/CheckoutHandler.php` — the stored first payload survives a definitive refusal (422 etc.), so a later 409 replays a body the app never saved | Step 1 — implemented | fix | default: drop the stored payload on every HTTP answer the app cannot have stored under the key (any non-2xx except `409 idempotency-key-conflict`), keep it only after transport errors; also leaves no payload copy on orders that failed for good · S |
| 2 | bug · checkout flow — a lost first answer followed by a changed cart: WooCommerce makes a new order with a new operation id, so the first order's invoice stays in Vorgio without an order (and is mailed) while the new order gets a second one | Browser test (TC-3) | file | size: needs a way to find and cancel the orphaned invoice (replay the old order's stored payload to learn its id, then `POST /v1/invoices/{id}/cancel`, or an app-side lookup), its own design and tests · M |

Already done / elsewhere: tax total (owned by 01a2644f-6a33-72db-969c-1caa9f270858); link host `host.docker.internal` is the dev setup's base URL, not a defect.
Planning signal: the plan covered the same-order retry and not the changed-cart retry, which WooCommerce turns into a new order.

## Decision (2026-12-16)

**Step 2 drop rule (user, 2026-12-16): C — keep on doubt.** Drop `_vorgio_checkout_payload` only after answers that prove the app's idempotency lookup ran and found no row: 422, 402, 409 `subscription-exists` and every other 4xx except 401/403/429. Keep it after 401/403/429, after every 5xx (503 maintenance and a 500 from the lookup's own query come before or inside the lookup) and after transport errors. A stale payload can only be replayed once and fail again (409), never produce a wrong invoice.

**Triage answer (user, 2026-12-16): fix everything; item 2 too, after re-pricing it as L.** Steps 3–5: app metadata filter on `GET /v1/invoices`, a narrow `invoices:cancel` ability in the Shop-Checkout preset, and a plugin job that finds and cancels the orphaned invoice of an order that stayed `failed` after an unknown-outcome attempt. Replaying the old payload to find the invoice was rejected: when the first attempt never arrived it would create the invoice. Defaults: cancel rather than attach (a failed shop order has no sale), a narrow ability rather than widening the preset to `invoices:write`.

## Step 2 — started (2026-12-16)

base_sha: 14377cb8aea4ecee6977de39c2b53adcb67358eb
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md
dirty: plans/issues/browser-tests/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 2 — implemented (2026-12-16)

base_sha: 14377cb8aea4ecee6977de39c2b53adcb67358eb

Drop rule follows the logged Decision (2026-12-16, option C — keep on doubt), which overrides the step's first Goal bullet: 401/403/429 and every 5xx keep the payload, not drop it.

### Changed
- `src/Checkout/CheckoutHandler.php` — the `VorgioApiException` catch deletes `_vorgio_checkout_payload` when `provesNothingStored()`: a 4xx other than `409 idempotency-key-conflict` and other than `STATUSES_BEFORE_LOOKUP` (401, 403, 429). 5xx and transport errors (`VorgioException`) keep it. Never dropped after a replay was attempted (`$replayed` now set before the replay call; the conflict proved a row exists, and the stored body may be the one that matches it). The next attempt then finds no payload and stores its own body (existing `firstPayload() === null` path).
- `src/Checkout/CheckoutHandler.php` — the three API catches (validation, rate limit, generic) folded into one catch plus `failOnApiError()` (a `match` on the subclass), so the drop decision is in one place; reasons and notes are unchanged (existing tests on 422/429/500 messages pass unchanged).
- `tests/Unit/CheckoutHandlerTest.php` — new: 422 → fixed retry times out → changed third attempt: the 409 replays the second body; dataset dropping after 402 / 422 / 409 subscription-exists / 400 (meta empty and absent from the last save); dataset keeping after transport error / 401 / 403 / 429 / 503 retried to exhaustion; a replay refused with 402 keeps the payload. The first two failed before the fix (5 failures), the replay-refused test fails with the `! $replayed` guard removed (checked).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    34 passed (170 assertions)
composer stan → [OK] No errors
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[], …}
```
tree: b8c563f6bb49555b8b62db1415e9940d34c9f30b

### Self-critique
- `composer format -- <files>` refused explicit paths (php-cs-fixer exit 16, path-mode with config paths); `composer lint` over the project is clean, so no formatting was needed.
- SDK separation (Review hardest): `VorgioClient::dispatchWithRetry` throws plain `VorgioException` only without an HTTP response (ConnectException, RequestException without response, other GuzzleException, retries exhausted on transport); any response, 5xx after its retries included, becomes a `VorgioApiException` with `statusCode`. So "no HTTP answer" = `VorgioException` not `VorgioApiException`.
- A transport error on an SDK retry followed by a 4xx on the next retry within one call: the 4xx came after a lookup for the same body under the same key and found no row, so dropping is still right.
- Considered also dropping after a failed replay with a non-conflict 4xx; rejected per "keep on doubt": the conflict proved a stored row, and the kept payload can at worst be replayed once more and fail with 409.
- Least sure: whether every 4xx except 401/403/429 really comes after the idempotency lookup in the app. Checked `../vorgio-app/routes/api.php`: the group runs `auth:sanctum, api.tenant, throttle:api`, then `api.idempotency` on `POST checkouts`; validation and quota live in the controller/FormRequest behind it. A 400 for a missing/invalid Idempotency-Key header would come from the middleware itself, but the plugin always sends a valid UUIDv7 and nothing is stored in that case either.

### Pressure-test questions for the reviewer
1. Does `api.tenant` (before `api.idempotency`) answer any 4xx other than 401/403 (e.g. 404/402 for a missing or suspended team)? If so, that answer would drop a payload whose earlier attempt may have been stored — the one case where C's "keep on doubt" could be missed.
2. Is `$replayed = true` before the replay call safe for the success path (note + log `replayed:true` appear only when the replay returned 2xx)?
3. Does `failOnApiError()` keep every failure note and `_vorgio_checkout_error` text byte-identical to before (422 field list, 429 Retry-After, `<message> (<status>)`)?

## Step 2 — reviewed (2026-12-16)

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
Goal per the logged Decision C (overrides Goal bullet 1): drop only on 4xx ≠ 401/403/429 ≠ 409 idempotency-key-conflict, keep on 5xx and transport errors, never drop after a replay; all three required tests present (422 → timed-out fixed retry → changed third attempt replays the second body; 402 drops; transport keeps) · `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php` → 34 passed (170 assertions) (run here) · `composer stan` → [OK] No errors · `composer lint` → files: [] · conventions: Non-negotiables (one order one invoice, wrong invoice worse than none, no PII logged), Framework correctness (strict_types, WC CRUD only: `delete_meta_data` persisted by `markFailed()`'s `save()`), Tests & hygiene (Pest, real problem shape) · self-critique: SDK split (`VorgioApiException` = any HTTP answer, plain `VorgioException` = none) consistent with the 503-after-retries dataset case; re-store of the next body via the existing `firstPayload() === null` path confirmed (lines 84–88) · app checked: `request_idempotency` stores 2xx only (`Idempotency::shouldStore`), so no non-2xx ever creates a row · scope: only the step's two files · walkthrough n/a (`none`).

### Answers to the pressure-test questions
1. No. `SetApiTenant` answers only `abort(403, …)` (token not bound to a team). Middleware priority in `../vorgio-app/bootstrap/app.php` is Throttle (429) → Authenticate (401) → SetApiTenant (403) → SubstituteBindings (no route params on `POST checkouts`, so no 404) → Idempotency (400 missing key — the plugin always sends a UUIDv7; 403 no tenant). Every other 4xx comes from the controller/FormRequest after the lookup found no row. A 404/405 from a wrong base URL would also precede the lookup, but nothing can be stored at a path that does not route, so dropping is still safe. Residual race (not a defect of this step): an attempt still in flight on the server when a later attempt gets a 4xx — its row lands after the drop; the next changed attempt then fails with a plain 409 (no wrong invoice), and the orphan is what Steps 3–5 handle.
2. Yes. `$replayed` is read at lines 164/174 only after a successful `create()`; on the success path the replay call ran either way, so the note and `replayed: true` appear exactly when the replay returned 2xx, as before. On failure the flag only gates the drop.
3. Yes. `failOnApiError()` reproduces the three removed branches verbatim: `formatValidationErrors($e)` for `VorgioValidationException`, the same `__('Vorgio rate limit exceeded. Retry after %d seconds.', …)` with `$e->retryAfter`, and `sprintf('%s (%d)', message, statusCode)` otherwise; the `match (true)` order puts both subclasses before the default, and all go through the unchanged `markFailed()`. The pre-existing 422/429/500 message tests pass unchanged.

## Step 2 — approved (2026-12-16)

snagio: ticked
commit: a6e647c

## Decision (2026-12-16)

**App branch stacked (orchestrator, 2026-12-16).** `issue/01a27ad0-d703-732c-b781-28952d6e0689` in ../vorgio-app is taken from `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f` (unmerged), not from `main` as Step 3 says: the local app serves both changes for Step 5's walkthrough, and the plugin needs the invoice `url` of the earlier branch anyway. Merge order at deploy: the earlier branch first.

## Step 3 — started (2026-12-16)

base_sha: 8bf63b894df9c96d57ceab98a18ef78de7d375ed
repo: ../vorgio-app (this step's files live there, branch issue/01a27ad0-d703-732c-b781-28952d6e0689; plugin HEAD a6e647c029b19b653f7a5be989a543af3b82ff46)
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md
app dirty: none

## Step 3 — implemented (2026-12-16)

base_sha: 8bf63b8 (../vorgio-app; full sha in "Step 3 — started")
repo: ../vorgio-app (uncommitted on branch issue/01a27ad0-d703-732c-b781-28952d6e0689; review with `git -C ../vorgio-app diff 8bf63b8`; the new test file is intent-to-add)

### Changed
- `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php` — `index()` applies `?metadata[<key>]=<value>` after the drafts switch and before the cursor paging, ANDed per key. `metadataFilter()` validates via `$request->validate`: `metadata` sometimes|array plus a closure that refuses any key not matching `\A[a-z0-9_]{1,40}\z` (the injection guard: the key lands in the JSON path), `metadata.*` required|string|max:500 (empty value and nested arrays → 422, RFC 7807 `validation-failed` via the existing handler). `whereMetadataEquals()` takes the grammar's own JSON extraction (`wrap('metadata->key')`) and compares with a bound value: MariaDB/MySQL `CAST(<extract> AS BINARY) = CAST(? AS BINARY)` (exact, case-sensitive, no PAD SPACE), SQLite `CAST(<extract> AS TEXT) = ?` (its `json_extract` keeps an int an INTEGER). `whereRaw` is a plain AND on the `Invoice::query()` builder, so `TenantScope` / `ModeScope` still apply. Scribe docblock: description of the filter (AND, exact string, int match, key rule, 422, combines with include/paging, not indexed → scan of the team's invoices of the token's mode) and `@queryParam metadata[wc_order_id] string … Example: 4711`.
- `../vorgio-app/tests/Feature/Api/V1/InvoiceMetadataFilterTest.php` (new) — wc_order_id filter returns only that invoice; integer-looking value matches a stored int (and not `47110` / `"04711"`); exact case-sensitive match (not `woocommerce`, not `"WooCommerce "`); two keys ANDed; 422 problem for upper-case key, quote/SQL key, dotted key, 41-char key, `metadata=1`, empty value, nested value; another team's invoice with the same metadata never appears; live token sees only the live one, the same token switched to test mode only the test one; combines with `limit` + cursor (2 + 1 across two pages, draft hidden) and `include=drafts` (4); the generated OpenAPI lists `metadata[wc_order_id]` and the description. Written first: 11 of 13 failed before the controller change (the team and mode cases pass without a filter too — they are regression locks).
- `../vorgio-app/.scribe/endpoints/01.yaml`, `.scribe/endpoints.cache/01.yaml`, `public/api-reference/{index.html,openapi.yaml,collection.json}` — regenerated with `APP_URL=https://vorgio.app php artisan scribe:generate`; a second run left them byte-identical.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
php artisan test tests/Feature/Api/V1/InvoiceMetadataFilterTest.php → {"tool":"pest","result":"passed","tests":15,"passed":15,"assertions":71}
php artisan test tests/Feature/Api/V1/CursorPaginationTest.php → {"tool":"pest","result":"passed","tests":1,"passed":1,"assertions":9}
php artisan test --compact tests/Feature/Api/V1/OpenApiDocsTest.php → {"tool":"pest","result":"passed","tests":21,"passed":21,"assertions":173} (extra: the regenerated spec still serves; run before the last controller edit, which changed no docblock)
vendor/bin/pint --dirty --format agent → {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse app/Http/Controllers/Api/V1/InvoiceController.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
vendor/bin/phpstan analyse --memory-limit=2G (../vorgio-app whole project) → {"tool":"phpstan","result":"passed","errors":0}
composer stan (plugin whole project, unchanged by this step) → [OK] No errors
```
MariaDB 10.11.6 (local dev DB, read-only tinker probe): the built query `select * from invoices where CAST(json_unquote(json_extract(metadata, '$."wc_order_id"')) AS BINARY) = CAST(? AS BINARY)` runs; int `15` vs `"15"` → 1, `"abc"` vs `ABC` → 0, `"abc "` vs `abc` → 0, `"Müller"` vs `Müller` → 1. Without the BINARY cast MariaDB matched `ABC` and `"abc "` (utf8mb4_unicode_ci, PAD SPACE) — why the cast is there.
tree: 7fb5189981c5d4c90b162047dfa4f20f3e118c3c (plugin, loop files excluded)
app tree: cfa32e421a1b808bf05049118c1b269ab34a37fb (../vorgio-app working tree incl. untracked, `git add -A` into a temp index + `write-tree`)

### Self-critique
- Rejected Laravel's plain `where('metadata->key', $value)`: on SQLite an int never equals a text binding, on MariaDB it is case-insensitive and pads spaces. Rejected one shared expression: `CAST(… AS BINARY)` gets NUMERIC affinity in SQLite (`'abc' = 'ABC'` → both 0 → true), and MariaDB has no `CAST AS BLOB`/`TEXT`. So a two-way driver switch; any non-sqlite driver takes the MySQL form (pgsql is not used anywhere in the app).
- A stored boolean/float/object compares by its extracted text, which differs by driver (`true` vs `1`). Documented as string equality; the plugin filters only `wc_order_id` (int) and strings.
- Validation lives in a private controller helper rather than a FormRequest: no API GET in the app has one, and the rules are three lines. Scribe therefore does not infer the param from the rules; the `@queryParam` carries it (an OpenAPI test locks it).
- Least sure: the MariaDB path is proven by the manual probe only — the test suite runs on SQLite. Also no upper bound on the number of keys (each is one more condition on the same scan).

### Pressure-test questions for the reviewer
1. Can any request reach `wrap('metadata->'.$key)` with a key that skipped the closure? (validate throws before `index()` iterates; `metadata.*` and the closure cover integer keys like `metadata[0]=x` → key "0" passes the pattern and is a harmless path.)
2. Is the BINARY/TEXT switch right for prod's database server (MariaDB like dev, or MySQL 8)? `CAST(json_unquote(...) AS BINARY)` behaves the same on MySQL 8.
3. Does the `whereRaw` keep `TenantScope` / `ModeScope` (global scopes are added at query build; the filter is an AND, never an `orWhere`)? Both tests prove it on SQLite.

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
Goal: `index()` filters by `metadata[<key>]=<value>` (AND per key), key whitelist `\A[a-z0-9_]{1,40}\z` checked before the key reaches `wrap()`, value only as a binding, `whereRaw` on `Invoice::query()` so `TenantScope`/`ModeScope` still apply; Scribe docblock (incl. the no-index note) and regenerated `.scribe/` + `public/api-reference/` match it; all six required tests are there (plus case/padding, cursor+drafts, OpenAPI). Tree MATCH; fast Verify run by me in `../vorgio-app`: `php artisan test tests/Feature/Api/V1/InvoiceMetadataFilterTest.php tests/Feature/Api/V1/CursorPaginationTest.php tests/Feature/Api/V1/OpenApiDocsTest.php` → passed 37/37 (253 assertions); `vendor/bin/pint --test` on the two PHP files → passed; `vendor/bin/phpstan analyse app/Http/Controllers/Api/V1/InvoiceController.php` → 0 errors (tests are outside the app's phpstan `paths`, baseline untouched); plugin `composer stan` → [OK] No errors. Read-only MariaDB probe (local dev, driver `mysql`): `wrap('metadata->wc_order_id')` → `json_unquote(json_extract(`metadata`, '$."wc_order_id"'))`; BINARY comparison int 4711 vs '4711' → 1, 'abc' vs 'ABC' → 0, 'abc ' vs 'abc' → 0, 'Müller' → 1, 47110 vs '4711' → 0. Conventions: Non-negotiables (server contract is this change; no secrets/PII), Framework correctness, Tests & hygiene (app's own: Pint, Larastan, per-file tests), Static analysis. Self-critique claims verified (driver switch, validation helper, `@queryParam` locked by the OpenAPI test). Walkthrough: n/a (none).

### Answers to the pressure-test questions
1. No. `metadataFilter()` calls `$request->validate()`, which throws a 422 before `index()` iterates; the closure covers every key of the `metadata` array, and `metadata` that is not an array fails `array` first. An integer key (`metadata[0]=x`, `metadata[]=x`) passes the pattern and is coerced to "0" (the controller has no `strict_types`), giving the harmless path `'$."0"'` (probed: `wrap('metadata->0')`).
2. Yes. `.env.example` sets `DB_CONNECTION=mariadb`; every non-sqlite driver (`mariadb`, `mysql`) takes the `CAST(... AS BINARY) = CAST(? AS BINARY)` branch, and the probe above on the local MariaDB shows the exact, case-sensitive, no-pad behaviour. MySQL 8 has the same `json_unquote`/`CAST AS BINARY` semantics.
3. Yes. The filter is a plain `whereRaw` (AND) on `Invoice::query()`; global scopes are applied when the query is built and never OR-ed with it. The tests "never returns another team's invoice" and "keeps test and live mode apart" pass with the filter applied.

## Step 3 — approved (2026-12-16)

- App commit: `c24702c` (../vorgio-app, branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`)

## Step 3 — approved (2026-12-16)

snagio: ticked
commit: 7f7d086

## Step 4 — started (2026-12-16)

base_sha: 7f7d0863847be3da90e59bd495ac30b027765988
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 4 — implemented (2026-12-16)

base_sha: 7f7d086 (plugin repo; no plugin file changed) · vorgio-app base c24702c on branch issue/01a27ad0-d703-732c-b781-28952d6e0689 (uncommitted) · vorgio-php: new branch issue/01a27ad0-d703-732c-b781-28952d6e0689 taken from issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f at 5c68851 (uncommitted)

### Changed
- `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php` — `cancel()` accepts `invoices:write` OR `invoices:cancel`; docblock says the narrow ability grants this endpoint only
- `../vorgio-app/app/Livewire/Teams/ApiTokens.php` — `invoices:cancel` in `availableAbilities()` (so the create validator accepts it and the checkbox grid shows it) and in the `shop-checkout` preset; preset docblock explains why
- `../vorgio-app/tests/Feature/Api/V1/CancelInvoiceApiTest.php` — 4 tests: cancel-only token cancels (201, Storno points at the original); cancel-only token on a draft → 422 and no Storno (same rules as write); cancel-only token → 403 on PATCH and DELETE, invoice still there; token with `invoices:read`+`invoices:mark-paid` → 403 on cancel, no Storno
- `../vorgio-app/tests/Feature/Livewire/Teams/ApiTokensPresetsTest.php` — preset assertion includes `invoices:cancel`; new test: checkbox rendered, a token minted from the preset stores the ability (proves the validator's `in:` list accepts it)
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/02-getting-started.md` — bullet for `invoices:cancel`, "four" → "five" abilities
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/13-test-mode.md` — preset table lists `invoices:cancel`
- `../vorgio-app/.scribe/endpoints{,.cache}/01.yaml`, `public/api-reference/{index.html,openapi.yaml,collection.json}` — regenerated with `APP_URL=https://vorgio.app php artisan scribe:generate`; diff only the cancel description
- `../vorgio-php/CHANGELOG.md` — `[Unreleased]` "Server:" note: metadata filter on `GET /v1/invoices` (Step 3) and `invoices:cancel` + preset; existing tokens must be re-issued

`lang/{de,en}.json` unchanged: the token page labels every ability checkbox with its raw code (`:label="$ability"`), none of the nine existing abilities has a translation, so there was no EN/DE label to add. `php artisan prezet:index --fresh` ran; the regenerated `public/prezet_sitemap.xml` (date churn, 104 lines) was restored, the sitemap is regenerated in its own chore commit at reconcile.

### Fixed alongside
- none

### Carry forward
- debt · S · `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/{01-overview,02-getting-started,08-error-reference,10-woocommerce,12-going-live}.md` — docs call the preset "Payment-provider integration"; the UI calls it "Shop checkout (one-shot)" / "Shop-Checkout (einmalig)" — unrelated to this step, 5 pages × 2 languages

### Verification
```
cd ../vorgio-app && php artisan test tests/Feature/Api/V1/CancelInvoiceApiTest.php → {"tool":"pest","result":"passed","tests":8,"passed":8,"assertions":23}
php artisan test tests/Feature/Api/V1/AbilityDenialTest.php → {"tool":"pest","result":"passed","tests":2,"passed":2,"assertions":3}
php artisan test tests/Feature/LocaleParityTest.php → {"tool":"pest","result":"passed","tests":2,"passed":2,"assertions":27}
php artisan test tests/Feature/Livewire/Teams/ApiTokensPresetsTest.php → {"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":8}   (added: the preset test file this step changes)
vendor/bin/pint --dirty --format agent → {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse app/Http/Controllers/Api/V1/InvoiceController.php app/Livewire/Teams/ApiTokens.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
composer stan (plugin, whole project) → [OK] No errors
```
tree: 0bdeac8151fef97b9cafd346b940022afa0bc35c (plugin repo only — it does not cover the sibling repos; all app checks above ran on the final app state, after the Scribe regeneration and sitemap restore)

### Self-critique
- Considered a `TokenAbility` constant/enum for the strings; rejected — every other site uses string literals, one new literal does not justify a refactor.
- Considered labelling abilities in lang files as the plan says; rejected — no ability has a label today, adding one for a single code would be inconsistent (see note under Changed).
- `invoices:cancel` is checked only in `cancel()`; every other `tokenCan('invoices:write')` site (store/update/destroy/stopRecurring/changeCycle/accept requests) is untouched, so it grants nothing else. Sanctum's `tokenCan` matches exact strings (or `*`), no prefix matching.
- Least sure: whether the reviewer wants `config/vorgio.php` `required_abilities` touched — I left it, it lists the SaaS-billing flow's abilities, which uses `invoices:write` already.

### Pressure-test questions for the reviewer
1. Does any route other than `POST /v1/invoices/{id}/cancel` let an `invoices:cancel`-only token through (grep `tokenCan(` in app/)?
2. Does a cancel via the narrow ability follow the same `CancelInvoice` rules (draft/offer/Storno/already-cancelled → 422)? The draft case is tested; the rest share the same code path.
3. Is the CHANGELOG wording right that existing tokens need re-issuing (the token page has no edit action)?

## Step 4 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- debt · S · `../vorgio-app/README.md:124` — the "Public REST API" ability table lists neither `/invoices/{id}/cancel` (`invoices:write` or `invoices:cancel`) nor `/checkouts` and the other newer endpoints — unrelated (pre-existing omission, file outside this step and every later step)

### Checked
Goal: `cancel()` accepts `invoices:write` || `invoices:cancel` (`InvoiceController.php:621-622`); ability in `availableAbilities()` (validator `in:` list + checkbox grid) and the `shop-checkout` preset; existing tokens untouched (no migration, no edit action); CHANGELOG `[Unreleased]` Server note in vorgio-php names metadata filter + `invoices:cancel`; EN/DE 02-getting-started and 13-test-mode list it; Scribe regen diff is only the cancel description. Plan's "EN/DE labels" not applicable: the token page labels every ability with its raw code (`api-tokens.blade.php:107`, `:label="$ability"`), none has a translation — deviation accepted. Verify (app repo is outside the plugin tree hash, so all run here): `php artisan test tests/Feature/Api/V1/CancelInvoiceApiTest.php tests/Feature/Api/V1/AbilityDenialTest.php tests/Feature/LocaleParityTest.php tests/Feature/Livewire/Teams/ApiTokensPresetsTest.php` → passed 17/17, 61 assertions; `vendor/bin/pint --dirty --format agent` → passed; Larastan on changed app files (paths: app/) → 0 errors; plugin `composer stan` → [OK] No errors. Conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis — no plugin file changed; app tests cover all four required cases plus a draft-422 case and a preset-mint case. Self-critique claims verified (grep of `tokenCan(` in app/: `invoices:cancel` appears only at the cancel site; Sanctum `tokenCan` is exact-match or `*`). Walkthrough: n/a (none).

### Answers to the pressure-test questions
1. No. `grep -rn tokenCan app/` — every invoice write path (store/update via `StoreInvoiceRequest`/`UpdateInvoiceRequest`, destroy `InvoiceController.php:535`, `:285`, `ChangeCycleRequest`, `AcceptOfferRequest`) checks `invoices:write` only; `invoices:cancel` occurs solely at `InvoiceController.php:622`. The cancel route (`routes/api.php:61`) has no extra ability middleware. Test "refuses PATCH and DELETE …" pins 403 and the invoice survives.
2. Yes. The ability only gates entry; both abilities reach the same `$action->handle($invoice, $reason)` with the same `DomainException` → 422 mapping, so draft/offer/Storno/already-cancelled rules and GoBD retention are identical. Draft case tested with the narrow token (422, no Storno).
3. Yes. `ApiTokens` has `create()` and `revoke()` only, no edit of abilities; "issue a new token to get it" is right (the plan's "or edit theirs" in Risks does not exist as an option).

## Step 4 — approved (2026-12-16)

- App commit: `9d03cd3`, SDK commit: `9ea3849` (both on branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`)

## Step 4 — approved (2026-12-16)

snagio: ticked
commit: ed04036

## Step 5 — started (2026-12-16)

base_sha: ed0403642585ac1441af8679f2a1752e27670104
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 5 — implemented (2026-12-16)

base_sha: ed0403642585ac1441af8679f2a1752e27670104

### Changed
- `src/Checkout/OrphanReconciler.php` (new) — action `vorgio_wc_reconcile_order` (group `vorgio-for-woocommerce`): no-op unless the order is a Vorgio order, `failed`, without `_vorgio_invoice_id`, with `_vorgio_checkout_payload` and a UUIDv7 operation id (so a second run does nothing). Lists `GET /v1/invoices?metadata[wc_order_id]=<id>&include=drafts&limit=100`, keeps only `metadata.source = vorgio-for-woocommerce` + matching `wc_order_id`, not draft, not a Stornorechnung, not already cancelled by it. None → deletes the payload (keeps the op id). Found → re-loads the order and re-checks right before cancelling, cancels each with the plan's reason under `Idempotency-Key = OperationDerivation(opId)->idempotencyKey('invoice.cancel:<invoice id>')` (a retried run replays instead of hitting 422; two invoices never share a key), notes the number, records the id in `_vorgio_cancelled_invoice_ids`, and only after every cancel succeeded deletes payload + operation id. 403 → note asking to cancel by hand. Other error → reschedules once (args `[id, 2]`, +1 h); the retry's failure adds a note asking to check/cancel by hand.
- `src/Checkout/CheckoutHandler.php` — schedules the action (+15 min, args `[order id]`, unique) after a transport error, and after an API error that is a 5xx, an idempotency conflict, or a failed replay (outcome unknown or an invoice proven); `isOperationId()` extracted public for the reconciler.
- `src/Plugin.php` — registers the reconciler hook in `boot()`.
- `scoper.inc.php` — `as_` functions excluded from scoping: without it the release build rewrites `function_exists('as_schedule_single_action')` to the prefixed name and never schedules (verified in `build/output` via `composer scope`).
- `tests/Unit/OrphanReconcilerTest.php` (new), `tests/Unit/CheckoutHandlerTest.php` (scheduling: transport, 503, not 422/403, once per order, amounts-changed conflict, refused replay), `tests/Unit/ScoperConfigTest.php` (new: every non-internal global function `src` calls or `function_exists()`-checks must match `exclude-functions`), `tests/Stubs/wp-functions.php` (`as_schedule_single_action` stub honouring `unique`), `tests/Pest.php` (reset of the stub's record).
- `readme.txt` — Unreleased line; FAQ "unreachable at checkout" sentence (15-minute check, cancel, abilities `invoices:read` + `invoices:cancel` from the "Shop checkout (one-shot)" preset, note otherwise).

### Fixed alongside
- `scoper.inc.php:80` — `get_bloginfo` was not excluded, so the release build checked `function_exists('Vorgio\WooCommerce\Vendor\get_bloginfo')` and `{site_name}` in the email templates was always empty — +1/−0 lines (same regex) — `tests/Unit/ScoperConfigTest.php` → fails without (lists `as_schedule_single_action`, `get_bloginfo`), passes with

### Carry forward
- debt · S · `readme.txt:38` — FAQ "Where do I get an API token?" names a "Payment-provider integration" preset granting only `checkouts:write`; the app's preset is "Shop checkout (one-shot)" with `checkouts:write, invoices:read, invoices:mark-paid, invoices:cancel, webhooks:manage` — unrelated doc text, not this step's goal

### Verification
```
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php → Tests:    19 passed (101 assertions)
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    41 passed (204 assertions)
vendor/bin/pest tests/Unit/ScoperConfigTest.php → Tests:    1 passed (1 assertions)
composer stan → [OK] No errors
composer lint → "files":[]
```
Failing first: the 4 new scheduling tests failed with the handler change stashed (`Tests: 4 failed, 36 passed`); the refused-replay test failed with `$replayed ||` disabled; ScoperConfigTest failed with `scoper.inc.php` stashed.
composer scope → `==> Done. Scoped tree at …/build/output`; `build/output/src/Checkout/OrphanReconciler.php:54: if (!function_exists('as_schedule_single_action'))`, `PayloadBuilder.php:87: function_exists('get_bloginfo')` (unprefixed)
Walkthrough (shop + app on the Step 3–4 branch, new test token with the Shop-Checkout preset, plan raised to studio and restored to free): order 28 lost answer → failed, action pending args `[28]`, app TEST-19 open; second item added → new order 29 on-hold TEST-20; `wp action-scheduler action run 13` → `Success: Executed 1 action.` (the documented `run --hooks=… --force` executes only due actions: `0 batches executed`, the action is 15 min out). App: TEST-19 cancelled by TEST-21, reason "WooCommerce order 28 failed; invoice created by a checkout attempt whose answer was lost"; TEST-20 open. Order 28: op id + payload empty, `_vorgio_cancelled_invoice_ids` = TEST-19's id. Two further `do_action('vorgio_wc_reconcile_order', 28)` → note count 4 both times, one Storno only. · tree d89ca0df9b97885fc3e76c6ea964068e74915e0d (unaffected: only tests/Unit/CheckoutHandlerTest.php changed after it)
tree: d89ca0df9b97885fc3e76c6ea964068e74915e0d

### Self-critique
- Scheduling is broader than "transport error": also 5xx, an idempotency conflict that ends in failure (e.g. amounts changed) and a refused replay. All three keep the payload and leave an invoice possible or proven; 401/403/429 do not schedule (a misconfigured token would otherwise add a GET + note per failed order).
- `_vorgio_cancelled_invoice_ids` is new order meta, not in the plan: the invoice resource does not say whether it is cancelled, and the metadata filter still lists a cancelled original, so without it a later lost-answer under a fresh op id would retry the old one, get 422 and end in a misleading "cancel by hand" note.
- The cancel goes through `$client->request()` instead of `invoices()->cancel()`: the SDK's fixed purpose `invoice.cancel` would give two invoices of one order the same key (409, since the hash covers the path).
- Drafts are listed (`include=drafts`, per plan) but never cancelled: checkouts never create drafts and the API refuses to cancel one.
- Least sure: the race the plan names. The re-check right before the cancel narrows it to the cancel's round trip; a checkout retry replaying the same invoice inside that window would still take over an invoice being cancelled. No cross-request lock exists to close it fully.
- `scoper.inc.php` and `tests/Pest.php` are outside the step's **Files**; the first is required for the feature to work in the release build at all.

### Pressure-test questions for the reviewer
1. Can the action ever cancel an invoice of an order that recovered? (`isOrphanCandidate` on load and again after the list; test "does not cancel when the order recovers while the invoices are looked up".)
2. Is op id + payload cleared only after every cancel succeeded (403 / 422 / timeout keep both; tests "asks the merchant…", "retries once…")?
3. Does a run retried after a lost cancel answer send the byte-identical body under the same key (test "replays the cancel under the same key")?
4. Is the broadened scheduling (5xx, conflict, refused replay) acceptable, or should it be transport-only as the plan wording says?

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| Place order (lost answer armed) | place the order | WooCommerce checkout nonce (form) | notice "We could not issue your invoice…"; order 28 failed; action `vorgio_wc_reconcile_order` pending `[28]` | /classic-checkout/ | ✅ |
| Place order (cart changed to 2 items) | place the order | WooCommerce checkout nonce (form) | new order 29 on-hold, TEST-20 | /checkout/order-received/29/?key=… | ✅ |
| (action run by hand) → order #28 edit screen, notes | — | — | note "Vorgio invoice TEST-19 was cancelled: …"; status Failed; app TEST-19 cancelled by TEST-21 | /wp-admin/admin.php?page=wc-orders&action=edit&id=28 | ✅ |

Console: checkout and order screen: only `JQMIGRATE: Migrate is installed` logs and WooCommerce's "Dependency detection enabled" info; 0 errors.

## Step 5 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `src/Checkout/OrphanReconciler.php:140,151,172,285` — `/* translators: %s: … */` comments on the four `sprintf(__())` strings, as `LineItemMapper` does — `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/ScoperConfigTest.php` → 62 passed; `composer lint` → `"files":[]`

### Fixed alongside
- `src/Checkout/OrphanReconciler.php:60-77` — `schedule()` relied on `as_schedule_single_action(…, unique: true)`. Action Scheduler before 4.0.0 (changelog 4.0.0, June 2026: "Breaking change: action args are taken into account when scheduling unique actions") matches `unique` on hook and group alone, which is every WooCommerce the plugin declares (`WC requires at least: 8.0`, tested up to 9.5). There, one order's pending check blocked every other order's for 15 minutes, and the 1-hour retry that `run()` schedules while its own action is `running` was always refused, so neither the retry nor the "cancel by hand" note ever happened. The shop has AS 4.1.0, so the walkthrough could not show it, and the test stub modelled the 4.0 behaviour. Now: `as_has_scheduled_action(HOOK, $args, GROUP)` (since AS 3.3, matches args) guards a plain, non-unique schedule. Stub `as_schedule_single_action` now models the pre-4.0 `unique`; new `as_has_scheduled_action` stub — +10/−3 production lines (+22/−3 stub) — new test `tests/Unit/CheckoutHandlerTest.php:713` "schedules the orphan check of a second order while the first one is pending" → fails with the old `unique` call (`Failed asserting that two arrays are identical`), passes with the fix; step files → 62 passed (307 assertions); `composer stan` → `[OK] No errors`. Shop smoke test (AS 4.1.0, `wp eval-file`): `schedule()` twice for order 28 plus once for 29 → `pending [28]: 1`, `pending [29]: 1`; the test actions were unscheduled again (`after cleanup: 0`).

### Carry forward
- bug · M · `src/Webhook/WebhookController.php:265` — `resolveOrder()` takes `metadata.wc_order_id` even when the order holds no invoice id or a different one, so an `invoice.sent` / `invoice.paid` for the orphaned invoice of a lost attempt moves a `failed` order to processing. The reconciler then leaves it alone, and the order may not match that invoice's amounts. Not checked in the shop (no webhook delivery there). Why not now: a decision (ignore such events, or adopt the invoice) in a file outside this step's diff
- design · S · `src/Checkout/OrphanReconciler.php:160` — a checkout retry that replays the stored payload inside the cancel's round trip takes over an invoice that is being cancelled. The order goes on-hold with a cancelled invoice. There is no double invoice; the implementer named this window. Why not now: a decision (lock, or a post-cancel re-check that puts such an order on hold with a note)

### Checked
Goal and all bullets (schedule on transport error, +15 min, unique per order; run-time re-check of status and invoice meta before the lookup and again before the cancel; `wc_order_id` + `source` filter; none → payload cleared; cancel with the plan's reason, note, both metas cleared only after every cancel; 403 note; one retry after 1 h; readme Unreleased line and FAQ) · tree MATCH: `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/ScoperConfigTest.php` → 61 passed before my changes, 62 passed (307 assertions) after; `composer stan` → `[OK] No errors`; `composer lint` → clean; shop walkthrough taken from the log (logged, tree match) · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis. Server contract: `InvoiceResource` sends `number`, `is_draft`, `cancels_invoice_id`, `metadata`; the SDK's `invoices()->list($query)` and `request()` signatures match. One-invoice-per-order holds. Logs carry ids only. Order access uses WC CRUD only. Hook registered in `Plugin::boot()` · self-critique: all six claims verified; scoping of `scoper.inc.php` and `tests/Pest.php` is justified; the `get_bloginfo` fix alongside has a pinning test and is +1 line · walkthrough: short, logged by the implementer and reads as evidence.

### Answers to the pressure-test questions
1. No. `isOrphanCandidate()` runs on load and again on a freshly loaded order after the list, requiring `failed`, an empty `_vorgio_invoice_id`, the payload and a UUIDv7 op id. Tests "leaves an order alone…" (3 cases) and "does not cancel when the order recovers while the invoices are looked up" pass. The only window left is the cancel's own round trip (carried forward above).
2. Yes. The `delete_meta_data` calls for payload and op id come after the loop, and every failure path `return`s before them. Tests "asks the merchant…" (op id kept) and "retries once…" (op id and payload kept, 3 cases) pass.
3. Yes. The key is `OperationDerivation(opId)->idempotencyKey('invoice.cancel:<invoice id>')` and the body is a fixed reason. Test "replays the cancel under the same key after a lost answer" asserts the same key and an identical body.
4. Acceptable. A 5xx, a conflict and a refused replay all keep the payload under Step 2's rule, and an invoice may exist (a 5xx can follow a commit) or is proven to exist (conflict). The reconciler acts only while the payload is there, so an extra schedule does no harm. 401, 403, 422 and 429 do not schedule (tests "schedules no orphan check…").

## Step 5 — approved (2026-12-16)

snagio: ticked
commit: 2ee6f51

## Browser test (2026-12-16)

- **Result:** PASSED — re-run after Steps 2–5: classic checkout ends on-hold, a lost first answer is taken over on the same order, and the orphan of a changed-cart retry is cancelled by the reconciler
- **Guide:** plans/issues/browser-tests/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md
- **Base URL / roles:** http://localhost:8080 · guest (classic checkout), admin (order screen); app checked through its DB (`accounting_local`)
- **AC source:** plan + snapshot 2026-12-15 (fresh); TC-3 derived from the description, extended by Step 5's reconciler
- **Tested by:** Claude (Playwright MCP)

Re-run selection: TC-1, TC-2, TC-3, as the classic-checkout surface changed in Steps 2 and 5 and no later review section holds a walkthrough table of it.

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | classic checkout still ends on-hold, payload meta removed | PASS | order 30 On hold, TEST-22 + "View in Vorgio →", payload meta empty, no reconcile action scheduled |
| TC-2 | lost first answer + changed billing → replay → on-hold with invoice + note | PASS | order 31 Failed (TEST-23 already in app, action 16 pending) → street changed → order-received/31, On hold, TEST-23, D4 note, payload empty, 1 invoice for order 31; action 16 run by id → no-op, TEST-23 not cancelled |
| TC-3 | derived negative: changed amounts never take over the first invoice; orphan cancelled | PASS | order 32 failed (TEST-24), 2nd item → new order 33 on-hold TEST-25; action 17 run by id → TEST-24 cancelled by TEST-26, cancel note on order 32 (still Failed), op id + payload cleared, TEST-25 open |

Setup: a temporary mu-plugin in the shop volume (hooks `vorgio_wc_sdk_client`, drops one answer after it reached the app, SDK retries off) produced the lost answers. It was removed afterwards, and the one-shot option was already consumed. Team `studio-becker` `teams.plan` was raised from free to studio for the run and restored to `free`. Console: only 403s from navigating to `wp-login.php?action=logout` without a nonce (the test's own navigation); 0 errors from the checkout or the order screen.

### Carry forward
- none

## Full suite (2026-12-16)

- **Result:** GREEN — reported by the user (composer test)

## Decision (2026-12-16)

**Reopened (user, 2026-12-16): fix the three leftovers that came up after the triage.** The user's triage answer was "fix everything"; the one-triage rule must not turn later findings into follow-up issues against that answer. Defaults the user accepted:
- Webhook: an `invoice.*` event changes an order only when it names the order's own stored invoice id. An event for an order with no stored invoice id, or with a different one, adds an order note and changes nothing else; the orphan reconciler deals with the invoice.
- Race: after the cancel, the reconciler reads the order again; if a retry took the cancelled invoice over meanwhile, it adds a note asking the merchant to check, instead of leaving it silent.
- App docs: the preset is "Shop checkout (one-shot)" / "Shop-Checkout (einmalig)" everywhere in prezet (EN + DE, SUMMARY files included), and the app README's ability table lists every `/api/v1` route the router has.

## Step 6 — started (2026-12-16)

base_sha: b9634db04cfa096f0b4d5167c5edf702586bb3f0
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Decision (2026-12-16)

**Step 6 webhook rule (user, 2026-12-16): B — ask for redelivery while a checkout is in flight.** `CheckoutHandler` writes a timestamp meta (e.g. `_vorgio_checkout_started_at`) in the save before the API call and deletes it when the handler ends, on success and on failure. A webhook for an order with no stored invoice id and a marker younger than 10 minutes answers 409: no note, not recorded as handled, so Vorgio redelivers (~60 s) once the id is stored. No stored id and no fresh marker (a real orphan), or a different stored id → one order note, recorded as handled, 200. `src/Checkout/CheckoutHandler.php` and `tests/Unit/CheckoutHandlerTest.php` join the step's files. Tests add: the in-flight 409 leaves no note and no handled id; a stale marker (> 10 min) falls through to the note.

## Step 6 — implemented (2026-12-16)

base_sha: b9634db04cfa096f0b4d5167c5edf702586bb3f0
mode: resume (the earlier session recorded `started` and the Decision B, no code yet)

Scope follows the latest `Decision` (B): `CheckoutHandler` and its test joined the step's files.

### Changed
- `src/Checkout/CheckoutHandler.php` — new `META_CHECKOUT_STARTED_AT` (`_vorgio_checkout_started_at`, unix time), written in the one save before the API call; deleted in the success save and in `markFailed()` (every failure path after the call goes through it).
- `src/Webhook/WebhookController.php` — `invoice.sent` / `invoice.paid` change an order only when the event's invoice id equals the order's `_vorgio_invoice_id`. Otherwise: no stored id + marker younger than 600 s → `WP_Error` 409 `vorgio_webhook_checkout_in_flight` (no note, no handled id, no save) so Vorgio redelivers (backoff 60 s); else one note "Vorgio sent <type> for invoice <number>, which is not this order's invoice; the order was left unchanged.", event id recorded, 200. Unhandled types are now filtered before the order lookup (no note for e.g. `invoice.cancelled`). `dispatch()` returns `?WP_Error`. Invoice-id meta fallback in `resolveOrder()` unchanged (it matches by construction).
- `src/Checkout/OrphanReconciler.php` — after a successful cancel, re-reads the order; if it now holds the cancelled invoice's id, adds a "Please check this order: … cancelled … while a retry of this order took it over …" note on the fresh order, saves, logs ids, and returns: no cancelled-id record, no normal cancel note, no clearing of payload/operation id on the stale object.
- `tests/Unit/WebhookControllerTest.php` — 6 tests: no-invoice-id order + `invoice.sent` twice → unchanged, one note, one handled id; `invoice.paid` for another invoice → unchanged; in-flight 409 then redelivery after the id is stored applies the event (`processing`); stale marker (now − 601) → note; foreign invoice on an order holding an id while a marker is fresh → note, not 409; unhandled type → no note, no save.
- `tests/Unit/OrphanReconcilerTest.php` — race test: the cancel's mock takes the invoice over; asserts the one race note, status/meta of the recovered order kept (operation id stays).
- `tests/Unit/CheckoutHandlerTest.php` — marker present in the pre-call save and gone after success; gone after failure (transport error, 422, answer without invoice id).
- `readme.txt` — one Unreleased line.

All 10 new tests fail against the base code (`git stash push src/`): 10 failed, 82 passed.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/WebhookControllerTest.php → Tests:    26 passed (92 assertions)
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php → Tests:    20 passed (107 assertions)
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    46 passed (224 assertions)
composer format → "files":[] (nothing to fix)
composer lint → "files":[]
composer stan → [OK] No errors
```
UI walkthrough: none (step says none; webhooks cannot reach the local http shop)
tree: 527d9c860f27b6222c85da72e0834847582d4e3b

### Self-critique
- Review-hardest (normal path): the app emits `invoice.sent` while handling `POST /v1/checkouts`, so it can reach the shop before `CheckoutHandler` saves the invoice id. Before Decision B that event would have been noted as foreign and recorded as handled, so a fresh order would miss its `invoice.sent` status change. Now the marker (saved before the call) makes it a 409; Vorgio redelivers after 60 s, by then the success save has stored the id and removed the marker, and the event applies normally (test "asks for redelivery … then applies the event"). `invoice.paid` comes much later and finds the id stored.
- The 600 s window: a crashed PHP request (fatal, not a `VorgioException`) leaves the marker; webhooks for that order are deferred for at most 10 minutes (Vorgio's retries 60 s, 300 s, 1800 s reach past it), then fall through to the note. Considered deleting the marker in a `finally`, rejected: a fatal skips `finally` too, and the expiry covers it.
- An event without an invoice id is treated as foreign (never as a match of two empty strings); its note then shows an empty number. Vorgio always sends `data.invoice.id`, so this is theoretical.
- Moving the unhandled-type check before `resolveOrder()` changes only the log line order for those events; no order is touched either way.
- Least sure: the race check compares only the invoice id. If the retry took over a *different* invoice during the cancel, the run continues as before and clears payload/operation id on an order that recovered (pre-existing behaviour of Step 5, unchanged here).
- Risk from the plan stands: an order from before this release that never stored an invoice id now gets a note instead of status changes.

### Pressure-test questions for the reviewer
1. Is every exit of `CheckoutHandler::handle()` after the pre-call save clearing the marker (success save, `markFailed()` on API error, transport error, missing invoice id)?
2. Does any path still let `invoice.sent` / `invoice.paid` change an order whose stored invoice id differs from the event's (check the `resolveOrder()` fallback and `wasHandled()` order)?
3. In the reconciler race path, is anything written through the stale `$order` after the fresh re-read?
4. Does Vorgio's `DispatchWebhook` really redeliver on a 409 (`! $response->successful()` → `release(backoff)`, first 60 s), and does the redelivery keep the same event id?

## Step 6 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- design · S · `src/Webhook/WebhookController.php:179` — an `invoice.sent` of a timed-out attempt that arrives after the order failed (marker already deleted by `markFailed()`) but before the customer's retry replays and takes that invoice over is noted as foreign and recorded as handled; after the takeover the order never gets its `invoice.sent` transition (with trigger `invoice_sent` it stays `on-hold` until `invoice.paid`, which still works), and the earlier note ("not this order's invoice") is then misleading. Options: (a) accept, `invoice.paid` covers it; (b) on a replay takeover `CheckoutHandler` applies the sent trigger itself (the replayed invoice was already sent); (c) record foreign events by invoice id so a takeover can re-apply them — why not now: decision (Decision B chose "no stored id, no fresh marker → note, handled")

### Checked
goal and Decision B (marker in pre-call save, cleared on success and in `markFailed()`; 409 without note/handled id/save while fresh; stale or different id → one note, handled, 200; fallback in `resolveOrder()` unchanged; reconciler race note) · tree MATCH, fast Verify re-run: `vendor/bin/pest tests/Unit/WebhookControllerTest.php tests/Unit/OrphanReconcilerTest.php tests/Unit/CheckoutHandlerTest.php` → 92 passed (423 assertions) · `composer stan` → [OK] No errors · `composer lint` → "files":[] · conventions: Non-negotiables (idempotent webhooks, ids-only logs, strings via `__()`), Framework correctness, Tests & hygiene, Static analysis · plan's test list covered (no-id `invoice.sent` twice → one note; `invoice.paid` other invoice → unchanged; matching invoice: existing tests + redelivery test; reconciler race) plus Decision B's 409 and stale-marker tests · self-critique claims verified · review-hardest answered (below) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. After the pre-call save (`CheckoutHandler.php:97-100`) every exit is the success path (`delete_meta_data(META_CHECKOUT_STARTED_AT)` at :173, saved at :181) or `markFailed()` (:333), which every failure goes through: `failOnApiError()` → `markFailed()`, the `VorgioException` catch, and the missing-invoice-id branch. Tested by the dataset in `CheckoutHandlerTest` (transport error, 422, no invoice id). Only a PHP fatal leaves it, covered by the 600 s expiry.
2. No. `dispatch()` filters type, resolves the order, checks `wasHandled()`, then requires `eventInvoiceId !== ''` and equal to the stored id before `onInvoiceSent`/`onInvoicePaid`. The meta fallback finds an order by that very id, so it always matches. `wasHandled()` before the comparison only short-circuits ids already applied or already noted; it never applies anything (see the carry forward for the consequence of recording a foreign event).
3. No. After `$current = wc_get_order($orderId)` the race branch writes only through `$current` (note, save) and returns before `rememberCancelled($order, …)`, the cancel note and the payload/operation-id clearing; the test asserts the operation id stays and the last save holds the invoice id.
4. Yes. `../vorgio-app/app/Jobs/DispatchWebhook.php`: a non-2xx sets the delivery `failed` and `release($this->backoff()[$this->attempts() - 1])` → 60 s first, then 300, 1800 …; `$tries = 7`, `failed()` disables the endpoint only after 7 tries, unreachable within the 600 s window (60 + 300 s, then the 1800 s retry gets the note and 200). The payload, with `id => 'evt_'.Str::ulid()` built once in `BroadcastInvoiceSentWebhook`, is stored in the job, so redeliveries carry the same event id.
Review hardest: `CreateCheckout.php:196` dispatches `InvoiceSent` inside the API request, so its webhook can reach the shop before the success save. The marker is saved before the call, so that event gets a 409 and is redelivered after ~60 s, when the id is stored and the marker gone; it then applies normally (test "asks for redelivery … then applies the event" → `processing`). `invoice.paid` comes later and finds the id stored.

## Step 6 — approved (2026-12-16)

snagio: ticked
commit: e8e8f39

## Decision (2026-12-16)

**Takeover applies the sent trigger (user, 2026-12-16).** Step 6's review found: a timed-out attempt's `invoice.sent` that reaches the failed order before the retry is noted as foreign and recorded as handled; when the retry takes that invoice over, the order never gets its `invoice_sent` status change. Fix as Step 8: on a successful takeover, `CheckoutHandler` applies the fulfilment status the `invoice.sent` webhook would have set (the checkout always sends the invoice; reuse the webhook's status logic, not a copy), and the takeover note says an earlier "not this order's invoice" note referred to this invoice.

## Step 7 — started (2026-12-16)

base_sha: e8e8f3996dedc285d74c4d71e81c8d0f66106d8c
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 7 — implemented (2026-12-16)

base_sha: e8e8f39 (plugin repo; no plugin file changed) · vorgio-app base 9d03cd3 on branch issue/01a27ad0-d703-732c-b781-28952d6e0689 (uncommitted)

### Changed
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/01-overview.md` — prerequisite names the preset "Shop checkout (one-shot)" / „Shop-Checkout (einmalig)" (the intro's "payment-provider integration" names the integration and stays)
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/02-getting-started.md` — preset button by its real label; `webhooks:manage` bullet says what the ability gates (the test event, `POST /v1/connection/test-webhook`), not "register your webhook endpoint", which happens on the Webhooks page (step 2) and needs no ability
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/08-error-reference.md` — `forbidden` advice names the real preset, "on the API tokens page", "the set a shop checkout needs"
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` — API-token settings row names the real preset
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/12-going-live.md` — checklist item names the real preset (the excerpt "payment-provider integration" names the integration and stays)
- `../vorgio-app/README.md` — "Public REST API" table: every one of the 23 `api/v1` routes from `route:list`, ability read from each controller/FormRequest `tokenCan` (added `/checkouts`, `/checkout-intents`, `/checkout-intents/{id}/confirm` (no token, `client_secret`), `/connection` (any token), `/connection/test-webhook`, `/invoices/{id}/cancel` (`invoices:write` or `invoices:cancel`), `/accept`, `/stop-recurring`, `/change-cycle`)
- `prezet/SUMMARY.md`, `SUMMARY.de.md` — unchanged: they hold only the section title "Zahlungsanbieter-Integration" / "Payment-Provider Integration", which names the integration, no preset reference
- `lang/{de,en}.json` — unchanged: the labels "Shop checkout (one-shot)" / "Shop-Checkout (einmalig)" already exist (line 603), the docs now quote them

### Fixed alongside
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/13-test-mode.md:52` — the "Recurring / SaaS billing" row omitted `checkouts:write`, which `ApiTokens::presets()['recurring-billing']` grants — +2/−2 lines — docs-only, no failing test possible; `DocsRenderTest.php` → passed
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/15-verifying-your-connection.md:100` — called the preset by its key `recurring-billing` and told a one-shot shop to "drop the abilities it doesn't use" from the recurring set, which would leave out `invoices:mark-paid` and `invoices:cancel`; now names both presets by label and lists the shop-checkout abilities — +2/−2 — `DocsRenderTest.php` → passed
- `../vorgio-app/README.md:144` — "All `POST`s require an `Idempotency-Key`" was false for `/checkout-intents/{id}/confirm` (no `Idempotency` middleware in `route:list`); exception named — +1/−1

### Carry forward
- none

### Verification
```
cd ../vorgio-app && grep -rn "Payment-provider integration" prezet README.md → no output (exit 1)
grep -rn 'Payment-Provider-Integration"' prezet → no output (remaining "Payment-Provider-Integration" hits name the integration: de 01-overview.md:12, 12-going-live.md:3)
php artisan test tests/Feature/LocaleParityTest.php → {"tool":"pest","result":"passed","tests":2,"passed":2,"assertions":27}
php artisan test tests/Feature/Prezet/DocsRenderTest.php → {"tool":"pest","result":"passed","tests":63,"passed":63,"assertions":876}   (added: renders the changed pages)
php artisan test tests/Feature/Support/GermanFormalAddressTest.php → {"tool":"pest","result":"passed","tests":14,"passed":14,"assertions":14}   (added: formal "Sie" in the DE pages)
composer stan (plugin, whole project) → [OK] No errors
```
No formatter run: Markdown only, no PHP changed in either repo.
tree: d29e215a7d42bf574a0a0a1fc6bb572f660cf14f (plugin repo only — it does not cover vorgio-app; all app checks above ran on its final state)

### Self-critique
- Kept the existing quote style per file (DE „…" with ASCII close, EN "…") rather than normalising typography across pages.
- README table: kept the grouped `GET` / `POST` rows of the original layout instead of one row per method; ordered checkouts first because the shop flow starts there.
- `/connection` "none: any valid token" is taken from the `ConnectionController::show` docblock and the absence of a `tokenCan` there.
- Least sure: whether rewording the `webhooks:manage` bullet goes beyond "names the preset and its real abilities" — it is the one bullet that claimed the ability does something it does not.
- `php artisan prezet:index` not run: no frontmatter changed, only body text.

### Pressure-test questions for the reviewer
1. Does each README row match the `tokenCan` in its controller/FormRequest (`StoreCheckoutIntentRequest` extends `StoreCheckoutRequest`, so `checkouts:write`)?
2. Does any doc sentence still list a preset ability set that differs from `ApiTokens::presets()` (grep `invoices:mark-paid\|checkouts:write` in `prezet/content`)?
3. Is `/checkout-intents/{id}/confirm` really exempt from the Idempotency-Key requirement (route:list shows no `Idempotency` middleware)?

## Step 7 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `../vorgio-app/README.md:113`, `:249` — the `VORGIO_TOKEN` env row and the production setup paragraph still named the recurring preset by its internal key `recurring-billing`; now by its token-page label **Recurring / SaaS billing** (same fix the step made in 15-verifying-your-connection) — +2/−2 — `php artisan test tests/Feature/LocaleParityTest.php tests/Feature/Prezet/DocsRenderTest.php tests/Feature/Support/GermanFormalAddressTest.php` → passed (79 tests, 917 assertions)

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal: all preset references in prezet EN/DE (01, 02, 08, 10, 12, plus 13, 15 alongside) name "Shop checkout (one-shot)" / „Shop-Checkout (einmalig)" (labels in lang/{en,de}.json:603); integration titles/sections/SUMMARY untouched, correct · `grep -rn "Payment-provider integration" prezet README.md` → no hits; remaining "Payment-Provider-Integration" hits name the integration · README table checked row by row against `php artisan route:list --path=api/v1` (23 routes, all listed) and every `tokenCan` (controllers + FormRequests; StoreCheckoutIntentRequest extends StoreCheckoutRequest; ConfirmCheckoutIntentRequest has no token, no auth:sanctum in route:list; ConnectionController::show has no tokenCan) · preset ability lists in 02, 13, 15 match `ApiTokens::presets()` exactly · fixed-alongside entries (13-test-mode `checkouts:write`, 15-verifying preset wording, README Idempotency exception) verified correct and in budget · LocaleParity/DocsRender/GermanFormalAddress run myself → passed · static analysis: docs-only, no PHP changed, plugin `composer stan` taken from the log (tree MATCH) · conventions: Non-negotiables (default host, no placeholders), Tests & hygiene n/a for Markdown · German formal "Sie" throughout · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. Every row matches: checkouts/checkout-intents → StoreCheckoutRequest `checkouts:write`; confirm → no sanctum middleware; clients index/show `clients:read`, store/update/destroy `clients:write`; connection show none, test-webhook `webhooks:manage` (ConnectionController:79); invoices index/show/pdf `invoices:read`, store/update/destroy/accept/stop-recurring/change-cycle `invoices:write`, send `invoices:send`, mark-paid `invoices:mark-paid`, cancel `invoices:write || invoices:cancel` (InvoiceController:622); recurring `recurring:read`.
2. No. The only preset ability lists in prezet/content (02, 13, 15) match `presets()`; 03-checkouts-endpoint only states the single `checkouts:write` requirement. README:113 lists the recurring set exactly.
3. Yes. route:list shows `checkout-intents/{id}/confirm` with only `api` + `ThrottleRequests:api`, no `Idempotency`; every other POST carries it.

## Step 7 — approved (2026-12-16)

- App commit: `5aeae39` (../vorgio-app, branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`)

## Step 7 — approved (2026-12-16)

snagio: ticked
commit: 7b715ab

## Step 8 — started (2026-12-16)

base_sha: 7b715ab21ecdcbdfae93f2d476f2dfb35295ca66
mode: fresh
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.log.md
dirty: plans/issues/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md

## Step 8 — implemented (2026-12-16)

base_sha: 7b715ab21ecdcbdfae93f2d476f2dfb35295ca66

### Changed
- `src/Webhook/WebhookController.php` — trigger rules extracted into `applyInvoiceSent()` (+ `statusAfterTrigger()`), used by the webhook and by the new public `applyTakenOverInvoiceSent()`; the latter also sets order meta `META_SENT_APPLIED_INVOICE` (`_vorgio_sent_applied_invoice`) = invoice id. `onInvoiceSent()` for an invoice carrying that mark records the event, backfills the url, deletes the mark and applies nothing else (one-shot: a later resend applies as today).
- `src/Checkout/CheckoutHandler.php` — new `applyTakeover()`: after a successful replay, the takeover note gains "An earlier note calling invoice %s not this order's invoice is outdated: the order holds it now." and the sent status is applied through `WebhookController::applyTakenOverInvoiceSent()` with the note "Vorgio invoice %s was sent with an earlier checkout attempt.". Runs after `update_status('on-hold')`, before the one final save; no `payment_complete()`.
- `tests/Pest.php` — `vorgio_test_timed_out_attempt()`, `vorgio_test_idempotency_conflict()` (moved from CheckoutHandlerTest), `vorgio_test_last_saved_meta()` (moved from WebhookControllerTest) and new `vorgio_test_take_over()`, so both test files can drive a takeover.
- `tests/Unit/CheckoutHandlerTest.php` — new: takeover with trigger invoice.sent reaches the configured status (completed, unpaid, mark persisted); with invoice.paid stays on-hold with the sent note; a normal checkout with trigger invoice.sent stays on-hold without mark. Updated: main replay test pins trigger invoice.paid and expects the 3 notes; two takeover tests relying on the default trigger (invoice.sent) now expect `processing`.
- `tests/Unit/WebhookControllerTest.php` — new: the following invoice.sent for a taken-over invoice changes nothing (merchant-completed order stays completed, no note, mark deleted in the save, url backfilled); the Step 6 review scenario end to end (foreign note on the failed order, retry takes over → processing, redelivery changes nothing); a later resend (new event id) with trigger invoice.paid is noted again.
- `readme.txt` — Unreleased takeover line extended.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests: 49 passed (238 assertions)
vendor/bin/pest tests/Unit/WebhookControllerTest.php → Tests: 29 passed (110 assertions)
composer stan → [OK] No errors
composer lint → {"files":[]} (clean)
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/GatewayTest.php → Tests: 28 passed (141 assertions)  (they load the changed tests/Pest.php)
```
Failing first: before the src change the new/updated tests failed (8 failed, 69 passed).
tree: caf800a6cd2a8d313b44d26604a8aea4d0c6d2f3

### Self-critique
- The mark is one-shot and set on every takeover. When the original `invoice.sent` was already noted as foreign before the retry (the review's scenario), no further original event comes, so the mark lingers until the next `invoice.sent` for that invoice (a manual resend), which it swallows: no "confirmed sent" note and no status re-apply for that one resend. Rejected the fix (track foreign-sent invoice ids in the foreign handler and skip the mark then) as extra state for an edge of an edge; re-applying the status on a resend is arguably unwanted anyway (it can move a completed order back to processing, as today).
- Rejected making every `invoice.sent` idempotent per invoice: it would change today's resend behaviour and break the existing "21 notes" / "no event id" tests.
- At checkout the order now goes pending → on-hold → configured status within one request: WooCommerce sends the on-hold and then the processing mail at once (plan Risk). In real WC a transition to processing/completed sets `date_paid` via `maybe_set_date_paid` — same as the webhook path today; `payment_complete()` is not called, `is_paid()` stays false in the stub.
- `process_payment()` only returns `success` + redirect after `handle()`; nothing in the gateway sets on-hold afterwards, so the status set in `handle()` stands.
- Least sure: the sent note asserts the invoice "was sent" with the earlier attempt, per the Decision ("the checkout always sends the invoice"); if the earlier attempt's mail were still queued, the order moves on before the mail leaves.

### Pressure-test questions for the reviewer
1. Does any path between `handle()` returning true and the thank-you page (classic `WC_Checkout::process_order_payment`, Store API `process_payment` result handling) touch the order status again?
2. Is a lingering one-shot mark (original event already noted as foreign) acceptable, or should the takeover skip the mark when the foreign handler already saw `invoice.sent` for that invoice?
3. The in-flight 409 path: an event deferred during the retry is redelivered after the takeover and consumed by the mark — covered by "applies nothing more…", but no test drives the 409 itself in combination.

## Step 8 — reviewed (2026-12-16)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `src/Checkout/CheckoutHandler.php:210` (+ `tests/Unit/CheckoutHandlerTest.php:301` constant) — the takeover note stated "An earlier note calling invoice %s not this order's invoice is outdated" on every takeover, also when no such note was ever written; now conditional: "If an earlier note called invoice %s not this order's invoice, that note is outdated: the order holds it now." — `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php` → 78 passed (348 assertions); `composer lint` clean; `composer stan` [OK] No errors

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal and every bullet (invoice_sent trigger → configured status via the shared `applyInvoiceSent()`, no copy of the trigger rules; invoice_paid → stays on-hold with a note; following `invoice.sent` changes nothing; non-takeover unchanged; note addition; readme Unreleased line) · tree MATCH; ran `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php` → 78 passed, `composer stan` → [OK] No errors, `composer lint` → clean (before and after the review fix) · Non-negotiables (one invoice per order, idempotent webhooks, i18n with translators comments, CRUD API only, no PII in logs), Framework correctness, Tests & hygiene · self-critique verified: `Gateway::process_payment()` (src/Gateway.php:177) returns only success+redirect after `handle()`; no `payment_complete()` in the takeover path; status set before the single final save · walkthrough n/a (none).

### Answers to the pressure-test questions
1. No. The plugin's `process_payment()` returns `['result' => 'success', 'redirect' => …]` and nothing else. WooCommerce's classic `WC_Checkout::process_order_payment()` only runs the `woocommerce_payment_successful_result` filter and redirects / sends the JSON; the Store API's `process_legacy_payment()` maps the gateway result onto the `PaymentResult` (status, redirect) and only acts on the order status for a failure. The pending status both paths set comes before `process_payment()`. The shipped php-stubs carry no method bodies, so this rests on WooCommerce's source, not on vendor code in this repo; block checkout belongs to its own open issue.
2. Acceptable. The lingering mark only swallows the next `invoice.sent` for the order's own invoice. The event still gets recorded and its url backfilled; only the "confirmed sent" note and a status re-apply drop out. That fits the step's rule that a later `invoice.sent` for the now-own invoice adds no second note or status change, and a status re-apply could even move a completed order back. Tracking the foreign-sent invoice ids would add state for no merchant-visible gain.
3. Covered by construction. A deferred (409) event carries an event id the order has not recorded. After the takeover, its redelivery runs the same branch that "applies nothing more on the invoice.sent of an invoice whose takeover applied it" drives: the stored id matches, so `onInvoiceSent()` consumes the mark. The 409 deferral itself is pinned by Step 6's tests. A combined test would add no new branch.

## Step 8 — approved (2026-12-16)

snagio: ticked
commit: 818da88

## Browser test (2026-12-16)

- **Result:** PASSED — re-run after Steps 6–8: classic checkout ends on-hold, a lost first answer is taken over on the same order and gets the invoice-sent status (Processing, default trigger), and a changed-cart orphan is cancelled by the reconciler
- **Guide:** plans/issues/browser-tests/01a27ad0-d703-732c-b781-28952d6e0689-vorgio-for-woocommerce-a-checkout-retry-after-a-timed-out.md
- **Base URL / roles:** http://localhost:8080 · guest (classic checkout), admin (order screen); app checked through its DB (`accounting_local`)
- **AC source:** plan + snapshot 2026-12-15 (fresh); TC-3 derived; TC-2's end status follows the Step 8 decision (default trigger → Processing instead of On hold)
- **Tested by:** Claude (Playwright MCP)

Re-run selection: TC-1, TC-2, TC-3, as the classic-checkout surface changed in Steps 6 and 8 (`CheckoutHandler` marker and takeover status, `OrphanReconciler` race note) and their reviews hold no walkthrough table of it.

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | classic checkout still ends on-hold, payload meta removed | PASS | order 34 On hold, TEST-27 + "View in Vorgio →", payload and in-flight marker gone, no sent mark, no reconcile action |
| TC-2 | lost first answer + changed billing → replay → invoice + note | PASS | order 35 Failed (TEST-28 in app, action 18 pending) → street changed → order-received/35, Processing (default trigger, Step 8), TEST-28 panel, D4 note with the conditional "earlier note" sentence, "was sent with an earlier checkout attempt" note, payload gone, `_vorgio_sent_applied_invoice` set; 1 invoice for order 35; action 18 run → no-op |
| TC-3 | derived negative: changed amounts never take over; orphan cancelled | PASS | order 36 failed (TEST-29), 2nd item → new order 37 On hold TEST-30; action 19 run → TEST-29 cancelled by TEST-31, cancel note on order 36 (still Failed), op id + payload cleared; TEST-30 not cancelled |

Setup: a temporary mu-plugin in the shop volume (hooks `vorgio_wc_sdk_client`, drops one answer after it reached the app, SDK retries off) produced the lost answers; removed afterwards, the one-shot option was consumed. Team `studio-becker` `teams.plan` raised from `free` to `studio` for the run and restored to `free`. Console: 0 errors, 0 warnings; network: no 4xx/5xx (two dashboard widget requests aborted by navigation).

### Carry forward
- none

## Full suite (2026-12-16)

- **Result:** GREEN — reported by the user (composer test, after Steps 6–8)
