# Plan: vorgio-for-woocommerce: orphan clean-up cancels paid invoices of other orders with the same WooCommerce order id

- **Issue:** `01a297b2-b2dd-7009-8ebf-680401c885b8`
- **Type:** bugfix
- **Plan written:** 2026-12-21

## Context

`OrphanReconciler::orphanedInvoices()` looks up the invoices to cancel by
`metadata.wc_order_id` + `metadata.source` alone. A WooCommerce order id is unique
only inside one shop database, so after a shop reset/restore, or with two shops on one
Vorgio team, the orphan run for order N cancels invoices of other orders that had id N,
paid ones included (seen in test mode: `TEST-2026-12-02` and `TEST-2026-12-15`).
`PayloadBuilder` puts no attempt identifier on the invoice. The fix tags every new
invoice with the attempt's UUIDv7 operation id, makes the lookup require it, never
cancels a paid invoice, and ships as 1.0.2 (v1.0.1 is already tagged).

## Design decisions

**D1 — The identifier is the attempt's operation id, `metadata.wc_operation_id`.** The
order's `_vorgio_operation_id` (UUIDv7) is unique per attempt across shops and DB
restores; a `home_url()` hash is not (a restored or cloned DB keeps it), so no shop id.

**D2 — The lookup requires it twice.** `GET /v1/invoices?metadata[wc_order_id]=…&metadata[wc_operation_id]=…`
(the server ANDs keys), and the client-side filter checks both too. An invoice without
the key never matches, so invoices from before the change are never cancelled.

**D3 — A paid invoice is never cancelled.** `paid_at !== null` is skipped and gets one
order note asking the merchant to check it in Vorgio; it is not remembered as cancelled.

**D4 — A payload stored before the upgrade gets a note, no lookup.** When the order's
stored checkout payload has no `metadata.wc_operation_id`, the run cannot tell its
invoice apart: it adds a note asking the merchant to check Vorgio by hand, clears the
payload and cancels nothing.

**D5 — Ships as 1.0.2 (user's decision).** v1.0.1 is tagged and pushed; tagging 1.0.2
and the submission stay with the maintainer.

## Acceptance criteria

- [ ] An orphan run for order N leaves invoices of another shop or another attempt with the same `wc_order_id` untouched (unit test with two invoices sharing `wc_order_id`).
- [ ] An orphan run never cancels a paid invoice (unit test).
- [ ] New invoices carry the identifier the lookup requires; invoices without it are left alone.
- [ ] CHANGELOG entry and a patch release (1.0.2 — D5; the issue said 1.0.1, already tagged).

**Sibling inventory — invoices matched to an order by `wc_order_id`** (`grep -rn "wc_order_id" src/`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Checkout/OrphanReconciler.php:234,250` | yes — the reported one | Step 1 |
| `src/Checkout/PayloadBuilder.php:85` | source of the tag — gets `wc_operation_id` | Step 1 |
| `src/Webhook/WebhookController.php:523` (`resolveOrder`) | no destructive defect — an event changes an order only when it names `META_INVOICE_ID`; a foreign invoice only adds a misleading note | carry forward |
| `src/Checkout/CheckoutHandler.php` (takeover) | no — takes over only the invoice its own idempotency key returned | — |

## Steps

<!-- Ladder: 2 Behaviour → 2 Behaviour → 4 Docs -->

### Step 1 — Tag invoices with the attempt's operation id and require it in the orphan lookup — ✅ done

- **Goal:** `PayloadBuilder` adds `metadata.wc_operation_id` (the `$operationId` it already receives); `orphanedInvoices()` sends `metadata[wc_operation_id]` with the order's operation id and skips any listed invoice whose `wc_operation_id` differs or is missing. Docblocks of the class and the method say so. Tests written first and seen failing: two invoices sharing `wc_order_id`, one with another operation id → only this attempt's is cancelled; one without the key → untouched; the lookup query carries both keys.
- **Files:** `src/Checkout/PayloadBuilder.php` — metadata key; `src/Checkout/OrphanReconciler.php` — query + filter + docblocks; `tests/Unit/OrphanReconcilerTest.php` — helper `vorgio_test_listed_invoice` gets `wc_operation_id`, new cases, updated query assertion; `tests/Unit/PayloadBuilderTest.php` — metadata assertion; `tests/Unit/CheckoutHandlerTest.php` — only if an exact-payload assertion breaks.
- **Verify:** `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php && composer lint` — the new "another attempt / no key" cases pass, nothing else regresses.
- **Review hardest:** that the operation id compared is the one the stored payload was sent under (the order's current `_vorgio_operation_id`, which `isOrphanCandidate` already requires to be a UUIDv7) — not a fresh one; and that the replay of a stored first payload in `CheckoutHandler` still sends the same bytes (it does: the stored body already carries the key).
- **Risks:** a pre-upgrade stored payload differs from a new build by the new key → the existing 409 replay path handles it (amounts unchanged); confirm a CheckoutHandler test covers it.
- **Walkthrough:** none

### Step 2 — Never cancel a paid invoice; note pre-upgrade attempts instead of guessing — ✅ done

- **Goal:** `orphanedInvoices()` returns paid invoices (`paid_at !== null`) separately; the run cancels none of them and adds one order note per paid invoice (merchant checks it in Vorgio), not remembered as cancelled, and the payload/operation id are cleared only as today. A run for an order whose stored payload lacks `metadata.wc_operation_id` (D4) makes no lookup, adds a "check Vorgio by hand" note and clears the payload. New strings translated in de_DE via `bin/i18n.sh`.
- **Files:** `src/Checkout/OrphanReconciler.php` — paid skip, legacy-payload branch; `tests/Unit/OrphanReconcilerTest.php` — paid invoice untouched + note; paid next to an open one (open one cancelled); legacy payload → no list call, note; `languages/vorgio-for-woocommerce.pot`, `languages/vorgio-for-woocommerce-de_DE.po` (+ generated `de_DE_formal` pair and `.mo` files).
- **Verify:** `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php && composer lint && bin/i18n.sh --check` — paid and legacy cases pass; translations complete.
- **Review hardest:** whether clearing `META_CHECKOUT_PAYLOAD`/`META_OPERATION_ID` after a run that skipped a paid invoice is right (a paid invoice for a failed order means the customer paid — the note must say so plainly), and that no customer data goes into notes or logs.
- **Risks:** the "no invoice found" branch must not be taken when only paid invoices were found (it would log a false "found no invoice").
- **Walkthrough:** none

### Step 3 — Release 1.0.2: CHANGELOG, readme.txt, version bump — ✅ done

- **Goal:** `CHANGELOG.md` gets `## [1.0.2]` with a Fixed entry (orphan clean-up cancels only the invoice of the order's own lost attempt in this shop, never a paid one; invoices from before 1.0.2 are left alone); `readme.txt` gets the same in `== Changelog ==` plus an Upgrade Notice; version 1.0.2 in the plugin header, `VORGIO_WC_VERSION` and `Stable tag`; `.pot` regenerated for the new version. No tag.
- **Files:** `CHANGELOG.md`, `readme.txt`, `vorgio-for-woocommerce.php`, `languages/*` (regenerated by `bin/i18n.sh`).
- **Verify:** `bin/i18n.sh --check && grep -n "1.0.2" vorgio-for-woocommerce.php readme.txt CHANGELOG.md` — three version places + both changelogs show 1.0.2.
- **Review hardest:** the entries describe merchant-visible behaviour honestly (that pre-1.0.2 in-flight attempts now get a note instead of a cancel), and Keep-a-Changelog format holds.
- **Risks:** `README.md` or readme.txt FAQ text describing the orphan clean-up — check and adjust in this step if it says "cancels the invoices of the order".
- **Walkthrough:** none

### Step 4 — Ignore webhooks for another attempt's invoice without a note or a 409 — ✅ done

- **Goal:** In `WebhookController`, an event whose `metadata.wc_operation_id` is set and differs from the order's `_vorgio_operation_id` (or the order has none) is acknowledged with a log line only: no order note, no 409 deferral, recorded as handled. Events without the key, and events naming the order's own attempt, behave as today. The class docblock says so; the 1.0.2 CHANGELOG/readme.txt Fixed entry mentions it in one sentence.
  - triage #1 — pinned by new `WebhookControllerTest` cases: foreign attempt id → no note, 2xx not 409 while in flight; same attempt id → note as today; no key → note as today.
- **Files:** `src/Webhook/WebhookController.php`, `tests/Unit/WebhookControllerTest.php`, `CHANGELOG.md`, `readme.txt`.
- **Verify:** `vendor/bin/pest tests/Unit/WebhookControllerTest.php && composer lint` — new cases pass, nothing regresses.
- **Review hardest:** that an event for the order's **own** stored invoice is never affected (the check sits only on the foreign-invoice/in-flight branch), and that an order whose operation id the orphan run cleared does not lose a note it should get.
- **Risks:** the in-flight 409 exists so an own invoice's early event is redelivered; a wrongly-matched foreign check would drop it — test the same-id in-flight case.
- **Walkthrough:** none
