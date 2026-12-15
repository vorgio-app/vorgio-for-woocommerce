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
