# Work log — 01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid

- **Issue:** `01a297b2-b2dd-7009-8ebf-680401c885b8`

## Issue snapshot (2026-12-21)

- **Id:** `01a297b2-b2dd-7009-8ebf-680401c885b8`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: orphan clean-up cancels paid invoices of other orders with the same WooCommerce order id

## Today
`OrphanReconciler::orphanedInvoices()` (`src/Checkout/OrphanReconciler.php:230`) finds the invoices to cancel by `metadata.wc_order_id` + `metadata.source` only (lines 234, 249–250). A WooCommerce order id is unique only inside one shop database, and `PayloadBuilder` (`src/Checkout/PayloadBuilder.php:84`) puts no shop or attempt identifier on the invoice. Paid invoices are not skipped either.

Seen on 2026-12-21 against vorgio.app test mode (issue `01a2930c-8354-7007-a7b2-46061bb98d8c`, local smoke-test shop after resets): an orphan run for order 15 cancelled its own invoice `TEST-2026-12-26` **and** the paid invoices `TEST-2026-12-02` and `TEST-2026-12-15`, which belonged to earlier orders that also had id 15.

## Instead
- The orphan run cancels only invoices created by **this order's unknown checkout attempt in this shop**: put the attempt's operation id (the order's `_vorgio_operation_id`) and/or a stable shop id (e.g. a hash of `home_url()`) into the invoice metadata, and require it in the lookup. Invoices without the new key (created before the change) are never cancelled automatically.
- A paid invoice is never cancelled by the orphan run (skip `paid_at` / paid status); at most an order note points the merchant to it.

## Why
Version 1.0.0 is released with this. In live mode it would issue a Stornorechnung for a **paid invoice of another order** after a shop restore/migration, or when two shops share one Vorgio team. Fix before anyone uses the plugin in live mode.

## Where
- `src/Checkout/OrphanReconciler.php` (`orphanedInvoices`, `isOrphanCandidate`)
- `src/Checkout/PayloadBuilder.php` (metadata)
- `tests/Unit/OrphanReconcilerTest.php`, `tests/Unit/CheckoutHandlerTest.php`

## Acceptance criteria
- [ ] An orphan run for order N leaves invoices of another shop or another attempt with the same `wc_order_id` untouched (unit test with two invoices sharing `wc_order_id`).
- [ ] An orphan run never cancels a paid invoice (unit test).
- [ ] New invoices carry the identifier the lookup requires; invoices without it are left alone.
- [ ] CHANGELOG entry and a patch release (1.0.1).

## Decision (2026-12-21)

**D1 — Identifier = the attempt's operation id (`metadata.wc_operation_id`).** Considered a shop id (hash of `home_url()`): it does not fix the reported case, because a reset/restored or cloned shop DB keeps the same `home_url()` and reuses order ids. The UUIDv7 operation id is unique per attempt, so it covers both "another shop" and "another attempt" with one key, and `PayloadBuilder::build()` already receives it. Cost: one more metadata key on every invoice.

**D2 — Required server-side and client-side.** The server ANDs several `metadata[...]` keys (InvoiceController docblock), so the list shrinks to this attempt; the client-side check stays as defence in depth like the existing `source` check. Invoices without the key never match → pre-change invoices are never auto-cancelled (AC3).

**D3 — Paid invoices are skipped with a note.** Only `paid_at` is exposed by `InvoiceResource`. Cancelling a paid invoice would issue a Stornorechnung for money received; the merchant decides.

**D4 — Pre-upgrade stored payload → note, no lookup.** An order whose unknown attempt was sent by 1.0.x before the change has no key on its invoice; looking it up would find nothing and silently leave an open invoice for a failed order. A note is cheap and honest. Alternative (fall back to the old lookup for legacy payloads) re-opens the reported defect.

**D5 — Version 1.0.2 (user's decision, 2026-12-21).** v1.0.1 is already tagged and pushed to origin; the issue's "1.0.1" predates that. Tagging stays with the maintainer.

## Carry forward (2026-12-21)

- design · S · `src/Webhook/WebhookController.php:523` — `resolveOrder()` maps an event to an order by `wc_order_id` alone; an event for another shop's/attempt's invoice with the same id adds a misleading "not this order's invoice" note (no status change, guarded by `META_INVOICE_ID`) — why not now: not destructive, outside the acceptance criteria.

## Mode (2026-12-21)

- **Mode:** auto

## Step 1 — started (2026-12-21)

base_sha: 42895528b6a4b8a67e66d211a08a0c2e7d7c2b71
mode: fresh
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.log.md
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.md

## Step 1 — implemented (2026-12-21)

base_sha: 4289552

### Changed
- `src/Checkout/PayloadBuilder.php` — `metadata.wc_operation_id` = the `$operationId` the builder already receives (D1); param docblock + inline comment say why.
- `src/Checkout/OrphanReconciler.php` — `orphanedInvoices()` reads the order's `_vorgio_operation_id`, sends `metadata[wc_operation_id]` next to `metadata[wc_order_id]` and skips any listed invoice whose `wc_operation_id` differs or is missing (D2); class and method docblocks describe the attempt-scoped lookup and that pre-1.0.2 invoices are never cancelled.
- `tests/Unit/OrphanReconcilerTest.php` — helper `vorgio_test_listed_invoice` carries `wc_operation_id`; query assertion expects both keys; datasets "another attempt or shop with the same order id" and "no operation id, created before 1.0.2"; existing metadata-overriding datasets now carry the right operation id so they still fail only on what they name; new test: two invoices sharing `wc_order_id` → only this attempt's is cancelled, remembered and noted.
- `tests/Unit/PayloadBuilderTest.php` — metadata assertion includes `wc_operation_id`.
- `tests/Unit/CheckoutHandlerTest.php` — untouched (no exact-payload assertion broke).

Tests written first and seen failing: 5 failed (query assertion, 2 new datasets, two-invoice test, PayloadBuilder metadata) before the source change.

### Fixed alongside
- none

### Carry forward
- design · S · `src/Webhook/WebhookController.php:523` — `resolveOrder` matches an event to an order by `wc_order_id` alone; a foreign invoice with the same id can add a misleading order note (no state change, as the order only changes when it names `META_INVOICE_ID`) — unrelated to this step, per plan's sibling inventory.

### Verification
```
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php → Tests:    109 passed (523 assertions)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
tree: b18251843e41e3d4e0850fe4b3c47c43ada2643d

### Self-critique
- Server side checked: `InvoiceController::index` ANDs every `metadata[<key>]` and requires keys `[a-z0-9_]{1,40}`, values ≤ 500 chars — `wc_operation_id` (15 chars) with a 36-char UUID passes.
- The operation id compared is read from order meta inside `orphanedInvoices()`, on the order `run()` checked with `isOrphanCandidate()` (UUIDv7 required) — never a fresh one; `run()` reads the same meta again on the re-fetched order for the cancel key, which is unchanged unless the order left candidacy (then `run()` returns).
- Pre-upgrade stored payloads (no `wc_operation_id`) now differ from a fresh build by that key: the 409 replay path resends the stored first payload when amounts match — covered generically by `replays the stored first payload when a retry with a changed billing address hits an idempotency conflict`. Such orders' orphan lookup finds nothing (the old invoice lacks the key) and clears the payload — Step 2 (D4) replaces that with a merchant note; until then the old invoice is merely left alone, never wrongly cancelled.
- Least sure: whether the strict `!==` on `wc_operation_id` could miss an invoice the server returns with the value in another type — it is always a string we sent, and JSON keeps strings as strings.

### Pressure-test questions for the reviewer
1. Does any path call `PayloadBuilder::build()` with an operation id other than the one stored as `_vorgio_operation_id` (so the invoice's tag would differ from what the orphan run compares)?
2. Is the pre-upgrade stored-payload case (lookup returns nothing → payload cleared, operation id kept) acceptable as an interim state until Step 2 lands?

## Step 1 — reviewed (2026-12-21)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's `src/Webhook/WebhookController.php:523` line already stands in the implemented section)

### Checked
Goal met: `PayloadBuilder.php:91` adds `metadata.wc_operation_id`; `OrphanReconciler.php:242-261` sends both keys and re-checks `wc_operation_id` strictly, docblocks updated; tests cover another attempt, missing key, two invoices sharing an order id, and the query · Verify: `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php` → 109 passed (523 assertions), run by the reviewer (tree MATCH); `composer lint` → `{"files":[]}` · `composer stan` → [OK] No errors · conventions: Non-negotiables (one order one invoice, server contract per implementer's check of `InvoiceController::index`), Framework correctness (strict_types kept, WC_Order CRUD only), Tests & hygiene (Pest, real `data` envelope via existing helpers) · self-critique claims verified · walkthrough n/a (none)

### Answers to the pressure-test questions
1. No. `PayloadBuilder::build()` has one caller, `CheckoutHandler.php:126`, and passes `operationIdFor($order)` (`CheckoutHandler.php:399-411`), which returns the stored `_vorgio_operation_id` or writes a fresh UUIDv7 to that meta (deleting any stored payload) before building. So the tag always equals the meta the orphan run reads at `OrphanReconciler.php:242`. The stored payload is also keyed by that id (`firstPayload` rejects a mismatch, `CheckoutHandler.php:443`).
2. Yes. For a pre-upgrade attempt the lookup finds nothing, so the old invoice is left open and never cancelled by mistake. That is the safe failure direction ("a wrong invoice is worse than none"), and Step 2 (D4) replaces the silent clear with a merchant note. The 409 replay of a pre-upgrade stored payload is covered by `tests/Unit/CheckoutHandlerTest.php:320`.

## Step 1 — approved (2026-12-21)

snagio: ticked
