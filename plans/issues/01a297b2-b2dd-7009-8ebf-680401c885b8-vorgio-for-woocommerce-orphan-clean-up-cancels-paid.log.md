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
commit: 1a35bc8

## Step 2 — started (2026-12-21)

base_sha: 1a35bc8f9e48a56e7f0270e7189302667090048a
mode: fresh
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.log.md
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.md

## Step 2 — implemented (2026-12-21)

base_sha: 1a35bc8f9e48a56e7f0270e7189302667090048a

### Changed
- `src/Checkout/OrphanReconciler.php` — `orphanedInvoices()` now returns `{open, paid}` (paid = `paid_at !== null`); paid invoices are never cancelled, never added to `META_CANCELLED_INVOICE_IDS`, and get one note each ("The customer has paid Vorgio invoice %s, although this order failed … complete or refund this order by hand"), written before any cancel so a cancel that gives up cannot hide it.
- `src/Checkout/OrphanReconciler.php` — new `META_NOTED_PAID_INVOICE_IDS` (`_vorgio_noted_paid_invoice_ids`): a retried run (attempt 2) re-lists the paid invoice and must not repeat the note.
- `src/Checkout/OrphanReconciler.php` — "no invoice found" branch only when both lists are empty (plan Risk: paid-only must not log a false "found no invoice").
- `src/Checkout/OrphanReconciler.php` — D4: `payloadCarriesOperationId()` checks the stored payload's `payload.metadata.wc_operation_id` equals the order's operation id; if not (pre-1.0.2, or unreadable JSON), the run makes no API call and no lookup, adds a "check Vorgio by hand" note, clears the payload only (operation id kept, like the no-invoice branch) and returns. Runs before `SdkFactory::client()`, so it works without a token too.
- `src/Checkout/OrphanReconciler.php` — when a paid invoice was found, payload and operation id are **kept** (see Self-critique: deviation from "cleared only as today").
- `tests/Unit/OrphanReconcilerTest.php` — fixture payload now carries `metadata.wc_operation_id` like PayloadBuilder since step 1; new tests: paid invoice untouched + one note across two runs + op id/payload kept + no "found no invoice" log + no customer name in logs; paid next to open (open cancelled, paid noted, cancelled ids = open only); pre-1.0.2 payload (3 datasets: metadata without op id, no metadata, unreadable JSON) → zero HTTP calls, one note across two runs, payload cleared, op id kept.
- `languages/vorgio-for-woocommerce.pot`, `languages/vorgio-for-woocommerce-de_DE.po` (+ generated `de_DE_formal` .po and both `.mo`) — the two new notes, German in formal "Sie".

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php → Tests:    28 passed (151 assertions)
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/CheckoutHandlerTest.php → Tests:    97 passed (500 assertions)
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[],…}
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
composer stan → [OK] No errors
```
tree: 941762c86786f7ab104d84552157d44cd0a1af3f

### Self-critique
- **Deviation from the step text "payload/operation id are cleared only as today":** with a paid invoice found, today's code would clear both (after cancelling it). Clearing the operation id now would let a retry of the failed order mint a fresh key and issue a second invoice to a customer who already paid (violates "one order, one invoice"). Keeping both lets a retry replay the stored payload under the same key and take the paid invoice over (CheckoutHandler's replay path + takeover note). The order stays an orphan candidate, but a further run only re-lists and adds no note (dedup meta). The plan's "Review hardest" names exactly this question; I chose the conservative side.
- Considered adding paid notes only after the cancel loop (no new meta needed) — rejected: a cancel that gives up returns early and the merchant would never learn the customer paid.
- Paid next to an open invoice under one operation id (test 2) is mostly theoretical (one checkout key → one invoice); with the payload kept, a retry would replay the key and get whichever invoice the server stored for it. Least sure about this edge.
- D4 treats an unreadable stored payload like a pre-1.0.2 one (note, no lookup) rather than silently skipping — it cannot be told apart either.
- Notes carry only invoice numbers; logs carry order and invoice ids only (asserted: no "Jane Doe" in logs).

### Pressure-test questions for the reviewer
1. Is keeping `META_CHECKOUT_PAYLOAD` + `META_OPERATION_ID` after a paid invoice was found right, versus the plan's "cleared only as today"? Check against CheckoutHandler::handle replay/takeover (lines ~146-170, 259).
2. Does `paid_at` appear in the `GET /v1/invoices` list items? (`../vorgio-app/app/Http/Resources/InvoiceResource.php:44` sends `paid_at`; confirm the list endpoint uses that resource.)
3. Is the paid note's wording plain enough ("The customer has paid …, although this order failed") and the German translation accurate?

## Step 2 — reviewed (2026-12-21)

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
Goal: paid invoices split out by `paid_at`, never cancelled nor remembered as cancelled, one note each (deduped via `_vorgio_noted_paid_invoice_ids`, written before any cancel); "found no invoice" only when open and paid are both empty (plan Risk covered, asserted in test); D4 legacy/unreadable payload → no API call, note, payload cleared, op id kept, runs before the token check · Verify (tree MATCH, fast commands re-run): `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php` → 28 passed (151 assertions); `composer lint` → files: []; `bin/i18n.sh --check` → current, de_DE complete (0 untranslated, 0 fuzzy) · `composer stan` → [OK] No errors · conventions: Non-negotiables (one order one invoice, server contract, PII: notes carry invoice numbers only, logs ids only, asserted no "Jane Doe"), Framework correctness (strict_types, WC_Order CRUD only), Tests & hygiene (Pest, `data` envelope) · scope: only the step's files · walkthrough n/a (`none`).

### Answers to the pressure-test questions
1. Keeping `META_CHECKOUT_PAYLOAD` + `META_OPERATION_ID` after a paid invoice is right, and the deviation from "cleared only as today" is the only outcome consistent with the "One order, one invoice" non-negotiable: with the op id cleared, `CheckoutHandler::operationIdFor()` mints a fresh UUIDv7 and a retry issues a second invoice to a customer who already paid. With both kept, a retry sends under the same key: same bytes → the server replays the stored 2xx (the paid invoice); different body → idempotency conflict → `firstPayload` replay (CheckoutHandler.php ~146-165) → `applyTakeover`. No reschedule loop: the run schedules nothing on the paid path, and a later run only re-lists (note deduped, asserted across two runs). Step 3's CHANGELOG should state that a failed order with a paid invoice keeps its key.
2. Yes: `InvoiceController::index` (`../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php:78`) returns `InvoiceResource::collection(...)`, and `InvoiceResource.php:44` sends `paid_at` as a date or null. A missing key is read as open, which is the safe default only because the server always sends it.
3. Wording is plain: it says the customer paid, the order failed, the invoice was not cancelled, and what to do (check in Vorgio, complete or refund). German is accurate, formal "Sie", consistent with the existing notes ("Bezahlversuch", "von Hand"); de_DE_formal matches.

## Decision (2026-12-21)

**D3a — A run that finds a paid invoice keeps the payload and the operation id (Step 2, accepted in review).** Clearing them would give a retry of the order a fresh key and a second invoice to a customer who already paid; kept, a retry replays under the same key and takes the paid invoice over. Step 3's CHANGELOG entry should say so.

## Step 2 — approved (2026-12-21)

snagio: ticked
commit: 59c72a5

## Step 3 — started (2026-12-21)

base_sha: 59c72a51212f426dc5d4123a1d5711c19ebb14d3
mode: fresh
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.log.md
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.md

## Step 3 — implemented (2026-12-21)

base_sha: 59c72a51212f426dc5d4123a1d5711c19ebb14d3

### Changed
- `CHANGELOG.md` — `## [1.0.2] - 2026-12-21` with three `### Fixed` entries: lookup now by order ID + attempt ID (pre-1.0.2 invoices never cancelled), paid invoices never cancelled (note instead), pre-upgrade lost attempts get a by-hand note instead of a cancel.
- `readme.txt` — `= 1.0.2 =` in `== Changelog ==` with the same three entries; `= 1.0.2 =` Upgrade Notice (≈220 chars, under the 300-char limit); `Stable tag: 1.0.2`.
- `readme.txt` (Risk named in the step) — FAQ "What happens if Vorgio is unreachable" now says a paid invoice is never cancelled; External services: the clean-up looks invoices up "by WooCommerce order ID and the attempt's ID, and cancels each unpaid one", and the checkout payload list names "the ID of the checkout attempt" (new `metadata.wc_operation_id` sent to Vorgio — disclosure).
- `vorgio-for-woocommerce.php` — `Version: 1.0.2`, `VORGIO_WC_VERSION` `1.0.2`.
- `languages/vorgio-for-woocommerce.pot` — regenerated by `bin/i18n.sh` (Project-Id-Version 1.0.2, creation date); .po/.mo unchanged.
- No tag created (D5, Releases non-negotiable).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
grep -n "1.0.2" vorgio-for-woocommerce.php readme.txt CHANGELOG.md → vorgio-for-woocommerce.php:7 (Version), :28 (VORGIO_WC_VERSION), readme.txt:6 (Stable tag), readme.txt:96 (= 1.0.2 = changelog), readme.txt:136 (= 1.0.2 = upgrade notice), CHANGELOG.md:11 (## [1.0.2] - 2026-12-21)
composer lint → "files":[] (clean)
composer stan → [OK] No errors
```
tree: d642a5aa237239530d5f0070711d90207b9c4d5c

### Self-critique
- README.md checked: it does not describe the orphan clean-up's lookup, so no change there.
- The External services addition ("the ID of the checkout attempt") goes beyond the Goal line, but the payload now sends a new identifier to Vorgio, and wordpress.org requires the data list to be complete; omitting it would make the disclosure wrong.
- Least sure: whether the Upgrade Notice wording "Important fix … Update now." is the tone the maintainer wants on wordpress.org; it is factual (paid invoices of other orders could be cancelled).
- The date 2026-12-21 assumes release today; the maintainer tags later and may adjust it.

### Pressure-test questions for the reviewer
1. Do the entries match the code exactly — a pre-1.0.2 *stored payload* (no `wc_operation_id`) gets the note and no lookup; a pre-1.0.2 *invoice* is never matched by the lookup?
2. Is the paid-invoice note wording in the changelog ("complete or refund the order by hand") faithful to the `__()` string in `OrphanReconciler`?
3. Keep-a-Changelog: `[Unreleased]` stays empty above `[1.0.2]`; no link references are used elsewhere in the file, so none added.

## Step 3 — reviewed (2026-12-21)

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
Goal: 1.0.2 in plugin header (`vorgio-for-woocommerce.php:7`), `VORGIO_WC_VERSION` (:28), `Stable tag` (readme.txt:6), `## [1.0.2] - 2026-12-21` in CHANGELOG.md, `= 1.0.2 =` in readme Changelog and Upgrade Notice; .pot header regenerated; no tag · Verify run (tree MATCH): `bin/i18n.sh --check` → languages/ is current, de_DE complete; `grep -n "1.0.2" …` → all places present · `composer stan` → [OK] No errors · Non-negotiables (Releases: no tag; default host; no placeholder), Tests & hygiene (docs/version-only, no test needed) · Risk line: README.md does not describe the orphan lookup (grep), readme.txt FAQ and External services updated to match the code · Self-critique: External services addition is required disclosure — `PayloadBuilder.php:91` sends `metadata.wc_operation_id`; Upgrade Notice ≈230 chars, under 300 · Walkthrough n/a (none).

### Answers to the pressure-test questions
1. Yes. Pre-1.0.2 stored payload: `OrphanReconciler.php:120-125` notes and returns before any lookup (the `storedPayloadCarriesOperationId` check at :258-275) — matches CHANGELOG entry 3. Pre-1.0.2 invoice: lookup filters server-side on `wc_order_id` + `wc_operation_id` (:326) and re-checks client-side (:343), so an invoice without the key never matches — matches entry 1.
2. Yes. `OrphanReconciler.php:296` says "Please check it in Vorgio and complete or refund this order by hand." — the changelog's "check it in Vorgio and complete or refund the order by hand" is faithful; the pre-upgrade note at :122 matches entry 3 ("check in Vorgio whether this order has an open invoice and cancel it by hand").
3. Yes. `## [Unreleased]` stays empty above `## [1.0.2] - 2026-12-21`, entries under `### Fixed`; the file uses no link references, so none needed.

## Step 3 — approved (2026-12-21)

snagio: ticked
commit: e4a8209

## Browser test (2026-12-21)

- **Result:** SKIPPED — backend only: orphan-reconciler job and payload metadata; covered by tests/Unit/OrphanReconcilerTest.php and tests/Unit/PayloadBuilderTest.php (user's decision)

## Triage (2026-12-21)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | design · `src/Webhook/WebhookController.php:186-203,252` — an event for an invoice of another shop/attempt with the same `wc_order_id` adds a misleading "not this order's invoice" note, or is deferred with a 409 while the order's checkout is in flight | Plan cut scope + Step 1 — implemented (duplicate merged) | fix | default: when the event's `metadata.wc_operation_id` is set and differs from the order's `_vorgio_operation_id`, acknowledge it with a log line only (no note, no 409); events without the key behave as today · S |

Already done / elsewhere: none
Planning signal: none

## Step 4 — started (2026-12-21)

base_sha: e4a8209ab36fe5f332156c7e9a99a0705736e88d
mode: fresh
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.log.md
dirty: plans/issues/01a297b2-b2dd-7009-8ebf-680401c885b8-vorgio-for-woocommerce-orphan-clean-up-cancels-paid.md

## Step 4 — implemented (2026-12-21)

base_sha: e4a8209ab36fe5f332156c7e9a99a0705736e88d

### Changed
- `src/Webhook/WebhookController.php` — new `isAnotherAttempt()` (event `metadata.wc_operation_id` is a non-empty string and differs from the order's `_vorgio_operation_id`, or the order has none) and `onAnotherAttempt()` (record handled, save, log; no note, no 409). Checked first inside the foreign-invoice branch of `dispatch()`, before the in-flight 409 and `onForeignInvoice()`; events for the order's own stored invoice never reach it. Class docblock gains one paragraph.
- `tests/Unit/WebhookControllerTest.php` — helper `vorgio_test_attempt_payload()` and 7 tests (9 cases): another attempt's invoice while in flight → 200, no note, recorded; another attempt's invoice on an order holding its own (sent/paid/reminder_sent) → no note, unchanged; order without operation id + keyed event → no note; own attempt in flight → still 409, then applied; own attempt, other invoice → foreign note as today; no key on an order with an operation id → foreign note as today; own stored invoice with a different operation id → applied normally.
- `CHANGELOG.md`, `readme.txt` — one Fixed sentence each under 1.0.2.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/WebhookControllerTest.php → Tests:    61 passed (234 assertions)
composer lint → "files":[] (clean)
composer format → "files":[] (nothing to change)
composer stan → [OK] No errors
mutation: `if (false && $this->isAnotherAttempt(...))` → Tests: 5 failed, 56 passed (the new another-attempt cases), restored
```
tree: 4e12de9c928b261b43d24a756d86e838a6570dfb

### Self-critique
- Server side checked: every `Broadcast*Webhook` listener in `../vorgio-app/app/Listeners` sends `'metadata' => $invoice->metadata` (cancelled: the original's), so `wc_operation_id` set by `PayloadBuilder` reaches the event as `$event->metadata['wc_operation_id']`.
- Own in-flight event: `CheckoutHandler` saves the operation id together with `META_CHECKOUT_STARTED_AT` before the request, so an early event of the own attempt matches and still gets the 409 (pinned by the 383 test).
- Order whose operation id the orphan run cleared: the run clears it only after cancelling every invoice and only when none is paid (`OrphanReconciler.php:227-238`), and it notes each cancel itself. Later events of that attempt (its `invoice.cancelled` already got no note before; a late `invoice.sent`) are now silent. I judged that no note is lost that the merchant needs; a retry under a fresh operation id treats the old attempt's events the same way.
- Considered also skipping the check when the order holds no operation id at all (pre-1.0.2 orders): rejected, the plan's goal says "or the order has none", and a keyed event can only come from a 1.0.2 invoice, i.e. never one this order's current attempt created.
- A non-string `wc_operation_id` is treated like an absent key (behaves as today) — least sure whether the reviewer prefers it judged as foreign.

### Pressure-test questions for the reviewer
1. Can an event for the order's own stored invoice ever reach `onAnotherAttempt()`? (It sits inside `$eventInvoiceId !== $storedInvoiceId`; test 386 pins it.)
2. Does any path give an order a stored invoice / takeover whose `wc_operation_id` differs from the order's current `_vorgio_operation_id` while an early event is in flight (e.g. `operationIdFor()` regenerating a non-UUIDv7 id)? Then that event would be dropped instead of 409'd.
3. Is a silent late `invoice.sent` of an orphan-cleaned attempt acceptable, given the run's own cancel note?

## Step 4 — reviewed (2026-12-21)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `CHANGELOG.md:18`, `readme.txt:101` — the Fixed sentence claimed every other-shop/other-attempt webhook is now silent; an invoice without `metadata.wc_operation_id` (created before 1.0.2, e.g. by another shop on an older version) still gets the foreign note. Narrowed to "an invoice that another shop or another checkout attempt created with version 1.0.2 or later" — docs only, checked against `isAnotherAttempt()`.

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal met: check sits only inside `$eventInvoiceId !== $storedInvoiceId`, before the in-flight 409 and `onForeignInvoice()`; records handled + logs, no note · `vendor/bin/pest tests/Unit/WebhookControllerTest.php` → 61 passed (234 assertions), run by me (tree MATCH) · `composer lint` → files [] · `composer stan` → [OK] No errors · Non-negotiables (idempotency kept via recordHandled; logs carry ids only; strings unchanged/translated), Framework correctness, Tests & hygiene (real event shape with `metadata`, stubs used) · `WebhookEvent::$metadata` is `array<string, mixed>` in `../vorgio-php/src/WebhookEvent.php:25`, so the `is_string` guard is right · self-critique claims verified against `CheckoutHandler.php` (operation id saved with the in-flight marker before the call) · walkthrough n/a (none).

### Answers to the pressure-test questions
1. No. `isAnotherAttempt()` is only reached when the event's invoice id is empty or differs from `META_INVOICE_ID` (`WebhookController.php:196-201`); the 386 test pins an own stored invoice with a foreign operation id being applied (→ processing).
2. No. `operationIdFor()` (`CheckoutHandler.php:399-411`) replaces a stored id only when it is not a UUIDv7, which the SDK never sends, so no invoice can carry it; the replay sends `firstPayload`, stored per operation id (`firstPayload()` rejects another id), so a takeover invoice carries the order's current id; a pre-1.0.2 stored payload has no key and is judged as before. Only the orphan run deletes the id (`OrphanReconciler.php:238`), after cancelling with its own note.
3. Yes. The orphan run clears the id only after cancelling every invoice of the attempt and only when none is paid, noting each cancel; a late `invoice.sent` of a cancelled invoice carries nothing the merchant must act on, and it is logged.

## Step 4 — approved (2026-12-21)

snagio: ticked
commit: 23ff0d3

## Full suite (2026-12-21)

- **Result:** GREEN — `composer test` reported green by the user (2026-12-21)
