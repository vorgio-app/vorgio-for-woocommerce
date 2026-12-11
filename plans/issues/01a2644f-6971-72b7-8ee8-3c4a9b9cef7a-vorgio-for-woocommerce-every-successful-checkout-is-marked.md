# Plan: vorgio-for-woocommerce: every successful checkout is marked failed because the plugin reads the response without the data envelope

- **Issue:** `01a2644f-6971-72b7-8ee8-3c4a9b9cef7a`
- **Type:** bugfix
- **Plan written:** 2026-12-11

## Context

`POST /api/v1/checkouts` answers `{"data": {"client_id", "invoice": {…}, "mail_event_id"}}`
(`../vorgio/app/Http/Controllers/Api/V1/CheckoutController.php:100-113`), and the SDK's
`Checkouts::create()` returns the decoded body unchanged. `CheckoutHandler::handle()`
(`src/Checkout/CheckoutHandler.php:95-99`) reads `$response['invoice']` and
`$response['mail_event_id']` at the top level, so `$invoiceId` is always empty and every
successful checkout is marked `failed` although Vorgio issued and queued the invoice.
The fix reads the `data` envelope. No test covers `CheckoutHandler` today; the issue asks
for a new `tests/Unit/CheckoutHandlerTest.php` covering the success path (in the real
response shape) and every failure branch.

## Design decisions

**D1 — Test through the real `VorgioClient` over a Guzzle `MockHandler`.** Injected via the `vorgio_wc_sdk_client` filter; the mock returns real HTTP responses (201 with the `data` envelope, 422, 429, 500), so the envelope and the SDK's exception mapping are exercised, not assumed.

**D2 — Read `data.invoice` / `data.mail_event_id` only; no fallback to an unwrapped shape.** The server always wraps; tolerating both would hide the next contract drift.

**D3 — Defect is isolated.** The sibling search finds one SDK response reader in `src/`; the webhook reads `WebhookEvent::$data['invoice']`, which matches the webhook shape.

## Acceptance criteria

- [ ] New `tests/Unit/CheckoutHandlerTest.php`: success (meta `_vorgio_invoice_id`, `_vorgio_invoice_number`, `_vorgio_mail_event_id` set, status `on-hold`), validation error, rate limit, API error, missing token, order with another payment method untouched.
- [ ] The success test feeds the real response shape with the `data` envelope.
- [ ] `composer test` passes.

**Sibling inventory — SDK response read without the `data` envelope** (`grep -rnE "checkouts\(\)|invoices\(\)|clients\(\)|->request\(|\\\$response\[|->data\[" src/`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Checkout/CheckoutHandler.php:95` (`invoice`) | yes — the reported one | Step 1 |
| `src/Checkout/CheckoutHandler.php:99` (`mail_event_id`) | yes — the reported one | Step 1 |
| `src/Webhook/WebhookController.php:202` (`$event->data['invoice']`) | no — webhook body is `{…, data: {invoice}}`, read correctly | — |
| `src/Checkout/PayloadBuilder.php:12` | no — doc comment only | — |

## Steps

<!-- Ladder: 2 Behaviour -->

### Step 1 — Read the checkout response's data envelope and cover CheckoutHandler with tests — ✅ done

- **Goal:** `CheckoutHandler::handle()` reads `data.invoice` and `data.mail_event_id`; a successful checkout stores `_vorgio_invoice_id`, `_vorgio_invoice_number`, `_vorgio_mail_event_id`, clears `_vorgio_checkout_error` and moves the order to `on-hold`. New `tests/Unit/CheckoutHandlerTest.php` — the success test written and seen failing first, on a 201 body with the `data` envelope — plus validation error (422 → `failed`, note lists field errors), rate limit (429 + `Retry-After` → `failed`, note names seconds), API error (500 → `failed`, note carries status), missing token (no filter, no token → `failed`, no HTTP call), and an order with another payment method left untouched (status and meta unchanged, no HTTP call).
- **Files:** `tests/Unit/CheckoutHandlerTest.php` — new; `src/Checkout/CheckoutHandler.php` — read the envelope; `tests/Stubs/*` — only if a stub lacks a method the handler calls (extend, don't mock around)
- **Verify:** `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php && composer lint` — all cases pass; the success case failed before the fix for the reported reason ("did not include an invoice ID").
- **Review hardest:** that the success fixture is the server's real body (`{"data": {"client_id", "invoice": {"id", "number", …}, "mail_event_id"}}`), not a shape built to fit the code; and that the "no HTTP call" assertions actually count MockHandler requests.
- **Risks:** a failure branch passing for the wrong reason (e.g. missing token test accidentally hitting the filter left by a previous test — `Pest.php` resets filters, confirm); Logger calls needing `wc_get_logger` stub behaviour.
- **Walkthrough:** none
