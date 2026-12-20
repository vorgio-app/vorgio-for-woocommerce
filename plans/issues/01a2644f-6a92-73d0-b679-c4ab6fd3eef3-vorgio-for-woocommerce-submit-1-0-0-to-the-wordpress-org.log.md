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
