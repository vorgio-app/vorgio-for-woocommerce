# Work log — 01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop

- **Issue:** `01a2644f-6a6f-71b7-a03b-88cebfe6f589`

## Issue snapshot (2026-12-17)

- **Id:** `01a2644f-6a6f-71b7-a03b-88cebfe6f589`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** open
- **Title:** vorgio-for-woocommerce: end-to-end smoke test on a real shop against test mode, then tag 1.0.0 with the release ZIP

## Today
The plugin has only unit tests against stubs (`tests/Stubs`). It has never run inside WordPress against the live Vorgio API; the envelope bug (external ref `sdk-int-04`) went unnoticed for that reason. Nothing is tagged.

## Instead
A local WordPress + WooCommerce (current versions, PHP 8.2+, e.g. `wp-env` or a Herd site) with the ZIP from `composer build` installed, a **test-mode** API token of a Vorgio team on https://vorgio.app and a webhook endpoint reachable from Vorgio (tunnel). Then walk through:

1. Classic checkout, logged-in customer → order `on-hold`, invoice in Vorgio test mode, email in the mail history, `invoice.sent` webhook moves the order per "Fulfilment trigger".
2. Block checkout, guest → same.
3. Mark the invoice paid in Vorgio → `invoice.paid` → order paid.
4. Cancel the invoice in Vorgio → order note / status per external ref `sdk-int-08`.
5. Wrong token → customer notice, order `failed`, no invoice.
6. Reload / retry of the same order → still one invoice (operation id).
7. 7 % product and a mixed cart → correct rate / gateway hidden (external ref `sdk-int-09`).
8. HPOS on and off; German and English shop language.
9. Deactivate and uninstall → settings removed.

Every defect found is fixed in the plugin within this issue. Then tag `v1.0.0`; the release workflow attaches the ZIP.

## Why
"Publicly released" for the landing badge (issue `01a12bab-1bed-7066-a43a-dfa20b10fa7a`) means: a tagged GitHub release with an installable ZIP that was proven to work.

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`; Vorgio test mode: docs `13-test-mode.md`

## Acceptance criteria
- [ ] Blocked until the issue with external ref `sdk-int-10` is done. (Resolved: `01a2644f-6a52-7144-be3c-933d8546f4b7`.)
- [ ] All nine scenarios pass; results recorded in the issue's work log, without customer data.
- [ ] Tag `v1.0.0` pushed only after the maintainer's explicit go-ahead; `gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce` lists the ZIP; the ZIP from the release installs and activates on a clean shop.
- [ ] The maintainer may need to supply the test-mode token and run the tunnel; ask instead of creating teams or tokens on production.

## Decision (2026-12-17)

**D1 — Local Docker shop, running the installed ZIP.** Alternatives: a Herd site or `@wordpress/env` (a second toolchain next to the existing `bin/wp-env.sh`, nothing gained), or the existing `VORGIO_WC_PLUGIN_SRC=./dist/…` mount (runs the build, but the mount is read-only, so "Delete" in scenario 9 cannot remove files and the release ZIP would never go through WordPress's own installer). ZIP mode mounts an empty writable dir and installs with `wp plugin install <zip>`. Cost: small changes to `docker-compose.yml` and the script; default mode stays as it is.

**D2 — vorgio.app test mode, maintainer-supplied credentials, cloudflared tunnel.** The issue names vorgio.app; the local app (the script's default) would not prove the production contract. `cloudflared` is installed; the quick-tunnel URL changes per start, so the webhook URL in Vorgio is updated each time. Claude never creates teams or tokens on production.

**D3 — Manual walk, results table in the log, no e2e suite.** There is no browser test infrastructure in this repo; building a Playwright suite against a live API with tunnelled webhooks is larger than this issue and would gate the release on new tooling. Carried forward.

**D4 — Fixtures in the provision script.** Taxes stay off in default mode (other issues' walkthroughs rely on it); the smoke fixtures switch them on with 19 % / 7 % rates and add `VORGIO-TEST-7` and a customer account, so a re-run after a fix starts from the same shop.

**D5 — Tag in its own step, behind AskUserQuestion; README smoke-test docs ride with Step 3, not Step 4.** The docs must be on `main` before the tag, and a step's commit lands after its review — so the last step before the release carries them. Step 4 only re-dates CHANGELOG/readme if the tag day differs, pushes, asks, tags, and installs the release ZIP on a reset shop.

## Carry forward (2026-12-17)

- infra · L · tests/ — an automated e2e suite (Playwright against the Docker shop with a stubbed or test-mode API) for the nine smoke scenarios — needs its own tooling and CI design; this issue proves them once by hand

## Mode (2026-12-17)

- **Mode:** auto

## Step 1 — started (2026-12-17)

base_sha: 7728c30f427bff516d871255cc4a6ccf7db2382c
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 1 — implemented (2026-12-17)

base_sha: 7728c30f427bff516d871255cc4a6ccf7db2382c

### Changed
- `bin/wp-env.sh` — ZIP mode: `VORGIO_WC_PLUGIN_ZIP=<zip> up` copies the ZIP to gitignored `.wp-env/plugin.zip`, mounts that folder at `wp-content/vorgio-zip` (not over the plugin dir) and installs it with `wp plugin install --force` into the `wp` volume; mode persists until `reset` (which deletes `.wp-env/`), so later commands (`wp`, `hpos`, `lang`) need no variable; switching an existing default-mode shop to ZIP mode is refused with "run reset first"; a missing ZIP file is refused.
- `bin/wp-env.sh` — `smoke_fixtures` (ZIP mode only): customer `customer` / `password` with DE billing/shipping (fake data), `woocommerce_calc_taxes=yes`, DE 19 % (standard) and 7 % (reduced-rate) rates created once per class, product `VORGIO-TEST-7` (10.00, reduced-rate). Default mode keeps taxes off.
- `bin/wp-env.sh` — `hpos on|off`: compatibility-mode enable → `wp wc hpos sync` → enable/disable → compatibility-mode disable (WC refuses the switch while stores differ; tested with an existing order: it survives both switches); prints `HPOS: yes|no`. `lang de|en`: installs de_DE core + WooCommerce packs, `site switch-language`; prints `Language: <locale>`.
- `bin/wp-env.sh` — usage text lists the new subcommands and ZIP mode; usage printer reads the whole header comment (awk) instead of a fixed line range.
- `docker-compose.yml` — mount target configurable via `VORGIO_WC_PLUGIN_TARGET` (default: the plugin dir, `ro` as before). **Deviation from the plan's "writable empty dir in ZIP mode":** a bind mount at the plugin dir can never be rmdir'ed/renamed, so WP's delete (scenario 9 uninstall) and `install --force` would fail on it; instead nothing is mounted over the plugin dir in ZIP mode and the plugin lives in the `wp` volume like on a real shop.
- `.gitignore` — `/.wp-env/`.
- `README.md` — "Local WordPress": `hpos` / `lang` lines and a ZIP-mode paragraph (docs would otherwise not mention the new commands).

### Fixed alongside
- `bin/wp-env.sh:94` — after `wp plugin activate woocommerce` on a fresh shop, WooCommerce's `_wc_activation_redirect` transient makes the next admin-context WP-CLI command (`plugin install`, `plugin activate`) follow the setup-wizard `wp_safe_redirect` and exit silently with 0 (seen with `--debug`: "Some code is trying to do a URL redirect … OnboardingSetupWizard->do_admin_redirects"). The old `up` therefore likely left vorgio-for-woocommerce **inactive** on a fresh shop without saying so (observed in ZIP mode: `inactive` after `up`). Fix: delete the transient after activating WooCommerce, and fail loudly if the plugin is not active afterwards — +7/−1 lines — test: fresh `reset && up` in both modes → `vorgio-for-woocommerce active 1.0.0` (no PHP unit test possible for the shell script).

### Carry forward
- none

### Verification
```
composer build && bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh wp plugin list --name=vorgio-for-woocommerce --fields=name,status,version && bin/wp-env.sh hpos off && bin/wp-env.sh hpos on && bin/wp-env.sh lang en && bin/wp-env.sh lang de
  → vorgio-for-woocommerce	active	1.0.0
  → HPOS: no / HPOS: yes / Language: en_US / Language: de_DE   (each hpos call also prints "Warning: There are no orders to sync, aborting." on a fresh shop — harmless)
bin/wp-env.sh wp eval '…ReflectionClass(Plugin)->getFileName(); class_exists(Vendor\GuzzleHttp\Client)'
  → /var/www/html/wp-content/plugins/vorgio-for-woocommerce/src/Plugin.php / bool(true)
/proc/mounts in ZIP mode → only /var/www/html/wp-content/vorgio-zip (ro); nothing mounted on the plugin dir
ZIP-mode fixtures: woocommerce_calc_taxes=yes; taxes DE 19.0000 standard, DE 7.0000 reduced-rate; VORGIO-TEST-7 reduced-rate 10.00; user customer role customer, billing_country DE
re-run of up in ZIP mode → still 2 tax rates, 1 VORGIO-TEST-7 (idempotent)
bin/wp-env.sh reset && bin/wp-env.sh up → vorgio-for-woocommerce	active	1.0.0; woocommerce_calc_taxes=no; /proc/mounts: checkout mounted ro on the plugin dir
VORGIO_WC_PLUGIN_ZIP=… up on an existing default shop → "run 'bin/wp-env.sh reset' before switching to ZIP mode." exit 1
composer stan → [OK] No errors
```
Whole chain above (build, ZIP up, checks, toggles, reset, default up) → exit=0 · tree d9298b45ccf886d98c50be98951b8ab7ab9714f1
tree: d9298b45ccf886d98c50be98951b8ab7ab9714f1
No PHP changed → no Pest test / composer format / lint applicable. Local shop left in default mode.

### Self-critique
- Rejected the plan's "writable empty dir mounted at the plugin dir": the mount point itself cannot be removed, so WP's "Delete" (scenario 9) would report a partial delete and `--force` reinstalls would fail. Mount target is configurable instead; the ZIP lives in the volume.
- `hpos` temporarily turns compatibility mode on to sync; it is switched off again, so scenario runs see a plain HPOS-on / HPOS-off shop. Least sure: with many orders and sync scheduled via Action Scheduler, `wp wc hpos sync` is synchronous in WC 11.3 — only tested with one order.
- Prices are entered excl. tax (WooCommerce default `woocommerce_prices_include_tax=no`); a German B2C shop would usually enter gross prices. Not set because the plan does not ask for it; scenario 7 may want it — easy to add as a fixture.
- `docker volume inspect vorgio-wc_wp` hard-codes the compose project name (`name: vorgio-wc` in docker-compose.yml).

### Pressure-test questions for the reviewer
1. In ZIP mode, is the code running really the ZIP (no mount on the plugin dir, scoped `Vendor\\` classes) — and does `bin/wp-env.sh wp …` without the variable still see ZIP mode (state in `.wp-env/`)?
2. Does default `reset && up` stay byte-for-byte the old shop (taxes off, no customer/7 % product), apart from the activation fix?
3. Is deleting `_wc_activation_redirect` the right fix for the silent no-op, vs. `--context=cli` on the affected commands?

## Step 1 — reviewed (2026-12-17)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- `bin/wp-env.sh:50` — `VORGIO_WC_PLUGIN_ZIP` set on any command other than `up` (e.g. `VORGIO_WC_PLUGIN_ZIP=… bin/wp-env.sh wp plugin list`) on a default-mode shop exported the ZIP-mode mount for that run: the CLI container saw no plugin at all (`plugin list` empty) and Docker left an empty `.wp-env/` behind. Now the variable only enters ZIP mode through `up`; elsewhere it is ignored — +2/−1 lines — check (no shell test harness): same command before fix → empty list + stray `.wp-env/`; after fix → `vorgio-for-woocommerce	active	1.0.0`, no `.wp-env/`; `VORGIO_WC_PLUGIN_ZIP=… up` on the default shop still refused with "run 'bin/wp-env.sh reset' …", no `.wp-env/` created. The `up`-with-variable and existing-ZIP-mode branches of the condition are unchanged, so the logged ZIP-mode chain still applies.

### Carry forward
- none

### Checked
Goal (ZIP mode, fixtures, `hpos`/`lang`, default unchanged) met by the diff · Verify chain (slow, docker; reset/build/ZIP up/toggles/default up) taken from the log `(logged, tree match)` at d9298b45ccf886d98c50be98951b8ab7ab9714f1; after my fix ran the affected non-`up` path and the refusal path myself · `composer stan` → [OK] No errors · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis (no PHP changed; no Pest test applicable) · self-critique: mount-target deviation from the plan is justified (a bind mount on the plugin dir cannot be removed by WP's delete, which scenario 9 needs) and keeps the goal; README update is the docs for the new commands, in scope · pressure tests answered below · walkthrough n/a (`none`)

### Answers to the pressure-test questions
1. Yes. ZIP mode sets `VORGIO_WC_PLUGIN_TARGET` to `wp-content/vorgio-zip`, so nothing is mounted on the plugin dir (logged `/proc/mounts`), `ReflectionClass(Plugin)` resolves to the volume copy and `Vendor\GuzzleHttp\Client` loads (logged). Later commands see ZIP mode through `zip_mode()` (`.wp-env/plugin.zip` exists), independent of the variable — and after the fix the variable alone no longer fakes ZIP mode on non-`up` commands.
2. Yes, apart from the activation fix: `smoke_fixtures` runs only under `zip_mode`; default `docker-compose.yml` mount resolves to the old path with `ro`; logged default `reset && up` → `woocommerce_calc_taxes=no`, checkout mounted ro. The only default-mode differences are the `_wc_activation_redirect` delete and the loud `is-active` check.
3. Deleting the transient is the better fix: it removes the cause once for every later admin-loading command (including the user's own `bin/wp-env.sh wp …` calls and WC's own redirect on the first wp-admin visit), whereas `--context=cli` would have to be repeated on each affected call. The `is-active` guard catches any other silent no-op.

## Step 1 — approved (2026-12-17)

snagio: ticked
commit: 4dd7605

## Issue snapshot (2026-12-20)

- **Id:** `01a2644f-6a6f-71b7-a03b-88cebfe6f589`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: end-to-end smoke test on a real shop against test mode, then tag 1.0.0 with the release ZIP

## Today
The plugin has only unit tests against stubs (`tests/Stubs`). It has never run inside WordPress against the live Vorgio API; the envelope bug (external ref `sdk-int-04`) went unnoticed for that reason. Nothing is tagged.

## Instead
A local WordPress + WooCommerce (current versions, PHP 8.2+, e.g. `wp-env` or a Herd site) with the ZIP from `composer build` installed, a **test-mode** API token of a Vorgio team on https://vorgio.app and a webhook endpoint reachable from Vorgio (tunnel). Then walk through:

1. Classic checkout, logged-in customer → order `on-hold`, invoice in Vorgio test mode, email in the mail history, `invoice.sent` webhook moves the order per "Fulfilment trigger".
2. Block checkout, guest → same.
3. Mark the invoice paid in Vorgio → `invoice.paid` → order paid.
4. Cancel the invoice in Vorgio → order note / status per external ref `sdk-int-08`.
5. Wrong token → customer notice, order `failed`, no invoice.
6. Reload / retry of the same order → still one invoice (operation id).
7. 7 % product and a mixed cart → correct rate / gateway hidden (external ref `sdk-int-09`).
8. HPOS on and off; German and English shop language.
9. Deactivate and uninstall → settings removed.

Every defect found is fixed in the plugin within this issue. Then tag `v1.0.0`; the release workflow attaches the ZIP.

## Why
"Publicly released" for the landing badge (issue `01a12bab-1bed-7066-a43a-dfa20b10fa7a`) means: a tagged GitHub release with an installable ZIP that was proven to work.

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`; Vorgio test mode: docs `13-test-mode.md`

## Acceptance criteria
- [ ] Blocked until the issue with external ref `sdk-int-10` is done.
- [ ] All nine scenarios pass; results recorded in the issue's work log, without customer data.
- [ ] Tag `v1.0.0` pushed only after the maintainer's explicit go-ahead; `gh release view v1.0.0 -R vorgio-app/vorgio-for-woocommerce` lists the ZIP; the ZIP from the release installs and activates on a clean shop.
- [ ] The maintainer may need to supply the test-mode token and run the tunnel; ask instead of creating teams or tokens on production.

## Decision (2026-12-20)

- **Step 2 prerequisite (D2 kept):** the maintainer sets up vorgio.app themselves: `VORGIO_WC_BASE_URL=https://vorgio.app`, a vorgio.app test-mode `VORGIO_WC_API_TOKEN` and `VORGIO_WC_WEBHOOK_SECRET` in `.env`, a running `cloudflared` tunnel to `http://localhost:8080`, and `<tunnel>/wp-json/vorgio/v1/webhook` registered for `invoice.sent`, `invoice.paid`, `invoice.cancelled` and `invoice.reminder_sent`. Step 2 resumes once that is in place.

## Decision (2026-12-20)

- **Smoke-test token without `invoices:cancel`:** production vorgio.app predates `vorgio-app` commit `9d03cd3`, so the Shop-Checkout preset lacks `invoices:cancel`. The maintainer created the test token "WooCommerce smoke test (local)" without it; scenarios 1–6 do not need it. The orphan clean-up (`src/Checkout/OrphanReconciler.php`) stays untested against vorgio.app until the deploy, filed as `01a2930c-8354-7007-a7b2-46061bb98d8c` (needed before tagging 1.0.0).

## Step 2 — started (2026-12-20)

base_sha: 4dd76050bf5373fc5294f2fe53fc25c321a6d1b2
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 2 — progress (interim, not the report) (2026-12-20)

Shop: ZIP mode (`composer build` at 4dd7605, `dist/vorgio-for-woocommerce-1.0.0.zip`), HPOS on, de_DE, backend https://vorgio.app test mode, webhooks through the maintainer's cloudflared tunnel. Browser tier 2 (throwaway Playwright scripts with `../vorgio-app/node_modules/playwright`, headless): the Playwright MCP bridge passed navigate/read/rendering/scroll but its clicks on the classic checkout never reached the page (`pointerdown` counter 0, no `wc-ajax=checkout` request).

| # | scenario | order | invoice | expected | seen | result |
|---|---|---|---|---|---|---|
| 1 | classic checkout, logged-in (2× VORGIO-TEST-1, 19 % tax) | 15 | TEST-2026-12-02 | on-hold → invoice → `invoice.sent` → processing, invoice total = order total | on-hold 11:01:09, `invoice.sent` → processing 11:01:12; mail event 21, `sent_on` 2026-12-20. **Invoice total 39.98 € (net, `vat_exempt: true`, tax 0) vs. order total 47.58 €** | 🔴 FAIL (amounts) |
| 2 | block checkout, guest | 16 | TEST-2026-12-03 | as 1 | on-hold → processing via `invoice.sent`; **payment method shown with an empty label and empty description** | 🔴 FAIL (label) |
| 3a | mark paid (API `mark-paid`), trigger "invoice sent" | 15 | TEST-2026-12-02 | note, status stays processing | note "…als bezahlt markiert", processing | pass |
| 3b | mark paid, trigger "invoice paid" | 17 | TEST-2026-12-04 | on-hold until paid → processing | `invoice.sent` note only (stays on-hold), paid → processing 11:09:23; transaction id empty | pass (see carry forward) |
| 4 | cancel invoice in Vorgio | — | — | order note / cancelled | **not run**: the token lacks `invoices:cancel` and Claude has no vorgio.app session (Chrome shows the login page) | open |
| 5 | wrong token | 17 (1st attempt), 20 | none | notice, failed, no invoice | notice "Wir konnten Ihre Rechnung nicht ausstellen. …", order failed with note "… Unauthenticated (401)", no invoice for 17 (before retry) or 20 in Vorgio | pass |
| 6 | retry / re-fire of the same order | 17, 18 | TEST-2026-12-04, TEST-2026-12-06 | one invoice per order | 17: failed attempt + retry → 2 `wc-ajax=checkout` posts, same operation id, one invoice. 18: `process_payment(18)` re-fired via WP-CLI → plugin log "Checkout succeeded" twice for order 18 with the same invoice id; Vorgio lists one invoice for 18 | pass |
| 6b | double submit of the block checkout (2nd request while the 1st is in flight) | 18 + 19 | TEST-2026-12-06 + TEST-2026-12-05 | — | WooCommerce's Store API created a **second order** (19) for the second request, so the cart got two invoices (one per order) | observation |

Order edit panel: "Vorgio-Rechnung / Nummer: TEST-…" shown; no "View in Vorgio" link, because production's invoice resource has no `url` field yet (app `InvoiceResource` sends it on main, not deployed). Console: no errors.
Findings so far: (1) vorgio.app team is Kleinunternehmer (`vat_exempt`), so Vorgio zeroes the 19 % the plugin sends; the plugin checks only its own payload total, never the returned invoice's `amount_total` → wrong invoice issued. (2) `PaymentMethodType::get_payment_method_data()` reads raw `woocommerce_vorgio_settings` without the form-field defaults; settings saved without `title`/`description` (here: `bin/wp-env.sh gateway`) give the block checkout an empty label, while the classic checkout falls back to the defaults.

## Decision (2026-12-20)

- **Scenario 4 by the maintainer:** the maintainer cancels invoice TEST-2026-12-05 (order 19) in vorgio.app test mode by hand and checks that TEST-2026-12-02 and TEST-2026-12-03 show in the mail history (E-Mail-Verlauf). The resumed Step 2 then checks that order 19 is `cancelled` with a note and writes the report. Scenarios 1 and 2 stay 🔴 findings for the triage.

## Decision (2026-12-20)

- **Scenario 4, maintainer's part done (screenshots, 2026-12-20):** in vorgio.app test mode, TEST-2026-12-05 (order 19) shows status `Storniert`, and Vorgio created the cancellation invoice TEST-2026-12-07 (−19,99 €, "Stornorechnung zu Rechnung TEST-2026-12-05"). The mail history (E-Mail-Verlauf) lists TEST-2026-12-02 and TEST-2026-12-03 as `Unterdrückt (Test)`, so the "mail in the mail history" check of scenarios 1 and 2 passes. The resumed Step 2 checks that order 19 is `cancelled` with a note.
- **Observation (vorgio-app, not the plugin):** the mail for the cancellation invoice TEST-2026-12-07 shows as `Gesendet` / `Zugestellt` in test mode, while every other test-mode mail is `Unterdrückt (Test)`. That contradicts the banner "es werden keine echten E-Mails gesendet". It's the only mail counted under **Gesendet**. Shown to the maintainer, who decides whether to file it.

## Step 2 — implemented (2026-12-20)

base_sha: 4dd76050bf5373fc5294f2fe53fc25c321a6d1b2

Shop: ZIP mode (`composer build` at 4dd7605), HPOS on, de_DE, backend https://vorgio.app test mode (team is Kleinunternehmer / `vat_exempt`), webhooks through the maintainer's cloudflared tunnel. Browser: throwaway headless Playwright scripts (the Playwright MCP bridge's clicks never reached the checkout, see the interim section). No names, addresses or emails recorded.

| # | scenario | order | invoice | expected | seen | result |
|---|---|---|---|---|---|---|
| 1 | classic checkout, logged-in customer, 2× VORGIO-TEST-1 (19 %) | 15 | TEST-2026-12-02 | on-hold, invoice in test mode, mail in mail history, `invoice.sent` → per trigger (invoice sent → processing), invoice total = order total | on-hold 11:01:09 → processing 11:01:12 via `invoice.sent`; mail history: `Unterdrückt (Test)`. **Invoice total 39.98 € (net, tax 0, `vat_exempt`) vs order total 47.58 €** | 🔴 FAIL (amounts) |
| 2 | block checkout, guest | 16 | TEST-2026-12-03 | as 1 | on-hold → processing via `invoice.sent`; mail history: `Unterdrückt (Test)`. **Payment method shown with an empty label and empty description**; **invoice total 19.99 € vs order total 23.79 €** (same cause as 1) | 🔴 FAIL (label, amounts) |
| 3a | mark paid, trigger "invoice sent" | 15 | TEST-2026-12-02 | paid note, stays processing | note "…als bezahlt markiert", processing | pass |
| 3b | mark paid, trigger "invoice paid" | 17 | TEST-2026-12-04 | on-hold until paid, then processing | `invoice.sent` note only (on-hold), `invoice.paid` → processing 11:09:23 | pass (transaction id empty, see carry forward) |
| 4 | cancel the invoice in Vorgio (by the maintainer, trigger "invoice paid") | 19 | TEST-2026-12-05 (cancellation invoice TEST-2026-12-07) | order note + status cancelled (sdk-int-08) | `invoice.cancelled` via tunnel 11:15:43: note "Vorgio-Rechnung TEST-2026-12-05 wurde storniert. Status der Bestellung von In Wartestellung auf Storniert geändert."; status `cancelled` | pass |
| 5 | wrong token | 17 (1st attempt), 20 | none | customer notice, failed, no invoice | notice "Wir konnten Ihre Rechnung nicht ausstellen. …", order failed with note "… Unauthenticated (401)", no invoice for 17 (before retry) or 20 in Vorgio | pass |
| 6 | reload / retry of the same order | 17, 18 | TEST-2026-12-04, TEST-2026-12-06 | one invoice per order | 17: failed attempt + retry = 2 `wc-ajax=checkout` posts, same operation id, one invoice. 18: `process_payment(18)` re-fired → plugin log "Checkout succeeded" twice with the same invoice id; Vorgio lists one invoice for 18 | pass |
| 6b | double submit of the block checkout while the 1st request is in flight | 18 + 19 | TEST-2026-12-06 + TEST-2026-12-05 | — | WooCommerce's Store API created a second order (19), so the cart got two invoices, one per order | observation |

Final shop state matches the rows: 15/16/17 processing, 18 on-hold (trigger "invoice paid", unpaid), 19 cancelled, 20 failed (no `_vorgio_invoice_id`).

Reset for Step 3: `fulfilment_trigger` = `invoice_sent`, `debug_logging` = `no` (the form defaults; Step 2 had switched them to `invoice_paid` / `yes`), token checked equal to `.env` (by hash, not printed), base URL https://vorgio.app, HPOS on, de_DE.

### Changed
- `plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-…log.md` — scenario results 1–6 (this table and the interim section); no code changed in this step.
- `plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-…md` — Step 2 marker → 🔨 in progress.

### Fixed alongside
- none

### Carry forward
- bug · M · `src/Checkout/CheckoutHandler.php` — 🔴 scenario 1: on a Kleinunternehmer (`vat_exempt`) team Vorgio drops the 19 % the plugin sends, invoice 39.98 € for a 47.58 € order (and 19.99 € for each 23.79 € order 16–19); the plugin checks only its own payload total, never the returned invoice's `amount_total`, so a wrong invoice is issued silently — decision (refuse / note / gateway hint) for the triage
- bug · S · `src/Blocks/PaymentMethodType.php` `get_payment_method_data()` — 🔴 scenario 2: reads raw `woocommerce_vorgio_settings` without the form-field defaults; settings saved without `title`/`description` (e.g. by `bin/wp-env.sh gateway`) give the block checkout an empty label and description, the classic checkout falls back to the defaults — triage
- design · S · Store API double submit (6b) — a second block-checkout request while the first is in flight creates a second order and so a second invoice; the operation id is per order, so this is WooCommerce's behaviour, not a plugin retry — decide whether the plugin should guard per cart/session
- bug · S · `src/Webhook/WebhookController.php:381` — order 17 has an empty transaction id after `invoice.paid`: the payload does carry `number` (the paid note shows TEST-2026-12-04); `update_status('processing')` at :377 runs first, so `is_paid()` is already true and `payment_complete()` at :380–381 never runs (the `WC_Order` stub's `is_paid()` ignores the status, so the unit tests miss it) — set the transaction id independently of `is_paid()`, with a test (corrected in review)
- infra · S · "View in Vorgio" link missing on the order panel — production's invoice resource has no `url` field yet (vorgio-app main has it, not deployed); recheck after the deploy
- infra · S · orphan clean-up (`src/Checkout/OrphanReconciler.php`) untested against vorgio.app — already filed as `01a2930c-8354-7007-a7b2-46061bb98d8c`
- infra · S · vorgio-app (not the plugin): the cancellation invoice TEST-2026-12-07's mail shows `Gesendet` / `Zugestellt` in test mode while every other test mail is `Unterdrückt (Test)` — filed in vorgio-app as `01a29330-42ae-7295-83bc-99fa4bfed188`

### Verification
```
bin/wp-env.sh wp wc shop_order list --user=admin --fields=id,status,payment_method --per_page=20
→ 20 failed · 19 cancelled · 18 on-hold · 17 processing · 16 processing · 15 processing (all vorgio)
bin/wp-env.sh wp eval '…_vorgio_operation_id … _vorgio_invoice_id…'
→ 15–19 each one operation id + one invoice id; 20 operation id, no invoice id
composer stan → [OK] No errors
```
Order 19 notes (scenario 4): 11:15:43 "Vorgio-Rechnung TEST-2026-12-05 wurde storniert. Status der Bestellung von In Wartestellung auf Storniert geändert."
tree: 538ec1f971dbaeeb0a2348419186b1cf8e16f9d4

### Self-critique
- Scenario 4 ran on order 19, which exists only because of the block-checkout double submit (6b); it is a normal Vorgio order with its own invoice, so the cancel path is still proven.
- Scenario 3 used the API `mark-paid`, not the vorgio.app UI; the webhook is the same event either way.
- The shop's own WooCommerce mails fail ("E-Mail-Funktion konnte nicht instanziiert werden") because the Docker image has no MTA; unrelated to the plugin.
- Least sure: whether finding 1 is a plugin bug or a Vorgio product question (a Kleinunternehmer team selling with VAT is a misconfiguration on the shop side too); left to the triage.

### Pressure-test questions for the reviewer
1. Scenario 6: two `wc-ajax=checkout` posts for order 17 and the double "Checkout succeeded" for order 18 in the plugin log really reached the plugin, and Vorgio lists one invoice per order.
2. Scenario 4: the cancel note came from the `invoice.cancelled` webhook (note text from the plugin), not from a manual status change.
3. The shop is back at the fixture defaults Step 3 expects (`invoice_sent`, debug off, HPOS on, de_DE).

#### UI walkthrough — classic checkout, block checkout, order edit screen (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Pay by invoice (Vorgio)" radio, classic | gateway offered with settings text | WooCommerce checkout nonce | title + description shown | /kasse/ | pass |
| payment method, block checkout | gateway offered with settings text | Store API nonce | empty label, empty description | /kasse/ | 🔴 (finding 2) |
| "Bestellung aufgeben" | order + invoice, thank-you page | as above | order on-hold, invoice TEST-… | order-received page | pass |
| error notice on Vorgio failure | readable message, failed, no invoice | as above | "Wir konnten Ihre Rechnung nicht ausstellen. …" | /kasse/ | pass |
| reload / retry after submit | no second invoice | as above | one invoice per order | order-received page | pass (6b: double submit = second order) |
| "Vorgio-Rechnung" panel, invoice number | the order's invoice | — | "Nummer: TEST-…" | order edit (HPOS) | pass |
| "View in Vorgio" link | opens the invoice | — | not shown (no `url` from production) | — | carry forward |
| order notes sent / paid / cancelled | one note per webhook | — | one note each | order edit | pass |

Console: no errors.

## Step 2 — reviewed (2026-12-20)

Verdict: approve

### 🔴 Blocking
- none (scenarios 1 and 2 fail, but the step routes failing scenarios to the triage as 🔴 carry forwards, and the maintainer's decision of 2026-12-20 keeps them there; nothing for `/implement-step` to fix in a results-only step)

### Fixed in review
- `…log.md:236` — scenario 2 row omitted that its invoice is also short (19.99 € for a 23.79 € order, same `vat_exempt` cause as 1); result now `🔴 FAIL (label, amounts)` — read-back via `$client->invoices()->list()` + `wc_get_order()->get_total()` → 15: 3998 vs 47.58; 16–19: 1999 vs 23.79
- `…log.md:256` — scenario-1 carry forward now names orders 16–19 as affected too
- `…log.md:259` — transaction-id carry forward had the wrong cause: the payload does carry `number` (the paid note on order 17 shows TEST-2026-12-04); `update_status('processing')` at `WebhookController.php:377` makes `is_paid()` true, so `payment_complete()` at :380–381 never runs; the stub's `is_paid()` ignores the status, so unit tests miss it
- `…log.md:262` — storno-mail line now points at the filed vorgio-app issue `01a29330-42ae-7295-83bc-99fa4bfed188`

### Fixed alongside
- none (the transaction-id defect lives in `src/Webhook/WebhookController.php`, which this results-only step does not touch, and no later ⬜ step lists it under Files)

### Carry forward
- none beyond the implementer's lines (corrected above)

### Checked
Goal: result table 1–6 present, no names/addresses/emails · Verify run myself (tree MATCH, both fast): `wp wc shop_order list` → 20 failed · 19 cancelled · 18 on-hold · 15/16/17 processing, matching the rows; `wp eval …operation_id/invoice_id` → 15–19 one operation id + one invoice id each, 20 operation id only · `composer stan` → [OK] No errors · conventions Non-negotiables / Tests & hygiene / Static analysis: no code changed; "A wrong invoice is worse than none" is violated by the shipped plugin (carry forward 1, triage) · self-critique: claims confirmed (order 19 is a normal Vorgio order with its own invoice; MTA-less mail failures are WooCommerce's own notes) · walkthrough: short pass present and reads as evidence; full pass n/a

### Answers to the pressure-test questions
1. Yes. Access log (`docker compose logs wordpress`): `POST /?wc-ajax=checkout` at 11:06:03 (401 attempt, note on order 17) and 11:07:26 (retry, "Rechnung TEST-2026-12-04 ausgestellt"); plugin log `vorgio-for-woocommerce-2026-12-20-….log` has "Checkout succeeded" for order 18 at 11:08:41 and 11:09:04 with the same invoice id `01a29323-b8a0-7256-9972-83fa99f931c8` (`replayed:false` there means "no first-payload resend", not "no server replay"). Vorgio's invoice list (read via the plugin's own client) holds exactly one invoice per `wc_order_id` 15–19 and none for 20; TEST-2026-12-07 is the cancellation invoice.
2. Yes. `POST /wp-json/vorgio/v1/webhook` → 200 at 11:15:43; the order-19 note at the same second is the plugin's `'Vorgio invoice %s was cancelled.'` (`WebhookController.php:400`, de_DE "Vorgio-Rechnung %s wurde storniert.") combined with `update_status`, added by `system`, not a manual change.
3. Yes. `fulfilment_trigger=invoice_sent`, `debug_logging=no`, HPOS `yes`, locale `de_DE`. `api_base_url=https://vorgio.app`. Note: the settings array has no `title`/`description` keys (finding 2's cause persists for Step 3's block checkout).

## Step 2 — approved (2026-12-20)

snagio: ticked
