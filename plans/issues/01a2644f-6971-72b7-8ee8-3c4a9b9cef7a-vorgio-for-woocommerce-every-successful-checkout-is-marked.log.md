# Work log — 01a2644f-6971-72b7-8ee8-3c4a9b9cef7a-vorgio-for-woocommerce-every-successful-checkout-is-marked

- **Issue:** `01a2644f-6971-72b7-8ee8-3c4a9b9cef7a`

## Issue snapshot (2026-12-11)

- **Id:** `01a2644f-6971-72b7-8ee8-3c4a9b9cef7a`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: every successful checkout is marked failed because the plugin reads the response without the data envelope

## What happens
In `~/workspace/vorgio-for-woocommerce`, `src/Checkout/CheckoutHandler.php::handle()` reads `$response['invoice']` and `$response['mail_event_id']`. `POST /api/v1/checkouts` answers `{"data": {"invoice": {…}, "mail_event_id": "…"}}` (`App\Http\Controllers\Api\V1\CheckoutController::store` in the app), and the SDK's `VorgioClient::request()` returns the decoded body unchanged. `$invoiceId` is therefore always empty and the handler calls `markFailed()` with "Vorgio response did not include an invoice ID." The WooCommerce order goes to `failed` and the customer sees "We could not issue your invoice. Please try again or contact us if the problem persists." Vorgio has by then created the invoice and queued the email.

No test covers `CheckoutHandler` (`tests/Unit` has Gateway, LineItemMapper, PayloadBuilder, WebhookController only).

## What should happen
The handler reads `data.invoice` / `data.mail_event_id`, stores the invoice id and number on the order and moves it to `on-hold`.

## Reproduction
1. Build the plugin, activate it on a WooCommerce shop, configure a test-mode token.
2. Place an order with "Pay by invoice (Vorgio)".
3. → Order status `failed`, note "Vorgio checkout failed: Vorgio response did not include an invoice ID.", while the invoice exists in Vorgio.

(Found by reading the code against the API on 2026-12-11; not yet reproduced on a live shop.)

## Environment
- Repo: `~/workspace/vorgio-for-woocommerce`, plugin 0.1.0, SDK `vorgio-app/vorgio-php` v0.1.0

## Code pointers
- `src/Checkout/CheckoutHandler.php` — the block after the `try`, `$response['invoice']`
- `tests/Stubs/wc-classes.php` — `WC_Order` stub; `vorgio_wc_sdk_client` filter in `src/Support/SdkFactory.php` swaps in a mocked client

## Acceptance criteria
- [ ] New `tests/Unit/CheckoutHandlerTest.php`: success (meta `_vorgio_invoice_id`, `_vorgio_invoice_number`, `_vorgio_mail_event_id` set, status `on-hold`), validation error, rate limit, API error, missing token, order with another payment method untouched.
- [ ] The success test feeds the real response shape with the `data` envelope.
- [ ] `composer test` passes.

## Decision (2026-12-11)

**D1 — Test through the real `VorgioClient` over a Guzzle `MockHandler`.** Alternative: a hand-rolled `VorgioClient`/`Checkouts` subclass returning arrays. Lost because it would let the test author choose the response shape (the exact mistake behind this bug) and would bypass the SDK's mapping of 422/429/5xx to exceptions. `VorgioClient` takes a `ClientInterface` and Guzzle is already in vendor, so the cost is a small helper building a client over a `HandlerStack`.

**D2 — Read only `data.*`, no fallback.** Alternative: `$response['data'] ?? $response`. Lost: the server contract (non-negotiable) always wraps; a silent fallback would mask the next drift instead of failing the test.

**D3 — Defect is isolated; one step.** Sibling search (in the plan) finds a single SDK response reader. The bug ladder's Reproduce/Widen rungs collapse: the error-path tests the issue asks for pin existing behaviour and share the step's Verify command, so per the merge rule they ride in Step 1. No docs: behaviour matches the documented intent; plugin is unreleased 0.1.0 and has no CHANGELOG.md.

## Carry forward (2026-12-11)

- bug · S · `src/Support/SdkFactory.php:31` — falls back to placeholder host `https://app.vorgio.example` (also the SDK default), violating "Default host is https://vorgio.app" — separate defect, not this issue's criteria
- bug · S · `src/Checkout/CheckoutHandler.php` META_INVOICE_URL / `src/Admin/OrderAdmin.php:36` — `InvoiceResource` sends no `url`, so `_vorgio_invoice_url` is never set and the admin link never appears — needs an API decision
- design · M · `src/Checkout/CheckoutHandler.php:61` — idempotency key is `wc-order-…`, not the UUIDv7 `_vorgio_operation_id` the non-negotiables require — covered by `plans/sdk-v0.2.0-upgrade.md`

## Mode (2026-12-11)

- **Mode:** auto

## Step 1 — started (2026-12-11)

base_sha: 2f7eb18beb83ce916f9b19850e049f70e5eb11fa
mode: fresh
dirty: plans/issues/01a2644f-6971-72b7-8ee8-3c4a9b9cef7a-vorgio-for-woocommerce-every-successful-checkout-is-marked.log.md
dirty: plans/issues/01a2644f-6971-72b7-8ee8-3c4a9b9cef7a-vorgio-for-woocommerce-every-successful-checkout-is-marked.md
dirty: plans/sdk-v0.2.0-upgrade.md

## Step 1 — implemented (2026-12-11)

base_sha: 2f7eb18beb83ce916f9b19850e049f70e5eb11fa

### Changed
- `src/Checkout/CheckoutHandler.php` — read `invoice` and `mail_event_id` from the response's `data` envelope (D2: no fallback to an unwrapped shape); before, `$invoiceId` was always empty and every successful checkout was marked `failed`.
- `tests/Unit/CheckoutHandlerTest.php` — new; a real `VorgioClient` over a Guzzle `MockHandler` + `Middleware::history` injected via `vorgio_wc_sdk_client` (D1). Cases: success (201, `data` envelope in the `CheckoutController::store` / `InvoiceResource` shape → meta id/number/mail_event_id set, stale `_vorgio_checkout_error` cleared, `on-hold`, one POST to `/api/v1/checkouts`), validation error (422 problem+json with `errors` → `failed`, reason lists both field errors), rate limit (429 + `Retry-After: 42` → note names 42 seconds), API error (500 → reason carries `(500)`), missing token (no filter, blank token → `failed`), other payment method (`bacs` → status/meta/notes unchanged, history count 0).
- `tests/Stubs/*` — untouched; no stub lacked a method.

### Fixed alongside
- none

### Carry forward
- design · S · `src/Checkout/CheckoutHandler.php:100` — reads `invoice.url` into `_vorgio_invoice_url`, but `InvoiceResource` (`../vorgio/app/Http/Resources/InvoiceResource.php`) sends no `url`, so that meta is never set — why not now: decision (drop the field and meta, or have the server add a URL).
- debt · S · `src/Support/SdkFactory.php:31` — default base URL is `https://app.vorgio.example`, conventions say the default host is `https://vorgio.app` (also `composer.json` homepage/support URLs) — why not now: unrelated to this step.

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php (before the fix) → Tests: 1 failed, 5 passed — success case: Failed asserting that two strings are identical. -'' +'Vorgio response did not include an invoice ID.'
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php → Tests:    6 passed (31 assertions)
composer lint → {"about":"PHP CS Fixer 3.95.1 Adalbertus …","files":[],"time":{"total":0.657},"memory":44}
composer stan → [OK] No errors
```
tree: 4fcffe26402f2bc9b1edf0aa3ae612681463d284

### Self-critique
- The missing-token case cannot count MockHandler requests: with no filter there is no mock client, and `SdkFactory::client()` returns null before any `VorgioClient` exists. It asserts the filter registry is empty (proving `Pest.php`'s reset) and the `failed` state instead. Registering a filter that returns null would allow a history check but would no longer be "no filter".
- The success fixture's `invoice` carries a subset of `InvoiceResource` fields (id, team_id, client_id, type, number, is_draft, amounts, is_recurring_template, metadata), not all ~35 keys; the envelope and key names are the server's.
- I put the `_vorgio_checkout_error` assertion first in the success test so its failure message shows the handler's reason. That is how the "did not include an invoice ID" failure was observed.
- PHPStan ran before a docblock-only edit to the test file. Its `paths` is `src` only, so the result still holds; the step's test file and the linter were re-run after that edit.

### Pressure-test questions for the reviewer
1. Is the 201 body really the server's shape? Compare it with `../vorgio/app/Http/Controllers/Api/V1/CheckoutController.php:100-113` and `InvoiceResource::toArray`.
2. Does `$history` count every request? `Middleware::history` is pushed on the same stack as the MockHandler. In the other-payment-method case the MockHandler queue is empty, so any request would throw rather than pass silently.
3. Do the 422/429/500 bodies match `App\Exceptions\Handler::problem()` closely enough for the SDK's title/detail message mapping that the API-error assertion depends on (`Server Error: Something went wrong. (500)`)?

## Step 1 — reviewed (2026-12-11)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's two carry forwards, `CheckoutHandler.php:100` invoice `url` that `InvoiceResource` never sends and `SdkFactory.php:31` placeholder host, are confirmed and already in the log; not repeated)

### Checked
Goal met: `handle()` reads `data.invoice` / `data.mail_event_id` (`CheckoutHandler.php:95-101`), success stores id/number/mail_event_id, clears `_vorgio_checkout_error`, sets `on-hold` · `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php` → 6 passed (31 assertions), run here · `composer lint` → `"files":[]` · `composer stan` → [OK] No errors · the failing-first result taken from the log (tree MATCH) · conventions: Non-negotiables (server contract, `data` envelope), Framework correctness, Tests & hygiene (Pest in tests/Unit, stubs, `vorgio_wc_sdk_client` filter, real API shape), Static analysis · scope: only the step's two files · self-critique claims verified (missing-token case: `SdkFactory::client()` returns null so no client and no HTTP path exists; the filter registry is asserted empty, and `tests/Pest.php` resets filters in `beforeEach`) · walkthrough n/a (`none`).

### Answers to the pressure-test questions
1. Yes. `../vorgio/app/Http/Controllers/Api/V1/CheckoutController.php:100-113` returns `response()->json(['data' => ['client_id', 'invoice' => InvoiceResource…->resolve(), 'mail_event_id']], 201)`. The fixture has exactly that envelope; the invoice keys used (`id`, `number`) exist in `InvoiceResource` (lines 21, 25). The fixture holds a subset of the resource keys, which is fine because the handler reads only `id`/`number`/`url`.
2. Yes. `Middleware::history` is pushed onto the same `HandlerStack` as the `MockHandler`, so every request sent through the client is recorded. The success/422/429/500 cases assert count 1 and the `bacs` case asserts count 0 with an empty queue, where any request would throw `OutOfBoundsException`.
3. Yes. `vorgio_test_problem()` builds `{type, title, status, detail} + extra` with `Content-Type: application/problem+json`, matching `App\Exceptions\Handler::problem()` (`Handler.php:221-239`). The SDK (`vorgio-php/src/VorgioClient.php:176-205`) reads `title`, `detail`, `Retry-After` and `errors` from it, which yields the asserted messages.

## Step 1 — approved (2026-12-11)

snagio: ticked
commit: 01aae78

## Browser test (2026-12-11)

- **Result:** SKIPPED — backend-only fix (CheckoutHandler reads the data envelope); no browser-visible surface, and no local shop is declared in the conventions (user's decision)

## Triage (2026-12-11)

| # | item | from | disposition | why |
|---|---|---|---|---|

Already done / elsewhere: 2 owned by 01a2644f-69c7-73ac-9bcc-6f6c83f2c99f (`SdkFactory.php:31` placeholder host; `_vorgio_invoice_url` never set — both logged twice), 1 owned by 01a2644f-69a2-736c-93c5-61f0ef04bab2 (`CheckoutHandler.php:61` UUIDv7 operation id).
Planning signal: none

## Decision (2026-12-11)

**Reconciliation — no version bump, no changelog entry.** No tag or GitHub release exists; 0.1.0 is unreleased, so the fix ships inside it and "Initial release" covers it. README/readme.txt and the app's WooCommerce docs page describe the intended behaviour (invoice issued, order on-hold), which the fix now delivers — nothing to change.

## Reconciliation (2026-12-11)

- Version / changelog: unchanged (see Decision — 0.1.0 unreleased).
- Docs: unchanged.
- `composer build`: ZIP built (`dist/vorgio-for-woocommerce-0.1.0.zip`); its autoloader loads `CheckoutHandler`, `Vorgio\VorgioClient`, `GuzzleHttp\Client`; the shipped `CheckoutHandler` reads `data`.
- **Finding:** the vendor is **not scoped** — `build/output/vendor/` and the ZIP keep `namespace Vorgio;` and `namespace GuzzleHttp;`; nothing sits under `Vorgio\WooCommerce\Vendor\…`. Pre-existing build defect (non-negotiable "Scoped vendor"), not caused by this issue; no open issue owns it → `/issue` candidate.
- `composer stan`: `[OK] No errors`.
- Deploy tasks: none (`suspects` → none; a backend fix in an unreleased plugin).

## Full suite (2026-12-11)

- **Result:** GREEN — reported by the user (`composer test`)
