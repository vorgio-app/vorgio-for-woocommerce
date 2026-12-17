# Plan: vorgio-for-woocommerce: release hygiene for 1.0.0 (LICENSE, CI, PHPStan, German translation, readme.txt, changelog)

- **Issue:** `01a2644f-6a52-7144-be3c-933d8546f4b7`
- **Type:** improvement
- **Plan written:** 2026-12-17

## Context

The plugin is functionally ready for 1.0.0 but is missing what wordpress.org review and a safe release need. There is no `LICENSE`, so `build/build.sh` quietly skips it. There is no `.github/workflows`. `languages/` is empty and nothing loads the text domain. There is no `CHANGELOG.md`. The header, `VORGIO_WC_VERSION` and `Stable tag` still say 0.1.0, and "Tested up to" 6.7 / "WC tested up to" 9.5 are stale. `readme.txt` lacks the "External services" disclosure, the BNPL FAQ and the Screenshots section, and uses unapproved tags.

Already done, checked on 2026-12-17: `composer stan` reports 0 errors without a baseline (stubs added in `2f7eb18`). `uninstall.php` already deletes `woocommerce_vorgio_settings` and `vorgio_wc_db_version`. The blocking issues `sdk-int-04` to `sdk-int-09` are no longer open. CI keeps PHPStan green from now on.

Tagging and submission are out of scope (`sdk-int-11`, `sdk-int-12`). The non-negotiable "never tag or attach a ZIP without the maintainer's go-ahead" holds. `release.yml` only *runs* once someone pushes a tag.

## Design decisions

**D1 — wp-cli's `i18n` commands via a downloaded `wp-cli.phar`, not a composer dev dependency.** `bin/i18n.sh` uses `wp` from PATH or fetches the phar into gitignored `.cache/`. CI fetches the phar the same way.
**D2 — `de_DE_formal` is a generated copy of `de_DE`.** WordPress has no locale fallback, so both `.po`/`.mo` pairs ship. `bin/i18n.sh` writes the formal pair from the `de_DE` one, so they cannot drift.
**D3 — Load the text domain explicitly on `init`.** Use `load_plugin_textdomain()` with `/languages`, because the bundled `.mo` sits in the plugin folder, not in `WP_LANG_DIR`. Plugin Check only raises a warning about this for directory-hosted plugins, not an error.
**D4 — "Tested up to" = the WordPress and WooCommerce versions running in the local Docker shop (`bin/wp-env.sh`), updated to latest at step time.** `sdk-int-11` re-confirms them on the real smoke-test shop.
**D5 — The ZIP contents become build failures.** `build/build.sh` fails if `LICENSE`, `readme.txt` or `languages/*.mo` is missing, instead of `|| true`, so CI catches a broken artefact.
**D6 — Plugin Check runs against the built ZIP in the local Docker shop.** It runs with `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce`, in its own last step, so readme and translation are already final when it runs. `sdk-int-11` repeats it on the smoke-test shop.
**D7 — Privacy and terms links:** `https://vorgio.app/datenschutz` and `https://vorgio.app/agb`. Both routes exist in `vorgio-app`.

## Acceptance criteria

- [ ] `LICENSE` with the GPL-2.0 text.
- [ ] `.github/workflows/ci.yml`: PHP 8.2–8.5 matrix running `composer test`, plus `composer stan`, `composer lint`, and `composer build` on one version with the ZIP uploaded as artifact.
- [ ] `.github/workflows/release.yml`: on tag `v*`, build and attach `vorgio-for-woocommerce-<version>.zip` to the GitHub release.
- [ ] CI green on `main` for all three checks and the build.
- [ ] `composer stan` reports 0 errors without a baseline.
- [ ] `languages/vorgio-for-woocommerce.pot` and a complete `de_DE` translation (`.po` + `.mo`) in formal "Sie"; `de_DE_formal` uses the same file.
- [ ] `readme.txt` for wordpress.org: German-aware short description, at most 5 tags from `woocommerce, invoice, e-rechnung, xrechnung, zugferd`, the BNPL FAQ, an "External services" section (vorgio.app, data sent, terms + privacy links), a Screenshots section, the changelog.
- [ ] `CHANGELOG.md`; version `1.0.0` in the header, `VORGIO_WC_VERSION` and `Stable tag`; "Tested up to" / "WC tested up to" current and actually tested.
- [ ] `uninstall.php` removes `woocommerce_vorgio_settings` (already true; re-checked in Step 4).
- [ ] The built ZIP contains `LICENSE`, `languages/*.mo` and `readme.txt`, and the official Plugin Check reports no errors against it.

## Steps

<!-- Ladder: 1 Dependencies / build → 3 Admin / checkout UI (languages) → 4 Docs -->

### Step 1 — Ship LICENSE, version 1.0.0, a strict build and the CI and release workflows — ✅ done

- **Goal:** `LICENSE` holds the verbatim GPL-2.0 text. The header `Version`, `VORGIO_WC_VERSION` and `Stable tag` say `1.0.0`. `build/build.sh` fails when `LICENSE` or `readme.txt` is missing. `ci.yml` runs a `composer test` matrix (8.2, 8.3, 8.4, 8.5), `composer stan`, `composer lint`, and `composer build` on 8.2, which uploads the ZIP as artifact. `release.yml` on `v*` tags builds and attaches `dist/vorgio-for-woocommerce-<version>.zip` (model: `../vorgio-js/.github/workflows/release.yml`, `softprops/action-gh-release`).
- **Files:** `LICENSE` — new; `vorgio-for-woocommerce.php` — version; `readme.txt` — `Stable tag` only; `build/build.sh` — strict copies + ZIP content check; `.github/workflows/ci.yml`, `.github/workflows/release.yml` — new
- **Verify:** `composer build && unzip -l dist/vorgio-for-woocommerce-1.0.0.zip | grep -E 'vorgio-for-woocommerce/(LICENSE|readme.txt)$'` — both listed; `mv LICENSE /tmp/L && ! composer build; mv /tmp/L LICENSE` — the build fails without it; `docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:latest` — no findings
- **Review hardest:** `release.yml` must only fire on a pushed `v*` tag and must check that the tag equals the header version (fail on `v1.0.1` with header `1.0.0`). It must never tag or publish by itself.
- **Risks:** PHP 8.5 on `shivammathur/setup-php`: Pest/PHPUnit/php-scoper may not install there yet. If so, the matrix entry is `continue-on-error` with a note rather than silently dropped. `composer build` in CI needs `zip`.
- **Walkthrough:** none

### Step 2 — Load the text domain and ship a complete formal German translation — ✅ done

- **Goal:** `Plugin::boot()` hooks `load_plugin_textdomain('vorgio-for-woocommerce', false, …/languages)` on `init`. `bin/i18n.sh` (D1, D2) generates `languages/vorgio-for-woocommerce.pot` (with the plugin-header strings) and compiles `de_DE` `.po` → `.mo`. It writes the `de_DE_formal` pair. `--check` fails on a stale `.pot` (ignoring `POT-Creation-Date`) or on an untranslated or fuzzy entry. Every string is translated in formal "Sie". `build.sh` also requires `languages/*.mo`. `ci.yml` gets an `i18n` job running `bin/i18n.sh --check`. `.cache/` is gitignored.
- **Files:** `src/Plugin.php`, `tests/Unit/PluginTest.php` (new) + `tests/Stubs/wp-functions.php` (records the call); `bin/i18n.sh` — new; `languages/` — `.pot`, `de_DE` and `de_DE_formal` `.po`/`.mo`; `build/build.sh`, `.github/workflows/ci.yml`, `.gitignore`
- **Verify:** `vendor/bin/pest tests/Unit/PluginTest.php` — the textdomain is loaded on `init` from `languages`; `bin/i18n.sh --check` — 0 untranslated, 0 fuzzy, `.pot` current; `msgfmt --statistics -o /dev/null languages/vorgio-for-woocommerce-de_DE.po`; `composer build && unzip -l dist/vorgio-for-woocommerce-1.0.0.zip | grep -c 'languages/.*\.mo$'` — 2
- **Review hardest:** WordPress 6.7+ "translation loaded too early" notice. No `__()` may run before `init`, including the `Gateway` constructor via `woocommerce_payment_gateways`. Check `debug.log` in the walkthrough. Also: placeholders (`%s`, `%1$s`) are kept in every `msgstr`.
- **Risks:** a German string longer than the English one breaks a settings label or an order note. The stored gateway `title`/`description` values stay as they were saved; only the defaults are translated.
- **Walkthrough:** full (gateway settings) — site language Deutsch (Sie), every label and description in German, no too-early notice in `debug.log`

**Control inventory — gateway settings** (`Gateway::init_form_fields()`)

| control | what its label promises | status |
|---|---|---|
| Enable / Disable | turns the method on | touched — label translated |
| Title, Description | text shown at checkout | touched — label translated, stored value unchanged |
| Vorgio API token, Webhook secret | password fields, never echoed | touched — label translated |
| Vorgio base URL | defaults to `https://vorgio.app` | touched — label translated |
| Fulfilment trigger, Status after trigger | select options | touched — labels and options translated |
| Default invoice language | select | touched — label translated |
| Sender name override, Payment terms (days), Fallback tax rate (%) | inputs with min/max | touched — label translated |
| Email subject, Email body | templates with placeholders | touched — placeholders must survive |
| Debug logging | checkbox | touched — label translated |
| "Save changes" | persists all fields | untouched — to verify |
| Back link to Payments list | leaves without saving | untouched — to verify |

### Step 3 — Rewrite readme.txt for wordpress.org and add CHANGELOG.md — ✅ done

- **Goal:** `readme.txt` has a German-aware short description of at most 150 characters. It has at most 5 tags from `woocommerce, invoice, e-rechnung, xrechnung, zugferd`, `Tested up to` and `WC tested up to` per D4, and the FAQ "Is this buy-now-pay-later with a payment guarantee? No, …". An "External services" section names `https://vorgio.app`, when calls happen (checkout, failed-order clean-up), what is sent (customer name, address, email, line items, order totals) and links terms and privacy (D7). It also has a Screenshots section (captions for `assets/` images supplied at submission) and a `= 1.0.0 =` changelog that folds in "Unreleased". `CHANGELOG.md` (Keep a Changelog) carries the same entries. The header `Tested up to` / `WC tested up to` match.
- **Files:** `readme.txt`, `CHANGELOG.md` — new; `vorgio-for-woocommerce.php` — tested-up-to headers
- **Verify:** `composer build && VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up && bin/wp-env.sh wp plugin install plugin-check --activate && bin/wp-env.sh wp plugin check vorgio-for-woocommerce --checks=plugin_readme,plugin_header_fields` — no errors
- **Review hardest:** the External-services text must match what the code actually sends (`Checkout\PayloadBuilder`, `OrphanReconciler`), no more and no less. The BNPL answer must not promise a payment guarantee.
- **Risks:** `Tested up to` newer than WordPress' current release is an error in Plugin Check. Take the version from `wp core version` in the shop.
- **Walkthrough:** none

### Step 4 — Make Plugin Check report no errors on the built ZIP and document the release tooling — ✅ done

- **Goal:** the full Plugin Check run against the built 1.0.0 ZIP in the local shop reports **0 errors**. Every error it raises is fixed in source and never in `build/output/` or `dist/`. Warnings are recorded in the log with a reason. `uninstall.php` is re-checked. `README.md` documents `bin/i18n.sh`, CI, and how `release.yml` turns a tag into a release asset.
- **Files:** `src/…` — per Plugin Check findings (expected: direct-file-access guards, escaping); `README.md` — Development section; `build/build.sh` / `scoper.inc.php` only if a finding is in the bundled vendor
- **Verify:** `composer build && VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up && bin/wp-env.sh wp plugin check vorgio-for-woocommerce` — 0 errors; `vendor/bin/pest tests/Unit/<touched>Test.php` for every changed source file
- **Review hardest:** a fix that "silences" a finding (`phpcs:ignore`) instead of fixing it. Every ignore needs a one-line reason. Findings in scoped Guzzle or the SDK are excluded via `.distignore`/build, not edited.
- **Risks:** findings in bundled vendor code could exceed the budget. If more than ~6 files need changes, stop and ask (user-inserted `4b`).
- **Walkthrough:** none

### Step 5 — Translate the bootstrap admin notices and add a before-tagging checklist — ✅ done

- **Goal:** the triage fix items (log "Triage", rows 1–2) are true:
  - Row 1: the "Composer dependencies are missing" and "requires WooCommerce" notices in `vorgio-for-woocommerce.php` show in German on a German site. Each notice callback calls `load_plugin_textdomain('vorgio-for-woocommerce', false, …/languages)` before rendering; this is safe because it runs on `admin_notices`, after `init`. Pin it with a test that loads the bootstrap without `WooCommerce` and asserts the textdomain call happens inside the notice.
  - Row 2: `README.md`'s release section gets a short "Before tagging" checklist: set the date of the version in `CHANGELOG.md` and the `readme.txt` changelog, bump version in the three places `release.yml` checks, run `bin/i18n.sh`.
- **Files:** `vorgio-for-woocommerce.php`; `tests/Unit/BootstrapNoticesTest.php` (new) + `tests/Stubs/wp-functions.php` if a stub is missing; `languages/*` only if `bin/i18n.sh` reports line moves; `README.md`
- **Verify:** `vendor/bin/pest tests/Unit/BootstrapNoticesTest.php` — the notice loads the textdomain; `bin/i18n.sh --check` — current; `composer lint && composer stan`
- **Review hardest:** loading the bootstrap file in a test must not define constants or register hooks that leak into other tests (run it in a separate process or guard it). No `__()` before `init`.
- **Risks:** Plugin Check counts `load_plugin_textdomain` again (warning only, D3). The `.pot` line references move, so `languages/` must be regenerated.
- **Walkthrough:** none

### Step 6 — Keep the text-domain functions unscoped in the release build — ✅ done

- **Goal:** the red full suite (log "Full suite") is green. `scoper.inc.php`'s `exclude-functions` lists `load_plugin_textdomain` and `plugin_basename`, which Step 2 started calling from `src/Plugin.php`. Check the built `dist/vorgio-for-woocommerce/src/Plugin.php` calls them unprefixed.
- **Files:** `scoper.inc.php`
- **Verify:** `vendor/bin/pest tests/Unit/ScoperConfigTest.php` — all pass; `composer build && grep -nE 'load_plugin_textdomain|plugin_basename' dist/vorgio-for-woocommerce/src/Plugin.php` — no `Vorgio\\WooCommerce\\Vendor\\` prefix on either
- **Review hardest:** whether any other global function added in Steps 2–5 (e.g. in the bootstrap or tests) is affected; the bootstrap file is not scoped, `src/` is.
- **Risks:** none beyond the build; the test pins the list.
- **Walkthrough:** none
