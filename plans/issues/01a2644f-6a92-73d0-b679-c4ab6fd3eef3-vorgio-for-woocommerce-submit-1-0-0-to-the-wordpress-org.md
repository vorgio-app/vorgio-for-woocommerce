# Plan: vorgio-for-woocommerce: submit 1.0.0 to the wordpress.org plugin directory

- **Issue:** `01a2644f-6a92-73d0-b679-c4ab6fd3eef3`
- **Type:** improvement
- **Plan written:** 2026-12-20

## Context

The plugin is only installable from the GitHub release ZIP; the issue wants it listed in
the wordpress.org directory so merchants find and update it inside WordPress. The block
(release v1.0.0, `sdk-int-11`) is cleared: the tag and its release ZIP exist. Most of
the work is the maintainer's (account, submission, review mails, SVN). The repo makes
that submission pass: a clean Plugin Check on the built ZIP, the directory assets
(banner, icon, the four screenshots `readme.txt` already describes) under
`.wordpress-org/`, a gated workflow that deploys a tag to the plugin's SVN, and a
submission runbook in README.md. Everything after approval goes to a follow-up issue
(see D1).

## Design decisions

**D1 — This issue prepares and submits; post-approval work is a follow-up issue.** It resolves once the maintainer has submitted the ZIP. The first SVN deploy, review fixes released as 1.0.x, and README.md plus app docs `10-woocommerce.md` (en + de) naming wordpress.org first go to a follow-up issue filed at triage (user's decision).

**D2 — `Contributors: vorgio` stays.** The maintainer owns or creates the wordpress.org account `vorgio` before submitting (user's decision).

**D3 — Directory assets live in `.wordpress-org/`, generated from sources in the repo.** Icon and banners are rendered from an SVG/HTML source in `tools/wporg-assets/` with Playwright (already a dev dependency), screenshots are captured from the Docker shop against the e2e stub. `build/build.sh` copies files by name, so none of it reaches the ZIP.

**D4 — The SVN deploy workflow is off until the maintainer switches it on.** It runs on a `v*` tag only when the repo variable `WPORG_DEPLOY` is `true`, and on manual dispatch with a dry-run input. That way a 1.0.x tag pushed during the review cannot fail or deploy early.

**D5 — The submitted ZIP is the GitHub release ZIP of a tag.** If this issue changes anything inside the ZIP (Plugin Check fixes, `readme.txt`), the runbook says to tag 1.0.1 (with the maintainer's go-ahead) and submit that ZIP, never a local build.

## Acceptance criteria

- [ ] Blocked until the release v1.0.0 exists (external ref `sdk-int-11`). Already true: tag and release ZIP exist.
- [ ] **Maintainer:** wordpress.org account, ZIP submitted, review mails answered. This issue covers what makes the submission pass and the runbook (Step 4); the submission itself is done by the maintainer before the resolve, review fixes go to the follow-up (D1).
- [ ] Banner (772×250, 1544×500), icon (256×256) and at least two screenshots (gateway settings, order screen) ready for the SVN `assets` directory (Steps 2, 3; the deploy action copies `.wordpress-org/` there, Step 4).
- [ ] After approval: `trunk` and `tags/1.0.x` committed from the build output; optionally a GitHub workflow that deploys a tag to SVN. The workflow ships here (Step 4); the first deploy goes to the follow-up (D1).
- [ ] App docs `10-woocommerce.md` (en + de) and the plugin README name wordpress.org as the first install route. Moved to the follow-up (D1); `readme.txt`, the listing page itself, gets the route here (Step 1).

## Steps

<!-- Ladder: 1 Dependencies / build → 4 Docs (no behaviour or UI rung: the plugin code changes only if Plugin Check finds something) -->

### Step 1 — Pass Plugin Check on the built ZIP and give readme.txt the directory install route — ✅ done

- **Goal:** Plugin Check (all categories, including `plugin_repo`) reports no errors and no warnings on the ZIP from `composer build`; any finding is fixed in `src/` or `readme.txt`. `readme.txt` `== Installation ==` names "Plugins → Add New Plugin, search for Vorgio" as the first route and the ZIP upload as the second. Its header and short description pass the readme checks (short description ≤ 150 characters, ≤ 5 tags, `Tested up to` / `Stable tag` valid).
- **Files:** `readme.txt` — Installation section and anything Plugin Check flags; `src/…` — only what Plugin Check flags (each finding logged with its fix).
- **Verify:** `composer build && export VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce && bin/wp-env.sh up && bin/wp-env.sh wp plugin install plugin-check --activate && bin/wp-env.sh wp plugin check vorgio-for-woocommerce` — reports no errors and no warnings; plus `vendor/bin/pest tests/Unit/<File>Test.php` for any `src/` file touched.
- **Review hardest:** that a "fix" for a Plugin Check finding does not change behaviour (escaping, a renamed hook, a moved nonce check). Every touched `src/` line needs a test or a reason in the log why none is needed. Warnings in the scoped `vendor/` are judged, not silenced by excluding files.
- **Risks:** a `src/` change means a 1.0.1 ZIP for the submission (D5); the classmap check in `build.sh` must still pass.
- **Walkthrough:** none

### Step 2 — Render the directory icon and banners from a source in the repo — ⬜ todo

- **Goal:** `.wordpress-org/` holds `icon.svg`, `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png` and `banner-1544x500.png`. A script renders the PNGs from `tools/wporg-assets/` (an SVG icon based on the Vorgio logo `../vorgio-app/resources/views/components/app-logo-icon.blade.php` with its indigo accent filled in, and an HTML banner with the plugin name and the one-line claim from `readme.txt`).
- **Files:** `tools/wporg-assets/icon.svg`, `tools/wporg-assets/banner.html` — sources (outside `.wordpress-org/`, so the deploy copies only finished assets to SVN); `tools/wporg-assets/render.mjs` — renders them with Playwright at exact pixel sizes; `.wordpress-org/*.png`, `.wordpress-org/icon.svg` — output, committed.
- **Verify:** `node tools/wporg-assets/render.mjs && for f in .wordpress-org/*.png; do sips -g pixelWidth -g pixelHeight "$f"; done` — each PNG has exactly its named size.
- **Review hardest:** the sizes and the text: banner text must not sit in the bottom-left corner the directory covers with the plugin name, and nothing claims what the FAQ denies (no "guaranteed payment", no BNPL wording).
- **Risks:** fonts differ between machines. The banner uses a font bundled with the source or a system-safe stack, so a re-render does not shift the layout.
- **Walkthrough:** none

### Step 3 — Capture the four readme.txt screenshots from the Docker shop — ⬜ todo

- **Goal:** `.wordpress-org/screenshot-1.png` … `screenshot-4.png` match the four captions in `readme.txt` `== Screenshots ==`: gateway settings, block checkout, classic checkout, and the order screen with invoice number, "View in Vorgio" link and webhook notes. They come from a Playwright spec with its own config that reuses `tests/e2e/support/*` and the stub, so the order screen shows a real invoice flow and no real customer data or token.
- **Files:** `tools/wporg-screenshots/playwright.config.ts` — own config (same stub `webServer` as `playwright.config.ts`, `testDir` here, so the e2e suite never picks it up); `tools/wporg-screenshots/screenshots.spec.ts` — places a classic order, fires `invoice.sent`, captures the four views at 1280 px width; `.wordpress-org/screenshot-{1..4}.png` — output.
- **Verify:** `bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up && npx playwright test --config=tools/wporg-screenshots/playwright.config.ts` — passes and writes four PNGs; open them and check each caption is true of its picture.
- **Review hardest:** the settings screenshot must show the token and secret fields empty ("Stored — leave empty to keep"), never a value, and the order screen must show the stub's fixture customer only.
- **Risks:** the e2e `testMatch` (`tests/e2e`, `*.spec.ts`) must not reach `tools/`; the spec changes the shop, so it ends with `bin/wp-env.sh gateway` like the suite's teardown.
- **Walkthrough:** none

### Step 4 — Add the gated SVN deploy workflow and the submission runbook in README.md — ⬜ todo

- **Goal:** `.github/workflows/wporg-deploy.yml` deploys a `v*` tag to the plugin's SVN: it builds the ZIP the same way as `release.yml` (version check, tests, `composer build`), then runs `10up/action-wordpress-plugin-deploy` with `BUILD_DIR: dist/vorgio-for-woocommerce`, `ASSETS_DIR: .wordpress-org` and the secrets `SVN_USERNAME` / `SVN_PASSWORD`. It is gated by `vars.WPORG_DEPLOY == 'true'` and offers `workflow_dispatch` with a `dry_run` input (D4). README.md gets a section "Releasing to wordpress.org": the submission checklist (account `vorgio`, Plugin Check, which ZIP to upload per D5, answering review mails), and after approval setting the secrets and the variable and pushing the first tag. It also names `tools/wporg-assets/render.mjs` and the screenshot spec, and the "CI and releases" paragraph mentions the new workflow.
- **Files:** `.github/workflows/wporg-deploy.yml` — new; `README.md` — new section + CI paragraph.
- **Verify:** `docker run --rm -v "$PWD":/repo -w /repo rhysd/actionlint:latest .github/workflows/wporg-deploy.yml` — no findings.
- **Review hardest:** the gate. A tag push without `WPORG_DEPLOY=true` must skip the deploy job, not fail it. The job never runs on `pull_request`, and the SVN password never appears in a `run:` line or the log.
- **Risks:** SVN `trunk` must get the scoped build output, never the source tree (`BUILD_DIR`); `ASSETS_DIR` holds only finished assets (sources live in `tools/`, Step 2).
- **Walkthrough:** none
- **Also:** design · S · `README.md` (Releasing to wordpress.org) — Step 1 changed the ZIP contents (`build/build.sh` ships composer.json, `src/Webhook/WebhookController.php` phpcs comments, readme.txt Installation), so per D5 the runbook must say: tag 1.0.1 with the maintainer go-ahead and submit that release ZIP, never the local 1.0.0-named build; also name the 2 accepted load_plugin_textdomainFound warnings and their reason
