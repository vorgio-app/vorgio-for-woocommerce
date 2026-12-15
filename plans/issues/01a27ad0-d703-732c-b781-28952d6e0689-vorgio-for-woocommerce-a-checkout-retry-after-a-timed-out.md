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
