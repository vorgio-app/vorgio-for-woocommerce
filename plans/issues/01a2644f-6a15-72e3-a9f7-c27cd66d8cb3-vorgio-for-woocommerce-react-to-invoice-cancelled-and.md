# Plan: vorgio-for-woocommerce: react to invoice.cancelled and invoice.reminder_sent webhooks

- **Issue:** `01a2644f-6a15-72e3-a9f7-c27cd66d8cb3`
- **Type:** improvement
- **Plan written:** 2026-12-16

## Context

`WebhookController::dispatch()` acts on `invoice.sent` and `invoice.paid` only (`HANDLED_TYPES`); every other type is logged and acknowledged. The app also sends `invoice.cancelled` (after a Stornorechnung; `data.invoice` is the original, `data.storno` the reversing invoice, `metadata` the original's) and `invoice.reminder_sent` (`data.invoice`, `data.reminder` with `level`, `total_due`, `pay_by`). A Storno in Vorgio currently leaves the WooCommerce order `on-hold` forever. The change adds both types to the controller, behind the gates every handled event already passes — order resolution, event-id dedupe, own-invoice check, 409 while a checkout is in flight — and tells the merchant to subscribe to all four events in `readme.txt`, `README.md` and the app's `10-woocommerce.md` (en + de, repo `../vorgio-app`).

## Design decisions

**D1 — `invoice.cancelled` moves only `on-hold` / `pending` to `cancelled`.** Through `$order->update_status('cancelled', $note)`; any other status (`processing`, `completed`, already `cancelled`, `failed`, …) gets the private note "Vorgio invoice {number} was cancelled." only. No refund, no stock handling beyond what WooCommerce does itself on `cancelled`.

**D2 — Both new types pass the existing gates unchanged.** Added to `HANDLED_TYPES`; the event id is recorded before the change (`recordHandled`), so a repeated delivery changes nothing, and the status guard of D1 makes even a second, distinct cancel event a note-only no-op.

**D3 — A foreign `invoice.cancelled` is acknowledged without a note; a foreign `invoice.reminder_sent` keeps the foreign note.** The usual foreign cancel is the plugin's own orphan clean-up, which notes the order already; a reminder for an invoice the order does not hold means a customer is being dunned for an orphan invoice, which the merchant should see.

**D4 — `invoice.reminder_sent` adds one private note and nothing else.** "Vorgio sent a payment reminder for invoice {number}." plus ", payable by {pay_by}" when `data.reminder.pay_by` is a non-empty string; no status, no meta besides the handled id.

## Acceptance criteria

- [ ] Tests for both events, including the two status branches of `invoice.cancelled` and an unknown order.
- [ ] An event delivered twice does not add a second status change.
- [ ] `composer test` passes.
- [ ] Installation text (`readme.txt`, `README.md`, app docs `10-woocommerce.md` en + de) tells the merchant to subscribe to all four events.

## Steps

<!-- Ladder: 2 Behaviour → 4 Docs -->

### Step 1 — Handle invoice.cancelled and invoice.reminder_sent in the webhook controller — ✅ done

- **Goal:** `invoice.cancelled` for the order's own invoice cancels an `on-hold` / `pending` order with the note and only notes any other status; `invoice.reminder_sent` adds one note; both are idempotent per event id and ignore unknown orders; a foreign cancel is acknowledged silently (D3).
- **Files:**
  - `src/Webhook/WebhookController.php` — `HANDLED_TYPES`, two `case`s, `onInvoiceCancelled()`, `onInvoiceReminderSent()`, foreign-cancel branch in `onForeignInvoice()` (or before it), class docblock.
  - `tests/Unit/WebhookControllerTest.php` — new tests: cancel on `on-hold`, on `pending`, on `processing` and `completed` (note only), unknown order (200, untouched), repeated delivery (one status change, one note), foreign cancel (no note, recorded), reminder note with and without `pay_by`, repeated reminder (one note), foreign reminder (one foreign note). The existing test "ignores an unhandled event type for an order without notes" uses `invoice.cancelled` as its unhandled type — switch it to a type the plugin still ignores (e.g. `invoice.created`).
  - `languages/` — only if the `.pot` is maintained by hand for new strings (check, do not regenerate wholesale).
- **Verify:** `vendor/bin/pest tests/Unit/WebhookControllerTest.php` — every new test passes and every existing one stays green; `composer lint` clean.
- **Review hardest:** the status guard — exactly `on-hold` and `pending` move to `cancelled`; `processing`, `completed`, `cancelled` and `failed` get the note only, and the second delivery of the same event id adds neither a status change nor a note.
- **Risks:** a retry that took over an invoice the orphan clean-up cancelled in the same moment now ends `cancelled` instead of staying `on-hold` with the "check the order" note — consistent with D1 (its invoice is gone), but the reviewer should confirm the two notes read sensibly together. The 409 deferral now also holds back cancel / reminder events for an order whose checkout is in flight — intended.
- **Walkthrough:** none

**Sibling inventory — event types the plugin acts on** (`grep -rn "invoice\.\(sent\|paid\|cancelled\|reminder\)\|HANDLED_TYPES" src --include=*.php`)

| call site | same rule? | handled in |
|---|---|---|
| `src/Webhook/WebhookController.php:83` `HANDLED_TYPES` | yes — the gate | Step 1 |
| `src/Webhook/WebhookController.php:198` `switch` in `dispatch()` | yes — the routing | Step 1 |
| `src/Webhook/WebhookController.php:30` class docblock | describes it | Step 1 |
| `src/Gateway.php:22-23` trigger constants | no — fulfilment trigger choices, not event handling | — |
| `src/Checkout/CheckoutHandler.php:199` | no — takeover of `invoice.sent` only | — |

### Step 2 — Tell the merchant to subscribe to all four events, and document what they do — ✅ done

- **Goal:** `readme.txt` (setup step 5, a short "what the webhooks do" list if the description has room, `= Unreleased =` changelog entry), `README.md` (the flow list, line 10) and the app's `prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` (the Webhook secret row: subscribe to `invoice.sent`, `invoice.paid`, `invoice.cancelled`, `invoice.reminder_sent`; the "Later, when Vorgio fires webhooks" list: two new bullets matching D1 and D4) say the same thing.
- **Files:** `readme.txt`, `README.md` (this repo, one commit); `../vorgio-app/prezet/content/en/integrations/payment-provider/10-woocommerce.md`, `../vorgio-app/prezet/content/de/integrations/payment-provider/10-woocommerce.md` (vorgio-app, own commit, hash noted in the log).
- **Verify:** docs-only — `grep -n "invoice.cancelled\|invoice.reminder_sent" readme.txt README.md ../vorgio-app/prezet/content/*/integrations/payment-provider/10-woocommerce.md` shows each file; en and de say the same.
- **Review hardest:** the docs state exactly the implemented behaviour — `on-hold`/`pending` only, note-only otherwise, private notes — and the German reads natively (Stornorechnung, Zahlungserinnerung).
- **Risks:** vorgio-app may have unrelated uncommitted work; commit only the two doc files there.
- **Walkthrough:** none

### Step 3 — Give the webhook tests' cancel-note constant a name of its own, so the full suite is green — ✅ done

- **Goal:** `composer test` no longer fails 7 `invoice.cancelled` tests. `tests/Unit/WebhookControllerTest.php:606` defines the global `VORGIO_TEST_CANCELLED_NOTE`, which `tests/Unit/OrphanReconcilerTest.php:87` already defines with another text; in the full run the orphan test's value wins. Rename the webhook file's constant (e.g. `VORGIO_TEST_WEBHOOK_CANCELLED_NOTE`) and every use of it; check every other `const VORGIO_TEST_*` in `tests/` for the same clash (`grep -rh "^const VORGIO_TEST_" tests | sed 's/ =.*//' | sort | uniq -d` must print nothing).
- **Files:** `tests/Unit/WebhookControllerTest.php` — the constant and its uses. No production code.
- **Verify:** `vendor/bin/pest tests/Unit/OrphanReconcilerTest.php tests/Unit/WebhookControllerTest.php` — both files in one run, all green (that run reproduces the clash); the duplicate-name grep above prints nothing; `composer lint` clean.
- **Review hardest:** that the combined run really failed before the rename (load order) and passes after, and that no other duplicated `VORGIO_TEST_*` constant or global test helper function remains.
- **Risks:** none outside the test file.
- **Walkthrough:** none
