# Plan: vorgio-for-woocommerce: end-to-end smoke test on a real shop against test mode, then tag 1.0.0 with the release ZIP

- **Issue:** `01a2644f-6a6f-71b7-a03b-88cebfe6f589`
- **Type:** improvement
- **Plan written:** 2026-12-17

## Context

The plugin has only ever run against the stubs in `tests/Stubs`; it has never been installed in a real WordPress and driven against the live Vorgio API, and nothing is tagged. This issue installs the ZIP from `composer build` into the local Docker shop (`bin/wp-env.sh`), points it at a **test-mode** token of a Vorgio team on `https://vorgio.app`, exposes the webhook endpoint through a tunnel the maintainer runs, and walks through the nine scenarios of the issue. Results go into the work log without customer data. Defects found are fixed in this issue (fix steps appended by `/work-issue`'s triage). Only then, and only on the maintainer's explicit go-ahead, `v1.0.0` is tagged; `release.yml` attaches the ZIP, and that ZIP is installed on a clean shop as the last proof. The release-hygiene prerequisite (`01a2644f-6a52-7144-be3c-933d8546f4b7`) is resolved, so the block is lifted.

## Design decisions

**D1 — The local Docker shop is the "real shop", running the installed ZIP, not the mounted source.** `bin/wp-env.sh` gets a ZIP mode that mounts an empty writable plugin directory and installs the ZIP with WP-CLI, so deactivate/uninstall can delete files and the release ZIP can be tested the same way.

**D2 — The backend is `https://vorgio.app` in test mode; the maintainer supplies the token, the webhook secret and runs the tunnel.** `VORGIO_WC_BASE_URL=https://vorgio.app` in `.env`; `cloudflared tunnel --url http://localhost:8080` gives the public webhook URL. No teams or tokens are created on production by Claude.

**D3 — The scenarios are walked manually in the browser and recorded as a result table in the log; no e2e suite is built here.** An automated e2e suite is carried forward.

**D4 — Shop fixtures for scenarios 1, 7 and 8 are provisioned by the script** (a customer account, WooCommerce taxes with 19 % standard and 7 % reduced rates, a 7 % product, HPOS and language toggles), so every run starts from the same shop.

**D5 — Tagging is its own step behind an explicit `AskUserQuestion` go-ahead;** the CHANGELOG / readme date is moved to the tag day in that step if it differs from 2026-12-17.

## Acceptance criteria

- [ ] Blocked until the issue with external ref `sdk-int-10` is done. (Resolved: `01a2644f-6a52-7144-be3c-933d8546f4b7`.)
- [ ] All nine scenarios pass; results recorded in the issue's work log, without customer data.
- [ ] Tag `v1.0.0` pushed only after the maintainer's explicit go-ahead; `gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce` lists the ZIP; the ZIP from the release installs and activates on a clean shop.
- [ ] The maintainer may need to supply the test-mode token and run the tunnel; ask instead of creating teams or tokens on production.

## Steps

<!-- Ladder: 1 Dependencies / build (local shop tooling) → 2 Behaviour (smoke run, fixes) → 4 Docs (README smoke-test section, with Step 3) → release -->

### Step 1 — Local shop runs the built ZIP with the smoke-test fixtures — ✅ done

- **Goal:** `bin/wp-env.sh` can install a plugin ZIP instead of mounting the checkout (`VORGIO_WC_PLUGIN_ZIP=<path>`), and provisions a customer account, taxes on with DE 19 % / 7 % rates, a 7 % product `VORGIO-TEST-7`, plus `hpos on|off` and `lang de|en` subcommands. Default mode (mounted checkout, taxes as today) is unchanged for the other issues' walkthroughs.
- **Files:** `bin/wp-env.sh` — ZIP mode, fixtures, toggles; `docker-compose.yml` — mount mode configurable (`ro` default, writable empty dir in ZIP mode); `.gitignore` — the empty ZIP-mode dir.
- **Verify:** `composer build && bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh wp plugin list --name=vorgio-for-woocommerce --fields=name,status,version && bin/wp-env.sh hpos off && bin/wp-env.sh hpos on && bin/wp-env.sh lang en && bin/wp-env.sh lang de` — plugin `active`, version `1.0.0`, each toggle reports its new state; then `bin/wp-env.sh reset && bin/wp-env.sh up` still activates the mounted checkout.
- **Review hardest:** that ZIP mode really runs the scoped ZIP and not the mount (check `wp eval 'echo (new ReflectionClass(Vorgio\WooCommerce\Plugin::class))->getFileName();'` and that `Vorgio\WooCommerce\Vendor\` classes load), and that tax provisioning does not switch taxes on in default mode.
- **Risks:** `reset` wipes the local shop data (local only); `wp wc hpos` subcommand names differ between WooCommerce versions — use the ones the installed version prints in `wp wc hpos --help`.
- **Walkthrough:** none

### Step 2 — Checkout and webhook scenarios 1–6 pass against vorgio.app test mode — ✅ done

- **Goal:** with HPOS on and the shop in German, scenarios 1–6 of the issue are walked and each passes: classic checkout logged-in, block checkout guest (order `on-hold`, invoice in test mode, mail in the mail history, `invoice.sent` moves the order per "Fulfilment trigger"), `invoice.paid`, `invoice.cancelled`, wrong token, reload/retry with one invoice. A result table (scenario · order id · invoice number · expected · seen · pass/fail) goes to the log, no names, addresses or emails. A failing scenario is logged as a 🔴 finding for the triage, not fixed silently.
- **Prerequisite (ask, don't create):** the maintainer supplies the test-mode token and webhook secret for `.env` and runs `cloudflared tunnel --url http://localhost:8080`, registering `<tunnel>/wp-json/vorgio/v1/webhook` in Vorgio for `invoice.sent`, `invoice.paid`, `invoice.cancelled`, `invoice.reminder_sent`.
- **Files:** `plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-…log.md` — results only.
- **Verify:** `bin/wp-env.sh wp wc shop_order list --user=admin --fields=id,status,payment_method --per_page=20` and `bin/wp-env.sh wp eval 'foreach (wc_get_orders(["limit"=>20,"payment_method"=>"vorgio"]) as $o) echo $o->get_id()," ",$o->get_meta("_vorgio_operation_id")," ",$o->get_meta("_vorgio_invoice_id"),"\n";'` — every order shows the status of its result row; the scenario-6 order has exactly one invoice in Vorgio for its operation id.
- **Review hardest:** scenario 6 — the reload and the retry really reach the plugin twice (two requests in `bin/wp-env.sh logs`) and Vorgio shows one invoice, not merely that the shop shows one.
- **Risks:** test-mode mails may not be delivered to a real inbox — check the mail history in Vorgio, not an inbox; the tunnel URL changes on every `cloudflared` start, so the webhook URL in Vorgio must be updated with it.
- **Walkthrough:** short (classic checkout, block checkout, order edit screen, "Vorgio invoice" panel)

**Control inventory — classic checkout / block checkout** (payment step)

| control | what its label promises | status |
|---|---|---|
| "Pay by invoice (Vorgio)" radio, title + description | gateway offered with settings text | to verify |
| "Place order" / "Bestellung aufgeben" | creates the order and the invoice, thank-you page | to verify |
| error notice on Vorgio failure | readable message, order `failed`, no invoice | to verify (scenario 5) |
| browser reload / back after submit | no second invoice | to verify (scenario 6) |

**Control inventory — order edit screen, "Vorgio invoice" panel**

| control | what its label promises | status |
|---|---|---|
| invoice number | the Vorgio invoice of this order | to verify |
| "View in Vorgio" link | opens that invoice on vorgio.app | to verify |
| order notes (sent / paid / cancelled) | one note per webhook | to verify |
| order status select + "Update" | WooCommerce's own, unaffected | untouched — to verify |

### Step 3 — Tax, HPOS-off / English and uninstall scenarios 7–9 pass — ✅ done

- **Goal:** scenario 7 (7 % product invoiced at 7 %, cart with 19 % + 7 % hides the gateway in both checkouts), scenario 8 (scenarios 1 and 2 repeated with HPOS off, then with the shop in English — gateway texts, notices and order notes in the shop language), scenario 9 (deactivate, then delete in Plugins → `woocommerce_vorgio_settings` and `vorgio_wc_db_version` are gone, plugin files removed). Results appended to the log's table. README gains a "Smoke test before a release" section next to "Before tagging" (ZIP mode, tunnel, the nine scenarios as a checklist), so it is on `main` before the tag.
- **Files:** `README.md` — smoke-test section; the work log — results.
- **Verify:** `bin/wp-env.sh wp option get woocommerce_vorgio_settings; bin/wp-env.sh wp option get vorgio_wc_db_version; bin/wp-env.sh wp plugin is-installed vorgio-for-woocommerce; echo $?` after the uninstall — both options report "does not exist", `is-installed` exits 1.
- **Review hardest:** that the HPOS-off run really ran on the posts table (`bin/wp-env.sh wp option get woocommerce_custom_orders_table_enabled` = `no` at the time) and that the "Vorgio invoice" panel shows on the legacy `post.php?post=<id>&action=edit` screen.
- **Risks:** switching HPOS with orders in the shop needs a sync; do the HPOS-off run on fresh orders.
- **Walkthrough:** full (classic checkout), full (block checkout), full (order edit screen, "Vorgio invoice" panel), full (gateway settings)

**Control inventory — gateway settings** (read from `Gateway::init_form_fields()` in the step, every field listed)

| control | what its label promises | status |
|---|---|---|
| every field of `init_form_fields()` | stored and used as labelled | to verify — list them in the step |
| "Save changes" | persists all fields | to verify |
| Plugins screen "Deactivate" / "Delete" | settings removed on delete only | to verify (scenario 9) |

### Step 3b — Fix the smoke-test findings: returned invoice total, block label, paid transaction id, unknown trigger, dead uninstall option — ✅ done

- **Goal:** the five `fix` rows of the Triage (2026-12-20), each pinned by a test:
  - **#1 returned total (🔴 scenarios 1, 7, 8):** after a successful checkout, `CheckoutHandler` compares the returned invoice's `amount_total` with the order total (same rounding tolerance as `totalMismatch()`). On a difference the invoice stands (it is already sent), the order stays `on-hold` (not moved on by `invoice.sent` either — note it), gets a private order note naming both totals and the hint "Kleinunternehmer team: switch WooCommerce taxes off and set **Fallback tax rate (%)** to 0", and `Logger::warning` records it. `README.md` ("Tax rates: one rate per order") and `readme.txt` gain a short Kleinunternehmer note. Test: a stubbed response with a lower `amount_total` / `vat_exempt: true` gives the note and keeps the order `on-hold`; a matching total changes nothing.
  - **#2 block label (🔴 scenarios 2, 8):** `src/Blocks/PaymentMethodType.php` `textSetting()` falls back to `Gateway`'s form-field default when the stored option has no `title` / `description`. Test: settings with only `enabled` and `api_token` give the default title and description.
  - **#3 transaction id:** `WebhookController` on `invoice.paid` stores the invoice number as transaction id even when the status change made `is_paid()` true (`set_transaction_id()` or `payment_complete()` before the status change). The `WC_Order` stub's `is_paid()` follows the status. Test: after `invoice.paid` the order's transaction id is the invoice number.
  - **#4 unknown trigger:** `applyInvoiceSent()` treats only `Gateway::TRIGGER_INVOICE_PAID` as "on paid"; any other value behaves like the default `invoice.sent`. Test: `fulfilment_trigger = 'invoice_sent'` moves the order on `invoice.sent`.
  - **#5 dead option:** `uninstall.php` no longer deletes `vorgio_wc_db_version`.
- **Files:** `src/Checkout/CheckoutHandler.php`, `src/Blocks/PaymentMethodType.php`, `src/Webhook/WebhookController.php`, `uninstall.php`, `tests/Unit/*` + `tests/Stubs/*`, `README.md`, `readme.txt`, `languages/*` (new strings, `bin/i18n.sh`).
- **Verify:** the affected Pest files, `composer stan`, `composer lint`, `bin/i18n.sh --check`; then `composer build`, ZIP into the shop (`bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh gateway`) and re-run scenario 1 and 2 against vorgio.app test mode: order 1 `on-hold` with the total note, block checkout shows the default label, `invoice.paid` leaves a transaction id.
- **Review hardest:** #1 never cancels or changes an issued invoice and never fails a placed order; the note holds no customer data; #3 does not move an order that is already `processing`/`completed`.
- **Risks:** the vorgio.app team is `vat_exempt`, so every smoke order now takes the #1 path — good for the check, but scenario 3's status moves must still be shown on a matching total (taxes off + fallback 0 in the shop for that run).
- **Walkthrough:** full (block checkout), short (order edit screen, note and transaction id), short (classic checkout)

### Step 3c — Automated e2e suite for the nine smoke scenarios — ✅ done

- **Goal:** the Triage's #6, overruled to `fix` by the maintainer: a Playwright suite under `tests/e2e/` that drives the Docker shop (`bin/wp-env.sh`, ZIP mode) through the nine scenarios of the README's "Smoke test before a release" checklist, against a **stubbed Vorgio API** by default (a small local HTTP stub answering `POST /api/v1/checkouts`, the cancel and invoice endpoints, and sending signed webhooks with `VORGIO_WC_WEBHOOK_SECRET`), and optionally against vorgio.app test mode (`E2E_TARGET=vorgio`, needs the tunnel; never in CI). One `composer`/`npm` script runs it; README documents it next to the checklist.
- **Files:** `tests/e2e/*` (specs, stub server, helpers), `package.json` + lock (Playwright as dev dependency), `playwright.config.*`, `bin/wp-env.sh` (only if a hook for the stub's base URL is needed), `README.md`, `.github/workflows/ci.yml` (an e2e job against the stub, Docker on the runner).
- **Verify:** the suite against the stub passes locally (each of the nine scenarios one spec); `composer stan`; the CI job runs green on a pushed branch or is left out with the reason logged if the runner cannot run the Docker shop.
- **Review hardest:** the stub's webhook signature matches what `WebhookController` verifies (no bypass for tests); no secrets in the repo or CI logs; the specs assert the scenario's real outcome (order status, note, invoice count), not only that a page loaded.
- **Risks:** Docker-in-CI time and flakiness — keep it to one job, retry 0, and a clear skip if Docker is missing; the stub must not drift from the real API (take the shapes from `vorgio-php`'s fixtures or the API reference).
- **Walkthrough:** none

### Step 4 — Tag v1.0.0 on the go-ahead and prove the release ZIP on a clean shop — 🔨 in progress

- **Goal:** Version checks pass in all three places, the CHANGELOG / readme date names the tag day, `bin/i18n.sh --check` passes, `main` is pushed and CI green. Then, only after the maintainer's explicit go-ahead (`AskUserQuestion`), `git tag v1.0.0 && git push origin v1.0.0`; the release workflow attaches the ZIP; the ZIP downloaded from the release installs and activates on a reset shop.
- **Files:** `CHANGELOG.md`, `readme.txt` — date only if the tag day differs (committed and pushed before the tag).
- **Verify:** `bin/i18n.sh --check && gh run watch -R vorgio-app/vorgio-for-woocommerce $(gh run list -R vorgio-app/vorgio-for-woocommerce --workflow=release.yml --limit=1 --json databaseId -q '.[0].databaseId') && gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce --json assets -q '.assets[].name' && gh release download v1.0.0 -R vorgio-app/vorgio-for-woocommerce -p '*.zip' -D .cache/release && bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=.cache/release/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh wp plugin list --name=vorgio-for-woocommerce --fields=status,version` — asset `vorgio-for-woocommerce-1.0.0.zip` listed, plugin `active` `1.0.0`.
- **Review hardest:** no tag before the go-ahead, and no fix steps still open from the triage when it is asked for.
- **Risks:** a tag is public and hard to take back; if the release workflow fails, fix on `main` and ask before moving or re-pushing the tag.
- **Walkthrough:** none
