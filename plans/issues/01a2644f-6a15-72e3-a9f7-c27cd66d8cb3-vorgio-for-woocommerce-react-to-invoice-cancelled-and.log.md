# Work log — 01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and

- **Issue:** `01a2644f-6a15-72e3-a9f7-c27cd66d8cb3`

## Issue snapshot (2026-12-16)

- **Id:** `01a2644f-6a15-72e3-a9f7-c27cd66d8cb3`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: react to invoice.cancelled and invoice.reminder_sent webhooks

## Today
`~/workspace/vorgio-for-woocommerce/src/Webhook/WebhookController.php::dispatch()` handles `invoice.sent` and `invoice.paid`; every other type is logged as "Webhook ignored: unhandled event type." The app also sends `invoice.cancelled` (`App\Listeners\BroadcastInvoiceCancelledWebhook`) and `invoice.reminder_sent` (`BroadcastInvoiceReminderSentWebhook`). When the merchant cancels the invoice in Vorgio (Storno), the WooCommerce order stays `on-hold` or `processing`.

## Instead
- `invoice.cancelled`: private order note "Vorgio invoice {number} was cancelled." An order that is still `on-hold` or `pending` moves to `cancelled`; an order already `processing` or `completed` only gets the note (goods may be on their way; the merchant decides).
- `invoice.reminder_sent`: private order note only.
- Installation text (`readme.txt`, `README.md`, app docs `10-woocommerce.md` en + de) tells the merchant to subscribe to all four events.

## Why
An order that waits forever for a payment on a cancelled invoice is a silent bookkeeping error for the merchant.

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`; `src/Webhook/WebhookController.php`, `tests/Unit/WebhookControllerTest.php`
- Payload shape: `App\Support\WebhookInvoicePayload` and the listeners above in the app (`type`, `data.invoice`, `metadata.wc_order_id`)

## Acceptance criteria
- [ ] Tests for both events, including the two status branches of `invoice.cancelled` and an unknown order.
- [ ] An event delivered twice does not add a second status change.
- [ ] `composer test` passes.

## Decision (2026-12-16)

**D1 — `invoice.cancelled` moves only `on-hold` / `pending` to `cancelled`.** Straight from the issue: a `processing` / `completed` order may already be shipped, so the merchant decides. `failed` stays untouched too — such an order never held the invoice in normal flow, and moving a failed order to cancelled would hide the failure note. `update_status()` rather than a custom transition, so WooCommerce's own cancel hooks (stock restore) run.

**D2 — Both new types pass the existing gates unchanged.** Alternative was a separate lighter path for informational events; rejected because the own-invoice check and the 409 deferral matter exactly as much for a cancel (cancelling an order for a lost attempt's invoice would be wrong). Cost: none beyond two entries in `HANDLED_TYPES`.

**D3 — A foreign `invoice.cancelled` is acknowledged without a note; a foreign `invoice.reminder_sent` keeps the foreign note.** The usual foreign cancel is `OrphanReconciler` cancelling a lost attempt's invoice, which already notes the order; a second "not this order's invoice" note would read as an alarm about the plugin's own action. The existing test "ignores an unhandled event type for an order without notes" already pins that outcome (with `invoice.cancelled` as the then-unhandled type), so the user-visible behaviour for that case does not change. A reminder for an orphan invoice, by contrast, means the customer is being dunned for an invoice that should not exist — worth the note.

**D4 — `invoice.reminder_sent` adds one private note and nothing else.** The `pay_by` date is the one reminder field that helps the merchant answer a customer; level, fees and totals stay in Vorgio. No URL backfill on either new type — the order already has it from checkout or `invoice.sent`.

**D5 — Docs as their own step.** The conventions let docs ride with the last step unless large; here they land partly in a second repo (`../vorgio-app`) with its own commit, as in the previous issue's step 7, so a separate docs-only step keeps each review to one concern and one commit per repo. Merging them into step 1 was the alternative; it would make step 1 a cross-repo commit.

## Mode (2026-12-16)

- **Mode:** auto

## Step 1 — started (2026-12-16)

base_sha: 3491a67eced309e40c628106a4da75fbdfccf9ee
mode: fresh
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.log.md
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.md

## Step 1 — implemented (2026-12-16)

base_sha: 3491a67eced309e40c628106a4da75fbdfccf9ee

### Changed
- `src/Webhook/WebhookController.php` — `HANDLED_TYPES` gains `invoice.cancelled` and `invoice.reminder_sent`; new `CANCELLABLE_STATUSES = ['on-hold', 'pending']`; two new `case`s in `dispatch()`.
- `src/Webhook/WebhookController.php` — `onInvoiceCancelled()`: records the event id, then `update_status('cancelled', note)` for `on-hold` / `pending`, `add_order_note(note)` for any other status (D1); note "Vorgio invoice {number} was cancelled.".
- `src/Webhook/WebhookController.php` — `onInvoiceReminderSent()`: records the event id, one note "Vorgio sent a payment reminder for invoice {number}." or "…, payable by {pay_by}." when `data.reminder.pay_by` is a non-empty string (D4); two whole translatable sentences rather than a concatenated suffix, for translators.
- `src/Webhook/WebhookController.php` — `onForeignInvoice()`: a foreign `invoice.cancelled` is recorded and saved without a note, logged (D3); foreign reminder keeps the foreign note.
- `src/Webhook/WebhookController.php` — new `invoiceLabel()` (number, falling back to id) extracted from `onForeignInvoice()` and reused by the two new notes; class docblock and `HANDLED_TYPES` docblock describe the new routing.
- `tests/Unit/WebhookControllerTest.php` — existing "ignores an unhandled event type" switched from `invoice.cancelled` to `invoice.created`; new payload helpers in the server's shape (`data.storno`, `cancelled_at`; `data.reminder` with `level`, `total_due`, `pay_by`); new tests: cancel on on-hold/pending (dataset), note-only on processing/completed/cancelled/failed (dataset), unknown order, repeated cancel (merchant re-opens in between → stays on-hold, one note, one save), foreign cancel twice (no note, recorded, one save), cancel deferred with 409 while checkout in flight, reminder with pay_by, reminder without pay_by (null / empty dataset), repeated reminder (one note), foreign reminder twice (one foreign note).
- `languages/` — empty directory, no hand-maintained `.pot`: nothing to change.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/WebhookControllerTest.php → Tests:    44 passed (174 assertions)
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[],…}
composer stan → [OK] No errors
```
tree: e947fc9023627349c7b95a485f8b7a275c7d105f

### Self-critique
- Considered noting the Storno number (`data.storno.number`) in the cancel note; rejected — D1 fixes the note text, and the plan has no decision for it.
- Considered `storeInvoiceUrl()` on cancel / reminder like sent / paid; rejected — D4 says "no meta besides the handled id", and the cancel handler follows the same spirit.
- Least sure: the takeover race named under Risks — a retry that took over an invoice the orphan clean-up cancelled at the same moment. Order sequence then: the takeover note ("check the order"), then "Vorgio invoice X was cancelled." with the move to `cancelled` (the order was `on-hold`). That reads coherently to me, but it is the merchant's view the reviewer should judge.
- `composer format -- <paths>` refused path arguments under the project's config (exit 16); `composer lint` over the project is clean, so nothing needed formatting.

### Pressure-test questions for the reviewer
1. The status guard: exactly `on-hold` and `pending` move to `cancelled`; `processing`, `completed`, `cancelled`, `failed` note only — covered by the two datasets. Is any other status (e.g. `refunded`, `checkout-draft`) a case D1 should have named?
2. Repeated delivery: the test re-opens the order to `on-hold` between deliveries, so a missing dedupe would cancel again — does that prove the guard as you'd expect?
3. Foreign cancel saves the order only for the recorded id — acceptable, or should it skip the record entirely (D3 says "acknowledged", the step says "recorded")?

## Step 1 — reviewed (2026-12-16)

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
Goal met: `HANDLED_TYPES` + two `case`s behind the existing gates (unknown order → 200, dedupe before dispatch, own-invoice check, 409 in flight), D1 guard `CANCELLABLE_STATUSES = ['on-hold','pending']` with `update_status('cancelled', $note)` else note, D3 foreign cancel silent/recorded and foreign reminder noted, D4 reminder note with/without `pay_by`; existing "unhandled type" test switched to `invoice.created`; `languages/` has no hand-maintained `.pot` (confirmed empty) · `vendor/bin/pest tests/Unit/WebhookControllerTest.php` → 44 passed (174 assertions), run in review · `composer lint` → files: [] · `composer stan` → [OK] No errors (no baseline/ignore added) · server contract checked against `../vorgio-app` `BroadcastInvoiceCancelledWebhook` (`data.invoice` original with `cancelled_at`, `data.storno`, original `metadata`) and the reminder listener (`data.reminder.pay_by` = `toDateString()`, always set) — test payloads match · conventions: Non-negotiables (idempotent handlers, `WC_Order` CRUD only, every string through `__()` with the text domain and translator comments, logs carry ids only), Framework correctness (strict_types kept, `update_status` used), Tests & hygiene (Pest in tests/Unit, stubs, `data` envelope) · scope: only the step's two files · self-critique claims verified (no `storeInvoiceUrl` on new events — asserted `META_INVOICE_URL` stays '' in the reminder test; `invoiceLabel()` extraction is behaviour-preserving for the foreign note) · walkthrough n/a (none).

### Answers to the pressure-test questions
1. Any status outside `on-hold`/`pending` falls to note-only by construction (`in_array(..., true)` against the two-entry const), so `refunded` and `checkout-draft` get the note and keep their status — the safe outcome D1 intends ("any other status … gets the note only"); naming them in D1 adds nothing. A `checkout-draft` order normally holds no stored invoice id anyway, so it would take the foreign/409 path before reaching the guard.
2. Yes. The test re-opens the order to `on-hold` before the retry and then asserts status `on-hold`, exactly one status note and one saved meta: without the `wasHandled()` dedupe the second delivery would hit the guard again, cancel and add a second note, failing all three assertions. The stub's `update_status('on-hold')` without a note adds none (the notes array is asserted exactly).
3. Acceptable. Recording the id matches the existing foreign path (one save, one meta), keeps a redelivery from re-logging, and changes nothing the merchant sees; "acknowledged" in D3 and "recorded" in the step do not conflict. Risk named in the step (takeover + orphan clean-up race): the order shows OrphanReconciler's "Please check this order: Vorgio invoice X was cancelled by the clean-up … The order now refers to a cancelled invoice." and then "Vorgio invoice X was cancelled." with the move `on-hold` → `cancelled` — the two read coherently in sequence, and the end state matches D1 (its invoice is gone).

## Step 1 — approved (2026-12-16)

snagio: ticked
commit: 6da5bbd

## Step 2 — started (2026-12-16)

base_sha: 6da5bbd63f8bee3a64ab6e4eda80b9656c4cc8cd
mode: fresh
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.log.md
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.md

## Step 2 — implemented (2026-12-16)

base_sha: 6da5bbd63f8bee3a64ab6e4eda80b9656c4cc8cd

### Changed
- `readme.txt` — setup step 5 subscribes to all four events; new "The webhooks change the order as follows" list in the description (sent, paid, cancelled per D1, reminder per D4); `= Unreleased =` "New:" entry for the two events.
- `README.md` — after the flow list: subscribe to all four events, one bullet per event, same wording as readme.txt.
- `../vorgio-app/prezet/content/en/integrations/payment-provider/10-woocommerce.md` — Webhook secret row names the four events; two new bullets (`invoice.cancelled`, `invoice.reminder_sent`) in "Later, when Vorgio fires webhooks".
- `../vorgio-app/prezet/content/de/integrations/payment-provider/10-woocommerce.md` — same in German (Stornorechnung, Zahlungserinnerung, Zahlungsziel, formal "Sie").
- vorgio-app is left uncommitted (2 files, nothing else dirty there; it sits on branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`) — the approve commits it separately and notes the hash, as in issue 01a27ad0 step 7.

### Fixed alongside
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md:69` — the `invoice.paid` bullet said the order moves to the configured status only "if the trigger is On invoice paid"; `onInvoicePaid()` (`src/Webhook/WebhookController.php:364-370`) moves it whatever the trigger, unless already `processing`/`completed`. Reworded to that — +1/−1 per file — docs, no failing test possible; LocaleParity/DocsRender/GermanFormalAddress → passed.

### Carry forward
- none

### Verification
```
grep -n "invoice.cancelled\|invoice.reminder_sent" readme.txt README.md ../vorgio-app/prezet/content/*/integrations/payment-provider/10-woocommerce.md → hits in all four files (readme.txt 4 lines, README.md 2, en 3, de 3)
(vorgio-app) php artisan test tests/Feature/LocaleParityTest.php tests/Feature/Prezet/DocsRenderTest.php tests/Feature/Support/GermanFormalAddressTest.php → passed (79 tests, 917 assertions)
composer stan → [OK] No errors
```
Formatter/linter: n/a, no PHP changed.
tree: 6e7eb300880629f7e5acfb1ef586d2a40acb3ff1

### Self-critique
- en and de say the same: Webhook row + cancelled (on-hold/pending → cancelled, otherwise private note only, no refund) + reminder (private note, pay-by date if present, nothing else). readme.txt/README.md say the same in shorter form.
- Did not document D3 (foreign `invoice.cancelled` acknowledged without a note) — an internal edge, not something the merchant configures; mention it if the reviewer thinks merchants would wonder.
- Least sure: "pending" vs WooCommerce's UI label "Pending payment" — I kept the status slugs in code style everywhere (as the existing docs do with `on-hold`), and wrote "pending payment" only in the prose changelog entry.
- readme.txt description list also states `invoice.sent`/`invoice.paid` precisely (paid moves the order regardless of trigger) to avoid repeating the inaccuracy fixed in the app doc.

### Pressure-test questions for the reviewer
1. Does every sentence match `onInvoiceCancelled` / `onInvoiceReminderSent` / `onInvoicePaid` exactly (CANCELLABLE_STATUSES = on-hold, pending; notes are private; no refund)?
2. Does the German read natively ("mit einer Stornorechnung storniert", "Zahlungserinnerung", "neues Zahlungsziel")?
3. Is the fixed-alongside `invoice.paid` rewording correct for trigger "On invoice sent" with an order still on-hold?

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
goal: readme.txt (setup step 5, "webhooks change the order" list, `= Unreleased =` entry), README.md (four-event list) and the app's en/de 10-woocommerce.md (Webhook secret row, two new bullets) all name the four events and say the same · docs-only diff, so checked statements against `src/Webhook/WebhookController.php:338-342, 354-377, 386-430` and the route at `:103` (`vorgio/v1` + `/webhook`) instead of running tests/stan · Verify grep re-run → 12 hits across all four files · implementer's app-side LocaleParity/DocsRender/GermanFormalAddress run taken from the log (tree MATCH) · Non-negotiables: no new placeholder Vorgio host, endpoint path correct · self-critique: D3 (foreign `invoice.cancelled`) rightly left undocumented, internal edge; slugs in code style consistent with existing docs · vorgio-app has only the two doc files dirty · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. Cancelled: `CANCELLABLE_STATUSES = ['on-hold','pending']` (`:94`) → `update_status('cancelled', $note)`, else `add_order_note($note)` (`:396-400`); `add_order_note` default is private (no `is_customer_note`), no refund call anywhere. Reminder: only `add_order_note`, with `data.reminder.pay_by` when a non-empty string (`:413-429`). Paid: status moves unless `processing`/`completed` (`:365-370`), `payment_complete()` when not yet paid (`:372-374`). Every doc sentence matches.
2. Yes — "mit einer Stornorechnung storniert", "Zahlungserinnerung", "neues Zahlungsziel", "Eine Erstattung löst das Plugin nicht aus" read natively; formal "Sie" in the Webhook-Secret row.
3. Correct. `onInvoicePaid` receives `$statusAfterTrigger` and never consults the trigger; an on-hold order with trigger "On invoice sent" is not in `['processing','completed']`, so it moves to the configured status. The old "if the trigger is On invoice paid" was wrong.

## Step 2 — approved (2026-12-16)

snagio: ticked
commit: 57bc020

## Decision (2026-12-16)

- vorgio-app commit for step 2 (app docs, en + de): `e902824` on branch `issue/01a27ad0-d703-732c-b781-28952d6e0689` (user decision: commit next to that issue's edit of the same page).

## Browser test (2026-12-16)

- **Result:** SKIPPED — webhook handler and docs only; covered by unit tests, no browser-visible surface (user decision)

## Triage (2026-12-16)

| # | item | from | disposition | why |
|---|---|---|---|---|

No carry-forwards: plan cut nothing, both reviews logged none, browser test skipped (no browser-visible surface).
Already done / elsewhere: none
Planning signal: none

## Reconciliation (2026-12-16)

- Version: stays 0.1.0 (changes collect under `= Unreleased =`, as in the previous issues); `readme.txt` changelog entry written in step 2.
- Docs: readme.txt, README.md and app docs (vorgio-app e902824) say the same.
- `composer build`: ZIP built; its scoped autoloader loads and carries the new handler.
- Static analysis: `composer stan` → `[OK] No errors`.
- Deploy task: `deploy/pending/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-tell-merchants-to-subscribe-their-webhook-endpoint-to.md` (manual).

## Full suite (2026-12-16)

- **Result:** RED — `composer test`: 7 failed, 148 passed. All 7 in `WebhookControllerTest` (invoice.cancelled tests): the global test constant `VORGIO_TEST_CANCELLED_NOTE` (added in step 1, `tests/Unit/WebhookControllerTest.php:606`) collides with the one in `tests/Unit/OrphanReconcilerTest.php:87`; in the full run the orphan test's value wins. Caused by this issue → fix step 3.

## Step 3 — started (2026-12-16)

base_sha: 3d2f872df4de524b4318605c04b6e81d2128fb2b
mode: fresh
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.log.md
dirty: plans/issues/01a2644f-6a15-72e3-a9f7-c27cd66d8cb3-vorgio-for-woocommerce-react-to-invoice-cancelled-and.md

## Step 3 — implemented (2026-12-16)

base_sha: 3d2f872df4de524b4318605c04b6e81d2128fb2b

### Changed
- `tests/Unit/WebhookControllerTest.php` — renamed the global `VORGIO_TEST_CANCELLED_NOTE` ('Vorgio invoice %s was cancelled.') to `VORGIO_TEST_WEBHOOK_CANCELLED_NOTE` at its definition (l. 606) and its three uses (l. 652, 670, 705); `OrphanReconcilerTest.php` keeps its own constant of the old name. No production code.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
before the rename: vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/WebhookControllerTest.php → Tests:    7 failed, 57 passed (272 assertions)
vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/WebhookControllerTest.php → Tests:    64 passed (281 assertions)
grep -rhn "^const VORGIO_TEST_" tests | sed 's/ =.*//' | sort | uniq -d → (no output)
grep -rh "^const \|^ *define(" tests | sed 's/ =.*//;s/,.*//' | sort | uniq -d → (no output)
grep -rh "^function " tests | sed 's/(.*//' | sort | uniq -d → (no output)
composer lint → "files":[] (clean)
composer stan → [OK] No errors
```
tree: cb27ea5554efd58d22d6358dc997d315c7651ed0

### Self-critique
- The plan's grep uses `-n`, so each line starts with its line number and `uniq -d` can never match two definitions in different places: it printed nothing even **before** the rename. I ran it as written and added the same check without `-n` (and covering every top-level `const` / `define(`, plus global `function` names). Before the rename that check printed `const VORGIO_TEST_CANCELLED_NOTE`; after it, nothing.
- Global test functions need no check of this kind in practice: a duplicate would be a fatal redeclare error, not a silent override, but the grep confirms there is none.
- Considered renaming the orphan test's constant instead; rejected, the plan names the webhook file only, and the orphan test's value already won in the full run.

### Pressure-test questions for the reviewer
1. Does the combined two-file run fail on `3d2f872df4de524b4318605c04b6e81d2128fb2b` (7 failed) and pass on this tree?
2. Is there any other top-level `const` in `tests/` (outside the `VORGIO_TEST_` prefix) that clashes — the `-n`-free grep says no.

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
Goal: `VORGIO_TEST_CANCELLED_NOTE` renamed to `VORGIO_TEST_WEBHOOK_CANCELLED_NOTE` at its definition and all three uses in `tests/Unit/WebhookControllerTest.php`; no old-name reference left in that file (the only remaining ones are `OrphanReconcilerTest.php:87,122`, its own) · tree MATCH, fast Verify re-run anyway: base file restored temporarily → `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/WebhookControllerTest.php` → 7 failed, 57 passed; current tree → 64 passed (281 assertions), also in reverse file order → 64 passed · plan's duplicate grep (`grep -rh "^const VORGIO_TEST_" tests | sed 's/ =.*//' | sort | uniq -d`) → no output; broader checks over all top-level `const` / `define(` (indent-tolerant) and global `function` names → no output · `composer lint` → `"files":[]` · `composer stan` → `[OK] No errors` · conventions: Non-negotiables (no production code touched), Tests & hygiene, Static analysis · scope: only the test file plus plan/log housekeeping · self-critique: the claim that "the plan's grep uses `-n`" is inaccurate — the step block's grep is `grep -rh` without `-n`; only the implementer's own logged first run added `-n`. Harmless, since the `-n`-free checks were run as well and I re-ran the plan's exact command · walkthrough n/a (`none`).

### Answers to the pressure-test questions
1. Yes. With the file at `3d2f872` the combined two-file run gives `7 failed, 57 passed (272 assertions)`; on this tree it gives `64 passed (281 assertions)`, in either file order.
2. No. Running `grep -rhoE "^\s*(const|define\()\s*'?[A-Z_]+" tests` and normalising, then `sort | uniq -d`, prints nothing. Duplicated global `function` names: none.

## Step 3 — approved (2026-12-16)

snagio: ticked
commit: 1d74263

## Full suite (2026-12-16)

- **Result:** GREEN — `composer test` after fix step 3 (user run)
