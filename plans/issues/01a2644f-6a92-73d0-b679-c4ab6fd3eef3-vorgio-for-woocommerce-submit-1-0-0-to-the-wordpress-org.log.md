# Work log — 01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org

- **Issue:** `01a2644f-6a92-73d0-b679-c4ab6fd3eef3`

## Issue snapshot (2026-12-20)

- **Id:** `01a2644f-6a92-73d0-b679-c4ab6fd3eef3`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** open
- **Title:** vorgio-for-woocommerce: submit 1.0.0 to the wordpress.org plugin directory

## Today
The plugin is not in the wordpress.org directory (`https://api.wordpress.org/plugins/info/1.0/vorgio-for-woocommerce.json` answers 404). Merchants can only install the ZIP from the GitHub release.

## Instead
The plugin is listed at `https://wordpress.org/plugins/vorgio-for-woocommerce/` and installable from WP admin → Plugins → Add New.

## Why
Most merchants search and update plugins inside WordPress; a GitHub ZIP gets no update notices.

## Where
- https://wordpress.org/plugins/developers/add/ (submission), later the plugin's SVN repository
- Repo: `~/workspace/vorgio-for-woocommerce` (`readme.txt`, `build/build.sh`, assets for banner / icon / screenshots)

## Acceptance criteria
- [ ] Blocked until the release v1.0.0 exists (external ref `sdk-int-11`).
- [ ] **Maintainer:** wordpress.org account, ZIP submitted, review mails answered (the review takes days to weeks; each requested change is fixed in the repo and released as 1.0.x).
- [ ] Banner (772×250, 1544×500), icon (256×256) and at least two screenshots (gateway settings, order screen) in the SVN `assets` directory.
- [ ] After approval: `trunk` and `tags/1.0.x` committed from the build output; optionally a GitHub workflow that deploys a tag to SVN (needs SVN credentials as secrets).
- [ ] App docs `10-woocommerce.md` (en + de) and the plugin README name wordpress.org as the first install route.

## Out of scope
- Listing in the WooCommerce Marketplace.

## Decision (2026-12-20)

**D1 — Prepare and submit here; post-approval work in a follow-up issue.** The user chose this over keeping everything in one issue. One issue would sit in progress for the whole review (days to weeks) with a docs step that cannot be true before the listing exists. Cost: a second issue to track.

**D2 — `Contributors: vorgio` stays.** The user confirmed the wordpress.org account `vorgio` exists or will be created before the submission.

**D3 — Assets in `.wordpress-org/`, sources in `tools/`.** `.wordpress-org/` is what `10up/action-wordpress-plugin-deploy` uses as `ASSETS_DIR` by convention, so it should hold only finished files. Sources in `tools/wporg-assets/` keep them out of SVN. Rendered with Playwright: already a dev dependency, unlike rsvg/ImageMagick, which are not installed. Hand-made PNGs lost because nobody could re-render them after a rebrand or a readme change. Screenshots come from a spec with its own config, reusing the e2e helpers and stub, so no real data shows. Putting it in `tests/e2e` lost: the suite would run it on every CI pass.

**D4 — Deploy workflow gated by `vars.WPORG_DEPLOY`.** A 1.0.x tag pushed during the review, before an SVN repo exists, must not fail or deploy. A separate `workflow_dispatch`-only workflow lost because tag deploys are the point. Folding the deploy into `release.yml` lost because a failing SVN step would then block the GitHub release.

**D5 — Submit a tagged release ZIP.** That follows the non-negotiable that releases need the maintainer's go-ahead, and keeps what wordpress.org reviews identical to a GitHub release. If Step 1 touches the ZIP's contents, a 1.0.1 tag comes before the submission.

## Carry forward (2026-12-20)

- design · M · follow-up issue — after wordpress.org approval: set `SVN_USERNAME`/`SVN_PASSWORD` + `WPORG_DEPLOY=true`, first deploy of trunk + `tags/1.0.x`, release review fixes as 1.0.x — why not now: waits on the review (D1)
- debt · S · README.md, `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` — name wordpress.org as the first install route — why not now: untrue until listed (D1)
- bug · S · `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md:23,111` — links `github.com/vorgio/vorgio-for-woocommerce`, while the repo lives at `github.com/vorgio-app/vorgio-for-woocommerce` — why not now: other repo, fix with the docs follow-up
- infra · S · `.github/workflows/` — a readme/assets-only update to SVN (`10up/action-wordpress-plugin-asset-update`) on `main` — why not now: only useful once listed

## Mode (2026-12-20)

- **Mode:** auto

## Step 1 — started (2026-12-20)

base_sha: 2651a4aa76147c7c294d824c38c7e6c9aa4a9eea
mode: fresh
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.log.md
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.md

## Decision (2026-12-20)

**Step 1 — keep both `load_plugin_textdomain()` calls (user's decision).** Plugin Check flags `src/Plugin.php:53` and `vorgio-for-woocommerce.php:38` (`load_plugin_textdomainFound`, warnings). WordPress 7.2 looks in the plugin's own `languages/` folder only after this call has registered it, so removing the calls would drop the bundled `de_DE` / `de_DE_formal` translations until translate.wordpress.org has language packs, and ZIP installs would never get German. The 2 warnings are accepted. Step 1's goal becomes "no errors, and only these 2 warnings, each with its reason"; the reason also goes into the runbook (Step 4). Warning 1 (`missing_composer_json_file` → `build/build.sh` copies `composer.json` into the ZIP) and warning 2 (`SlowDBQuery` at `src/Webhook/WebhookController.php:541` → `phpcs:disable/enable` with a reason) are fixed as the implementer proposed. Verify runs in ZIP mode (`VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up`), since `.wp-env/` ZIP mode overrides `VORGIO_WC_PLUGIN_SRC`.

## Step 1 — implemented (2026-12-20)

base_sha: 2651a4aa76147c7c294d824c38c7e6c9aa4a9eea

### Changed
- `build/build.sh` — copies the project's `composer.json` into the staged tree after the autoloader dump (which uses and deletes its own throwaway manifest there) and checks it is in the ZIP; fixes Plugin Check `missing_composer_json_file` (warning 1). No test: build script, proven by the ZIP listing and Plugin Check below.
- `src/Webhook/WebhookController.php:540-551` — `phpcs:disable/enable` for `WordPress.DB.SlowDBQuery.slow_db_query_meta_key`/`_meta_value` around the invoice-id fallback lookup, with the reason (only for webhooks without `wc_order_id`, limit 1, this gateway only, via `wc_get_orders` so HPOS-safe); fixes warning 2. Comments only, no behaviour change; the path stays covered by `WebhookControllerTest` › "falls back to looking up by invoice ID when wc_order_id is missing".
- `readme.txt` `== Installation ==` step 1 — first route "Plugins → Add New Plugin, search for "Vorgio", Install Now"; second route the GitHub release ZIP through "Upload Plugin" (or extract). Header already passes: short description 149 characters, 5 tags, `Tested up to: 7.2`, `Stable tag: 1.0.0`.
- Accepted, per the logged Decision: the 2 `load_plugin_textdomainFound` warnings at `src/Plugin.php:53` and `vorgio-for-woocommerce.php:38` stay — they load the bundled `de_DE`/`de_DE_formal` translations until translate.wordpress.org has language packs, and always for ZIP installs. The reason goes into the runbook in Step 4.

### Fixed alongside
- none

### Carry forward
- design · S · release — `build/build.sh` and `src/Webhook/WebhookController.php` change the ZIP's contents, so per D5 the submission needs a 1.0.1 tag (maintainer's go-ahead); the Step 4 runbook must say so — why not now: release decision, runbook is Step 4

### Verification
```
composer build → ==> Built /Users/michaelbecker/workspace/vorgio/vorgio-for-woocommerce/dist/vorgio-for-woocommerce-1.0.0.zip
unzip -Z1 dist/vorgio-for-woocommerce-1.0.0.zip | grep composer → vorgio-for-woocommerce/composer.json
vendor/bin/pest tests/Unit/WebhookControllerTest.php → Tests:    52 passed (193 assertions)
vendor/bin/php-cs-fixer fix --dry-run --diff src/Webhook/WebhookController.php → "files":[]
bash -n build/build.sh → build.sh syntax ok
composer stan → [OK] No errors
```
Verify narrowed: ZIP mode instead of `VORGIO_WC_PLUGIN_SRC` (per the Decision; `.wp-env/` ZIP mode overrides SRC).
VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && bin/wp-env.sh wp plugin install plugin-check --activate && bin/wp-env.sh wp plugin check vorgio-for-woocommerce → 0 errors, 2 warnings: `src/Plugin.php:53` and `vorgio-for-woocommerce.php:38` `PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound` (accepted); installed plugin has composer.json and the new Installation text · tree a4b66345eea8b4567352ffa16aa33be76eae28ec
tree: a4b66345eea8b4567352ffa16aa33be76eae28ec

### Self-critique
- Shipping the full dev `composer.json` (require-dev, scripts, psr-4 autoload) rather than a trimmed one: WordPress never reads it, and Plugin Check only wants the manifest present; a trimmed copy would be a second file to keep in sync. Reviewer may prefer stripping `require-dev`.
- `phpcs:disable/enable` instead of a per-line `phpcs:ignore`: two array lines are flagged; a block keeps both sniffs named once. Plugin Check honours it (warning gone).
- The local ZIP is named 1.0.0 but differs from the released 1.0.0 ZIP; it must not be submitted (D5).

### Pressure-test questions for the reviewer
1. Does the composer.json copy run after the subshell's `rm -rf vendor-dump composer.json`, so the classmap autoloader is still the freshly dumped one (it does; the plugin activates from the ZIP)?
2. Is the readme Installation wording right for the current WP admin labels ("Add New Plugin", "Upload Plugin")?

## Step 1 — reviewed (2026-12-20)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- design · S · `README.md` (Releasing to wordpress.org) — runbook must say to tag 1.0.1 (maintainer go-ahead) and submit that release ZIP, since Step 1 changed the ZIP contents (D5), and name the 2 accepted `load_plugin_textdomainFound` warnings with their reason → attached to Step 4

### Checked
Goal (amended by the logged Decision: no errors, only the 2 accepted textdomain warnings) met · `vendor/bin/pest tests/Unit/WebhookControllerTest.php` → 52 passed (193 assertions) · `bash -n build/build.sh` → ok · php-cs-fixer dry-run on WebhookController.php → no files · Plugin Check in ZIP mode taken from the log (logged, tree match) → 0 errors, 2 accepted warnings · `composer stan` → [OK] No errors · readme header: short description 149 chars, 5 tags, Tested up to 7.2, Stable tag 1.0.0 · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · WebhookController change is comments only (no behaviour change; phpcs block scoped to the one `wc_get_orders` call, lookup stays via WC_Order CRUD, HPOS-safe) · build.sh: composer.json copied after the autoloader subshell, so the scoped classmap autoloader is untouched; ZIP check extended; classmap check still passes (build succeeded) · no scoped `vendor/` warnings were excluded · self-critique: shipping the full dev composer.json is fine (WordPress never reads it, one source of truth) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. `cp "$ROOT/composer.json" "$STAGING/composer.json"` (build/build.sh:95) runs after the subshell closes at line 89, which already moved `vendor-dump/autoload.php` and `vendor-dump/composer` into `vendor/` and deleted its throwaway manifest; the copy touches neither, so the freshly dumped classmap autoloader is the one shipped. The logged Plugin Check run activated the plugin from that ZIP.
2. Yes. Since WP 6.3 the menu item and page button read "Add New Plugin" and the tab button reads "Upload Plugin"; `Requires at least: 6.4`, so every supported version shows these labels. "Install Now" is the card button label.

## Step 1 — approved (2026-12-20)

snagio: ticked
commit: 8abb361

## Step 2 — started (2026-12-20)

base_sha: 8abb361d2a208763195eb7dc86fb62ff7c62fb62
mode: fresh
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.log.md

## Step 2 — implemented (2026-12-20)

base_sha: 8abb361

### Changed
- `tools/wporg-assets/icon.svg` — directory icon source: the vorgio-app logo (`app-logo-icon.blade.php`) with `--color-accent` filled in as `#4F62E5`, scaled to 75 % on the accent tint `#E5E8FB`
- `tools/wporg-assets/banner.html` — banner source at 772×250 CSS px: indigo gradient, label "Vorgio for WooCommerce" and the claim "Pay by invoice (Kauf auf Rechnung) for WooCommerce" (first clause of the readme.txt short description) in the top-left band, logo on the right; bottom-left left plain for the directory's name overlay
- `tools/wporg-assets/fonts/Geist.woff2`, `tools/wporg-assets/fonts/OFL.txt` — Geist copied from `../vorgio-app/resources/fonts` with its SIL OFL 1.1 licence, so a re-render does not depend on system fonts
- `tools/wporg-assets/render.mjs` — Playwright Chromium (from `@playwright/test`) renders icon PNGs 128/256 and the banner at device scale 1 and 2, copies `icon.svg`; aborts when the bundled Geist face is not `loaded` (`document.fonts.check()` alone answers true for undeclared families)
- `.wordpress-org/icon.svg`, `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png` — rendered output, committed

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
node tools/wporg-assets/render.mjs && for f in .wordpress-org/*.png; do sips -g pixelWidth -g pixelHeight "$f"; done
→ banner-1544x500.png 1544x500 · banner-772x250.png 772x250 · icon-128x128.png 128x128 · icon-256x256.png 256x256
font guard: with fonts/Geist.woff2 moved away → `Error: …banner.html: font "Geist" did not load; …` exit=1 (restored afterwards)
re-render: md5 of all four PNGs identical across two runs → "re-render byte-identical"
build/build.sh copies REQUIRED_FILES + src/vendor/assets/languages/composer.json by name → nothing of tools/ or .wordpress-org/ reaches the ZIP
composer stan → [OK] No errors
```
No PHP changed: Pest, `composer format`/`lint` not applicable.
tree: 051833c9b1e91fc16ce4c61c568a364a801c67e5

### Self-critique
- The icon is the logo on a light tint rather than a solid indigo tile: on the white directory page the tint keeps a visible square edge while the logo stays in its real colours. A solid tile with a white logo is the alternative if the maintainer prefers more contrast.
- The banner repeats "Vorgio for WooCommerce" as a small label even though the directory overlays the name; the step asked for the name on the banner, and the label sits top-left, clear of the overlay.
- Claim uses only the first clause of the short description; the rest ("issues a numbered invoice …") is too long for the banner. No guarantee/BNPL wording, consistent with the FAQ.
- Least sure: how far up the directory's name overlay reaches on narrow viewports; text ends at ~125 of 250 px, so the lower half is free.

### Pressure-test questions for the reviewer
1. Does `render.mjs` produce exactly the five files the plan names and nothing else in `.wordpress-org/`?
2. Is the Geist bundling (woff2 + OFL.txt) licence-clean for a GPL repo (OFL fonts may be bundled, not sold alone)?
3. Is the bottom-left of both banners free of text?

## Step 2 — reviewed (2026-12-20)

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
Goal: all five files in `.wordpress-org/` (and only those), sources in `tools/wporg-assets/` · Verify: `node tools/wporg-assets/render.mjs` boots Chromium → (logged, tree match: 051833c9b1e91fc16ce4c61c568a364a801c67e5); `sips` re-run on the committed PNGs myself → 1544x500, 772x250, 128x128, 256x256 · `composer stan` → [OK] No errors · conventions: Non-negotiables (no placeholder host, no release/submit action), Tests & hygiene (no PHP changed, no Pest needed), Static analysis · icon geometry and colours checked against `../vorgio-app/resources/views/components/app-logo-icon.blade.php` and `app.css` (`--accent-indigo` #4F62E5, `-deep` #3D4FCC, `-tint` #E5E8FB) · claim is the verbatim first clause of readme.txt line 13; no guarantee/BNPL wording (FAQ line 49–51) · `build/build.sh` copies by name (REQUIRED_FILES, src, vendor, assets, languages, composer.json) → tools/ and .wordpress-org/ stay out of the ZIP · banner and icon PNGs viewed · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes: `render.mjs` writes icon-128/256, banner-772x250, banner-1544x500 and copies icon.svg; `ls .wordpress-org` shows exactly those five files.
2. Yes: `fonts/Geist.woff2` and `fonts/OFL.txt` are byte-identical to `../vorgio-app/resources/fonts/`; OFL 1.1 allows bundling and redistribution with any software as long as the licence travels with it and the font is not sold on its own. The font is unmodified, so the Reserved Font Name clause does not apply.
3. Yes: in the rendered 772x250 banner the text ends around y≈125 and the logo sits on the right; the bottom-left quadrant is plain gradient. The 1544x500 render is the same page at device scale 2.

## Step 2 — approved (2026-12-20)

snagio: ticked
commit: 8e38d63

## Step 3 — started (2026-12-20)

base_sha: 8e38d63792e62304c8718a457d46291516d106b6
mode: fresh
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.log.md

## Step 3 — implemented (2026-12-20)

base_sha: 8e38d63792e62304c8718a457d46291516d106b6

### Changed
- `tools/wporg-screenshots/playwright.config.ts` — own config that spreads the e2e config (same stub `webServer`, throwaway token/secret, workers 1) and overrides `testDir`/`testMatch`, `outputDir` (`test-results/wporg-screenshots`), absolute `globalSetup`/`globalTeardown` and the stub's `cwd` (the e2e config names them relative to the repo root); viewport 1280×900; refuses `E2E_TARGET=vorgio` so no real account's invoice data can land in a picture.
- `tools/wporg-screenshots/screenshots.spec.ts` — four tests, one per `readme.txt` caption, reusing `tests/e2e/support/*`: (1) settings with `api_base_url` set to the shipped default `https://vorgio.app` for the picture and restored via `backend.configureGateway()` in `finally`; asserts token and secret inputs are `type=password`, value `''`, placeholder "Stored — leave empty to keep"; (2) block checkout as the suite's fictitious guest; (3) classic checkout as the fixture customer Erika Mustermann; (4) classic order → `invoice.sent` → `invoice.paid` from the stub, admin order screen with panel number, "View in Vorgio →" link and both webhook notes asserted. `capture()` grows the viewport to the page height before the shot (a `fullPage` shot cuts the fixed wp-admin menu off at 900 px).
- `.wordpress-org/screenshot-{1..4}.png` — output, 1280 px wide, checked by eye against each caption.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && npx playwright test --config=tools/wporg-screenshots/playwright.config.ts → 4 passed (2.5m)
npx playwright test --list (e2e config) → Total: 13 tests in 10 files; 0 lines match "wporg" (the suite does not reach tools/)
composer stan → [OK] No errors
```
Screenshot run above → 4 passed (2.5m) · tree 9378cb28f5510345ff901bda1db46992e60c4e90
Pictures read back after the last run: 1 shows token and secret fields empty with the "Stored" placeholder, base URL https://vorgio.app, trigger, status, email subject/body; 2 shows "Pay by invoice" selected in the block checkout (guest Max Muster, guest@example.test); 3 the classic checkout with "Pay by invoice" and its description (Erika Mustermann, customer@example.test); 4 the HPOS order screen with "Number: STUB-0001", "View in Vorgio →" and the three Vorgio notes (issued, sent, paid).
No PHP changed, so `composer format`/`composer lint` have nothing to run on; the repo has no TS linter/tsc.
tree: 9378cb28f5510345ff901bda1db46992e60c4e90

### Self-critique
- Two shop tweaks were needed for clean pictures, both real state, not DOM edits: test 4 switches the three WooCommerce order mails (`new_order`, `customer_on_hold_order`, `customer_processing_order`) off and restores their previous `enabled` flags in `finally` — otherwise the notes list is interleaved with "Email … failed to send" (the Docker shop has no mail server); and it sets admin user meta `_wc_egg_opted_out=1`, because WooCommerce 11.4's first-order "Cha-ching" modal (OrderMilestoneEasterEgg) covered the order screen. That meta is not restored (dev shop only, harmless, cleared by `reset`) — the e2e suite is unaffected because it never screenshots the admin.
- Test 1 shows `https://vorgio.app` rather than the stub URL by saving the default into the settings for the duration of the shot; I rejected writing the value into the input via JS because then the picture would not be the page WordPress rendered.
- Least sure: the PNGs are not byte-stable across runs (dates, order numbers), so every re-run produces a diff; and screenshot 1 is tall (1633 px) and 3 very tall (~2440 px) because they are full pages — wordpress.org accepts any size, but a cropped viewport might read better in the listing.
- The global teardown leaves `api_base_url` as `.env` defines it, as after the e2e suite (confirmed: `https://vorgio.app` after the run).

### Pressure-test questions for the reviewer
1. Does any screenshot show a secret or real person's data? Open `.wordpress-org/screenshot-1.png` (token/secret must be empty with the placeholder) and `screenshot-4.png` (only Erika Mustermann / customer@example.test, STUB-0001).
2. Is the e2e suite truly unable to pick up `tools/wporg-screenshots/screenshots.spec.ts` (`npx playwright test --list` with the default config)?
3. Do the `finally` blocks restore the gateway base URL and the WooCommerce order mail flags if a test fails mid-way?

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
Goal: the four PNGs (1280 px wide; 1633/1070/2444/1855 px tall) opened and read against the readme.txt captions: 1 settings with token, secret, trigger and email fields; 2 block checkout; 3 classic checkout; 4 HPOS order screen with "Number: STUB-0001", "View in Vorgio →" and the issued/sent/paid notes. Captions 2/3 quote "Pay by invoice (Vorgio)" while the checkout shows the title "Pay by invoice"; that is the method name readme.txt, README.md and CHANGELOG.md use throughout, so it stays · Verify: screenshot run `4 passed (2.5m)` (logged, tree match); `npx playwright test --list` (e2e config) → 13 tests in 10 files, 0 lines match "wporg"; `--list` with the screenshot config → 4 tests in 1 file · `composer stan` → [OK] No errors · Conventions: Non-negotiables (Secrets/PII: no token, secret or real person in any picture; default host https://vorgio.app shown), Tests & hygiene (no PHP changed, no Pest test due), Static analysis · Scope: only tools/wporg-screenshots/* and .wordpress-org/screenshot-*.png; build/build.sh copies an allowlist, so neither tools/ nor .wordpress-org/ reaches the ZIP; test-results/ is gitignored · Self-critique: the mail flags are restored in `finally`; `_wc_egg_opted_out` left set is harmless (dev shop only, cleared by `reset`, the e2e suite never shots the admin); PNGs not byte-stable is expected; tall full-page shots are allowed by wordpress.org (no change needed) · Risks: global teardown reused (`wp-env.sh gateway` + GATEWAY_DEFAULTS), E2E_TARGET=vorgio refused · Walkthrough: n/a (none).

### Answers to the pressure-test questions
1. No. screenshot-1.png shows both the token and secret inputs empty with the placeholder "Stored — leave empty to keep" (the spec also checks type=password, value ''). screenshot-4.png shows only Erika Mustermann / Musterweg 2, 10117 Berlin / customer@example.test, STUB-0001 and the Docker-internal IP 192.168.65.1. screenshot-2.png shows the fictitious guest Max Muster / guest@example.test.
2. Yes. The e2e config has `testDir: 'tests/e2e'`, and `npx playwright test --list` lists 13 tests in 10 files with 0 lines matching "wporg".
3. Yes. Test 1 calls `backend.configureGateway()` in `finally`, which points the gateway back at the stub, and the global teardown then resets it to .env and GATEWAY_DEFAULTS whatever happened. Test 4 calls `setOrderEmails(emailsBefore)` in `finally`. `patchGatewaySettings` and the first `setOrderEmails` run before their `try`, so if they throw nothing has been changed yet that would need undoing.

## Step 3 — approved (2026-12-20)

snagio: ticked
commit: 3027b55

## Step 4 — started (2026-12-20)

base_sha: 3027b5599054693f5b59a47ce5719ddf6358fee8
mode: fresh
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.log.md
dirty: plans/issues/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-vorgio-for-woocommerce-submit-1-0-0-to-the-wordpress-org.md

## Step 4 — implemented (2026-12-20)

base_sha: 3027b55

### Changed
- `.github/workflows/wporg-deploy.yml` — new. Triggers: `push` on `v*` tags and `workflow_dispatch` with a boolean `dry_run` input (default true); no `pull_request` trigger. Job gate `vars.WPORG_DEPLOY == 'true' || (github.event_name == 'workflow_dispatch' && inputs.dry_run)`: without the variable a tag push skips the job (it does not fail it), and a manual run can only be a dry run. Steps: checkout, PHP 8.2, the version check copied from `release.yml` (plus a check that the run is on a tag, so a manual run on a branch fails clearly), `composer install`, `composer test`, `composer build`, then `10up/action-wordpress-plugin-deploy@2.3.0` with `dry-run` set only on dispatch, and env `SVN_USERNAME`/`SVN_PASSWORD` from secrets, `SLUG: vorgio-for-woocommerce`, `VERSION` from the version step, `BUILD_DIR: dist/vorgio-for-woocommerce` (the staged scoped tree `build.sh` leaves behind, same files as the ZIP), `ASSETS_DIR: .wordpress-org`. `permissions: contents: read`, `concurrency: wporg-deploy` with no cancel.
- `README.md` — "CI and releases" gets a paragraph on the new workflow and its gate. "Plugin Check" now says "no warnings except the two accepted ones" and links to the runbook. New section `### Releasing to wordpress.org` (before "Local WordPress"): directory assets (`tools/wporg-assets/render.mjs`, `tools/wporg-screenshots/playwright.config.ts` / `screenshots.spec.ts`, `.wordpress-org/` replaces SVN `assets/` with delete); submission checklist (log in as account `vorgio`; submit a tag's GitHub release ZIP, never a local build; Plugin Check in ZIP mode; upload URL and slug check; review mails answered as 1.0.x tags while `WPORG_DEPLOY` stays unset); after approval (secrets + variable, dry run on the approved tag, then a run with dry_run off as the first deploy, since re-pushing the tag would not trigger it).
- **Also** (attached from Step 1): the runbook says the `v1.0.0` ZIP predates the Plugin Check fixes and the readme.txt installation text, so release `1.0.1` with the maintainer's go-ahead and submit that release ZIP (D5). It names the 2 accepted `PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound` warnings (`src/Plugin.php`, `vorgio-for-woocommerce.php`) and why they stay (bundled de_DE / de_DE_formal translations; ZIP installs never get language packs).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:latest .github/workflows/wporg-deploy.yml → no output, exit=0
composer stan → [OK] No errors
```
No PHP changed, so there is no formatter or Pest run (`composer format`/`lint` cover PHP only). Checked the action's inputs against upstream `action.yml`/`deploy.sh` at 2.3.0 (via `gh api`): `dry-run` input; `if $INPUT_DRY_RUN` gets the literal `true`/`false` our expression produces; SVN creds are needed only for a real run; `VERSION` and `BUILD_DIR` env are honoured; `rsync … trunk/ --delete --delete-excluded` from BUILD_DIR; assets rsync `--delete`; when `tags/$VERSION` already exists it prints a message and exits 0.
tree: ea74313bb6957835afb99b8bea19fd43094234f4

### Self-critique
- Gate design: a manual run with `dry_run` off and no `WPORG_DEPLOY` is skipped silently, not failed. I chose that so the variable is the single switch for any real commit, and the README says a real manual run needs the variable. An alternative was to allow a real dispatch without the variable, but that would let a single click skip D4.
- The action is pinned to the release tag `@2.3.0`, not a commit SHA, which matches the repo's other actions (`@v7`, `@v2`, `@v3`). The secrets are passed only as step `env:`, never in a `run:` line. The upstream script itself passes `--password` on the `svn commit` command line, where GitHub masks it in the log.
- A dry run before approval fails at `svn checkout`, because the SVN repo does not exist yet. The README places the dry run after approval, so I did not add a guard.
- Least sure: the wording about where the SVN password comes from ("the SVN password set in the `vorgio` profile on wordpress.org"). wordpress.org now issues a separate SVN password under the profile's Account & Security. I could not check the exact label without logging in.

### Pressure-test questions for the reviewer
1. Gate: on a `push` tag event `inputs.dry_run` is null, so without `vars.WPORG_DEPLOY == 'true'` the job-level `if:` is false and the job shows as skipped. Confirm no step and no secret is evaluated in that case.
2. `dry-run: ${{ github.event_name == 'workflow_dispatch' && inputs.dry_run }}` yields `false` on push and `true`/`false` on dispatch. Does `deploy.sh`'s `if $INPUT_DRY_RUN` get a usable boolean in every case?
3. Does `BUILD_DIR: dist/vorgio-for-woocommerce` hold exactly the release ZIP's content, with nothing from the source tree (the staged dir is zipped as-is in `build/build.sh`)?
4. Runbook: are the steps right that the first deploy must be a manual run with dry_run off on the existing approved tag, and that 1.0.1, not 1.0.0, is the ZIP to submit (D5)?

## Step 4 — reviewed (2026-12-20)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `.github/workflows/wporg-deploy.yml:12` — header comment now says a dry run still needs the `SVN_USERNAME` / `SVN_PASSWORD` secrets (upstream `deploy.sh` 2.3.0, lines 39–47, exits 1 without them before the dry-run check; the implementer's log claimed creds are needed only for a real run). +2/−1 lines — `docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:latest .github/workflows/wporg-deploy.yml` → no output, exit 0

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal: workflow has `push: tags v*` + `workflow_dispatch` (`dry_run`, default true), no `pull_request`; version check copied from `release.yml` plus a ref-type guard; install/test/build; `10up/action-wordpress-plugin-deploy@2.3.0` with `BUILD_DIR: dist/vorgio-for-woocommerce`, `ASSETS_DIR: .wordpress-org`, secrets only as step `env:`; gate `vars.WPORG_DEPLOY == 'true' || (dispatch && inputs.dry_run)`. README: "CI and releases" paragraph, Plugin Check line, "Releasing to wordpress.org" section (account `vorgio`, Plugin Check in ZIP mode, D5 1.0.1 ZIP, review mails, secrets/variable, dry run, first deploy, render.mjs + screenshot spec) · **Also** line covered (1.0.1 per D5, both `load_plugin_textdomainFound` warnings with reason) · actionlint run myself (fast) → clean, before and after the review edit · `composer stan` → [OK] No errors · conventions: Non-negotiables (release only with go-ahead: runbook says so, workflow is off by default), Framework/Tests (no PHP changed) · upstream `action.yml`/`deploy.sh` at 2.3.0 read via `gh api`: `INPUT_DRY_RUN` from the `dry-run` input, `VERSION`/`BUILD_DIR`/`ASSETS_DIR` env honoured, `rsync "$BUILD_DIR/" trunk/ --delete --delete-excluded`, assets `rsync --delete`, early exit 0 when `tags/$VERSION` exists (before assets, matching the README's "asset change reaches wordpress.org with the next deployed version") · self-critique: one claim false (creds in dry run), harmless because the runbook sets the secrets before the dry run; fixed the workflow comment · README paths/anchors exist (`tools/wporg-assets/render.mjs`, `tools/wporg-screenshots/*.ts`, `#plugin-check`, `#ci-and-releases`, `#end-to-end-suite`, `#releasing-to-wordpressorg`), `Contributors: vorgio` in readme.txt, `VORGIO_WC_PLUGIN_ZIP` ZIP mode in `bin/wp-env.sh` · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. On a tag push `github.event_name` is `push`, so the second operand is false whatever `inputs.dry_run` is (null); without `WPORG_DEPLOY == 'true'` the job-level `if:` is false, the job is skipped, and no step runs, so no step `env:` (secrets) is evaluated. No `pull_request` trigger exists.
2. Yes. `push`: `false && …` → `false`; dispatch: the boolean input → `true`/`false`. `action.yml` passes it as `INPUT_DRY_RUN`, and `if $INPUT_DRY_RUN` runs the `true`/`false` builtins. The default `false` matches too.
3. Yes. `build/build.sh` stages `dist/vorgio-for-woocommerce/` (required files, scoped `src`/`vendor`, `assets`, `languages`, regenerated autoloader, project `composer.json`), zips that folder as-is, and never removes it, so BUILD_DIR equals the ZIP content and holds nothing else from the source tree.
4. Yes. A re-push of an existing tag does not fire `push`, so the first deploy is a dispatch with dry_run off once `WPORG_DEPLOY=true` (the gate admits it). The `v1.0.0` ZIP predates Step 1's ZIP changes (composer.json, phpcs comments, readme.txt Installation), so D5 calls for submitting the 1.0.1 release ZIP after the maintainer's go-ahead, as written.

## Step 4 — approved (2026-12-20)

snagio: ticked
commit: 2b1f4bf

## Browser test (2026-12-20)

- **Result:** SKIPPED — no browser-visible surface: directory assets, deploy workflow, runbook, readme.txt listing text, build script and a phpcs comment only (user's decision)

## Triage (2026-12-20)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | design · follow-up issue — after wordpress.org approval: set `SVN_USERNAME`/`SVN_PASSWORD` + `WPORG_DEPLOY=true`, first deploy (manual run on the approved tag), review fixes as 1.0.x, README.md + app docs `10-woocommerce.md` (en + de) name wordpress.org as the first install route, optional readme/assets-only SVN update workflow on `main` | Plan cut scope (4 items merged) | file | size: separate piece of work that waits on the wordpress.org review (D1, user's decision) · L |

Already done / elsewhere: 1 done by Step 4 (1.0.1 tag + accepted warnings in the runbook), 1 owned by 01a2644f-6ac8-721d-a633-db87bf247908 (the `github.com/vorgio/` links in `10-woocommerce.md`).
Planning signal: none

## Decision (2026-12-20)

**Resolve — prepare 1.0.1 (user's decision).** Version bumped in the plugin header, `VORGIO_WC_VERSION` and `Stable tag`; 1.0.1 entries in `CHANGELOG.md` and `readme.txt` (changelog + upgrade notice); `.pot` regenerated. Tagging and submitting stay with the maintainer (deploy task).

## Full suite (2026-12-20)

- **Result:** GREEN — `composer test` run by the user before the resolve

## Reconciliation (2026-12-20)

- Version 1.0.1 in all three places; changelog entries in `CHANGELOG.md` and `readme.txt`; `bin/i18n.sh --check` passes.
- App docs: handled by the follow-up issue and 01a2644f-6ac8-721d-a633-db87bf247908, not edited from here.
- `composer build` → `dist/vorgio-for-woocommerce-1.0.1.zip`; scoped autoloader loads `Vorgio\WooCommerce\Plugin` and the scoped `VorgioClient`.
- `composer stan` → `[OK] No errors`.
- Deploy task: `deploy/pending/01a2644f-6a92-73d0-b679-c4ab6fd3eef3-tag-v1-0-1-and-submit-its-release-zip-to-wordpress-org.md` (manual).

## Decision (2026-12-20)

**Resolve before the submission (user's decision).** This overrides D1's "resolves once submitted". The tag v1.0.1 and the submission are tracked in the deploy task.
