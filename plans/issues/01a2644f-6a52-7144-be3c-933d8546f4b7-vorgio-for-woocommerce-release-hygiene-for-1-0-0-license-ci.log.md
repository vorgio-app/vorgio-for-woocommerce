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
