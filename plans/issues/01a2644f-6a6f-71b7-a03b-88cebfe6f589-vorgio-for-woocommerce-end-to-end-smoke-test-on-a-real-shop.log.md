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
commit: 4059c3d

## Step 3 — started (2026-12-20)

base_sha: 4059c3d80ee350c90186af1aa52bed2c768b9fd6
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 3 — implemented (2026-12-20)

base_sha: 4059c3d80ee350c90186af1aa52bed2c768b9fd6

Shop: ZIP mode (same `dist/vorgio-for-woocommerce-1.0.0.zip` as Step 2), backend https://vorgio.app test mode (team is Kleinunternehmer / `vat_exempt`), webhooks through the maintainer's cloudflared tunnel. Browser: throwaway headless Playwright scripts (as in Step 2). The logged-in customer's persistent cart was emptied before every logged-in run. No names, addresses or emails recorded (guest runs use the placeholder `guest@example.test`).

Fixture fix before the results counted: Step 2's "reset" had stored `fulfilment_trigger` = `invoice_sent`, but the option value is `invoice.sent` (`Gateway::TRIGGER_INVOICE_SENT`). Order 22 (first order of this step) therefore got the `invoice.sent` note without the status change and stays `on-hold`; the setting was corrected to `invoice.sent` right after, and orders 23–26 moved to processing as expected. Not a plugin defect (the select field cannot store that value), only a wrong fixture value.

| # | scenario | order | invoice | expected | seen | result |
|---|---|---|---|---|---|---|
| 7a | classic checkout, `customer`, 1× VORGIO-TEST-7 (7 %), HPOS on, de_DE | 22 | TEST-2026-12-08 | invoiced at 7 %, invoice total = order total | checkout shows "MwSt. 7 % €0,70", total €10,70; plugin's rate for the order `OrderTaxRate::forOrder(22)` = `7.0` (what `PayloadBuilder` sends as `tax_rate`); **Vorgio stored `tax_rate` 0, `vat_exempt` true, `amount_total` 1000 vs order 10.70** — same Kleinunternehmer cause as Step 2's scenario 1. Status on-hold (fixture value above) | 🔴 FAIL (amounts, Step 2 finding 1) |
| 7b | mixed cart VORGIO-TEST-1 (19 %) + VORGIO-TEST-7 (7 %), classic, `customer` | — | — | gateway hidden | payment list holds only WooCommerce's "Leider sind anscheinend keine Zahlungsarten verfügbar. …"; taxes "MwSt. 19 % €3,80 / MwSt. 7 % €0,70" | pass |
| 7b | mixed cart, block checkout, guest | — | — | gateway hidden | no payment radio; "Es sind keine Zahlungsarten verfügbar. …". Control: VORGIO-TEST-7 alone → radio `…-options-vorgio` present | pass |
| 8a | scenario 1 with HPOS off (classic, `customer`, 1× VORGIO-TEST-1) | 23 | TEST-2026-12-09 | as scenario 1 | `woocommerce_custom_orders_table_enabled` = `no` during the run, data store `WC_Order_Data_Store_CPT`; order 23 only in `wp_posts` (`shop_order`, no `wp_wc_orders` row until `hpos on` synced it); on-hold 11:33:57 → processing 11:34:00 via `invoice.sent`; panel "Vorgio-Rechnung / Nummer: TEST-2026-12-09" on `post.php?post=23&action=edit`; invoice total 1999 vs 23.79 (finding 1) | pass (amounts: finding 1) |
| 8b | scenario 2 with HPOS off (block, guest) | 24 | TEST-2026-12-10 | as scenario 2 | as 8a (posts table, on-hold 11:34:03 → processing 11:34:05, panel on `post.php?post=24&action=edit`); **empty label and description** (finding 2); invoice total 1999 vs 23.79 | 🔴 FAIL (label, amounts: findings 2 and 1) |
| 8c | scenario 1, HPOS on, en_US | 25 | TEST-2026-12-11 | gateway texts, notices, notes in English | "Pay by invoice" / "You will receive an invoice by email after placing the order. …" / "Place order"; notes "Vorgio invoice TEST-2026-12-11 issued and queued for delivery. Order status changed from Pending payment to On hold." and "Vorgio confirmed invoice TEST-2026-12-11 was sent. Order status changed from On hold to Processing."; panel "Vorgio invoice / Number: TEST-2026-12-11" | pass |
| 8d | scenario 2, HPOS on, en_US | 26 | TEST-2026-12-12 | as 8c | notes in English as 8c; empty block label/description (finding 2) | 🔴 FAIL (label: finding 2) |
| 8e | failure notice, en_US (wrong token, classic, `customer`) | 27 | none | English customer notice, failed, no invoice | "We could not issue your invoice. Please try again or contact us if the problem persists."; order failed, note "Vorgio checkout failed: Unauthenticated: Unauthenticated. (401) …", no `_vorgio_invoice_id`; token restored with `bin/wp-env.sh gateway` (checked equal to `.env` by hash) | pass |
| 9a | Plugins → "Deaktivieren" | — | — | settings kept | notice "Das Plugin wurde deaktiviert."; row `inactive`, actions "Aktivieren" / "Löschen"; `woocommerce_vorgio_settings` still stored | pass |
| 9b | Plugins → "Löschen" (confirm dialog "Möchtest du Vorgio for WooCommerce und die dazugehörigen Daten wirklich löschen?") | — | — | settings and files gone | "Vorgio for WooCommerce wurde erfolgreich gelöscht."; row gone; `woocommerce_vorgio_settings` does not exist; `wp-content/plugins/` holds akismet, hello.php, index.php, woocommerce only; `is-installed` exits 1. Order meta `_vorgio_*` stays on the orders (order data, by design). No scheduled actions in group `vorgio-for-woocommerce` before the delete | pass |

Final shop state: plugin deleted (Verify state), HPOS on, de_DE, customer cart empty. Orders: 22 on-hold, 23–26 processing, 27 failed. `bin/wp-env.sh up` reinstalls the ZIP from `.wp-env/` and writes the gateway from `.env` if the reviewer needs the plugin back after checking the Verify commands.

### Changed
- `README.md` — new "Smoke test before a release" subsection under "CI and releases" (ZIP mode, tunnel, test-mode token and webhook, `.env`, the nine scenarios as a checklist); "Before tagging" now points to it before the tag is pushed.
- `plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-…log.md` — results 7–9 (this table).
- `plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-…md` — Step 3 marker → 🔨 in progress.

### Fixed alongside
- none

### Carry forward
- bug · M · `src/Checkout/CheckoutHandler.php` — scenario 7a and 8a–8b confirm Step 2's finding 1: on the `vat_exempt` team Vorgio stores `tax_rate` 0 for the 7 % order too (1000 for a 10.70 order) — same triage item as Step 2, not a new one
- bug · S · `src/Blocks/PaymentMethodType.php` — 8b and 8d confirm Step 2's finding 2 (empty block label/description) with HPOS off and in English — same triage item
- debt · S · `uninstall.php:10` — deletes `vorgio_wc_db_version`, an option no code ever writes (grep: only this line); harmless, but the step's Verify and the plan name it as if it existed — drop the line or start writing the option when a schema version is needed — unrelated to this step's files
- design · S · `src/Webhook/WebhookController.php:342` — an unknown `fulfilment_trigger` value (here the fixture's `invoice_sent`) silently behaves like "invoice paid" for `invoice.sent` (note only, no status change); the settings form cannot store such a value, so low priority — unrelated

### Verification
```
bin/wp-env.sh wp option get woocommerce_vorgio_settings → Error: Could not get 'woocommerce_vorgio_settings' option. Does it exist?
bin/wp-env.sh wp option get vorgio_wc_db_version → Error: Could not get 'vorgio_wc_db_version' option. Does it exist?
bin/wp-env.sh wp plugin is-installed vorgio-for-woocommerce; echo $? → 1
composer stan → [OK] No errors
```
HPOS-off evidence: `wp option get woocommerce_custom_orders_table_enabled` → `no` (after `bin/wp-env.sh hpos off`, before orders 23/24); `wp db query` → 23/24 in `wp_posts` as `shop_order`, no `wp_wc_orders` rows; data store `WC_Order_Data_Store_CPT`.
UI walkthrough: deferred to the review's full pass (classic checkout, block checkout, order edit screen, gateway settings). Note: the plugin is deleted (scenario 9); run `bin/wp-env.sh up` first.
tree: 1b46fafae9528d5977c5e36dee727f6078a3de83

Gateway settings fields from `Gateway::init_form_fields()` for the review's full pass: `enabled`, `title`, `description`, `api_token`, `api_base_url`, `webhook_secret`, `fulfilment_trigger`, `order_status_after_trigger`, `default_language`, `sender_override`, `due_offset_days`, `tax_rate`, `email_subject_template`, `email_body_template`, `debug_logging`, plus "Save changes".

### Self-critique
- The 7 % rate is proven on the plugin's side by recomputing `OrderTaxRate::forOrder(22)` (= 7.0, the value `PayloadBuilder` puts into `tax_rate`), not by reading the request: debug logging was off. Vorgio's stored 0 % is the Kleinunternehmer override, as in Step 2.
- The English run was done with HPOS back on, not HPOS off + English combined; the plan lists them as two runs ("with HPOS off, then with the shop in English").
- Order 22 stays on-hold because of the wrong fixture value from Step 2; its 7 % check (the point of 7a) is unaffected. I did not re-trigger its webhook (would need the Vorgio UI).
- The console warning "An inline or unknown script accessed wc.wcBlocksData …" on the block checkout does not come from the plugin: `assets/js/blocks-checkout.js` never touches `wcBlocksData` (grep).
- README states the Kleinunternehmer caveat as a fact of Vorgio's behaviour; if the triage makes the plugin refuse such invoices, the sentence still holds.

### Pressure-test questions for the reviewer
1. HPOS-off: were orders 23/24 really written to the posts table (`wp_posts` rows, no `wp_wc_orders` rows before `hpos on`, `WC_Order_Data_Store_CPT`), and did the panel render on `post.php?post=<id>&action=edit`?
2. Scenario 9: after `bin/wp-env.sh up` reinstalls the ZIP, deactivate + delete again — do the Verify commands repeat (settings gone, `is-installed` exit 1)?
3. Scenario 7b: is the mixed cart hidden because of `Gateway::is_available()` → `OrderTaxRate::forCart()` returning null, and not because of another gateway condition (EUR, enabled, token)?
4. README checklist: does each of the nine items match what the plugin actually does (e.g. item 4 needs the "On invoice paid" trigger, since a processing order only gets a note)?

## Step 3 — reviewed (2026-12-20)

Verdict: rework

### 🔴 Blocking
- `src/Gateway.php:73-92` (security, pre-existing, found in the gateway-settings full pass) — the gateway settings page sends the stored API token and webhook secret to the browser: WooCommerce's default `generate_password_html()` renders them as `value="…"` of the password inputs. Proven without printing them: SHA-256 prefix of `#woocommerce_vorgio_api_token`'s value in the page (`93758d907052`, 62 chars) and of `#woocommerce_vorgio_webhook_secret` (`4631c846f3f3`, 64 chars) equal the hashes of the stored `woocommerce_vorgio_settings` values, and the token occurs in `document.documentElement.outerHTML`. Contradicts the non-negotiable "never … echoed or sent to the browser" and `readme.txt:35` ("The plugin never sends your Vorgio API token to the browser"), which ships to wordpress.org with the v1.0.0 tag of Step 4. Capability-gated (admin page only), but a secret in a response is never carried forward. "Fixed" looks like: override `generate_password_html()` for the two keys to render an empty value (placeholder "Stored — leave empty to keep"), and `validate_password_field()` / `process_admin_options()` to keep the stored value when the posted one is empty; Pest tests that the rendered HTML does not contain the stored value and that an empty submit keeps it. Not in this step's files and over the fixed-alongside budget for a docs-only step. Options: (a) fix it in this step's rework; (b) insert a step `3b` right after this one (Files: `src/Gateway.php`, `tests/Unit/GatewayTest.php`), before the tag.

### Fixed in review
- `README.md:99`, `README.md:137` — the token preset is named "Shop checkout (one-shot)" in the app (`../vorgio-app/resources/views/livewire/teams/api-tokens.blade.php:93`, de "Shop-Checkout (einmalig)") and in `readme.txt:55`; README said "Shop-Checkout" — docs only, no verify command applies

### Fixed alongside
- none

### Carry forward
- bug · S · `src/Blocks/PaymentMethodType.php:100` — root cause of Step 2's finding 2 (empty block label/description), already in the triage: `textSetting()` reads the raw option without the form-field default, so a shop whose settings were never saved through the settings page (here: `bin/wp-env.sh gateway` writes only `enabled`, `api_base_url`, `api_token`, `webhook_secret`) gets `''`; after a "Save changes" the block shows title and description (orders 29, see walkthrough). Fall back to `Gateway`'s form-field default — same triage item, adds the cause
- infra · S · `src/Admin/OrderAdmin.php:55` — against https://vorgio.app no order 23–29 got `_vorgio_invoice_url`, so the panel's "View in Vorgio →" link never shows; the local app sends `url` in `InvoiceResource` (`../vorgio-app/app/Http/Resources/InvoiceResource.php:27`, changed 2026-12-15), production apparently not yet — a deploy question for vorgio-app — unrelated

### Checked
Goal: results 7–9 in the log, README "Smoke test before a release" next to "Before tagging" (anchors `#smoke-test-before-a-release` and `#local-wordpress` resolve) · README claims checked against code: `bin/wp-env.sh` subcommands `reset`/`up`/`gateway`/`hpos on|off`/`lang en`, `VORGIO_WC_PLUGIN_ZIP`, `/classic-checkout/` fixture, webhook event names (`../vorgio-app/app/Livewire/Teams/Webhooks.php`), scenario 3/4 against `WebhookController::onInvoicePaid` / `onInvoiceCancelled` (`CANCELLABLE_STATUSES = ['on-hold','pending']`) · Verify (tree MATCH, and re-run by me after a second deactivate + delete through the Plugins screen): `woocommerce_vorgio_settings` and `vorgio_wc_db_version` "Does it exist?", `is-installed` exit=1, plugins dir `akismet,hello.php,index.php,woocommerce` · `composer stan` → `[OK] No errors` · conventions: Non-negotiables (one 🔴 above, pre-existing), Tests & hygiene (docs-only step, no test due), Static analysis · self-critique claims: 7 % via `OrderTaxRate::forOrder` accepted (debug log off); HPOS-off + English as two runs matches the plan wording; `wcBlocksData` warning confirmed as WooCommerce's (seen on the block checkout, plugin script never touches it) · walkthroughs: 4 surfaces, browser closed, shop left as logged (plugin deleted, HPOS on, de_DE); new orders 28 (classic, guest) and 29 (block, guest), both on-hold with test-mode invoices TEST-2026-12-13 / TEST-2026-12-14, because the review set "Fulfilment trigger" to "invoice.paid"

### Answers to the pressure-test questions
1. The posts-table origin of 23/24 can no longer be re-proven (`hpos on` synced them); I took the logged `wp db query` evidence. Independently: with `bin/wp-env.sh hpos off` (→ `HPOS: no`) `post.php?post=29&action=edit` ("Bestellung bearbeiten „Order – Dezember 20, 2026 @ 11:47 a.m.“") renders the panel "Vorgio-Rechnung | Nummer: TEST-2026-12-14"; HPOS switched back on afterwards (`HPOS: yes`).
2. Yes. After `bin/wp-env.sh up`: Plugins → "Vorgio for WooCommerce deaktivieren" → "Das Plugin wurde deaktiviert.", row `inactive is-uninstallable`, actions "Aktivieren" / "Löschen", settings still stored (title `Kauf auf Rechnung WT-s5v1c`); "Löschen" → confirm "Möchtest du Vorgio for WooCommerce und die dazugehörigen Daten wirklich löschen?" → "… erfolgreich gelöscht"; the three Verify commands repeat (above). A second reinstall for the settings discard check was removed with `wp plugin deactivate --uninstall`, same Verify result.
3. Yes. `Gateway::is_available()` (`src/Gateway.php:213-234`) checks enabled, token, parent, then currency and `OrderTaxRate::forCart() !== null`; the logged control (VORGIO-TEST-7 alone shows `…-options-vorgio` in the same session) holds enabled/token/EUR constant, so only `forCart` differs.
4. Yes, item by item: 1 matches `applyInvoiceSent` (status only with trigger `invoice.sent`); 2 matches (title/description, cf. the carry-forward); 3 matches `onInvoicePaid` (note only once processing/completed, otherwise status change + `payment_complete`) — confirmed live: with "invoice.paid" order 28 got "Vorgio hat den Versand der Rechnung TEST-2026-12-13 bestätigt." and stayed on-hold; 4 correctly requires "On invoice paid" (`CANCELLABLE_STATUSES` excludes processing); 5–9 match the logged runs and `uninstall.php`. README omits `vorgio_wc_db_version` in item 9, consistent with the implementer's carry-forward.

#### UI walkthrough — gateway settings (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| 15 fields of `init_form_fields()` (`enabled`, `title`, `description`, `api_token`, `api_base_url`, `webhook_secret`, `fulfilment_trigger`, `order_status_after_trigger`, `default_language`, `sender_override`, `due_offset_days`, `tax_rate`, `email_subject_template`, `email_body_template`, `debug_logging`) | all rendered | — | all 15 `woocommerce_vorgio_*` inputs present with the expected types (password for token/secret) | `…section=vorgio` | ✓ (but see 🔴: password values in the HTML) |
| "Änderungen speichern" | persists the fields | WT-s5v1c | title `Kauf auf Rechnung WT-s5v1c`, trigger `invoice.paid`, `due_offset_days` 21 after reload and in `woocommerce_vorgio_settings` | `…section=vorgio` | ✓ |
| title / trigger used as labelled | gateway uses them | WT-s5v1c | classic + block checkout label "Kauf auf Rechnung WT-s5v1c"; order 28 payment method title the same; `invoice.sent` → note only, order on-hold | — | ✓ |
| leave unsaved (admin menu "Dashboard") | change discarded | WT-p3d8n | `beforeunload` prompt (message ""); back on the page the title reads `Kauf auf Rechnung` (default), `title` not stored | `/wp-admin/` | ✓ |
| Plugins "Deaktivieren" / "Löschen" | settings removed on delete only | — | see answer 2 | `plugins.php?plugin_status=all&paged=1&s` | ✓ |

#### UI walkthrough — classic checkout (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| payment radio + label | saved title | — | `label[for=payment_method_vorgio]` = "Kauf auf Rechnung WT-s5v1c" | `/classic-checkout/` | ✓ |
| description box | saved description | — | "Sie erhalten nach Ihrer Bestellung eine Rechnung per E-Mail. …" | — | ✓ |
| leave to cart and back (WooCommerce core) | — | WT-c8n3j | order notes and billing fields empty: guest checkout fields are not kept by WooCommerce; no plugin state involved | `/cart/` | ✓ (core behaviour) |
| "Zahlungspflichtig bestellen" (guest) | order + invoice | — | order 28, 23.79, on-hold, invoice TEST-2026-12-13, notes "Vorgio-Rechnung TEST-2026-12-13 ausgestellt …" | `/checkout/order-received/28/?key=…` | ✓ |

#### UI walkthrough — block checkout (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| radio `radio-control-wc-payment-method-options-vorgio` + label | saved title | — | "Kauf auf Rechnung WT-s5v1c" (with a saved title; empty without, see carry-forward) | `/checkout/` | ✓ |
| accordion description | saved description | — | "Sie erhalten nach Ihrer Bestellung eine Rechnung per E-Mail. …" | — | ✓ |
| place order (guest) | order + invoice | — | order 29, on-hold, invoice TEST-2026-12-14 | `/checkout/order-received/29/?key=…` | ✓ |
| leaving the block checkout | — | — | no plugin-owned state on the surface; nonce not applicable | — | n/a |

#### UI walkthrough — order edit screen, "Vorgio invoice" panel (full pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| panel, invoiced order (HPOS) | invoice number | — | "Vorgio-Rechnung \| Nummer: TEST-2026-12-14" | `admin.php?page=wc-orders&action=edit&id=29` | ✓ |
| panel, failed order (HPOS) | the error | — | "Vorgio-Rechnung \| Bezahlvorgang fehlgeschlagen: \| Unauthenticated: Unauthenticated. (401)" | `…&id=27` | ✓ |
| panel, legacy screen (HPOS off) | same | — | "Vorgio-Rechnung \| Nummer: TEST-2026-12-14" | `post.php?post=29&action=edit` | ✓ |
| "View in Vorgio →" link | opens the invoice | — | not rendered: no `_vorgio_invoice_url` on orders 23–29 (see carry-forward) | — | to-verify |
Read-only panel: no class-1/2 exit, nonce not applicable.

Console: `log: JQMIGRATE: Migrate is installed, version 3.6.0` (×4) · `info: [WooCommerce] Dependency detection enabled. Warnings will be shown for scripts that access wc.* globals without proper dependencies.` · block checkout: `warning: [WooCommerce] An inline or unknown script accessed wc.wcBlocksData without proper dependency declaration. This script should declare "wc-blocks-data-store" as a dependency.`
Divergence: predicted an empty block label (Step 2 finding 2); with a title saved through "Änderungen speichern" the block checkout shows title and description — the defect only hits settings that were never saved through the form. Second: the password inputs carry the stored secrets (🔴).

## Decision (2026-12-20)

- **Step 3 🔴 (stored token and webhook secret in the settings page HTML):** option (a), fixed in this step's rework — the default `/work-issue --auto` passed to the rework subagent (a security finding is never carried forward; the reviewer offered (a) first). Both password fields render empty, an empty submit keeps the stored value, pinned by Pest tests.

## Step 3 — reworked (2026-12-20)

base_sha: 4059c3d80ee350c90186af1aa52bed2c768b9fd6

### Changed
- 🔴 `src/Gateway.php:73-92` (stored token / webhook secret in the settings page HTML) → `src/Gateway.php` — `generate_password_html()` renders both password fields with an empty `value` (stored value swapped out of `$this->settings` around WooCommerce's own markup, restored in `finally`); a stored secret shows the placeholder "Stored — leave empty to keep" instead. `validate_password_field()` keeps the stored value when the field is submitted empty (or whitespace), a new value replaces it. Both fields carry `autocomplete="new-password"` so a browser cannot autofill the admin's login password into the now-empty field and save it as the token.
- `tests/Unit/GatewayTest.php` — 4 tests (5 cases): stored token and secret not in the rendered HTML (`value=""`, placeholder shown, setting untouched afterwards); unset field without the placeholder; empty / whitespace submit keeps both stored values while another field saves; new values replace the stored ones (trimmed).
- `tests/Stubs/wp-rest.php` — `WC_Payment_Gateway` stub extended to mirror `WC_Settings_API` for these paths (`get_field_key`, `generate_text_html` with `value=esc_attr(get_option())`, `generate_password_html`, `validate_text_field`, `validate_password_field`, `process_admin_options` with the `validate_<key>` / `validate_<type>` / text dispatch, posted data from `$GLOBALS['vorgio_wc_test_post']`); `tests/Pest.php` resets that global.
- `languages/*` — new string translated in the de_DE .po ("Gespeichert — leer lassen, um es beizubehalten"), `bin/i18n.sh` regenerated .pot, de_DE_formal and .mo files (the other .po diff lines are shifted `src/Gateway.php:NN` references).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/TranslatorsCommentTest.php tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/PluginTest.php → Tests:    43 passed (94 assertions)
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
composer lint → "files":[]
composer stan → [OK] No errors
bin/wp-env.sh wp option get woocommerce_vorgio_settings → Error: Could not get 'woocommerce_vorgio_settings' option. Does it exist?
bin/wp-env.sh wp option get vorgio_wc_db_version → Error: Could not get 'vorgio_wc_db_version' option. Does it exist?
bin/wp-env.sh wp plugin is-installed vorgio-for-woocommerce; echo $? → 1
```
Real WooCommerce, `composer build` + `VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up` (gateway settings from `.env`), settings page fetched as admin with curl, secrets compared without printing them → stored before `93758d907052` (62) / `4631c846f3f3` (64) — the reviewer's hashes; token occurrences in the page 0, secret occurrences 0; both inputs `type=password`, `value` empty, placeholder "Gespeichert — leer lassen, um es beizubehalten", `autocomplete=new-password`; form re-posted as rendered (17 fields, nonce, empty token/secret) → success notice, stored after `93758d907052` (62) / `4631c846f3f3` (64), token occurrences in the saved page 0 · tree b8352b84f79dad659a196605c8389df2b41c429d
Shop restored afterwards with `bin/wp-env.sh wp plugin deactivate --uninstall vorgio-for-woocommerce` ("Uninstalled and deleted"), then the step's Verify above; HPOS `yes`, WPLANG `de_DE` as the review left it.
tree: b8352b84f79dad659a196605c8389df2b41c429d

### Self-critique
- Considered writing the input markup myself instead of swapping the setting around `parent::generate_password_html()`; rejected — it would duplicate WooCommerce's row markup (tooltip, description, custom attributes) and drift from it. The swap is restored in `finally` and pinned by the "setting untouched afterwards" assertion.
- Trade-off: with an empty submit meaning "keep", a merchant can no longer clear a stored token through the form (only replace it). Deleting the plugin removes it; I judged a "clear" checkbox out of scope for the 🔴. Reviewer may disagree.
- `autocomplete="new-password"` was not in the finding; added because the empty field is what makes browser autofill a real risk (an autofilled login password would silently replace the token on the next save).
- Least sure: the stub's `process_admin_options()` is a reduction of WooCommerce's (no `sanitize_callback`, no select/checkbox actions); the real path is covered by the curl round trip above.

### Pressure-test questions for the reviewer
1. Gateway settings page (full pass, as before): does the HTML of `…section=vorgio` still contain the stored token or secret anywhere (hash compare against `woocommerce_vorgio_settings`), and does "Änderungen speichern" with the fields left empty keep both? Needs `bin/wp-env.sh up` + `gateway` first — the shop is in the post-uninstall state.
2. Does entering a new token through the form replace the stored one, and is the checkout still offered afterwards (token check in `is_available()` / `PaymentMethodType::is_active()`)?

UI walkthrough: deferred to the review's full pass (gateway settings)

## Step 3 — reviewed (2026-12-20)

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
Re-review: the one 🔴 of the previous review (stored token / webhook secret in the settings page HTML) is fixed — `Gateway::generate_password_html()` swaps the stored value out of `$this->settings` around WooCommerce's markup (restored in `finally`), `validate_password_field()` keeps the stored value on an empty submit; matches WooCommerce's `get_field_value()` dispatch (`validate_<type>_field`, called before the key is overwritten, so `get_option()` still returns the stored value); signatures match `WC_Settings_API` · tests: `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/TranslatorsCommentTest.php tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/PluginTest.php` → 43 passed (94 assertions) · `composer lint` → `"files":[]` · `composer stan` → `[OK] No errors` · `bin/i18n.sh --check` → languages/ current · ZIP `dist/vorgio-for-woocommerce-1.0.0.zip` built after the last `src/Gateway.php` change and contains the override · step Verify (tree MATCH, re-run after my walkthrough's uninstall): both options `get` exit 1 ("does not exist"), `is-installed` exit 1 · curl round trip of the implementer quoted (logged, tree match) · conventions: Non-negotiables (Secrets/PII now holds for the settings page), Tests & hygiene (stub extended, not mocked around), Static analysis · self-critique: swap-around-parent accepted (no duplicated row markup, "setting untouched afterwards" pinned); "empty = keep, no way to clear through the form" accepted — no label promises clearing, the gateway can be disabled and the token revoked in Vorgio, deleting the plugin removes it; `autocomplete="new-password"` present in the real page; stub reduction of `process_admin_options()` backed by the live save below · walkthrough: gateway settings, re-walked for the rework (secret rows only; the other rows unchanged since the previous review's full pass), shop restored to the logged post-uninstall state (HPOS `yes`, de_DE)

### Answers to the pressure-test questions
1. No, and yes. After `VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up` + `gateway`: stored `93758d907052` (62) / `4631c846f3f3` (64); in the browser both inputs `type=password`, `value=""`, placeholder "Gespeichert — leer lassen, um es beizubehalten", `autocomplete=new-password`; saved with the secret fields empty and title `Kauf auf Rechnung WT-r7k2m` → "Deine Einstellungen wurden gespeichert.", title stored, hashes unchanged, occurrences of either stored value in the saved page's `outerHTML` 0 (grep on the stored value, not printed).
2. Yes. Typed `act_WT-x9q4z-dummy` into the token field and saved → stored token hash `4dcd71f94e20` (18) = hash of the typed value, secret hash unchanged, the new value not in the re-rendered page (placeholder shown); classic (`/classic-checkout/`) and block (`/checkout/`) checkout both still offer "Kauf auf Rechnung WT-r7k2m" (token check `trim(get_option('api_token')) !== ''` in `Gateway.php:273` / `PaymentMethodType.php:53`). The dummy token was removed with the plugin afterwards.

#### UI walkthrough — gateway settings (full pass, rework rows)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Vorgio-API-Token" / "Webhook-Secret" fields | password fields, secret not shown | — | `value=""`, placeholder "Gespeichert — leer lassen, um es beizubehalten", stored value 0× in page | `…section=vorgio` | ✓ |
| "Änderungen speichern", secret fields empty | persists the fields, keeps the secrets | WT-r7k2m | title stored; token/secret hashes unchanged | `…section=vorgio` | ✓ |
| "Änderungen speichern", new token typed | replaces the token | WT-x9q4z | stored token hash = typed value's hash; secret unchanged; checkout label still offered (classic + block) | `…section=vorgio` | ✓ |
| leave unsaved after typing a token (admin menu "Dashboard") | change discarded | WT-d4v8n | `beforeunload` prompt (message ""), accepted; stored token hash still `4dcd71f94e20` | `/wp-admin/index.php` | ✓ |
| other 13 fields, Plugins "Deaktivieren" / "Löschen" | as labelled | — | unchanged by the rework; previous review's full pass | — | ✓ (previous review) |

Console: 11 messages, 0 errors, 0 warnings (JQMIGRATE / WooCommerce dependency-detection info only)
Divergence: none — predicted: empty inputs with the placeholder, empty submit keeps both secrets, typed value replaces.

## Step 3 — approved (2026-12-20)

snagio: ticked
commit: 89f51a0

## Triage (2026-12-20)

Run before Step 4 (the tag), on the maintainer's choice "fix first, then tag" (2026-12-20): the fix step is inserted as Step 3b, so Step 4 tags only after it is approved.

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | bug · `src/Checkout/CheckoutHandler.php` — 🔴 scenarios 1, 7, 8: on a Kleinunternehmer (`vat_exempt`) team Vorgio drops the VAT; invoices 39.98 € / 19.99 € / 10.00 € for orders of 47.58 € / 23.79 € / 10.70 €; the plugin checks only its own payload total, never the returned invoice | Step 2 — implemented, Step 3 — implemented | fix | default: after the checkout compare the returned invoice's `amount_total` (and `vat_exempt`) with the order total; on a difference beyond rounding the invoice stands (it is already sent), the order stays `on-hold`, gets a private note with both totals and the hint (Kleinunternehmer team: WooCommerce taxes off and **Fallback tax rate** 0 %), and `Logger::warning`; README + `readme.txt` gain a "Kleinunternehmer" note · M |
| 2 | bug · `src/Blocks/PaymentMethodType.php:100` — 🔴 scenarios 2, 8: `textSetting()` reads the raw option without the form-field default; block checkout shows an empty label and description until the settings are saved once | Step 2 — implemented, Step 3 — reviewed | fix | fall back to `Gateway`'s form-field default, with a test · S |
| 3 | bug · `src/Webhook/WebhookController.php:377–381` — `invoice.paid` never stores the transaction id: `update_status('processing')` runs first, so `is_paid()` is true and `payment_complete()` is skipped; the `WC_Order` stub hides it | Step 2 — implemented (corrected in review) | fix | set the transaction id independently of `is_paid()`; make the stub's `is_paid()` follow the status, with a test · S |
| 4 | design · `src/Webhook/WebhookController.php:342` — an unknown `fulfilment_trigger` value silently behaves like "invoice paid" | Step 3 — implemented | fix | default: only `invoice.paid` means "on paid"; anything else falls back to the default `invoice.sent`, with a test · S |
| 5 | debt · `uninstall.php:10` — deletes `vorgio_wc_db_version`, which no code writes | Step 3 — implemented | fix | drop the line (and the option from the plan's Step 3 Verify wording) · S |
| 6 | infra · `tests/` — automated e2e suite for the nine smoke scenarios (Playwright against the Docker shop) | Plan cut scope | file | size: its own tooling and CI design, more than one step · L |

Already done / elsewhere: Step 3's two rows are duplicates of #1 and #2; orphan clean-up untested on vorgio.app and the missing "View in Vorgio" link (production sends no invoice `url` yet) both come with the vorgio.app deploy filed as `01a2930c-8354-7007-a7b2-46061bb98d8c`; the test-mode storno mail is vorgio-app's, filed as `01a29330-42ae-7295-83bc-99fa4bfed188`; 6b double submit not fixed — WooCommerce core behaviour (two orders, one invoice each is correct).
Planning signal: the plan put the tag inside the issue's last step, before the triage — a smoke test's fixes had no slot before the release; a release issue needs its fix window ahead of the tag step.

## Decision (2026-12-20)

- **Triage answer: fix everything.** The maintainer overruled `file` for #6: the automated e2e suite for the nine smoke scenarios is built in this issue too. Fixes #1–#5 become Step 3b, the e2e suite Step 3c, both before Step 4 (the tag).

## Step 3b — started (2026-12-20)

base_sha: 89f51a09c15ec3a3332afe5c8661a25777ff7bd3
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 3b — implemented (2026-12-20)

base_sha: 89f51a09c15ec3a3332afe5c8661a25777ff7bd3

### Changed
- `src/Checkout/CheckoutHandler.php` — #1: after a successful checkout, `returnedTotalMismatch()` compares the returned invoice's `amount_total` (integer cents, `InvoiceResource`) with the order total, with `totalMismatch()`'s tolerance (1 cent per position). On a difference: new meta `META_TOTAL_MISMATCH` (`_vorgio_total_mismatch` = invoice cents) is set **before** a takeover applies the sending; the order stays `on-hold`, gets a private note with both totals and the Kleinunternehmer hint (setting label via the existing `Fallback tax rate (%)` string), and `Logger::warning` logs ids/cents/`vat_exempt`. The invoice is never cancelled or changed, `handle()` still returns true (the placed order never fails). A matching answer deletes the meta. New `orderTotalCents()` shared with `totalMismatch()`.
- `src/Support/Logger.php` — new `warning()`, always logged (like `error()`), since it names something the merchant has to settle.
- `src/Webhook/WebhookController.php` — #1: `applyInvoiceSent()` leaves an order with `META_TOTAL_MISMATCH` on hold and appends "The order stays on hold because the invoice total differs from the order total." to the sent note (also for the takeover path). #4: only `Gateway::TRIGGER_INVOICE_PAID` means "on paid"; any other value, unknown or empty, moves the order like `invoice.sent`. #3: `onInvoicePaid()` sets the invoice number as transaction id before the status change when the order has none (an existing id is kept); `payment_complete()` fallback unchanged; an order already `processing`/`completed` still only gets the note.
- `src/Gateway.php` — `defaultTitle()` / `defaultDescription()` hold the two default texts, used by the form fields and the block type (one literal each).
- `src/Blocks/PaymentMethodType.php` — #2: `get_payment_method_data()` falls back to those defaults when the stored settings have no `title` / `description` (same as `WC_Settings_API::get_option()` for the classic checkout); a text saved empty stays empty, a non-scalar gives `''`.
- `uninstall.php` — #5: no longer deletes `vorgio_wc_db_version`.
- `tests/Stubs/wc-classes.php` — `WC_OrderStub::is_paid()` follows the status (`processing`/`completed`) like WooCommerce; `get/set_transaction_id()`; `payment_complete()` acts only from `on-hold`/`pending`/`failed`/`cancelled` and stores the transaction id only then (as WooCommerce).
- `tests/Unit/CheckoutHandlerTest.php` — 3 new tests (lower `amount_total` + `vat_exempt` → note, on-hold, meta saved, warning log with ids/cents only; matching / 1-cent total → nothing, stale meta cleared; takeover with a different total stays on-hold). Fixture of the first test fixed to the untaxed order's real total (`amount_total` 1000 instead of 1190). Two `is_paid() false` assertions on `completed`/`processing` orders became `get_date_paid()` null (their intent: the plugin never marked the order paid).
- `tests/Unit/WebhookControllerTest.php` — 4 new tests (transaction id on `invoice.paid` from on-hold/processing/completed; existing id kept; unknown trigger `invoice_sent` / `''` / `paid` moves on `invoice.sent`; mismatch order stays on-hold on `invoice.sent`). Same `is_paid()` → `get_date_paid()` change in two existing tests.
- `tests/Unit/BlocksPaymentMethodTypeTest.php` — missing texts → defaults (equal to the form-field defaults); saved empty / arrays → `''`.
- `tests/Unit/UninstallTest.php` — new: uninstall deletes the gateway settings and leaves `vorgio_wc_db_version` alone.
- `README.md` ("Tax rates: one rate per order"), `readme.txt` (FAQ "Which tax rates…" + 1.0.0 changelog), `CHANGELOG.md` (1.0.0 Fixed, kept in step with readme.txt) — Kleinunternehmer note and the four fixes.
- `languages/*` — two new strings, German (formal "Sie") via `bin/i18n.sh`.

### Fixed alongside
- none

### Carry forward
- design · S · `src/Webhook/WebhookController.php` `onInvoicePaid()` — an order with `META_TOTAL_MISMATCH` still moves to the configured status on `invoice.paid` (seen live: order 15 → processing). The plan holds only `invoice.sent` back; whether a paid lower invoice should move the order is the maintainer's call — decision
- debt · S · plan Step 3 Goal/Verify still name `vorgio_wc_db_version` (Triage row 5 says to drop it there too); left as is because it is the record of what Step 3 verified — unrelated
- infra · S · new notes seen live only in English (shop came up `en_US` after the reset); German strings checked by `bin/i18n.sh --check` only — not needed for this step

### Verification
```
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/UninstallTest.php tests/Unit/GatewayTest.php tests/Unit/TranslatorsCommentTest.php → Tests: 164 passed (637 assertions)
same files with src/ + uninstall.php stashed → Tests: 13 failed, 123 passed (every new test fails without the fix)
composer lint → "files":[]
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
composer stan → [OK] No errors
```
composer build → ==> Built …/dist/vorgio-for-woocommerce-1.0.0.zip · tree 750b9de4dbf42ce1a730aeafd4fbe32391cef789
bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh gateway → "Plugin: installed from the ZIP"; settings keys `enabled,api_base_url,api_token,webhook_secret` (no title/description/trigger), token and secret equal to `.env` by sha256, base URL https://vorgio.app; tunnel answers 400 (unsigned POST) · tree 750b9de4dbf42ce1a730aeafd4fbe32391cef789

Re-run against vorgio.app test mode (team `vat_exempt`), HPOS on, en_US, browser tier 2 (throwaway headless Playwright scripts from `../vorgio-app/node_modules/playwright`; Playwright MCP clicks do not reach the checkout, see Step 2), webhooks through the maintainer's tunnel. No customer data recorded.

| # | run | order | invoice | expected | seen | result |
|---|---|---|---|---|---|---|
| 1 | classic checkout, logged-in customer, 2× VORGIO-TEST-1 (19 %) | 15 | TEST-2026-12-15 | on-hold with the total note; `invoice.sent` does not move it | 13:52:46 on-hold + note "The Vorgio invoice total is 39.98 EUR, but the order total is 47.58 EUR. … Kleinunternehmer team: … "Fallback tax rate (%)" to 0."; `_vorgio_total_mismatch`=3998; 13:52:49 "Vorgio confirmed invoice TEST-2026-12-15 was sent. The order stays on hold because …", still on-hold | pass |
| 2 | block checkout, guest, 1× VORGIO-TEST-1 | 16 | TEST-2026-12-16 | default label + description; on-hold with note | label "Pay by invoice", description "You will receive an invoice by email after placing the order. …" (settings carry no title/description); on-hold, note 19.99 vs 23.79 EUR, `invoice.sent` → stays on-hold | pass |
| 3 | API `mark-paid` for order 15's invoice | 15 | TEST-2026-12-15 | transaction id = invoice number | 13:53:49 "Vorgio marked invoice TEST-2026-12-15 as paid. Order status changed from On hold to Processing."; `txn=TEST-2026-12-15` | pass |
| 3' | matching total (taxes off, `tax_rate` 0), block guest | 17 | TEST-2026-12-17 | no note; `invoice.sent` → processing; paid on processing order keeps status, stores txn | no total note, meta empty; 13:54:46 → Processing; `mark-paid` → note only, still processing, `txn=TEST-2026-12-17` | pass |

Shop left at the fixtures: taxes back on, `tax_rate` key removed again (keys `enabled,api_base_url,api_token,webhook_secret`), trigger default; orders 15 processing, 16 on-hold (mismatch), 17 processing.
tree: 750b9de4dbf42ce1a730aeafd4fbe32391cef789
UI walkthrough (block checkout): deferred to the review's full pass

### Self-critique
- Considered refusing the order on a returned mismatch (fail it): rejected, the plan says the invoice stands and a placed order must never fail; the invoice is already sent when the answer arrives.
- The hold marker lives in order meta and is never cleared by the merchant's own status change; it only matters for `invoice.sent`, which normally arrives once, so a merchant who settles by hand and moves the order is not overridden later. A resend of the invoice would add one more "stays on hold" note and still not move the order.
- `applyInvoiceSent()` joins the sent note and the hold sentence as two translated sentences; no placeholder crosses them, so word order holds in German.
- Stub change: `is_paid()` now follows the status, which turned four "never marked paid" assertions into `get_date_paid()` null — same intent, matches WooCommerce. `payment_complete()` in the stub does not move the status to processing (no test relies on it).
- Least sure: carry-forward 1 (should `invoice.paid` also hold a mismatch order?), and whether "Kleinunternehmer team" (German term in the English note) reads well to non-German merchants; it follows the triage wording.

### Pressure-test questions for the reviewer
1. #1 never cancels or changes an issued invoice, never returns false / fails a placed order, and the note and log carry amounts and ids only (no name, address, email).
2. Takeover path: the meta is set before `applyTakeover()` → `applyTakenOverInvoiceSent()`, so a replayed invoice with a different total does not move the order with trigger `invoice.sent` (test "holds a taken-over order …").
3. #3 does not move an order already `processing`/`completed` and keeps a transaction id the order already has; a repeated `invoice.paid` is still caught by the handled-event list.
4. #2: a title the merchant saved as empty stays empty (no default forced), matching the classic checkout.

#### UI walkthrough — order edit screen (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| order header "Payment via …" | transaction id of the paid invoice | — (read-only view) | open + reload: "Payment via Pay by invoice (TEST-2026-12-15). Paid on December 20, 2026 at 1:53 pm." | /wp-admin/admin.php?page=wc-orders&action=edit&id=15 | ✓ |
| order notes, order 16 | total note + held `invoice.sent` | — | open + reload: status `wc-on-hold`; notes "The Vorgio invoice total is 19.99 EUR, but the order total is 23.79 EUR. …" and "…was sent. The order stays on hold because …" | …&id=16 | ✓ |
| "Vorgio invoice" panel | invoice number | — | "Number: TEST-2026-12-15" / "TEST-2026-12-16" (no "View in Vorgio" link: production sends no `url` yet, known) | …&id=15, …&id=16 | ✓ |

Console: `log: JQMIGRATE: Migrate is installed, version 3.6.0` (×6), `error: Error: <text> attribute x: Expected length, "NaN".` and `… attribute y …` (×2 each, from the wp-admin dashboard SVG after login, before the order screens)
Divergence: the order header shows "Paid on …" for order 15 — WooCommerce sets the paid date itself on the move to processing; predicted only the transaction id.

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Pay by invoice" radio (settings without title/description) | default title + description | — (no free text of the plugin) | label "Pay by invoice", box "You will receive an invoice by email after placing the order. …"; only method listed | /classic-checkout/ | ✓ |
| "Place order" | order + invoice, thank-you page | — | order 15 on-hold with total note, then the thank-you page | /checkout/order-received/15/ | ✓ |

Console: [] (empty)
Divergence: none in behaviour; predicted the classic label already worked before the fix (it reads `get_option()` with defaults) — confirmed, the fix was block-only.

## Step 3b — reviewed (2026-12-20)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's three carry forwards stand as logged; nothing new)

### Checked
Goal #1–#5 against the diff (`CheckoutHandler.php:219` mismatch meta set before the takeover, note + `Logger::warning` at `:361`, `WebhookController.php:345` hold on `invoice.sent`, `:383` txn id before the status change, trigger check `=== TRIGGER_INVOICE_PAID`, `PaymentMethodType.php:108` `get_setting($key, $default)`, `uninstall.php` line dropped) · Verify, tree MATCH, fast ones re-run: `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php tests/Unit/BlocksPaymentMethodTypeTest.php tests/Unit/UninstallTest.php tests/Unit/GatewayTest.php tests/Unit/TranslatorsCommentTest.php` → 164 passed (637 assertions); `composer lint` → `"files":[]`; `bin/i18n.sh --check` → languages/ is current (0 untranslated, 0 fuzzy); slow ones (logged, tree match): `composer build` → built 1.0.0 ZIP, shop reset/up from the ZIP, scenario re-runs 1, 2, 3, 3' pass · `composer stan` → [OK] No errors (no baseline/ignore change in the diff) · conventions: Non-negotiables (amounts in cents, invoice never cancelled, note/log carry ids/cents/currency only, strings via `__()` with the text domain, German formal "Sie" in both .po), Framework correctness, Tests & hygiene (stub extended, not mocked around; API-shaped responses), Static analysis, UI / template rules · self-critique claims verified (stub `is_paid()`/`payment_complete()` now match WooCommerce; two sentences joined without a crossing placeholder) · pressure-test answers below · walkthrough: full pass on the block checkout below.

### Answers to the pressure-test questions
1. Confirmed. After a mismatch `handle()` still runs to `return true` (no branch returns false after the invoice id check); the test "keeps the invoice, holds the order…" asserts `$issued` true and `$history` count 1, so no cancel request goes out. The note holds two amounts, the currency and a setting label; the warning context is `order_id`, `invoice_id`, two cent values, `vat_exempt` — test pins the exact JSON. Live: order 19 note "The Vorgio invoice total is 19.99 EUR, but the order total is 23.79 EUR. …", no customer data.
2. Confirmed in code order: `update_meta_data(META_TOTAL_MISMATCH)` at `CheckoutHandler.php:219–224` runs before `applyTakeover()` → `applyTakenOverInvoiceSent()` → `applyInvoiceSent()`, which reads the meta first. Test "holds a taken-over order whose returned total differs…" passes (on-hold, note with the hold sentence).
3. Confirmed. `onInvoicePaid()` only adds the note for `processing`/`completed` (unchanged branch), sets the transaction id only when `get_transaction_id()` is empty (test "keeps a transaction id the order already has"), and a repeated delivery stops at the handled-event check (`WebhookController.php:177`/`:483`) before any handler runs. Test with `processing`/`completed` asserts the status stays.
4. Confirmed. `AbstractPaymentMethodType::get_setting()` returns `$default` only when the key is unset, so a saved `''` stays `''`; dataset "saved empty" pins it; a non-scalar gives `''` ("arrays").

#### UI walkthrough — block checkout (full pass)
Browser tier 2: throwaway headless Playwright script (`../vorgio-app/node_modules/playwright`), deleted after the run; Playwright MCP clicks do not reach the checkout (Step 2 of this issue). Probes on `/checkout/`: visibilityState `visible` + rAF `fired`; resize 1111 read back; pointerdown counter on a heading 0 → 1. Shop: the ZIP of tree 750b9de4dbf42ce1a730aeafd4fbe32391cef789, settings keys `api_base_url, api_token, enabled, webhook_secret` (no title/description), en_US, vorgio.app test mode (team `vat_exempt`). Inventory: email, country, first/last name, address 1/2, postcode, city, state, phone, payment radio "Pay by invoice" (only method), "Add a note to your order" + textarea, "Place Order"; exits: header "Cart" link, mini-cart "View cart", site title link, "Place Order". No "Return to cart" link is rendered in this theme.

| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| payment radio label + description | the gateway's title and description | — (no free text of the plugin) | label "Pay by invoice", description "You will receive an invoice by email after placing the order. Pay by bank transfer within the period stated on the invoice.", radio checked; `vorgio_data` keys `title, description, supports` only | /checkout/ | ✓ |
| header "Cart" link (leaves with unsaved input) | navigation; no promise to discard | WT-1de4e (street + order note) | back on /checkout/: address `"WT-1de4e Street 1"` kept, note checkbox checked, textarea `"note WT-1de4e"` | /cart/ | ✓ (WooCommerce keeps the draft in the session) |
| "View cart", site title | navigation | — | inventory only, same Store API session as "Cart" | to-verify | — |
| "Place Order" | order placed with the method and the note | WT-bb8d6 (order note) | Store API 200 `order_id` 19, status `on-hold`, `customer_note` "note WT-bb8d6"; order 19 `payment_method_title` "Pay by invoice", invoice TEST-2026-12-18, `_vorgio_total_mismatch`=1999, note "The Vorgio invoice total is 19.99 EUR, but the order total is 23.79 EUR. …", 14:02:14 "Vorgio confirmed invoice TEST-2026-12-18 was sent. The order stays on hold because …", still on-hold | /checkout/order-received/19/?key=… | ✓ |

Console: `log: JQMIGRATE: Migrate is installed, version 3.6.0` (×3), `info: [WooCommerce] Dependency detection enabled. Warnings will be shown for scripts that access wc.* globals without proper dependencies.` (×2), `warning: [WooCommerce] An inline or unknown script accessed wc.wcBlocksData without proper dependency declaration. This script should declare "wc-blocks-data-store" as a dependency.` (not the plugin's script: it never touches `wcBlocksData`, and it declares `wc-settings`; a `wc.wcSettings` warning in the probe run came from the probe's own `evaluate`)
Divergence: predicted the stored `payment_method_title` might be empty like the old block label, since the settings carry no title — it is "Pay by invoice" (WooCommerce takes it from `Gateway::get_title()`, which reads the form default). Also the first Place Order run timed out waiting for the redirect without creating an order (no order 18 exists; the click landed before the Store API debounce settled); a 2.5 s wait before the click fixed it — tooling, not the plugin.

## Step 3b — approved (2026-12-20)

snagio: ticked
commit: e649fd4

## Step 3c — started (2026-12-20)

base_sha: e649fd495af1202059e9b27407741b665f254d0f
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 3c — implemented (2026-12-20)

base_sha: e649fd495af1202059e9b27407741b665f254d0f

### Changed
- `tests/e2e/stub/server.mjs`: a Vorgio API stub with no dependencies. It serves `POST /api/v1/checkouts` (`data` envelope, InvoiceResource fields, Bearer 401 `Unauthenticated.`, Idempotency-Key replay and 409 `idempotency-key-conflict`), `GET /api/v1/invoices` (`metadata[wc_order_id]`) and `POST /api/v1/invoices/{id}/cancel` (Stornorechnung). It never sends a webhook on its own: control routes under `/__stub/` build `invoice.sent|paid|cancelled|reminder_sent` and sign them like DispatchWebhook (`t=<unix>,v1=hmac(t.body)`). It answers its own errors with 418, never 5xx, because the SDK would retry a 5xx.
- `tests/e2e/01-…09-*.spec.ts`: one spec per README smoke scenario. Each asserts the real outcome: order status, note texts, transaction id, `_vorgio_*` meta, the backend's invoice count and total, and its checkout requests (status, one Idempotency-Key, replay).
- `tests/e2e/00-webhook-signature.spec.ts` (stub only): no signature, another secret, the signature of another body and a timestamp 600 s old each get 400 and leave the order unchanged; the correctly signed body gets 200 and moves the order. This proves the stub's signing passes the real `Webhooks::constructEvent`.
- `tests/e2e/support/{wp,shop,backend,pages,fixtures}.ts`: WP-CLI through `bin/wp-env.sh` (PHP input base64-encoded; secrets only as env vars to `gateway`), order state read through the WC CRUD API, and a `Backend` with two implementations (stub, or vorgio.app via `E2E_TARGET=vorgio`, which reads `.env` without printing it and skips with a reason on a 403 for mark-paid or cancel). Page helpers: login by posting the wp-login form, classic and block checkout. An auto fixture resets the non-secret gateway defaults before each test and skips when Docker is missing.
- `tests/e2e/global-setup.ts` / `global-teardown.ts`: setup checks Docker (skip, not fail), ZIP mode and that the shop answers. It reinstalls the ZIP if an earlier run stopped in spec 9, then sets HPOS on, en_US and points the gateway at the backend. Teardown runs `bin/wp-env.sh gateway` with no overrides, so the shop is left on `.env`.
- `playwright.config.ts`: workers 1, retries 0, file order, `webServer` = stub (stub mode only). It makes up a random token and webhook secret per run, so the stub never sees a real one.
- `package.json` + `package-lock.json`: `@playwright/test` 1.66.1 and `@types/node` as dev dependencies; script `npm run test:e2e`.
- `bin/wp-env.sh`: in `gateway()`, a `VORGIO_WC_*` variable already set in the environment wins over `.env`. This is the stub's base-URL hook the plan allowed. Header comment updated.
- `.github/workflows/ci.yml`: new `e2e` job. It runs composer build, `VORGIO_WC_PLUGIN_ZIP=… bin/wp-env.sh up`, `npx playwright install --with-deps chromium` and `npm run test:e2e`, and uploads the report as `e2e-report` on failure. Timeout 30 min, no retries.
- `README.md`: an "End-to-end suite" section next to the checklist (stub default, what it changes in the shop, the env override, `E2E_TARGET=vorgio` never in CI). The CI paragraph names the e2e job.
- `.gitignore`: `/node_modules/`, `/test-results/`, `/playwright-report/`.

### Fixed alongside
- none

### Carry forward
- infra · S · `.github/workflows/ci.yml` `e2e` job — not proven on a runner. That needs a push, which the maintainer does; the job may need tuning there (host-gateway reachability of the stub on port 8099, WooCommerce download time) — over budget (needs a push)
- infra · S · `tests/e2e/support/backend.ts` `VorgioBackend` — `E2E_TARGET=vorgio` never ran (the maintainer's constraint: not against vorgio.app unless Verify requires it). Scenario 1 will fail there on the current Kleinunternehmer test team by design (the returned-total note), and cancel will skip until vorgio.app has `invoices:cancel` (`01a2930c-8354-7007-a7b2-46061bb98d8c`) — decision (maintainer runs it)
- design · S · Store API double submit (6b from Step 2) — not covered by a spec; it is WooCommerce behaviour that creates a second order — unrelated

### Verification
```
npx playwright test tests/e2e/00-webhook-signature.spec.ts … tests/e2e/09-deactivate-and-delete.spec.ts   (all 10 spec files, stub)
→ 13 passed (6.7m)
composer stan → [OK] No errors
composer lint → "files":[] (no PHP changed)
bash -n bin/wp-env.sh → ok
npx -p typescript@5 tsc --noEmit --strict --moduleResolution bundler playwright.config.ts tests/e2e/*.ts tests/e2e/support/*.ts → no errors (one-off; typescript is not a dependency)
```
npx playwright test <the 10 spec files> → 13 passed (6.7m) · tree f3a83f7d6f42146841ca6929b0840cd5f22ea314
Verify narrowed: the "suite" ran as its 10 spec files named one by one (the scoped-tests hook refuses `npm run test:e2e`). They are the whole suite, all new in this step.
CI job: not run. Proving it needs a pushed branch, which is left to the maintainer.
After the run: gateway base URL https://vorgio.app, token and secret hashes equal to `.env` (sha256 prefixes 93758d907052 / 4631c846f3f3, unchanged from before the step), trigger `invoice.sent`, en_US, HPOS on, plugin active (reinstalled from `.wp-env/plugin.zip` by spec 9). The stub's port 8099 is free and no browser is left open.
tree: f3a83f7d6f42146841ca6929b0840cd5f22ea314

### Self-critique
- The plan said the stub signs with `VORGIO_WC_WEBHOOK_SECRET`. I used a random `E2E_WEBHOOK_SECRET` per run, written into the shop through the same `gateway()` path, so the real vorgio.app secret from `.env` never reaches the stub or CI. The verification is the plugin's own, with no bypass (spec 00).
- In the stub, `invoice.sent` waits for the spec instead of following the checkout by itself. That makes the on-hold state assertable without a race. In vorgio mode the event comes by itself, so the specs check the "queued" note instead of the on-hold status.
- Debugged during the step: logging in by typing raced wp-login's focus script (fields cleared), so the helpers now post the form. The classic place-order matched a stale notice from the previous attempt, so old notice groups are removed before clicking. Node's keep-alive on the stub gave ECONNRESET, so the stub sends `connection: close`.
- Least sure: the CI job on a Linux runner (Docker reaching the host stub through `host-gateway`, `--with-deps` time), and that the stub's invoice arithmetic (net + round(net × rate)) matches the app for every case; it matches `OrderTaxRate::invoiceTotalCents`, which mirrors the app.
- Spec 9 deletes the plugin; afterAll and global-setup both reinstall it from the ZIP, so a run aborted in between heals on the next run.

### Pressure-test questions for the reviewer
1. Spec 00: does the stub really sign the exact bytes it posts? Can a delivery with an empty or foreign signature get anything but 400 from `WebhookController::handle`?
2. Do any secrets reach argv or logs? `patchGatewaySettings` (argv, base64) only ever gets the trigger and the dummy `act_e2e_wrong_token`; real values only go through `wpEnv(['gateway'], env)`, and `gateway()` prints only "set".
3. Do the specs assert outcomes, not page loads? Spec 06 checks the statuses [401, 201, 201 replayed] under one Idempotency-Key and exactly one invoice; spec 04 checks one Stornorechnung; spec 03 checks the transaction id.
4. Does the `gateway()` env-override change any existing workflow? A maintainer with `VORGIO_WC_*` exported in the shell now gets those values over `.env`; this is documented in the header and the README.

## Step 3c — reviewed (2026-12-20)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's three carry forwards stand: the CI `e2e` job is unproven until it runs on a pushed branch, `E2E_TARGET=vorgio` has never run, and the Store API double submit has no spec)

### Checked
Goal: one spec per README scenario 1–9 plus 00 (signature), a stub with no dependencies, `npm run test:e2e`, a README section, a CI job, and the `gateway()` env override, as Files allows · Verify: tree MATCH, so the 10 spec files are taken from the log (`13 passed (6.7m)`, logged, tree match). Verify narrowed: the slow suite was not rerun. `composer stan` → `[OK] No errors` (run here) · `bash -n bin/wp-env.sh` → ok · Conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis. No PHP changed, so no Pest test is due. · The stub's signing matches the plugin's real check. `server.mjs` `sign()` builds `t=<unix>,v1=hmac_sha256("<unix>.<body>")` and posts exactly the string it signed. That is the scheme `vendor/vorgio-app/vorgio-php/src/Webhooks.php::constructEvent` checks and `vorgio-app/app/Jobs/DispatchWebhook.php` uses for `Vorgio-Signature`. `WebhookController::handle` has no test bypass. · Stub shapes are a subset of `InvoiceResource` plus `{client_id, invoice, mail_event_id}` from `CreateCheckout`, wrapped in `data` · Secrets: none in the repo or CI. Playwright makes up a random token and secret per run, and they reach the shop only as env names (`docker compose run -e NAME`, no value in argv). argv carries only the dummy `act_e2e_wrong_token` and non-secret defaults. `wp()`/`wpEnv()` strip the `VORGIO_WC_*` variables, so the teardown's `gateway` reads `.env` alone. · Shop state after the review: base URL https://vorgio.app; token and secret sha256 prefixes equal `.env` (93758d907052 / 4631c846f3f3); port 8099 free · Self-critique claims checked against the code (random secret instead of the `.env` secret; on-demand `invoice.sent`; login by posted form; `connection: close`; spec 9 heals in afterAll and in global-setup) · Note, not a finding: the stub listens on 0.0.0.0, because the Linux runner reaches it through host-gateway. That exposes its `/__stub/*` control routes to the LAN while a run lasts. They can sign only with the run's random secret and only for the local test shop. · Walkthrough: none (step says none)

### Answers to the pressure-test questions
1. Yes. `sendEvent` and `/__stub/webhooks/raw` call `deliver(body, sign(body))` and `deliver(body, signature)` on the same string. An empty header parses to timestamp '' with no `v1`, so `parseSignatureHeader` and the `hash_equals` loop throw `VorgioSignatureException`, which `WebhookController::handle` returns as 400. A foreign secret, another body's signature and a stale timestamp throw the same way (mismatch or tolerance). Spec 00 asserts all four refusals and that the order stays unchanged.
2. No. `patchGatewaySettings` gets only `GATEWAY_DEFAULTS`, the `fulfilment_trigger` value and `WRONG_TOKEN`. `StubBackend.configureGateway` passes the random values in `env`. `bin/wp-env.sh wp()` forwards them as `-e NAME` without values, and `gateway()` prints only "set" or "MISSING". `VorgioBackend.readEnv` keeps the `.env` token in memory and puts it only in the Authorization header. Its error messages print the path with `{id}`, never the token.
3. Yes. Spec 06 asserts `[[401,false],[201,false],[201,true]]`, a single Idempotency-Key and exactly one invoice id. Spec 04 asserts one invoice with `cancels_invoice_id` equal to the original invoice, status cancelled and the note. Spec 03 asserts `transactionId === invoiceNumber`, in both trigger modes. Specs 01, 02 and 07 compare `amount_total` with the order total in cents, and 07 also checks the tax rate.
4. Only when a `VORGIO_WC_*` variable is exported in the maintainer's shell. Before this change `bin/wp-env.sh gateway` ignored such a variable, now it wins over `.env`. The script header and the README document this. No other subcommand changed: `wp()` already forwarded these names before.

## Step 3c — approved (2026-12-20)

snagio: ticked
commit: 8aa5a0f

## Decision (2026-12-20)

- **Step 4, part 1 only:** the maintainer allows pushing `main` and watching CI (the new `e2e` job included). The tag `v1.0.0` is **not** approved yet: Step 4 stops before `git tag` and returns `NEEDS DECISION:` with the CI result, so the maintainer can still wait for the vorgio.app deploy `01a2930c-8354-7007-a7b2-46061bb98d8c`.

## Step 4 — started (2026-12-20)

base_sha: 8aa5a0f1388f56dcebe0d46c5a58014b5d5068b8
mode: fresh
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.log.md
dirty: plans/issues/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md

## Step 4 — progress (2026-12-20)

Part 1 done, stopped before the tag (Decision: no tag without the maintainer's go-ahead).

- Version check (release.yml logic, TAG=v1.0.0) → tag=1.0.0 header=1.0.0 VORGIO_WC_VERSION=1.0.0 stable_tag=1.0.0
- `CHANGELOG.md` — 1.0.0 dated 2026-12-20 (was 2026-12-17); readme.txt carries no date. Re-date if the tag lands on another day.
- `bin/i18n.sh --check` → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
- `composer stan` → [OK] No errors
- commit: bc7b4d1, pushed to origin/main
- CI https://github.com/vorgio-app/vorgio-for-woocommerce/actions/runs/50646231622 → success (End-to-end (stub), Translations, PHPStan, Pest 8.2/8.3/8.4/8.5, Build plugin ZIP, Code style: all success)
- tree: 3ac6a372bcf3607074ee3966f09699a719db9f5e
- No tag created or pushed; no GitHub release.

## Decision (2026-12-20)

- **Go-ahead for the tag (2026-12-20):** after CI run https://github.com/vorgio-app/vorgio-for-woocommerce/actions/runs/50646231622 went green on `bc7b4d1`, the maintainer answered "Tag now": create and push `v1.0.0`, let `release.yml` attach the ZIP, and prove that ZIP on a reset shop. The maintainer accepts tagging before the vorgio.app deploy `01a2930c-8354-7007-a7b2-46061bb98d8c`.

## Step 4 — implemented (2026-12-20)

base_sha: 8aa5a0f1388f56dcebe0d46c5a58014b5d5068b8

### Changed
- `CHANGELOG.md` — 1.0.0 entry dated 2026-12-20, the tag day (commit bc7b4d1, pushed before the tag; see `progress`)
- tag `v1.0.0` → bc7b4d11cc1059c7000f5a9d3b136a9c7e9f3a2d, pushed on the maintainer's go-ahead ("Tag now"). Pre-checks: origin/main = bc7b4d1 = headSha of green CI run https://github.com/vorgio-app/vorgio-for-woocommerce/actions/runs/50646231622; no local/remote tag v1.0.0 and no release before tagging.
- GitHub release https://github.com/vorgio-app/vorgio-for-woocommerce/releases/tag/v1.0.0 (not draft, not prerelease), created by release.yml
- Local shop left reset, in ZIP mode with the release ZIP, gateway back on vorgio.app from `.env` (`bin/wp-env.sh gateway` → base URL https://vorgio.app, token set, webhook secret set)

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
gh run watch 50647290313 --exit-status → all steps ✓ (Check tag matches the plugin version, Test, Build, Attach plugin ZIP to GitHub Release); conclusion success — https://github.com/vorgio-app/vorgio-for-woocommerce/actions/runs/50647290313
gh release view v1.0.0 --json assets → vorgio-for-woocommerce-1.0.0.zip (379916 bytes)
gh release download v1.0.0 -p '*.zip' -D .cache/release → sha256 2680842ab95d54df66554c816ec6bd92238f5a0a68c7d79da055e6eb4de9835e
bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=.cache/release/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up → Plugin: installed from the ZIP (ZIP mode until 'bin/wp-env.sh reset')
bin/wp-env.sh wp plugin list --name=vorgio-for-woocommerce --fields=status,version → active	1.0.0
composer stan → [OK] No errors
```
tree: 3ac6a372bcf3607074ee3966f09699a719db9f5e

### Self-critique
- The tag points at exactly the commit CI tested (bc7b4d1); release.yml re-ran its own version check and tests on it.
- The clean-shop proof covers install + activate only; checkout flows on the release ZIP were not re-run (the same code passed scenarios 1–9 and the e2e job).
- Still open outside this repo: vorgio.app deploy 01a2930c-8354-7007-a7b2-46061bb98d8c (invoices:cancel, invoice URL) — orphan clean-up untested and "View in Vorgio" link hidden until it lands; the maintainer accepted tagging before it.

### Pressure-test questions for the reviewer
1. Does `git rev-parse v1.0.0^{commit}` equal the headSha of CI run 50646231622 (bc7b4d1)?
2. Is the release asset the only one and named exactly `vorgio-for-woocommerce-1.0.0.zip`?

## Step 4 — reviewed (2026-12-20)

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
Goal: version 1.0.0 in all three places (plugin header `Version: 1.0.0`, `VORGIO_WC_VERSION`, readme `Stable tag: 1.0.0`); `CHANGELOG.md` `## [1.0.0] - 2026-12-20` = tag day; `readme.txt` changelog carries no date, so no change needed there · diff limited to `CHANGELOG.md` date + plan marker · `bin/i18n.sh --check` re-run → languages/ is current, de_DE complete (0 untranslated, 0 fuzzy) · `composer stan` re-run → [OK] No errors · tag/release checks read-only: `git rev-parse v1.0.0^{commit}` = origin/main = HEAD = bc7b4d11cc1059c7000f5a9d3b136a9c7e9f3a2d, `git ls-remote --tags origin v1.0.0` same sha; release run 50647290313 headBranch v1.0.0, conclusion success; release not draft, not prerelease · slow steps (release download, `bin/wp-env.sh reset`/`up` from the ZIP) taken from the log (logged, tree match); local cross-checks: `shasum -a 256 .cache/release/vorgio-for-woocommerce-1.0.0.zip` matches the logged 2680842a…835e, `wp plugin list` → active 1.0.0, gateway `api_base_url` https://vorgio.app with token and webhook secret set (values not printed) · Review hardest: go-ahead ("Tag now") recorded before the tag; triage fix steps 3b and 3c are done in the index, no fix step open when the tag was asked for · self-critique: install/activate-only proof on the release ZIP is what the step asks; open vorgio.app deploy 01a2930c-8354-7007-a7b2-46061bb98d8c is outside this repo and was accepted by the maintainer · walkthrough n/a (`none`)

### Answers to the pressure-test questions
1. Yes. `git rev-parse v1.0.0^{commit}` → bc7b4d11cc1059c7000f5a9d3b136a9c7e9f3a2d; `gh run view 50646231622 --json headSha,conclusion` → headSha bc7b4d11cc1059c7000f5a9d3b136a9c7e9f3a2d, success. The remote tag points at the same sha.
2. Yes. `gh release view v1.0.0 --json assets` → exactly one asset, `vorgio-for-woocommerce-1.0.0.zip`, 379916 bytes.

## Step 4 — approved (2026-12-20)

snagio: ticked
commit: 34ce86a

## Browser test (2026-12-20)

- **Result:** BLOCKED — release ZIP v1.0.0 passes TC-1–4 and TC-6–9 on the reset shop against vorgio.app test mode; TC-5 (cancel in Vorgio) needs the vorgio.app UI
- **Guide:** plans/issues/browser-tests/01a2644f-6a6f-71b7-a03b-88cebfe6f589-vorgio-for-woocommerce-end-to-end-smoke-test-on-a-real-shop.md
- **Base URL / roles:** http://localhost:8080 · guest, customer, admin
- **AC source:** plan + snapshot 2026-12-20
- **Tested by:** Claude (Playwright MCP) for TC-1–TC-5; throwaway headless Playwright scripts (tier 2) for TC-6–TC-9 after the MCP's clicks stopped reaching the checkout and login

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | release lists the ZIP; installs and activates | PASS | one asset `vorgio-for-woocommerce-1.0.0.zip` (379916 bytes); Plugins row active, Version 1.0.0; shop ZIP sha256 = release ZIP |
| TC-2 | scenario 1, classic, logged-in, HPOS on, English | PASS | order 16 on-hold, one invoice TEST-2026-12-19, panel "Number: TEST-2026-12-19", mismatch note (19.99 vs 23.79 EUR) and "…was sent. The order stays on hold…" via the tunnel; mail history not checked (vorgio.app UI) |
| TC-3 | scenario 2, block, guest; default label | PASS | "Pay by invoice" + default description with no stored title/description; order 17 on-hold, one invoice TEST-2026-12-20 |
| TC-4 | scenario 3, paid → order paid | PASS | `mark-paid` → "Vorgio marked invoice TEST-2026-12-19 as paid. … On hold to Processing."; transaction id TEST-2026-12-19, paid date set |
| TC-5 | scenario 4, cancel in Vorgio | BLOCKED | needs the vorgio.app UI: token lacks `invoices:cancel` (01a2930c-8354-7007-a7b2-46061bb98d8c); passed on the source ZIP in Step 2 |
| TC-6 | scenarios 5 + 6, wrong token; retry | PASS | wrong token via settings form → notice "We could not issue your invoice. …", orders 18/19 failed with 401 note, no invoice; token restored, retry on the same page → order 19, one invoice TEST-2026-12-21 |
| TC-7 | scenario 7, 7 % product; mixed cart | PASS | order 20: rate 7.0 sent, invoice TEST-2026-12-22 (1000 cents, mismatch note); mixed cart: no Vorgio option on classic or block checkout |
| TC-8 | scenario 8, HPOS off, German | PASS | order 21 on `post.php?post=21`, panel "Vorgio-Rechnung / Nummer: TEST-2026-12-23", plugin notes German; checkout label is the stored English title from TC-6's save |
| TC-9 | scenario 9, deactivate + delete | PASS | deactivate keeps settings; "Löschen" + confirm → "…erfolgreich gelöscht.", settings absent, files gone; release ZIP reinstalled (`bin/wp-env.sh up`) |

Shop left: release ZIP active (1.0.0), HPOS on, en_US, gateway on https://vorgio.app from `.env` (token and secret set, not printed). Tunnel untouched.

### Carry forward
- observation · `tests/e2e/support/backend.ts` `VorgioBackend.event()` — vorgio.app now answers `POST /api/v1/invoices/{id}/mark-paid` without an `Idempotency-Key` header with 400 "Idempotency-Key header is required for POST requests." (seen in TC-4, passed with the header); the e2e suite's vorgio target sends none, so its paid/cancel scenarios would throw instead of run against vorgio.app (the stub target is unaffected) (guide TC-4)

## Full suite (2026-12-20)

- **Result:** GREEN — reported by the maintainer (`composer test`)

## vorgio.app invoices:cancel — token swap and orphan clean-up (from 01a2930c-8354-7007-a7b2-46061bb98d8c) (2026-12-21)

- vorgio.app is deployed with `invoices:cancel` (vorgio-app issue `01a2930c-8354-7007-a7b2-46061bb98d8c`); the Shop-Checkout preset ticks `checkouts:write`, `invoices:read`, `invoices:mark-paid`, `invoices:cancel`, `webhooks:manage`. `POST /api/v1/invoices/{id}/cancel` answers 201 (Storno), 403 without the ability.
- Smoke-test token replaced: `.env` and the local shop's gateway (`bin/wp-env.sh gateway`) now carry "WooCommerce smoke test (local, cancel 2)", minted with the preset (sha256 prefix `3e76d6c33ae0`; value never printed). The old "WooCommerce smoke test (local)" is revoked. So TC-5 (cancel in Vorgio) is no longer blocked by the token.
- Orphan clean-up checked once against vorgio.app test mode (WP-CLI simulation): order 15 → invoice `TEST-2026-12-26`; lost answer simulated (invoice meta removed, payload meta set, status `failed`), `OrphanReconciler::run(15)` → `TEST-2026-12-26` cancelled, order note written, id in `_vorgio_cancelled_invoice_ids`.
- **Defect exposed:** the same run also cancelled `TEST-2026-12-02` and `TEST-2026-12-15`, **paid** invoices of earlier smoke-test orders that also had WooCommerce order id 15 (the shop had been reset since). `src/Checkout/OrphanReconciler.php` `orphanedInvoices()` (lines 230–250) matches only `metadata.wc_order_id` + `metadata.source`; order ids repeat after a shop reset and collide when two shops share one Vorgio team, and paid invoices are not excluded. In live mode this would Storno a paid invoice of another order. Fix: also match the operation id or a shop id, and skip paid invoices. Carried forward from the vorgio-app issue as bug · M.
