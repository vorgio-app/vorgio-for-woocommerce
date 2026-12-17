# Work log — 01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci

- **Issue:** `01a2644f-6a52-7144-be3c-933d8546f4b7`

## Issue snapshot (2026-12-17)

- **Id:** `01a2644f-6a52-7144-be3c-933d8546f4b7`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** vorgio-for-woocommerce: release hygiene for 1.0.0 (LICENSE, CI, PHPStan, German translation, readme.txt, changelog)

## Today
`~/workspace/vorgio-for-woocommerce` has no `LICENSE` file (the header says GPL-2.0-or-later and `build/build.sh` tries to copy it), no `.github/workflows`, `composer stan` reports 46 errors (WordPress / WooCommerce symbols unknown), `languages/` is empty although every string goes through `__()` and German shops are the target, there is no changelog file, and the header says "Tested up to: 6.7", "WC tested up to: 9.5", version 0.1.0.

## Instead
- `LICENSE` with the GPL-2.0 text.
- `.github/workflows/ci.yml`: PHP 8.2–8.5 matrix, `composer test`, `composer stan`, `composer lint`, and `composer build` on one version with the ZIP as artifact. `release.yml`: on tag `v*` build and attach `vorgio-for-woocommerce-<version>.zip` to the GitHub release (model: `~/workspace/vorgio-js/.github/workflows/release.yml`).
- PHPStan green with `php-stubs/wordpress-stubs` and `php-stubs/woocommerce-stubs` (dev dependencies; adding them is approved by this issue).
- `languages/vorgio-for-woocommerce.pot` and a complete `de_DE` translation (`.po` + `.mo`), formal "Sie". `de_DE_formal` uses the same file.
- `readme.txt` for wordpress.org: German-aware short description, tags (max 5) from `woocommerce, invoice, e-rechnung, xrechnung, zugferd`, FAQ "Is this buy-now-pay-later with a payment guarantee? No, …", an "External services" section naming vorgio.app, what data is sent and links to `https://vorgio.app/agb` and the privacy page (wordpress.org requires this), Screenshots section, changelog.
- `CHANGELOG.md`; version `1.0.0` in the header, `VORGIO_WC_VERSION` and `Stable tag`; "Tested up to" / "WC tested up to" set to the versions current at release time and actually tested.
- `uninstall.php` removes the option `woocommerce_vorgio_settings` (check what it does today).

## Why
wordpress.org review rejects plugins without license, service disclosure or with stale headers; without CI the scoped build breaks unnoticed.

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`

## Acceptance criteria
- [ ] CI green on `main` for all three checks and the build.
- [ ] `composer stan` reports 0 errors without a baseline.
- [ ] The built ZIP contains `LICENSE`, `languages/*.mo`, `readme.txt`; the official "Plugin Check" plugin reports no errors against it (run in the smoke-test shop, external ref `sdk-int-11`).
- [ ] Blocked until the issues with external refs `sdk-int-04` to `sdk-int-09` are done (strings and versions settle there).

## Decision (2026-12-17)

**State found while planning.** `composer stan` already reports 0 errors without a baseline: the stubs came in `2f7eb18`. `uninstall.php` already deletes the settings and the db-version option. `sdk-int-04` to `sdk-int-09` are no longer open, so the blocker is cleared. `sdk-int-14` (multi-rate) is open but is not a blocker. The block script carries no strings of its own, so no JS translations (`wp_set_script_translations`) are needed.

**D1 — wp-cli.phar, not `wp-cli/i18n-command` via composer.** The issue approves only the two stub packages as new dev dependencies. `i18n-command` would pull all of `wp-cli/wp-cli` into require-dev. Plain `xgettext` misses the plugin-header strings and WP's keyword set. The phar is the standard tool and is fetched on demand. It costs a network fetch in CI, which is cheap.

**D2 — `de_DE_formal` as a generated copy.** WordPress loads `<domain>-de_DE_formal.mo` for that locale and does not fall back to `de_DE`. The issue wants one translation in formal "Sie", so the script copies the pair rather than keeping two sources.

**D3 — explicit `load_plugin_textdomain` on `init`.** Translations for directory-hosted plugins normally come from translate.wordpress.org into `WP_LANG_DIR`. Until those exist, and for ZIP installs, only the bundled `.mo` helps, and it loads only via this call. Loading on `init` avoids the WP 6.7 too-early notice.

**D4/D6 — versions and Plugin Check from the local Docker shop.** The smoke-test shop belongs to `sdk-int-11`, which comes after this issue. The local `bin/wp-env.sh` shop runs the same built ZIP (`VORGIO_WC_PLUGIN_SRC`), so the acceptance criterion can be proven here and re-confirmed there. Plugin Check runs last, so readme and translation are final when it runs.

**D5 — strict build.** `cp … LICENSE 2>/dev/null … || true` hid the missing LICENSE. A missing required file now fails the build, so the CI build job guards the artefact.

**D7 — links.** `vorgio-app/routes` defines `/agb`, `/datenschutz`, `/privacy` and `/impressum`. The German pages are used because German shops are the target.

**Step cut.** Version bump, LICENSE, strict build and both workflows share Step 1: one Verify (build + ZIP listing + actionlint) proves them. Plugin Check is its own last step because its findings, especially in bundled vendor code, are unknown in size.

## Mode (2026-12-17)

- **Mode:** auto

## Step 1 — started (2026-12-17)

base_sha: 3f9fd94a43e2121213c1573ea22681984910a7a2
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 1 — implemented (2026-12-17)

base_sha: 3f9fd94a43e2121213c1573ea22681984910a7a2

### Changed
- `LICENSE` — new; verbatim GPL-2.0 text from https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt (sha256 edaef632cbb643e4e7a221717a6c441a4c1a7c918e6e4d56debc3d8739b233f6).
- `vorgio-for-woocommerce.php` — header `Version` and `VORGIO_WC_VERSION` → `1.0.0` ("Tested up to" stays for Step 3, per D4).
- `readme.txt` — `Stable tag: 1.0.0` only.
- `build/build.sh` — `REQUIRED_FILES` list (plugin file, `uninstall.php`, `readme.txt`, `LICENSE`): fails before scoping when one is missing, copies them without `|| true`, and after zipping checks `unzip -Z1` lists each under `vorgio-for-woocommerce/`. The `VERSION` grep now tolerates no match (`|| true`) so the new "Could not read the Version header" message is reachable instead of a silent `set -e` exit.
- `.github/workflows/ci.yml` — new; jobs `test` (Pest matrix 8.2/8.3/8.4/8.5, `fail-fast: false`), `stan`, `lint` (`--using-cache=no`), `build` (8.2, uploads `dist/vorgio-for-woocommerce-*.zip`, `if-no-files-found: error`); `permissions: contents: read`.
- `.github/workflows/release.yml` — new; `on: push: tags: v*` only. Checks tag (minus `v`) equals header `Version`, `VORGIO_WC_VERSION` and `Stable tag`, else `::error::` + exit 1; then `composer test`, `composer build`, `softprops/action-gh-release@v3` with the exact `dist/vorgio-for-woocommerce-<version>.zip`, `fail_on_unmatched_files: true`. Never creates a tag.
- `composer.json` / `composer.lock` — **not in the step's Files list, needed for its goal:** the lock had been resolved on PHP 8.5 and contained dev packages requiring `>=8.4` / `^8.3` (symfony/event-dispatcher, options-resolver, process, stopwatch, string 8.x; fidry/filesystem 1.3), so `composer install` would fail in the 8.2 and 8.3 matrix jobs and in the 8.2 stan/lint/build/release jobs. Added `config.platform.php: 8.2.0` (the plugin's floor) and re-resolved only those packages (`composer update --with-all-dependencies <those>`) → symfony 7.4.x, fidry/filesystem 1.2.3. Checked with `php:8.2-cli` + `composer check-platform-reqs --lock` → all `success`.

### Fixed alongside
- `composer.lock` — bundled production dep guzzlehttp/guzzle 7.18.0 has high advisory PKSA-m2sm-vwsc-j9wy / GHSA-jxpx-53gf-mvvw (proxy header used as HTTP proxy on CLI app servers; affects <7.19.1). Security, so not carried forward: `composer update guzzlehttp/guzzle --with-dependencies` → guzzle 7.19.1, psr7 2.13.8 — lock only, 0 lines of production code — `composer audit` → "No security vulnerability advisories found." (before: 1 advisory). Scoped build + `ScoperConfigTest` / `SdkFactoryTest` green on it.

### Carry forward
- none

### Verification
```
composer build && unzip -l dist/vorgio-for-woocommerce-1.0.0.zip | grep -E 'vorgio-for-woocommerce/(LICENSE|readme.txt)$'
→ ==> Checking ZIP contents / ==> Built …/dist/vorgio-for-woocommerce-1.0.0.zip
→     17984  12-17-2026 11:57   vorgio-for-woocommerce/LICENSE
→      9332  12-17-2026 11:57   vorgio-for-woocommerce/readme.txt
mv LICENSE /tmp/L && ! composer build; mv /tmp/L LICENSE
→ Required file missing: LICENSE / Script build/build.sh handling the build event returned with error code 1 (negated exit 0)
mv readme.txt /tmp/R && ! composer build; mv /tmp/R readme.txt   (extra)
→ Required file missing: readme.txt (negated exit 0)
docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:latest → no output, exit 0
release.yml tag check, run block executed locally with TAG=v1.0.0 → tag=1.0.0 header=1.0.0 VORGIO_WC_VERSION=1.0.0 stable_tag=1.0.0, version=1.0.0 written to GITHUB_OUTPUT
release.yml tag check with TAG=v1.0.1 → ::error::Tag v1.0.1 does not match the plugin version (header 1.0.0, VORGIO_WC_VERSION 1.0.0, Stable tag 1.0.0). exit=1
docker run php:8.2-cli … composer check-platform-reqs --lock → every requirement "success" (php 8.2.36)
composer audit → No security vulnerability advisories found.
vendor/bin/pest tests/Unit/PayloadBuilderTest.php tests/Unit/ScoperConfigTest.php tests/Unit/SdkFactoryTest.php → Tests: 33 passed (78 assertions)
composer lint → "files":[] (clean)
composer stan → [OK] No errors
```
tree: 83c4b566272556baacab3132751704d9fec43c43

### Self-critique
- The composer.json platform pin + partial lock re-resolve goes beyond the listed Files. Alternative was `composer update` per matrix version in CI (no lock) — rejected: non-reproducible CI and the 8.2 build/release jobs would still need a floor-compatible lock. Only the offending dev packages were moved; Pest/PHPUnit/PHP-CS-Fixer/PHPStan versions are unchanged.
- PHP 8.5 is not `continue-on-error`: the suite already runs locally on PHP 8.5.6, so the plan's 8.5 risk did not materialise; the real risk was the floor, handled above.
- Release is published (not draft), following the `vorgio-js` model and the AC; the maintainer's tag push is the go-ahead. If a draft is preferred, add `draft: true`.
- Action majors follow `vorgio-js` (`actions/checkout@v7`, `upload-artifact@v7`, `softprops/action-gh-release@v3`); actionlint accepts them. No composer cache, to keep the workflows simple.
- Least sure: whether CI actually goes green on GitHub (not runnable here — AC "CI green on main" is confirmed only after a push). `composer build` on the runner relies on preinstalled `zip`/`unzip` on ubuntu-latest.
- Release job runs `composer test` but not stan/lint (CI on main covers those before a tag).

### Pressure-test questions for the reviewer
1. Does `release.yml` refuse any tag whose version differs from the header, `VORGIO_WC_VERSION` or `Stable tag` (e.g. `v1.0.1` vs `1.0.0`, `v1.0.0-rc1`), and can it fire on anything but a pushed `v*` tag?
2. Is the lock installable on PHP 8.2 for every job (`composer install` in ci.yml/release.yml), and does the platform pin change any production (bundled) package other than guzzle/psr7?
3. Does `build.sh` really fail (non-zero, before or after zipping) for a missing `LICENSE` / `readme.txt`, also under macOS bash 3.2 with `set -u` and the array?

## Step 1 — reviewed (2026-12-17)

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
Goal: LICENSE (sha256 edaef632cbb643e4e7a221717a6c441a4c1a7c918e6e4d56debc3d8739b233f6, GPL-2.0 June 1991 text), header `Version` / `VORGIO_WC_VERSION` / `Stable tag` = 1.0.0, strict build, ci.yml matrix 8.2–8.5 + stan + lint + build artifact, release.yml on `v*` tags only · Verify (tree MATCH): `composer build && unzip -l …1.0.0.zip | grep …` → LICENSE, readme.txt (plus uninstall.php, plugin file) listed, "==> Checking ZIP contents" passes; `mv LICENSE … && ! composer build` → "Required file missing: LICENSE", error code 1; actionlint → no findings (logged, tree match) · `vendor/bin/pest tests/Unit/PayloadBuilderTest.php tests/Unit/ScoperConfigTest.php tests/Unit/SdkFactoryTest.php` → 33 passed (78 assertions) · `composer audit` → no advisories · `composer validate` → valid · static analysis `composer stan` → [OK] No errors · `composer lint` → files [] · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · self-critique claims verified (composer.json/lock outside Files but required for the goal — accepted as in-scope, only dev packages plus the guzzle/psr7 security bump move) · walkthrough n/a (none).

### Answers to the pressure-test questions
1. Yes. `on: push: tags: ['v*']` is the only trigger (no branches, no workflow_dispatch, no PR), and nothing in the job creates a tag. The check compares `${TAG#v}` by exact string equality against header, constant and Stable tag, each extracted with an anchored `x.y.z` regex, so `v1.0.1` vs 1.0.0 fails (logged run, exit 1) and `v1.0.0-rc1` → `1.0.0-rc1` ≠ `1.0.0` fails too. An empty extraction also fails the equality. The ZIP path uses the checked version and `fail_on_unmatched_files: true`.
2. Yes. Every package in the lock's `packages` section requires php ≤ 8.2 (guzzle/promises/psr7, psr/*, getallheaders, symfony/deprecation-contracts >=8.1, polyfill-php80, vorgio-php ^8.2); the platform pin moved only dev packages (symfony 8.x → 7.4.x, fidry/filesystem 1.3.0 → 1.2.3, one 7.4.26 → 7.4.27). The only production changes are guzzle 7.18.0 → 7.19.1 and psr7 2.13.7 → 2.13.8, the advisory fix; scoped build and Scoper/SdkFactory tests green on it. The implementer's `check-platform-reqs --lock` on php:8.2-cli is logged as success.
3. Yes. `composer build` runs `build/build.sh` via `#!/usr/bin/env bash`, which here is GNU bash 3.2.57; with LICENSE moved away it printed "Required file missing: LICENSE" and composer reported error code 1, before scoping. `"${REQUIRED_FILES[@]}"` on a non-empty array is safe under `set -u` in 3.2, and the here-string (`<<<`) is supported. After zipping, `unzip -Z1` + `grep -qxF` checks each file under `vorgio-for-woocommerce/`. The `|| true` on the VERSION grep only makes the explicit empty-version error reachable.

## Step 1 — approved (2026-12-17)

snagio: ticked
commit: 974ffa9

## Step 2 — started (2026-12-17)

base_sha: 974ffa9d70c027859cdc81fb95f69284b2d27470
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 2 — implemented (2026-12-17)

base_sha: 974ffa9d70c027859cdc81fb95f69284b2d27470

### Changed
- `src/Plugin.php` — `boot()` hooks `loadTextDomain()` on `init`: `load_plugin_textdomain('vorgio-for-woocommerce', false, dirname(plugin_basename(VORGIO_WC_PLUGIN_FILE)).'/languages')` (D3). In WP 7.2 this only registers the path; the JIT loader still prefers WP_LANG_DIR (checked in `class-wp-textdomain-registry.php` of the Docker shop).
- `bin/i18n.sh` (new) — D1/D2: uses `wp` on PATH only when it is exactly WP-CLI 3.0.1, else fetches the pinned phar into `.cache/` and verifies its sha512. Default run: make-pot → update-po → de_DE_formal copy (Language header rewritten, guarded) → make-mo; it replaces .pot/.po only when more than the date lines changed, so a run without string changes leaves `languages/` byte-identical (checked). `--check` writes nothing and fails on: stale .pot (ignoring POT-Creation-Date/PO-Revision-Date), .po not in sync with the .pot, de_DE_formal not the generated copy, a .mo not compiled from its .po, and (PHP parser) untranslated, fuzzy or placeholder-changing entries (placeholders compared by position + type, so `%s` → `%1$s` is allowed, a dropped `%s` is not).
- `languages/` (new) — `vorgio-for-woocommerce.pot` (91 strings incl. plugin header), `-de_DE.po/.mo` in formal "Sie", `-de_DE_formal.po/.mo` generated. Terms follow the Vorgio app's `lang/de.json` ("Signing-Secret", "Vorlage"). Brand name "Vorgio for WooCommerce" and URLs kept as is.
- `src/Checkout/CheckoutHandler.php`, `src/Webhook/WebhookController.php` — `/* translators: */` comments for the 5 placeholder strings make-pot warned about (rate limit, checkout failed, issued %s, confirmed %s, paid %s); the three ternaries were split over lines so the comment directly precedes `__()` (wp-cli did not attach it otherwise). No behaviour change.
- `build/build.sh` — `REQUIRED_TRANSLATIONS` (de_DE + de_DE_formal `.mo`) checked in the source tree and in the finished ZIP, like `REQUIRED_FILES` (D5); the `languages/` copy is no longer optional.
- `.github/workflows/ci.yml` — new `i18n` job (PHP 8.2, no composer install) running `bin/i18n.sh --check`.
- `.gitignore` — `/.cache/`.
- `tests/Stubs/wp-functions.php` — stubs `load_plugin_textdomain` (records `{domain, path}`) and `plugin_basename`; `__()` records every text in `$GLOBALS['vorgio_wc_test_translated']`, `esc_html__`/`esc_attr__` now go through it. `tests/Pest.php` resets both globals.
- `tests/Unit/PluginTest.php` (new) — textdomain loaded only once `init` fires, from `vorgio-for-woocommerce/languages`; `boot()` (plugins_loaded) translates nothing.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/PluginTest.php → Tests: 2 passed (3 assertions)
vendor/bin/pest tests/Unit/PluginTest.php tests/Unit/GatewayTest.php tests/Unit/OrderAdminTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php → Tests: 138 passed (581 assertions)   (stub change: the files that call __()/esc_html__)
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
msgfmt --statistics -o /dev/null languages/vorgio-for-woocommerce-de_DE.po → 91 translated messages.
msgfmt -c --statistics -o /dev/null languages/vorgio-for-woocommerce-de_DE_formal.po → 91 translated messages.  (php-format check passes too)
composer build && unzip -l dist/vorgio-for-woocommerce-1.0.0.zip | grep -c 'languages/.*\.mo$' → 2
build/build.sh with de_DE_formal.mo moved away → Required file missing: languages/vorgio-for-woocommerce-de_DE_formal.mo, exit 1 (file restored)
bin/i18n.sh --check negative test (temporarily: "Versand" without %s, empty "Rabatt", fuzzy "Fee", renamed msgid in .pot) → reported placeholders differ / untranslated / fuzzy / .pot stale / .po not in sync, exit 1 (files restored)
composer lint → "files":[]
composer stan → [OK] No errors
```
UI walkthrough: deferred to the review's full pass (gateway settings). Docker volumes exist but the stack is down (`docker compose ps` empty); WordPress 7.2 / WooCommerce 11.3.2 in the volume.
tree: 77d9ebb51a4bc81c7da3d48ed724663bc6932d52

### Self-critique
- The .pot keeps `#: file:line` references, so the CI check fails whenever a line with a string moves (per plan: "stale .pot, ignoring POT-Creation-Date"). Considered `--no-location` / ignoring `#:` lines; rejected to stay with the plan and keep references for translators. The fix is always `bin/i18n.sh`.
- Pinning WP-CLI 3.0.1 (and ignoring a `wp` of another version) is a slight reading of D1 "wp from PATH": a different wp-cli could emit a differently formatted .pot/.mo and make `--check` flip-flop.
- Too-early notice: nothing translates during `plugins_loaded` (tested). WooCommerce 11.3.2 `WC::init()` (init priority 0) builds no gateways, so `Gateway::__construct()` runs after our textdomain path is set. Not proven in a browser yet; the review's walkthrough checks `debug.log`.
- Translation choices to look at: "Kunde" for the fallback customer name (it goes onto the invoice), "Abgeschlossen" for wc-completed (WooCommerce's own German may say "Fertiggestellt"), "Webhook-Secret"/"Signing-Secret" following the app's wording, email body "Guten Tag {customer_name}, … Mit freundlichen Grüßen".
- Stored settings (title, description, email subject/body) keep their saved English values; only defaults of unsaved fields show in German.

### Pressure-test questions for the reviewer
1. With site language Deutsch (Sie), does every gateway settings label, description and select option show in German, and does `debug.log` stay free of `_load_textdomain_just_in_time` notices for `vorgio-for-woocommerce` on the settings page, checkout and a webhook delivery?
2. Does `bin/i18n.sh --check` pass on a clean Linux checkout (CI: GNU sed/diff, fresh phar download, make-pot file order identical to macOS)?
3. Are all `%s`/`%1$s` placeholders and `{order_number}`/`{site_name}`/`{customer_name}` tokens intact in every msgstr (the check covers printf placeholders only, not the `{…}` tokens)?
4. Do longer German strings (e.g. "Bezahlvorgang mit Vorgio fehlgeschlagen: …", the fallback tax rate description) still fit the settings page and order notes?

## Step 2 — reviewed (2026-12-17)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- design · S · `vorgio-for-woocommerce.php:66` — the "requires WooCommerce" and "Composer dependencies are missing" admin notices stay English on a German site: the textdomain path is only registered by `Plugin::boot()`, which never runs on those two branches, and WP's JIT loader looks only in WP_LANG_DIR — why not now (decision: register the textdomain in the bootstrap vs. accept it until wordpress.org language packs exist; conventions put hooks in `Plugin::boot()`)

### Checked
Goal and every part of it in the diff (init hook, i18n.sh make/--check, .pot with header strings, de_DE + generated de_DE_formal, build.sh REQUIRED_TRANSLATIONS in tree and ZIP, ci.yml i18n job, .gitignore) · ran `vendor/bin/pest tests/Unit/PluginTest.php` → 2 passed (3 assertions); `bin/i18n.sh --check` → current, 0 untranslated, 0 fuzzy; `msgfmt -c --statistics` de_DE → 91 translated messages; `composer build … | grep -c` → 2 (logged, tree match) · `composer stan` → [OK] No errors; `composer lint` → files [] · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis, UI / template rules · self-critique claims verified (no `__()` during plugins_loaded — test + walkthrough; WC 11.3.2 builds the gateway after init — no notice on settings page, checkout, webhook) · all 91 msgstr read: formal "Sie" throughout, printf placeholders and `{order_number}`/`{site_name}`/`{customer_name}` tokens intact · assets/js has no wp.i18n strings, so no JSON translations needed · walkthrough full pass (Playwright MCP, tier 1)

### Answers to the pressure-test questions
1. Yes. With `de_DE_formal` active (core pack installed via `wp language core install de_DE_formal --activate`), the section heading, method description, all 15 field labels, all 13 help tips and all 6 select options rendered German (read from the DOM). `debug.log` stayed at 44 lines through the settings page (3 loads + save), `/classic-checkout/` (200), `/checkout/` (302, empty cart) and a webhook POST (503 with the German body "Das Webhook-Secret ist nicht eingerichtet."); its only `_load_textdomain_just_in_time` line is from 15-Dec-2026 for the `woocommerce` domain.
2. Not provable locally (macOS). The script uses only portable constructs (`sed` with a BRE and literal `\\n`, `grep -qxF`, `diff`/`cmp`, `sha512sum` with `shasum` fallback, bash process substitution) and a pinned phar, so .pot/.mo bytes come from the same generator; the first CI run is the proof.
3. Yes, checked by reading every msgstr: all `%s`/`%d`/`%1$s…%3$s` present with the same numbering, and the `{…}` tokens in the subject, the two placeholder help texts and the email body are unchanged.
4. Settings page: the longest help tip (fallback tax rate) is a tooltip, labels fit the `th` column without breaking the layout. Order notes were not driven in the browser (needs the local app); they are free-text notes with no width limit.

#### UI walkthrough — gateway settings (full pass)
Tier: Playwright MCP (headless). Probes: navigate+read ✓, rendering `visible`/`fired` ✓, scroll 500 → 500 ✓, click (login submit navigated) ✓. Site language de_DE_formal (no WooCommerce language pack, so WooCommerce's own chrome stays English).

| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Return to payments" (← back link) | leaves without saving | WT-b41e9 | beforeunload dialog, accepted; reopened: Sender name override `""` — discarded | /wp-admin/admin.php?page=wc-settings&tab=checkout | ✓ |
| "Save changes" | persists all fields | WT-5c7d2 | after reload: Sender name override `WT-5c7d2`; API token still a password field | /wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio | ✓ (restored to `""` via wp-cli) |
| Aktivieren / Deaktivieren, Debug-Protokoll | checkbox labels | — | "Kauf auf Rechnung (Vorgio) aktivieren", "API-Anfragen und Webhook-Zustellungen im WooCommerce-Protokoll aufzeichnen." | — | ✓ |
| Titel, Beschreibung | defaults translated, stored value kept | — | labels German; stored values stay "Pay by invoice" / English description, as the plan's Risks say | — | ✓ |
| Vorgio-API-Token, Webhook-Secret | password fields | — | `type=password`, German labels and tips | — | ✓ |
| Auslöser für den Versand, Status nach dem Auslöser, Standardsprache der Rechnung | select options | — | "Bei Rechnungsversand (…)" / "Bei Zahlungseingang (…)"; "In Bearbeitung" / "Abgeschlossen"; "Deutsch" / "Englisch" | — | ✓ |
| Vorgio-Basis-URL, Abweichender Absendername, Zahlungsziel (Tage), Ersatz-Steuersatz (%) | inputs | — | German labels and tooltips | — | ✓ |
| E-Mail-Betreff, E-Mail-Text | templates with placeholders | — | tips "Verfügbare Platzhalter: {order_number}, {site_name}(, {customer_name})." intact; stored English templates unchanged | — | ✓ |

Console: `[LOG] JQMIGRATE: Migrate is installed, version 3.6.0` (×6) · `[VERBOSE] [DOM] Multiple forms should be contained in their own form elements; …` (×4) · `[WARNING] List with items prop is deprecated is deprecated and will be removed in version 9.0.0. …` — 0 errors
Divergence: setting `WPLANG` to `de_DE_formal` via `wp option update` was silently refused ("unchanged") until the core language pack was installed — predicted a plain option switch. The beforeunload "unsaved changes" dialog on the back link was also not in the source (WooCommerce's own).

## Step 2 — approved (2026-12-17)

snagio: ticked
commit: 83493ef

## Step 3 — started (2026-12-17)

base_sha: 83493ef25f22491092920e4ec934657d0e81cd55
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 3 — implemented (2026-12-17)

base_sha: 83493ef25f22491092920e4ec934657d0e81cd55

### Changed
- `readme.txt` — short description (149 chars) naming "Kauf auf Rechnung" and German/English invoices; tags `woocommerce, invoice, e-rechnung, xrechnung, zugferd`; `Tested up to: 7.2` plus `WC requires at least: 8.0` / `WC tested up to: 11.3` (D4: `wp core version` 7.2, `wp core check-update` "latest", WooCommerce 11.3.2 with no update); BNPL FAQ (no credit check, no purchase of the invoice, no advance payment or guarantee, risk stays with the merchant); `== External services ==` with both call sites and their exact data, plus `https://vorgio.app/agb` and `https://vorgio.app/datenschutz` (D7); `== Screenshots ==` with 4 captions; `= 1.0.0 =` changelog folding in "Unreleased" plus the German translation (Step 2) and the tested versions; `== Upgrade Notice ==` for 1.0.0; the odd "wp-config.php-equivalent storage" sentence rewritten.
- `CHANGELOG.md` — new, Keep a Changelog 1.1.0: empty `[Unreleased]`, `[1.0.0] - 2026-12-17` (Added / Changed / Fixed, same entries as readme.txt), `[0.1.0]`.
- `vorgio-for-woocommerce.php` — `WC tested up to: 9.5` → `11.3`; `Tested up to` line **removed** from the header: Plugin Check raised `ERROR plugin_header_tested_up_to_not_allowed` ("must be declared only in the readme file") with it set to 7.2. This deviates from the plan's "the header Tested up to … match"; the Verify line's "no errors" wins, and nothing else in the repo reads that header.

### Fixed alongside
- none

### Carry forward
- infra · S · `CHANGELOG.md:11` — the 1.0.0 date is today (2026-12-17); whoever tags (`sdk-int-12`) must set it to the real release date — not now: tagging is out of scope.
- infra · S · `readme.txt:44` — the four screenshot captions need `assets/screenshot-1..4.png` in the wordpress.org SVN `assets/` folder at submission (`sdk-int-12`) — not now: plan says images are supplied at submission.

### Verification
```
composer build → ==> Built /Users/michaelbecker/workspace/vorgio/vorgio-for-woocommerce/dist/vorgio-for-woocommerce-1.0.0.zip
bin/wp-env.sh wp plugin check vorgio-for-woocommerce --checks=plugin_readme,plugin_header_fields → Success: Checks complete. No errors found.
  (first run, before removing the header line: ERROR plugin_header_tested_up_to_not_allowed)
composer lint → {"files":[], …}  (clean)
composer stan → [OK] No errors
unzip -l dist/vorgio-for-woocommerce-1.0.0.zip → contains readme.txt, LICENSE, languages/*-de_DE.mo, *-de_DE_formal.mo
```
composer build && VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up && … wp plugin check … → Success: Checks complete. No errors found. · tree 316ef5b54ba7e06be202ddc2ca215789bc780919
tree: 316ef5b54ba7e06be202ddc2ca215789bc780919

### Self-critique
- External services lists what `PayloadBuilder::build()` + `LineItemMapper::map()` send (client name/company/name_addition, address_1/2, zip, city, country, email, language, external_id `wc_customer_<id>`/`wc_order_<id>`, tax rate, due_offset_days, subject `Order <n>`, positions with name/quantity/net amount, discount, rendered email subject/body with order number/site name/customer name, metadata wc_order_id/number/currency/source/version) and what `OrphanReconciler` sends (`invoices()->list` filtered by `metadata.wc_order_id`, `POST /invoices/{id}/cancel` with a reason naming the order number). I did **not** write "order totals" as the plan's goal line suggests: the payload carries no total, Vorgio computes it from the positions; `client.rate` (always 0) and `default_position_mode` are left out as non-data.
- "nothing is sent … while the gateway has no API token" relies on `SdkFactory::client()` returning null (CheckoutHandler:85, OrphanReconciler:105).
- BNPL answer: says the customer pays "as stated on the invoice" rather than "pays you directly", because I did not verify where Vorgio's invoices direct payment.
- Kept the long pre-1.0 "Fix:" entries in the 1.0.0 changelog (they describe behaviour versus 0.1.0); a reviewer may prefer them condensed for wordpress.org.
- `WC requires at least` / `WC tested up to` in readme.txt are not read by wordpress.org or WooCommerce (both read the PHP header); added because the plan asks for them, Plugin Check does not object.
- CHANGELOG.md has no compare-link references: no git tags exist yet, they would be dead links.

### Pressure-test questions for the reviewer
1. Does the External services list match `PayloadBuilder`/`LineItemMapper`/`OrphanReconciler` exactly — anything sent that is missing, or listed that is not sent?
2. Is removing `Tested up to` from the PHP header acceptable versus the plan's "header matches" wording (Plugin Check error otherwise)?
3. Does any sentence of the BNPL FAQ still read as a payment promise?
4. Are the tags `e-rechnung, xrechnung, zugferd` defensible for what Vorgio issues (plan-mandated, not verified against the app)?

## Step 3 — reviewed (2026-12-17)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's two carry forwards — the CHANGELOG release date and the screenshot images, both for `sdk-int-12` — stand as logged)

### Checked
Goal: short description 149 chars (line 13), 5 tags all from the allowed list, `Tested up to: 7.2` / `WC tested up to: 11.3` per D4, BNPL FAQ, External services with D7 links, Screenshots, `= 1.0.0 =` folding in Unreleased; CHANGELOG.md has the same 15 entries (1.0.0) as readme.txt · Verify: `composer build && … wp plugin check … --checks=plugin_readme,plugin_header_fields` → "No errors found" (logged, tree match 316ef5b54ba7e06be202ddc2ca215789bc780919) · `composer stan` → [OK] No errors · `composer lint` → files: [] · conventions: Non-negotiables (no placeholder host; `https://vorgio.app` default), Tests & hygiene (docs/header only, no new behaviour), Static analysis · self-critique claims verified against `src/Checkout/PayloadBuilder.php`, `LineItemMapper.php`, `OrphanReconciler.php`, `CheckoutHandler.php` · walkthrough n/a (Walkthrough: none)

### Answers to the pressure-test questions
1. Matches. `PayloadBuilder::build()` sends client (company/name/name_addition, address_1/2, zip, city, country, email, language, external_id `wc_customer_<id>`/`wc_order_<id>`, rate 0, vat, default_position_mode), invoice (tax_rate, due_offset_days, subject "Order <n>", positions from `LineItemMapper::map()`: products/shipping/fees with quantity in the description and net amount, discount), send (rendered subject/body with order_number, site_name, customer_name), metadata (wc_order_id, wc_order_number, wc_currency, source, source_version). `OrphanReconciler` makes `invoices()->list` by `metadata.wc_order_id` and `POST /invoices/{id}/cancel` with a reason naming the order number; first run after 900 s, one retry after 3600 s — as written. `grep SdkFactory::client|->request(|wp_remote_` over `src/` finds only these two call sites, so "nothing on activation / without token" holds. Leaving out "order totals" is correct: no total is in the payload. The position date (order created date) is unlisted but carries no personal data.
2. Yes. Plugin Check raises `plugin_header_tested_up_to_not_allowed` with it in the header, the Verify line demands no errors, and nothing in `.github`, `bin` or `composer.json` reads the header line. `WC tested up to` (which WooCommerce does read from the PHP header) is 11.3 in both files, so the plan's intent — header and readme agree — holds for the field that matters.
3. No. It denies credit check, purchase of the invoice, advance payment and guarantee, and states the non-payment risk stays with the merchant; the rest describes reminders and paid-status sync only.
4. Yes. `../vorgio-app/app/Enums/EInvoiceFormat.php` has `Zugferd` and `XRechnung` cases, so Vorgio issues both e-invoice formats.

## Step 3 — approved (2026-12-17)

snagio: ticked
commit: 9138f23

## Step 4 — started (2026-12-17)

base_sha: 9138f23db46012da45ae9159708672bbabc32076
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 4 — implemented (2026-12-17)

base_sha: 9138f23db46012da45ae9159708672bbabc32076

### Changed
- `src/Checkout/PayloadBuilder.php` — `/* translators: %s: order number */` above the `'subject'` item (Plugin Check ERROR `WordPress.WP.I18n.MissingTranslatorsComment`; same wording as `LineItemMapper.php:140`, so the .pot carries one comment, not two).
- `src/Plugin.php` — `load_plugin_textdomain()` now passes `plugin_rel_path:` by name instead of a positional `false`. PHP-Scoper rewrites `false` to `\false`, which the sniff `WordPress.WP.DeprecatedParameters.Load_plugin_textdomainParam2Found` reports as an ERROR; docblock says why.
- `vorgio-for-woocommerce.php` — `$autoloader` → `$vorgio_wc_autoloader` (Plugin Check WARNING `PrefixAllGlobals.NonPrefixedVariableFound`; a two-line rename, so fixed rather than recorded).
- `tests/Unit/TranslatorsCommentTest.php` — new: every gettext call in `src/` with a `%s`/`%d`/`%1$s` placeholder needs `translators:` on the line above. Failed before the fix with `PayloadBuilder.php:67`, passes after.
- `languages/*` — regenerated by `bin/i18n.sh` (line references + the new extracted comment); `.mo` content unchanged apart from regenerated headers.
- `README.md` — Development: what makes `composer build` fail, `### Translations` (`bin/i18n.sh`, `--check`, de_DE_formal copy, translators-comment rule, pinned wp-cli), `### Plugin Check` (how to run it on the built tree), `### CI and releases` (ci.yml jobs, release.yml tag → version check → test → build → attach ZIP; release procedure).
- Uninstall re-checked: `uninstall.php` guards on `WP_UNINSTALL_PLUGIN` and deletes `woocommerce_vorgio_settings` and `vorgio_wc_db_version`. No change needed.

Plugin Check (2.2.0, WP 7.2, WC 11.3.2) on `dist/vorgio-for-woocommerce` — first run: 2 errors, 5 warnings; final run: **0 errors, 4 warnings**, each recorded:
- `composer.json` · `missing_composer_json_file` — build.sh ships a classmap autoloader dumped from a throwaway composer.json and deletes it, because that file only describes the dump (vendor-dir `vendor-dump`), not the plugin's real dependencies. The source repo's composer.json is the human-readable build source. Warning only; revisit at wordpress.org review (`sdk-int-12`) if the reviewer asks for it.
- `src/Plugin.php:53` · `load_plugin_textdomainFound` — kept by design (D3): the bundled .mo lives in the plugin's `languages/`, and just-in-time loading only looks in `WP_LANG_DIR`. The warning itself says it only applies once wordpress.org serves the translations.
- `src/Webhook/WebhookController.php:404` · `slow_db_query_meta_key` / `slow_db_query_meta_value` — `wc_get_orders()` by `_vorgio_invoice_id` is the fallback lookup only when a webhook arrives without the order id in its metadata. It goes through the WC CRUD API (HPOS: indexed `wc_orders_meta`), with `limit => 1` and `payment_method => vorgio`. No other way to find the order from an invoice id.
- No `phpcs:ignore` added anywhere.

### Fixed alongside
- `languages/vorgio-for-woocommerce.pot:433` — the .pot at `9138f23` was already stale (`vorgio-for-woocommerce.php:68`, while the string sits on line 67), so CI's `bin/i18n.sh --check` job would fail on `main`. Fixed by the same regeneration — +0/−0 production lines — `bin/i18n.sh --check` → current.

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/TranslatorsCommentTest.php tests/Unit/PluginTest.php tests/Unit/PayloadBuilderTest.php → Tests:    20 passed (60 assertions)
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[],…}
composer stan → [OK] No errors
```
composer build && export VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce && bin/wp-env.sh up && bin/wp-env.sh wp plugin check vorgio-for-woocommerce → ==> Built …/dist/vorgio-for-woocommerce-1.0.0.zip; check exit 0; errors: 0 warnings: 4 · tree f55ba62c411021149a05f2eaf7c7187273b7b206
Verify note: the plan's command sets `VORGIO_WC_PLUGIN_SRC` only for `up`; `wp` runs in the `cli` container, which mounts `${VORGIO_WC_PLUGIN_SRC:-.}` itself, so without the export the check would run against the source tree. Exported for both (README documents it). Plugin Check installed with `bin/wp-env.sh wp plugin install plugin-check --activate`.
tree: f55ba62c411021149a05f2eaf7c7187273b7b206

### Self-critique
- Considered teaching PHP-Scoper not to prefix `false` instead of the named argument; there is no scoper option for it, and the named argument is plain PHP 8.0+ (floor is 8.2). No unit test can tell the named form from a positional `false` (the stub gets the same values); Plugin Check on the ZIP is the guard.
- The translators test is line-based (a regex over source lines), not token-based. It catches single-quoted gettext literals with `%s`/`%d`/`%f`/`%1$s`; a double-quoted string or a string built from concatenation would slip past. `src/` uses only single-quoted literals today.
- Did not ship a composer.json in the ZIP to silence the warning: it would describe the dump, not the dependencies, and mislead more than it helps.
- `.mo` files are rewritten with the same size; translations unchanged. Diff shows only header timestamps and line references in .po/.pot.

### Pressure-test questions for the reviewer
1. Re-run Plugin Check on the rebuilt ZIP with `VORGIO_WC_PLUGIN_SRC` exported for the `wp` call too: still 0 errors?
2. Does `dist/vorgio-for-woocommerce/src/Checkout/PayloadBuilder.php` keep the `translators:` comment on the line directly above the `'subject'` item after scoping?
3. Do the README's descriptions of ci.yml and release.yml match the workflow files (jobs, PHP matrix, tag check, artifact name)?

## Step 4 — reviewed (2026-12-17)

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
Goal: 0 Plugin Check errors on the built 1.0.0 ZIP, 4 warnings each logged with a reason, uninstall.php re-checked (guards on `WP_UNINSTALL_PLUGIN`, deletes both options), README documents `bin/i18n.sh`, Plugin Check, CI and release · Verify run: `vendor/bin/pest tests/Unit/TranslatorsCommentTest.php tests/Unit/PluginTest.php tests/Unit/PayloadBuilderTest.php` → 20 passed (60 assertions); `bin/i18n.sh --check` → current; `composer lint` → no files; Plugin Check taken from the log (logged, tree match: f55ba62c411021149a05f2eaf7c7187273b7b206) → 0 errors, 4 warnings · static analysis: `composer stan` → [OK] No errors · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · no `phpcs:ignore` in `src/`, `vorgio-for-woocommerce.php` or `uninstall.php`; nothing edited in `build/output/` or `dist/` · test stub `tests/Stubs/wp-functions.php:93` and the WP stub both name the third parameter `$plugin_rel_path`, so the named argument is valid in tests and in WordPress · `vorgio-for-woocommerce.php` rename is a Plugin Check finding, so it is in scope · self-critique claims confirmed (line-based test, .mo sizes unchanged, .po/.pot diffs are only headers and line refs) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Not re-run: the tree matches the logged run (f55ba62c411021149a05f2eaf7c7187273b7b206), so the logged result stands: 0 errors, 4 warnings, with `VORGIO_WC_PLUGIN_SRC` exported for `up` and `wp`. `dist/vorgio-for-woocommerce/src/Plugin.php:53` holds the named `plugin_rel_path:` argument, with no `\false` in second position.
2. Yes: `dist/vorgio-for-woocommerce/src/Checkout/PayloadBuilder.php:41` holds `/* translators: %s: order number */`, directly above the `'subject'` item on line 42.
3. Yes. ci.yml runs on push and PR to `main`, jobs test (PHP 8.2/8.3/8.4/8.5, `composer test`), stan, lint, i18n (`bin/i18n.sh --check`), build, and uploads the artifact `vorgio-for-woocommerce-zip`. release.yml runs on `v*` tags, checks the tag against the header `Version`, `VORGIO_WC_VERSION` and `Stable tag`, then test → build → attaches `dist/vorgio-for-woocommerce-<version>.zip` with `generate_release_notes: true`. The README's sentence about build failures matches `build/build.sh`, which checks REQUIRED_FILES and REQUIRED_TRANSLATIONS in the source tree and again in the ZIP listing.

## Step 4 — approved (2026-12-17)

snagio: ticked
commit: 6c91487

## Browser test (2026-12-17)

- **Result:** PASSED — version 1.0.0, German translation (de_DE and de_DE_formal, formal "Sie") and Plugin Check (0 errors on the dist build) all confirmed in the browser
- **Guide:** plans/issues/browser-tests/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md
- **Base URL / roles:** http://localhost:8080 · admin
- **AC source:** plan + snapshot 2026-12-17 (TC-5 derived from D3); file/pipeline criteria (LICENSE, workflows, CI, stan, .pot, readme.txt, CHANGELOG.md, uninstall.php, ZIP contents) have no page and are out of this test's scope
- **Tested by:** Claude (Playwright MCP)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | Version 1.0.0 in the header | PASS | Plugins list: "Version 1.0.0" (checkout and dist mount) |
| TC-2 | Translation — English stays English (negative) | PASS | Settings page all English, no German string |
| TC-3 | de_DE translation in "Sie" | PASS | Site language Deutsch: "Kauf auf Rechnung (Vorgio)", "Auslöser für den Versand", tips in Sie-form, no English left |
| TC-4 | de_DE_formal uses the same file | PASS | Profile language Deutsch (Sie): same German strings; languages reset afterwards |
| TC-5 | Text domain on `init`, no notices (derived) | PASS | debug.log gained no lines; only console error is WP core user-profile.js, unrelated |
| TC-6 | Plugin Check no errors on the built plugin | PASS | dist mount: "Checks complete. 2 warnings found." — 0 errors (composer.json missing, load_plugin_textdomain discouraged) |

### Carry forward
- none

## Triage (2026-12-17)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | design · `vorgio-for-woocommerce.php:37,66` — the "Composer dependencies are missing" and "requires WooCommerce" notices stay English on a German site: `Plugin::boot()` never runs on those branches | Step 2 — reviewed | fix | default: both notice callbacks call `load_plugin_textdomain()` themselves (they run on `admin_notices`, after `init`); no hook outside `Plugin::boot()` besides the existing bootstrap ones · S |
| 2 | infra · `CHANGELOG.md:11` — the 1.0.0 date is 2026-12-17; whoever tags must set the real release date | Step 3 — implemented | fix | default: README's release section gets a "before tagging" checklist line (date in CHANGELOG.md and readme.txt); the tag itself stays with `sdk-int-11` · S |

Already done / elsewhere: 1 owned by `01a2644f-6a92-73d0-b679-c4ab6fd3eef3` (screenshots in SVN `assets/`, `readme.txt:44`).
Planning signal: none

## Step 5 — started (2026-12-17)

base_sha: 6c914870b19ac1b0d643a565f01243466d80ba91
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md
dirty: plans/issues/browser-tests/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 5 — implemented (2026-12-17)

base_sha: 6c914870b19ac1b0d643a565f01243466d80ba91

### Changed
- `vorgio-for-woocommerce.php` — triage row 1: a `$vorgio_wc_load_textdomain` closure (same `load_plugin_textdomain()` call as `Plugin::loadTextDomain()`, named `plugin_rel_path`) is called first inside both bootstrap `admin_notices` callbacks ("Composer dependencies are missing", "requires WooCommerce"), so they render in German; nothing translates or loads at file load or on `plugins_loaded`.
- `tests/Unit/BootstrapNoticesTest.php` (new) — loads the bootstrap in a child PHP process (no constants/hooks leak into other tests): (a) a copy without `vendor/` → missing-deps notice, (b) the real file + `plugins_loaded` without `WooCommerce` → WC-missing notice. The child overrides `__`/`load_plugin_textdomain` to log one ordered event list and asserts: nothing before `admin_notices`, then textdomain load strictly before the translation. Both tests fail against `base_sha` (checked: 2 failed).
- `README.md` — triage row 2: "Before tagging" checklist in the CI and releases section: bump version in the three places `release.yml` checks, date the `CHANGELOG.md` heading with the tag day and mirror the entries in `readme.txt`'s `== Changelog ==`, run `bin/i18n.sh` (+ `--check`).
- `languages/*` — regenerated by `bin/i18n.sh`: only the two `vorgio-for-woocommerce.php` line references and the POT-Creation/PO-Revision timestamps moved (the .mo diffs are those header timestamps).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/BootstrapNoticesTest.php → Tests:    2 passed (8 assertions)
vendor/bin/pest tests/Unit/BootstrapNoticesTest.php (vorgio-for-woocommerce.php at base_sha) → Tests:    2 failed (6 assertions)
vendor/bin/pest tests/Unit/BootstrapNoticesTest.php tests/Unit/PluginTest.php → Tests:    4 passed (11 assertions)
bin/i18n.sh --check → ==> languages/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), de_DE_formal and .mo files match.
composer lint → {"files":[]} (clean)
vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php --path-mode=override vorgio-for-woocommerce.php tests/Unit/BootstrapNoticesTest.php → {"files":[]} (the lint finder covers only src/ and tests/, so the bootstrap was checked explicitly)
composer stan → [OK] No errors
```
tree: 19f44f10613edf6a6c89b977ead8c34efa83b840

### Self-critique
- Considered calling `Plugin::instance()->loadTextDomain()` in the WC-missing notice; rejected because the missing-deps branch has no autoloader, and one closure for both keeps a single code path. Cost: the domain/path expression now exists twice (bootstrap + `Plugin::loadTextDomain()`).
- The closure is a global variable in the main plugin file (prefixed `vorgio_wc_`, like the existing `$vorgio_wc_autoloader`); Plugin Check accepts prefixed globals.
- Plan said "set the date … in the `readme.txt` changelog", but `readme.txt` entries (`= 1.0.0 =`) carry no date; the checklist says so instead of asking for a date that has no place there.
- Least sure: the WC-missing case's expected path uses `basename($root)` (the checkout's folder name) so the test also passes in a worktree with another folder name.
- Child-process test relies on `PHP_BINARY` and `exec()`; both available in CI's setup-php runners.

### Pressure-test questions for the reviewer
1. Does anything in the bootstrap still call `__()`/`esc_html__()` before `init` (the test asserts `before_notices` is empty for both branches)?
2. Does the child-process test really isolate the bootstrap (no `define()`/`add_action` in the parent process) — and does it clean up its temp dir on failure?
3. Is the README checklist complete against `release.yml` (the three version greps, lines 36–38)?

## Step 5 — reviewed (2026-12-17)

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
Goal rows 1–2 true (both bootstrap notices call `load_plugin_textdomain` with the same domain/path as `Plugin::loadTextDomain()` first, on `admin_notices`; README "Before tagging" checklist) · `vendor/bin/pest tests/Unit/BootstrapNoticesTest.php` → 2 passed (8 assertions) · `bin/i18n.sh --check` → languages/ is current · `composer lint` → clean · `composer stan` → [OK] No errors · languages/ diff is only the two line refs + timestamps · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · self-critique claims verified (named `plugin_rel_path:` matches `src/Plugin.php:62`; `readme.txt` changelog entries carry no date, so the checklist's wording is right) · no temp leftovers after the run · walkthrough n/a (none)

### Answers to the pressure-test questions
1. No. The bootstrap's only translation calls are the two `esc_html__` at `vorgio-for-woocommerce.php:46` and `:77`, both inside `admin_notices` callbacks; the closure is only defined at file load. The test pins this: `before_notices` is `[]` for both branches, and the test passes.
2. Yes. `require` of the bootstrap, `define()` and `add_action` happen only in the child PHP process started via `exec(PHP_BINARY …)`; the parent defines only the test's own const and helper function. The child script (`tempnam`) is removed in a `finally`, and the copied plugin file plus both temp dirs are removed in a `finally` in the first test; a check of the temp dir after the run found no `vorgio-bootstrap-*` leftovers.
3. Yes. `release.yml` lines 36–38 grep the ` * Version:` header, `define('VORGIO_WC_VERSION', …)` and `Stable tag:` in `readme.txt`; checklist item 1 names exactly those three. `CHANGELOG.md` has the `## [Unreleased]` / `## [<version>] - <date>` shape item 2 describes.

## Step 5 — approved (2026-12-17)

snagio: ticked
commit: 4639602

## Browser test (2026-12-17)

- **Result:** PASSED — re-run after step 5: version 1.0.0, German translation (de_DE and de_DE_formal, formal "Sie") and Plugin Check (0 errors on the rebuilt dist) confirmed again in the browser
- **Guide:** plans/issues/browser-tests/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md
- **Base URL / roles:** http://localhost:8080 · admin
- **AC source:** plan + snapshot 2026-12-17 (TC-5 derived from D3); re-run selection TC-1 to TC-6 — step 5 changed `vorgio-for-woocommerce.php` and `languages/*`, its review ran no UI walkthrough
- **Tested by:** Claude (Playwright MCP)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | Version 1.0.0 in the header | PASS | Plugins list: "Version 1.0.0" (checkout and dist mount) |
| TC-2 | Translation — English stays English (negative) | PASS | Settings page all English, no German string |
| TC-3 | de_DE translation in "Sie" | PASS | Site language Deutsch: "Kauf auf Rechnung (Vorgio)", "Auslöser für den Versand", tips in Sie-form, no English left |
| TC-4 | de_DE_formal uses the same file | PASS | Profile language Deutsch (Sie): same German strings; languages reset afterwards |
| TC-5 | Text domain on `init`, no notices (derived) | PASS | debug.log unchanged (8478 bytes), no vorgio entry; only console error is WP core user-profile.js, unrelated |
| TC-6 | Plugin Check no errors on the built plugin | PASS | rebuilt dist mount: "Checks complete. 3 warnings found." — 0 errors (composer.json missing, load_plugin_textdomain discouraged ×2, the new one from step 5's bootstrap closure) |

### Carry forward
- none

## Full suite (2026-12-17)

- **Result:** RED — `Tests: 1 failed, 252 passed (896 assertions)`. `ScoperConfigTest` › "leaves every WordPress, WooCommerce and Action Scheduler function the source calls unscoped": `load_plugin_textdomain` and `plugin_basename` (added in Step 2) are missing from the scoper's unscoped-function list. Caused by this issue → fix step 6.

## Step 6 — started (2026-12-17)

base_sha: 4639602380c0616cd958f6296c57b326478c832e
mode: fresh
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.log.md
dirty: plans/issues/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md
dirty: plans/issues/browser-tests/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md

## Step 6 — implemented (2026-12-17)

base_sha: 4639602 (see "Step 6 — started" for the full sha)

### Changed
- `scoper.inc.php` — `exclude-functions` lists `load_plugin_textdomain` and `plugin_basename` by exact name (next to `WC`, `is_checkout_pay_page`), so the text-domain call Step 2 added to `src/Plugin.php` is no longer rewritten to `Vorgio\WooCommerce\Vendor\…` in the release build. Fixes the red full suite.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/ScoperConfigTest.php → Tests:    6 passed (9 assertions)   (before the fix: 1 failed — load_plugin_textdomain, plugin_basename)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
composer build → ==> Built …/dist/vorgio-for-woocommerce-1.0.0.zip (Checking ZIP contents passed) · tree 826c62de0ce0d82c93d2746361d625311b929cc2
grep -nE 'load_plugin_textdomain|plugin_basename' dist/vorgio-for-woocommerce/src/Plugin.php → `53: load_plugin_textdomain('vorgio-for-woocommerce', plugin_rel_path: dirname(plugin_basename(\VORGIO_WC_PLUGIN_FILE)) . '/languages');` — no prefix on either
grep -rnE 'Vorgio\\WooCommerce\\Vendor\\[a-z_]+\(' dist/vorgio-for-woocommerce/src | wc -l → 0 (no prefixed function call anywhere in the built src)
tree: 826c62de0ce0d82c93d2746361d625311b929cc2

### Self-critique
- Considered widening the regex (`load_|plugin_`) instead of exact names; rejected: `plugin_` would also cover `plugin_dir_` (already listed) and any future non-WP helper starting with `plugin_`. Exact names match how `WC` / `is_checkout_pay_page` are handled.
- "Review hardest": the other global functions added in Steps 2–5 — `ScoperConfigTest` scans every unqualified call in `src/`, and it now reports none; the built-src grep finds no prefixed function call at all. The bootstrap `vorgio-for-woocommerce.php` (which also calls both functions, line 38) is not in any scoper finder, so it is never scoped.
- Least sure: nothing substantive; the change is two list entries pinned by an existing test.

### Pressure-test questions for the reviewer
1. Does the built `dist/vorgio-for-woocommerce/src/Plugin.php` call both functions unprefixed (rebuild and grep)?
2. Is any other global function in `src/` still prefixed in the build (the 0-count grep above)?

## Step 6 — reviewed (2026-12-17)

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
Goal: `scoper.inc.php` `exclude-functions` now lists `load_plugin_textdomain` and `plugin_basename` by exact name (+2 lines, only file in scope) · `vendor/bin/pest tests/Unit/ScoperConfigTest.php` → 6 passed (9 assertions) · `composer build` (logged, tree match) · grep of built `dist/vorgio-for-woocommerce/src/Plugin.php:53` → both calls unprefixed, `\VORGIO_WC_PLUGIN_FILE` unprefixed (listed in `exclude-constants`) · `composer stan` → [OK] No errors · `composer lint` → files [] · conventions: Non-negotiables (scoped vendor: source changed, dist rebuilt, not edited), Static analysis, Tests & hygiene (existing ScoperConfigTest pins the list; it scans every unqualified global call in `src/`) · self-critique: exact names rather than widening the regex is consistent with `WC` / `is_checkout_pay_page` — agreed · walkthrough n/a (none).

### Answers to the pressure-test questions
1. Yes: `dist/vorgio-for-woocommerce/src/Plugin.php:53` reads `load_plugin_textdomain('vorgio-for-woocommerce', plugin_rel_path: dirname(plugin_basename(\VORGIO_WC_PLUGIN_FILE)) . '/languages');` — no `Vorgio\WooCommerce\Vendor\` prefix (build from tree 826c62de0ce0d82c93d2746361d625311b929cc2, same as current).
2. No: `grep -rnoE 'Vorgio\\WooCommerce\\Vendor\\[a-z_]+\(' dist/vorgio-for-woocommerce/src | wc -l` → 0; and `ScoperConfigTest` (which reflects every non-internal global call in `src/` against the exclude list) passes, so no other function added in Steps 2–5 is left scoped. The bootstrap file is outside the scoper finders.

## Step 6 — approved (2026-12-17)

snagio: ticked
commit: 42dc70d

## Browser test (2026-12-17)

- **Result:** PASSED — re-run after step 6 on the built plugin (dist): version 1.0.0, German translation (de_DE and de_DE_formal, formal "Sie") and Plugin Check (0 errors) confirmed in the browser
- **Guide:** plans/issues/browser-tests/01a2644f-6a52-7144-be3c-933d8546f4b7-vorgio-for-woocommerce-release-hygiene-for-1-0-0-license-ci.md
- **Base URL / roles:** http://localhost:8080 · admin
- **AC source:** plan + snapshot 2026-12-17 (TC-5 derived from D3); re-run selection TC-1 to TC-6, all against `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce` — step 6 changed `scoper.inc.php` (release build only), its review ran no UI walkthrough
- **Tested by:** Claude (Playwright MCP)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | Version 1.0.0 in the header | PASS | Dist mount: plugins list "Version 1.0.0", no error notice |
| TC-2 | Translation — English stays English (negative) | PASS | Dist mount, site English: settings page all English, no German string |
| TC-3 | de_DE translation in "Sie" | PASS | Dist mount, site language Deutsch: "Kauf auf Rechnung (Vorgio)", "Auslöser für den Versand", tips in Sie-form, no English left — bundled .mo loads in the build |
| TC-4 | de_DE_formal uses the same file | PASS | Dist mount, profile Deutsch (Sie): same German strings; site and profile language reset afterwards |
| TC-5 | Text domain on `init`, no notices (derived) | PASS | debug.log unchanged (8478 bytes), no vorgio entry; only console error is WP core user-profile.min.js, unrelated |
| TC-6 | Plugin Check no errors on the built plugin | PASS | Dist from 42dc70d: "Checks complete. 3 warnings found." — 0 errors (composer.json missing, load_plugin_textdomain discouraged ×2) |

### Carry forward
- none

## Full suite (2026-12-17)

- **Result:** GREEN — `composer test` after Step 6 (user-run): no failures

## Decision (2026-12-17)

**Resolve with CI unproven.** The user chose to resolve now; "CI green on main" is checked by the user after pushing the 52 local commits.

## CI on main (2026-12-17)

- **Result:** GREEN — first CI run after pushing `79c216f` to `main` (GitHub Actions run `50064702126`, 2026-12-17).
- **Jobs:** Pest on PHP 8.2, 8.3, 8.4 and 8.5 · PHPStan · Code style · Translations (`bin/i18n.sh --check`) · Build plugin ZIP — all passed.
- Proves the acceptance criterion "CI green on `main` for all three checks and the build".
