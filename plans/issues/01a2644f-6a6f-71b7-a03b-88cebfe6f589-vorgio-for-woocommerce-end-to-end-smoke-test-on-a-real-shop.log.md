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
