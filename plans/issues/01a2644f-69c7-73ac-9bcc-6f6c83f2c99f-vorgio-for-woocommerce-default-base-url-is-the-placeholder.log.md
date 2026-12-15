# Work log — 01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder

- **Issue:** `01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`

## Issue snapshot (2026-12-15)

- **Id:** `01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** open
- **Title:** vorgio-for-woocommerce: default base URL is the placeholder app.vorgio.example and the "View in Vorgio" link is always empty

## What happens
In `~/workspace/vorgio-for-woocommerce`:
1. The gateway setting "Vorgio base URL" defaults to `https://app.vorgio.example` (`src/Gateway.php`, field `api_base_url`) and `src/Support/SdkFactory.php` falls back to the same host. A merchant who leaves the field alone sends every checkout to a host that does not exist. The placeholder is also in the plugin header of `vorgio-for-woocommerce.php` (Plugin URI, Author URI), `composer.json` (`homepage`, `support.docs`, author homepage) and `README.md`.
2. `CheckoutHandler` stores `$invoice['url']` as order meta `_vorgio_invoice_url`, and `src/Admin/OrderAdmin.php` renders the "View in Vorgio" link from it. `App\Http\Resources\InvoiceResource` has no `url` field, so the meta is never set and the link never shows.

## What should happen
1. Default and fallback are `https://vorgio.app`; the field description says "Change only for testing against another Vorgio instance."; all other placeholders point to `https://vorgio.app` and `https://vorgio.app/docs/integrations/payment-provider/10-woocommerce`.
2. The order screen links to the invoice in Vorgio. The app's invoice page is team-scoped (`/{current_team}/invoices/…`, see `php artisan route:list --name=invoices`), and the API response carries no team slug. Decided by the maintainer on 2026-12-11: the app adds a read-only `url` (absolute link to the invoice page) to `InvoiceResource` and to the webhook invoice payload. That is an additive contract change, to be noted in the vorgio-php changelog. The plugin keeps reading `invoice.url`, now from `data.invoice`.

## Environment
- Repos: `~/workspace/vorgio-for-woocommerce`; for the link also the app (`app/Http/Resources/InvoiceResource.php`) and `~/workspace/vorgio-php/CHANGELOG.md`

## Acceptance criteria
- [ ] `grep -r "vorgio.example" .` in the plugin repo (outside `vendor`, `dist`, `build/output`) finds only shop placeholders like `your-shop.example`.
- [ ] Test: `SdkFactory::client()` uses `https://vorgio.app` when the setting is empty.
- [ ] App: feature tests prove `url` in the invoice resource (`GET /v1/invoices/{id}`, `POST /v1/checkouts`) and in the webhook payload, pointing at the team-scoped invoice page; API reference regenerated; deployed before the plugin release.
- [ ] Plugin: a test proves `_vorgio_invoice_url` is stored and the "View in Vorgio" link renders in `OrderAdmin`.

## Decision (2026-12-15)

**D1 — App and SDK work in this plan (user, 2026-12-15).** Asked: separate vorgio-app issue vs. all in this plan; the user chose all in this plan. Cost: steps 1–2 commit in `../vorgio-app` / `../vorgio-php`, whose own conventions apply (Pint, Larastan on changed files, Scribe committed whole, `composer test` only by the maintainer, docs in both languages). The app must be deployed before the plugin release; the loop does not deploy.

**D2 — url from the invoice's own team slug via `route('invoices.show')`.** Alternatives: a team-less redirect route `/invoices/{id}` in the app (new route + controller, larger contract change, not what the maintainer decided); building the URL in the plugin (no team slug in the API). `route()` with explicit `current_team` works without a request, so the queued webhook listener gets the same link. Eager-loading `team` in the two collection controllers avoids N+1; `Invoice::$with` would load teams everywhere and was rejected.

**D3 — App docs + SDK changelog as Step 2, not with the last step.** The default "docs ride with the last step" would make the plugin's last step commit in three repos, and Step 1 is at the budget (5 files + generated Scribe). The app docs belong with the app change so they deploy together. That moves docs ahead of plugin behaviour on the ladder — deliberate, per repo.

**D4 — Drop `OrderAdmin::fallbackInvoiceUrl()`.** It builds `<base>/invoices/<id>`, which 404s against the team-scoped route; with the default host now set it would start rendering that broken link on every pre-change order. Alternative "keep fallback but point at /<?>/invoices" is impossible without the slug. Cost: old orders show no link until D5 fills it.

**D5 — Webhook backfills `_vorgio_invoice_url`.** Cheap (payload now carries `url` per Step 1), makes old orders gain the link, and also refreshes a link if the team slug changed. Write only when present and different, so repeated deliveries stay no-ops (idempotency non-negotiable). No note, no status change.

**D6 — Field description wording from the issue; no translation files to update** (`languages/` is empty).

Budget note: Step 3 lists 8 files, but three are one-line URL swaps (header, composer.json, README) and one is a fixture line; one Verify proves them all, so splitting would only add a commit.

## Carry forward (2026-12-15)

- design · S · vorgio-app web routes — a test-mode invoice's `url` opens only in a session switched to test mode (`ResolveWebTenantFromUrl` uses the session mode); a link carrying the mode (e.g. `?mode=test` switching the session) would fix it — not decided by the maintainer, outside this issue.
- debt · S · plugin settings — shops that saved the gateway form keep `https://app.vorgio.example` in `woocommerce_vorgio_settings`; a one-time upgrade routine could rewrite exactly that value to empty/`https://vorgio.app` — plugin is 0.1.0, unreleased on wordpress.org, likely no such shops; decide before release.

## Mode (2026-12-15)

- **Mode:** auto

## Step 1 — started (2026-12-15)

base_sha: b4f2f6a2447eb5f28a2245a5df25c32d0a5b0069
repo: ../vorgio-app (this step's files live there; plugin HEAD 2058ccaeed22c3e4d773da96e3554dbc117c0fe8)
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
app dirty: none

## Step 1 — implemented (2026-12-15)

base_sha: b4f2f6a2447eb5f28a2245a5df25c32d0a5b0069
repo: ../vorgio-app (review with `git -C ../vorgio-app diff b4f2f6a`; nothing changed in the plugin repo except the loop files)

### Changed
- `../vorgio-app/app/Http/Resources/InvoiceResource.php` — new key `url` (after `number`) from private `appUrl()`: `route('invoices.show', ['current_team' => $this->team->slug, 'invoice' => $this->id])`, absolute, built from the invoice's own `team` relation (never request/resolver); `null` when the team relation is null (soft-deleted team), so a queued webhook for a deleted team does not throw `UrlGenerationException`. `WebhookInvoicePayload::from()` inherits it through `InvoiceResource::make()->resolve()` (no change there).
- `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php` — `index()` eager-loads `['team', 'client']` (D2; `client` see Fixed alongside).
- `../vorgio-app/app/Http/Controllers/Api/V1/RecurringController.php` — `index()` eager-loads `['team', 'client']`.
- `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php` — new, 6 tests: `url` on `GET /v1/invoices/{id}` (equals `route(...)` and the literal `<app.url>/<slug>/invoices/<id>`), `data.invoice.url` on `POST /v1/checkouts`, `WebhookInvoicePayload::from()` outside a request with the resolver forgotten AND with the resolver set to another team (still the invoice's team slug), `null` after the team is soft-deleted, and equal query counts for 1 vs 3 invoices on `GET /v1/invoices` and on `GET /v1/recurring` (a warm-up request first, so auth queries do not skew the comparison). Seen failing first: 5/5 red with the production change stashed; the two query tests red (7 vs 3) with only the controllers stashed.
- `../vorgio-app/tests/Feature/Api/V1/InvoicePaymentMethodApiTest.php` — pinned key list gains `url`.
- `.scribe/`, `public/api-reference/` — regenerated with `APP_URL=https://vorgio.app php artisan scribe:generate`: **no diff**. The API reference documents no invoice response bodies or response fields (only request body params; `grep legal_retention_until .scribe public/api-reference` finds nothing), so there is no invoice example for `url` to appear in. Nothing to commit there.

### Fixed alongside
- `../vorgio-app/app/Http/Controllers/Api/V1/InvoiceController.php:70`, `RecurringController.php:39` — pre-existing N+1: `PositionPlaceholderResolver` (`app/Services/PositionPlaceholderResolver.php:82`) reads `$invoice->client->name` for every resource, one `clients` query per listed invoice — eager-load `client` alongside `team` — +2/−1 lines — `InvoiceUrlApiTest` › "lists invoices … without one extra query per invoice" and "lists recurring templates … without one extra query per template" → red (7 vs 3) without, green with.

### Carry forward
- none (the test-mode-session caveat named in the plan's Risks is the plan's own carry-forward; untouched here)

### Verification
```
php artisan test --compact tests/Feature/Api/V1/InvoiceUrlApiTest.php → {"result":"passed","tests":6,"passed":6,"assertions":27}
php artisan test --compact tests/Feature/Api/V1/InvoicePaymentMethodApiTest.php → {"result":"passed","tests":18,"passed":18,"assertions":110}
php artisan test --compact tests/Feature/Api/V1/OpenApiDocsTest.php → {"result":"passed","tests":21,"passed":21,"assertions":173}
php artisan test --compact tests/Feature/Api/ScribeDeterministicExamplesTest.php → {"result":"passed","tests":41,"passed":41,"assertions":53}
php artisan test --compact tests/Feature/Api/V1/RecurringIndexTest.php → {"result":"passed","tests":7,"passed":7,"assertions":16}
php artisan test --compact tests/Feature/Api/V1/CheckoutSubscriptionExistsTest.php → {"result":"passed","tests":11,"passed":11,"assertions":58}
php artisan test --compact tests/Feature/Api/V1/CheckoutsStoreTest.php → {"result":"passed","tests":27,"passed":27,"assertions":169}
vendor/bin/pint --dirty --format agent → {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php app/Http/Controllers/Api/V1/InvoiceController.php app/Http/Controllers/Api/V1/RecurringController.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
APP_URL=https://vorgio.app php artisan scribe:generate → All done; git status shows no change under .scribe/ or public/api-reference/
composer stan (plugin, whole project) → [OK] No errors
```
Verify narrowed: the plan's one multi-path test command ran as one command per test file (the app's artisan test runner takes a single path); RecurringIndexTest, CheckoutSubscriptionExistsTest (template-refusal body from `Handler.php:104` vs checkout keys) and CheckoutsStoreTest added as resource consumers. Larastan ran on the three app files only; the app's `phpstan.neon` analyses `app/` only, so test files are out of its scope.
app_tree: 36f0c26d7ca526da71651abee88a40f6c27e6057 (vorgio-app working tree incl. untracked, temp index)
tree: 28e36c748951bbd91b31d2914c338909590f6c5c

### Self-critique
- Considered `$this->team()->withTrashed()` for a soft-deleted team: rejected, the page 404s for a deleted team, so `null` is the honest value. It does make `url` nullable in the contract (string|null); Step 2's docs/changelog should say "null when the team is deleted".
- `url` is placed after `number` rather than at the end; JSON key order is not part of the contract and the pinned list compares canonically.
- Least sure: the plan expected a Scribe diff with `url` in invoice examples; there is none because the reference has no invoice response examples. If the reviewer wants `url` visible in the API reference, that needs `@responseField`/`@response` annotations — Step 2 (docs) territory rather than this step.
- Single-invoice endpoints (`show`, `store`, `update`, checkout) lazy-load `team` once per response: one extra query, not an N+1, so left as is.

### Pressure-test questions for the reviewer
1. Does `WebhookInvoicePayload::from()` in the real queued listener ever receive an `Invoice` whose `team` relation is already set to a different team (e.g. via `setRelation`)? The test covers resolver-set-to-other-team, not a pre-set relation.
2. Is a nullable `url` acceptable for the SDK mirror / plugin (Step 4 must treat a missing or null `url` as "no link")?
3. Does `route('invoices.show', …)` in production queue workers use `APP_URL` (`https://vorgio.app`) rather than a stale request root? (The test asserts the `config('app.url')` prefix.)

## Step 1 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `../vorgio-app/app/Http/Resources/InvoiceResource.php:64-66` — docblock said "queued webhook listener"; the `Broadcast*Webhook` listeners are synchronous (none implements `ShouldQueue`, only `DispatchWebhook` is queued with a prebuilt payload), so it now says "built outside a request (scheduled commands, queue jobs)" — `php artisan test --compact tests/Feature/Api/V1/InvoiceUrlApiTest.php` → 6 passed, 27 assertions; pint passed; Larastan 0 errors

### Fixed alongside
- none (the implementer's `client` eager-load in `InvoiceController.php:70` / `RecurringController.php:39` checked: +2/−1, pinned by the two query-count tests, no decision needed — within budget)

### Carry forward
- design · S · `../vorgio-app/app/Http/Resources/InvoiceResource.php:73` — `url` is `null` for a soft-deleted team; docs/changelog must say `string|null` → attached to Step 2
- design · S · `../vorgio-app/app/Http/Resources/InvoiceResource.php:73` — plugin must treat `url: null` like an absent key (no meta write, no link), with a test each → attached to Step 4

### Checked
Goal met (url built from `$this->team->slug` via web route `invoices.show` — distinct from `api.v1.invoices.show`, confirmed with `route:list`; collections eager-load `team`) · Verify run myself on tree MATCH: `php artisan test --compact` over InvoiceUrlApiTest, InvoicePaymentMethodApiTest, OpenApiDocsTest, ScribeDeterministicExamplesTest in one call → 86 passed, 363 assertions (multi-path works, the implementer's per-file split was unnecessary) · Pint passed · Larastan on the 3 app files 0 errors · `composer stan` (plugin) [OK] No errors · Scribe "no diff" accepted: the reference carries no invoice response examples (only a hand-written 409 subset in `.scribe/endpoints/05.yaml:855`) · conventions: Non-negotiables (server contract: additive key), Framework, Tests, Static analysis · consumers checked: Handler.php:104, CheckoutController, CheckoutIntentController, RecurringController, InvoiceController — all go through the resource, extra key is additive · self-critique claims verified (null on soft-deleted team, single-invoice endpoints one lazy load, not N+1) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. No listener path pre-sets a foreign team. The only `setRelation('team', …)` sites (`InvoiceList.php:579`, `ReminderProposals.php:57`, `InvoiceForm.php:484`, `ClientForm.php:273`, `SampleInvoice.php:149`) set the invoice's own/current team on invoices already scoped to it, and none feeds a `Broadcast*Webhook` listener; the listeners pass the event's `Invoice` straight to `WebhookInvoicePayload::from()`.
2. Yes, nullable is the honest value (the team's pages 404). Steps 2 and 4 now carry it explicitly (attached above).
3. The `Broadcast*Webhook` listeners run synchronously, so the URL is built in the triggering context: in a web/API request the root is the request host (vorgio.app in production; no `domain()` routing or `forceRootUrl` exists in routes/bootstrap/config), in console (scheduler, queue worker) it is `config('app.url')`. No stale-root risk as long as the app is served only at `https://vorgio.app`.

## Step 1 — approved (2026-12-15)

- App commit: `db16f45` on branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f` in ../vorgio-app (approve commits only the plugin repo)

## Step 1 — approved (2026-12-15)

snagio: ticked
commit: 290226f

## Step 2 — started (2026-12-15)

base_sha: 290226fc5c8acf861c9671cd11edf02937b5b4ca
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 2 — implemented (2026-12-15)

base_sha: 290226f (plugin repo); sibling bases: ../vorgio-app db16f45 (branch issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f), ../vorgio-php 02feb58. All changes uncommitted, as instructed.

### Changed
- `../vorgio-app/prezet/content/en/integrations/payment-provider/03-checkouts-endpoint.md` — `"url": "https://vorgio.app/acme-shop/invoices/<id>"` in the `201` response sample, plus one sentence: opens the invoice for a signed-in team member, not for the customer, `string or null`, `null` when the team was deleted.
- `../vorgio-app/prezet/content/de/integrations/payment-provider/03-checkouts-endpoint.md` — the same in German (formal "Sie").
- `../vorgio-app/prezet/content/en/integrations/payment-provider/04-webhooks.md` — the payload sample's `invoice` now shows `id` and `url` before the "full InvoiceResource" comment; one sentence for `data.invoice.url` (same link as the checkout response, linked via `#content-response`; `string or null`).
- `../vorgio-app/prezet/content/de/integrations/payment-provider/04-webhooks.md` — the same in German (the DE page's heading is also `## Response`, so the anchor resolves).
- `../vorgio-php/CHANGELOG.md` — `[Unreleased]` → `### Changed` → "Server:" note: invoice resource (show, lists, checkout `data.invoice`) and `invoice.*` webhook payloads carry a read-only `url` (`string|null`), team-scoped shape, `null` when the team was deleted, additive, no SDK code change.
- **Also** (carry-forward from Step 1): `url` is `string|null` — stated in all four doc sentences and in the changelog note.

### Fixed alongside
- none

### Carry forward
- debt · S · `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md` (worked examples, 3× each) — the raw-HTTP examples still post to `https://app.vorgio.example/api/v1/checkouts`; other app docs pages already use `vorgio.app`. Unrelated to this step's goal (the url field) and not in the plugin repo, which the "no placeholder host" acceptance criterion covers.

### Verification
```
grep -c '"url"' ../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/0{3-checkouts-endpoint,4-webhooks}.md → en/03:1, en/04:1, de/04:1, de/03:1
grep -n "url" ../vorgio-php/CHANGELOG.md | head -3 → 13:  payloads carry a read-only `url` (`string|null`): the absolute link to the   (line 13 sits under `## [Unreleased]` / `### Changed`, line 7)
composer stan → [OK] No errors
```
No formatter/linter applies (Markdown only, no PHP touched). No `prezet:index` run, so no sitemap was generated (`git status` in ../vorgio-app lists only the four .md files).
UI walkthrough: none (docs-only step, `Walkthrough: none`).
tree: cdd136992a897fd5191c344f1d2f38b80b5cdddd (plugin repo; the step's files live in the sibling repos, see `git diff` there)

### Self-critique
- Sample host is `https://vorgio.app` per the plan, while the same page's worked examples still use `app.vorgio.example` (carried forward) — a reader sees two hosts on one page until that is cleaned up.
- The changelog says "the invoice lists" also carry `url`: true because the lists use `InvoiceResource` (D2); I did not name the storno invoice in `invoice.cancelled` explicitly, it is covered by "`invoice.*` webhook payloads".
- "deleted" in user-facing docs rather than "soft-deleted": a merchant only knows that the team was deleted.

### Pressure-test questions for the reviewer
1. Does the German prose read naturally and match the English content one-to-one (formal "Sie", "angemeldetes Mitglied Ihres Teams")?
2. Is the sample URL shape `https://vorgio.app/<team-slug>/invoices/<id>` what `route('invoices.show', …)` (web route, `{current_team}` prefix) produces in production?
3. Does the `#content-response` anchor resolve on both the EN and DE checkouts pages?

## Step 2 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's `app.vorgio.example` worked-examples line is already carried in the implemented section; not logged again)

### Checked
Goal: all four pages show `url` in the sample payload plus one sentence each (signed-in team member, not the customer, `string|null`, `null` on deleted team); SDK changelog `[Unreleased]` → `### Changed` → "Server:" note, additive, no SDK change · **Also** line (`string|null`) covered in all five places · Verify grep re-run (fast, docs): en/de 03 and 04 each 1, changelog line 13 under `## [Unreleased]` (line 7) · docs-only diff: static analysis not required (implementer's `composer stan` OK logged, tree MATCH) · claims checked against code: `InvoiceResource.php:26` `'url' => $this->appUrl()`, `appUrl()` returns null when `$this->team === null`, else `route('invoices.show', ['current_team' => slug, 'invoice' => id])`; the unprefixed name is the web route (`routes/web.php:208` inside `Route::prefix('{current_team}')`), the API one is `api.v1.invoices.show`; lists use `InvoiceResource::collection` (`InvoiceController.php:76`, `RecurringController.php:45`) · scope: only the five planned files changed, no sitemap/`prezet:index` output in `../vorgio-app` · walkthrough n/a (`Walkthrough: none`).

### Answers to the pressure-test questions
1. Yes. DE uses formal "Sie"/"Ihres Teams"/"Ihre Kunden" throughout and mirrors EN sentence for sentence; the DE checkout sentence adds a short causal clause ("denn sie können sich nicht in Ihrem Team anmelden") that is the same as EN's "who cannot sign in to your team". Reads naturally.
2. Yes. `route('invoices.show', …)` resolves the web route under the `{current_team}` prefix, so it yields `{APP_URL}/<team-slug>/invoices/<uuid>`; with production `APP_URL=https://vorgio.app` that is exactly the sample `https://vorgio.app/acme-shop/invoices/0193f7b0-…`. The sample id matches the invoice id in the same sample.
3. Yes. Both EN and DE checkouts pages have the heading `## Response` (line 150 in each), and the pages' existing links use the same `#content-<slug>` scheme (e.g. `#content-invoices-your-payment-tool-collects-invoicepaymentmethod` / `#content-rechnungen-die-ihr-zahlungsdienst-einzieht-invoicepaymentmethod`), so `#content-response` resolves on both.

## Step 2 — approved (2026-12-15)

- App commit: `2677e58` (../vorgio-app, branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`); SDK commit: `5c68851` (../vorgio-php, branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`)

## Step 2 — approved (2026-12-15)

snagio: ticked
commit: 5d27717

## Step 3 — started (2026-12-15)

base_sha: 5d27717ec7e25994bbb2dc4d85703aa4fd6b7aea
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 3 — implemented (2026-12-15)

base_sha: 5d27717ec7e25994bbb2dc4d85703aa4fd6b7aea

### Changed
- `src/Support/SdkFactory.php` — new `DEFAULT_BASE_URL = 'https://vorgio.app'` constant; empty/blank setting falls back to it instead of the placeholder host
- `src/Gateway.php` — `api_base_url` default is `SdkFactory::DEFAULT_BASE_URL`; description "Change only for testing against another Vorgio instance." (D6)
- `vorgio-for-woocommerce.php` — Plugin URI / Author URI on `https://vorgio.app`
- `composer.json` — `homepage`, `support.docs`, author homepage on `https://vorgio.app`
- `README.md` — intro link on `https://vorgio.app`
- `tests/Unit/SdkFactoryTest.php` (new) — fallback for missing/empty/blank setting (seen failing first: 3 failed, `'https://app.vorgio.example'`), set value wins (trimmed), no token → null, filter override returned
- `tests/Unit/GatewayTest.php` — asserts default `https://vorgio.app` and the new description
- `tests/Unit/WebhookControllerTest.php` — fixture url `https://vorgio.app/acme/invoices/<id>` (team-scoped shape)

### Fixed alongside
- none

### Carry forward
- design · S · `src/Gateway.php:79` — shops that already saved the settings form keep `https://app.vorgio.example` in `woocommerce_vorgio_settings[api_base_url]`; a one-time upgrade routine (or treating that exact value as empty) is needed — why not now: decision (migration question, named in the plan's Risks)

### Verification
```
vendor/bin/pest tests/Unit/SdkFactoryTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php → Tests:    18 passed (39 assertions)
composer validate --strict → ./composer.json is valid
composer lint → {"files":[]} (clean)
! grep -rn "vorgio.example" . --exclude-dir={vendor,dist,output,.git,node_modules,plans} → no matches, exit 0
composer format → {"files":[]} (nothing to change)
composer stan → [OK] No errors
```
tree: 10bfffbc6e2ebde841033f4073416117b1a61e6d

### Self-critique
- Put the default in one constant on `SdkFactory` (used by `Gateway` too) rather than two literals; tests still pin the literal `https://vorgio.app` so a constant change cannot pass silently.
- `src/Admin/OrderAdmin.php:68` still reads `api_base_url` for its `/invoices/<id>` fallback; left untouched because Step 4 removes that fallback (D4).
- Least sure: whether the stored-option migration should be pulled into this issue (carried forward as a decision).

### Pressure-test questions for the reviewer
1. Filter isolation: `tests/Pest.php` resets `$GLOBALS['vorgio_wc_test_filters']` in `beforeEach` for `Unit`, so the filter test in `SdkFactoryTest` cannot leak — confirm.
2. The no-token test sets a base url and still expects `null` — the token check precedes the host fallback.
3. Scoped build: no dependency change; `Vorgio\VorgioClient` reference unchanged, so `build/output` needs no rebuild for this step.

## Step 3 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none new (the implementer's stored-option migration item, `src/Gateway.php:79`, stands as logged: it needs a decision)

### Checked
Goal and every Files entry met (default + D6 description via `SdkFactory::DEFAULT_BASE_URL`, empty/blank fallback, plugin header, composer.json homepage/support.docs/author, README, webhook fixture team-scoped) · ran `vendor/bin/pest tests/Unit/SdkFactoryTest.php tests/Unit/GatewayTest.php tests/Unit/WebhookControllerTest.php` → 18 passed (39 assertions); `composer validate --strict` → valid; `composer lint` → files [] ; `! grep -rn "vorgio.example" …` → no matches (tree MATCH, ran anyway as all fast) · `composer stan` → [OK] No errors · conventions: Non-negotiables (default host rule now true, strings through `__()` with text domain), Framework correctness (strict_types in new test), Tests & hygiene (Pest in tests/Unit, filter injection, stubs) · self-critique: one constant, tests pin the literal — confirmed; OrderAdmin fallback left for Step 4 — correct scope · no leftover "self-hosted" wording anywhere · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Confirmed: `tests/Pest.php` `uses()->beforeEach(...)->in('Unit')` resets `$GLOBALS['vorgio_wc_test_filters'] = []` (and options) before every Unit test, so the filter appended in `SdkFactoryTest` cannot leak.
2. Confirmed: in `SdkFactory::client()` the `$token === ''` return null precedes the `$baseUrl` line; the test uses a whitespace-only token with a set base url and gets `null`.
3. Confirmed: diff touches no `composer.json` require/autoload and no `scoper.inc.php`; `SdkFactory`/`Gateway` live in the unscoped plugin namespace, so no rebuild is needed.

## Step 3 — approved (2026-12-15)

snagio: ticked
commit: c824b1b

## Step 4 — started (2026-12-15)

base_sha: c824b1be3398ff9939947a0bc40ce3914527ed6c
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 4 — implemented (2026-12-15)

base_sha: c824b1be3398ff9939947a0bc40ce3914527ed6c

### Changed
- `src/Admin/OrderAdmin.php` — dropped `fallbackInvoiceUrl()` and the `SdkFactory` import (D4); the link comes from `_vorgio_invoice_url` only; class docblock says why
- `src/Webhook/WebhookController.php` — new `storeInvoiceUrl()`, called first in `onInvoiceSent()` / `onInvoicePaid()` (before their existing `save()`): writes `data.invoice.url` only when it is a non-empty string that differs from the stored meta (D5); no status change, no note
- `tests/Unit/OrderAdminTest.php` (new) — one case per inventory row: link with `target="_blank" rel="noopener"` + Number line; ID line without link even with `api_base_url` set (seen failing before the fix: "not to contain '<a '"); checkout error; empty state only when number/id/error all empty; another gateway's order renders nothing
- `tests/Unit/CheckoutHandlerTest.php` — `vorgio_test_checkout_created()` takes extra invoice members; new cases: `url` stored (and persisted at save), dataset `url absent` / `url null (team deleted)` → no `_vorgio_invoice_url` write
- `tests/Unit/WebhookControllerTest.php` — backfill on `invoice.sent` (trigger=paid: status stays on-hold, exactly the one existing note) and on `invoice.paid`; absent `url` keeps the stored value; `url: null` writes nothing; repeated delivery → one url write, one note
- `tests/Stubs/wc-classes.php` — stub extended (convention: extend a stub rather than mock): `get_meta_writes()` records update_meta_data keys; `update_status()` records the note only on an actual status change, like `WC_Order::set_status()` (status_transition is only set when from !== to). No other test relied on the old behaviour (grep of `get_notes`/`note_texts`)
- `readme.txt` — `= Unreleased =` changelog entry (default host, View in Vorgio link incl. backfill via webhooks); FAQ "stored locally" now names the link too
- **Also** (carry-forward from Step 1, `url: null`): CheckoutHandler already maps null to '' via `(string) ($invoice['url'] ?? '')` → no code change, pinned by the `url null (team deleted)` dataset case; WebhookController guards with `is_string()` → pinned by "treats a null invoice url like an absent one"

### Fixed alongside
- `readme.txt:42` — FAQ said only invoice ID and number are stored locally; now ID, number and link — +1/−1 lines — doc only, no test

### Carry forward
- bug · S · `src/Webhook/WebhookController.php:139,158` — a repeated `invoice.sent` with trigger=`invoice.paid`, or a repeated `invoice.paid` on an order already processing/completed, adds a second order note via `add_order_note()` (pre-existing; the `update_status` paths are idempotent in real WC). Fix needs a dedupe design (e.g. stored processed event ids) — decision

### Verification
```
vendor/bin/pest tests/Unit/OrderAdminTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php → Tests:    32 passed (115 assertions)
composer stan → [OK] No errors
composer lint → exit 0, "files":[]
```
tree: bbe0379116898f4b9d6a1b52f6a243ef7be65e37

### Self-critique
- Considered asserting esc_url escaping in OrderAdminTest; dropped it: the test stub `esc_url` (FILTER_SANITIZE_URL) lets `"` through, so the test would only exercise the stub. The call to `esc_url()` is visible in `render()`.
- Changing the stub's `update_status()` note semantics is a fidelity fix outside the step's file list; without it "no second note" on a repeated delivery could not be asserted truthfully. Least sure whether the reviewer wants that in this step.
- No URL scheme check on the webhook `url`: the payload is signature-verified and the value is escaped with `esc_url` on output (which strips `javascript:` in real WP).
- Changelog mentions both the Step 3 host fix and the link fix, since Step 3 added no readme entry.

### Pressure-test questions for the reviewer
1. Does the repeated-delivery test prove idempotency, or is it only green because of the stub change? (Without `storeInvoiceUrl`'s differ check the url-write count would be 2.)
2. Is `WC_Order::update_status()` with an unchanged status really note-free in the WooCommerce version targeted (stub now assumes so)?
3. Empty state: an order with only an id shows "ID:" and neither link nor empty state — matches the inventory?

## Step 4 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's carry forward on a second `add_order_note()` for a repeated `invoice.sent` with trigger=paid / repeated `invoice.paid` on a processing order is confirmed: pre-existing in `src/Webhook/WebhookController.php`, needs a dedupe design; not logged twice)

### Checked
Goal and Also line (url null = absent in CheckoutHandler via `(string) (… ?? '')` + `!== ''` guard and in WebhookController via `is_string()`, a test each) · `vendor/bin/pest tests/Unit/OrderAdminTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php` → 32 passed (115 assertions), run myself (tree MATCH) · `composer stan` → [OK] No errors · `composer lint` → exit 0, files [] · Non-negotiables (esc_url + `target="_blank" rel="noopener"`, strings through `__()`, meta via `update_meta_data` + `save()` only, no placeholder host, `/invoices/` fallback gone from src and docs), Framework correctness, Tests & hygiene · scope: `tests/Stubs/wc-classes.php` is outside the Files list but is test-only and follows the "extend a stub" convention; no other test depended on the old note semantics · `Gateway::ID` guard in `render()` pinned by the "another payment method" case · self-critique claims verified · walkthrough n/a (`none`)

### Answers to the pressure-test questions
1. Both. The url-write count (`toBe([META_INVOICE_URL])`) is proven by `storeInvoiceUrl()`'s differ check alone — the stub records every `update_meta_data()` call, so without the check it would be two. The single note depends on the stub change, which now mirrors real WC (see 2); the test is truthful, not stub-induced.
2. Yes. `WC_Order::update_status()` → `set_status()` only sets `status_transition` (which carries the note) when `object_read` and `from !== to`; `status_transition()` adds the note only from that array. An unchanged status adds no note.
3. Yes. `render()`: ID line under `elseif ($invoiceId !== '')`, link only when `$invoiceUrl !== ''`, empty state only when number, id and error are all empty — matches the inventory and is pinned by "shows the invoice id without a link … even with a base url configured" (asserts no `<a ` and no empty state).

## Step 4 — approved (2026-12-15)

snagio: ticked
commit: 08fe91b

## Browser test (2026-12-15)

- **Result:** BLOCKED — no Vorgio checkout succeeds against the local app (positions rejected), so the "View in Vorgio" link and the webhook backfill could not be exercised
- **Guide:** plans/issues/browser-tests/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
- **Base URL / roles:** http://localhost:8080 · admin, guest
- **AC source:** plan + snapshot 2026-12-15 (TC-1, TC-2, TC-7 derived)
- **Tested by:** Claude (Playwright MCP)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | no placeholder host; settings help text | PASS | tooltip reads "Change only for testing against another Vorgio instance."; no `vorgio.example` in the page |
| TC-2 | plugin header links | PASS | author → `https://vorgio.app/`, Visit plugin site → `https://vorgio.app/docs/integrations/payment-provider/10-woocommerce` |
| TC-3 | url stored, "View in Vorgio" renders (classic checkout) | BLOCKED | order #15 failed: app requires `invoice.positions.*.id/date/description` and the plugin sends name/mode/amount_cents/quantity (app 56e3d8b, before this issue) |
| TC-4 | link is team-scoped, opens the invoice | BLOCKED | no invoice, so no link (TC-3) |
| TC-5 | block checkout | BLOCKED | "There are no payment methods available": the plugin registers no block payment method (`wcBlocksRegistry` empty), a gap from before this issue |
| TC-6 | webhook payload url / D5 backfill | BLOCKED | needs an invoice linked to an order (TC-3); no webhook registered; covered by unit tests |
| TC-7 | no link without stored url (D4, negative) | PASS | order #15 panel shows the checkout error, has no link, and the page has no `/invoices/` link |

### Carry forward
- bug · TC-3, TC-4, TC-6 — checkout against the current app: `POST /v1/checkouts` rejects the plugin's positions (`invoice.positions.*.id`, `.date`, `.description` required by `InvoicePositionData::rules()`, app 56e3d8b). Outside this issue's diff; blocks every real checkout (guide TC-3)
- improvement · TC-5 — the plugin has no WooCommerce Blocks payment-method integration, so the block checkout (`/checkout/`) offers no payment method. Outside this issue (guide TC-5)

## Triage (2026-12-15)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | bug · `src/Checkout/LineItemMapper.php` — positions lack the required `id`, `date`, `description` (app contract since `be2e8dd`, docs `03-checkouts-endpoint`), so every real checkout fails with 422; it also sends a unit price plus `quantity`, a field the app ignores, so a line with qty 2 would be invoiced once | Browser test (TC-3, TC-4, TC-6) | fix | defect in the checkout this issue's link depends on; default: `amount_cents` = line subtotal, `description` = "<qty>× <name>", `date` = order created date, `id` deterministic per order item (UUIDv5 from the operation id + WC item id) because the app hashes the body for idempotency replay · M |
| 2 | bug · `src/Webhook/WebhookController.php:139,158` — a repeated `invoice.sent` (trigger paid) or `invoice.paid` (order past trigger) adds a second order note | Step 4 — implemented | fix | idempotency non-negotiable; default: store processed event ids in order meta `_vorgio_webhook_events` (last 20) and skip a known id before any change · S |
| 3 | debt · `src/Support/SdkFactory.php` — a saved settings form keeps `https://app.vorgio.example` in `api_base_url` | Plan cut scope + Step 3 — implemented | fix | default: treat exactly that stored value as empty (falls back to `https://vorgio.app`), no upgrade routine · S |
| 4 | design · vorgio-app web routes — a test-mode invoice's `url` opens only in a session already switched to test mode | Plan cut scope | file | separate feature: a mode-switching link in the app's web routing (`ResolveWebTenantFromUrl`), a surface this issue does not touch · M |

Already done / elsewhere: block checkout (TC-5) owned by 01a2644f-69f8-72ed-87f8-d5aea884f97f; app docs worked examples on `app.vorgio.example` owned by 01a2644f-6ac8-721d-a633-db87bf247908.
Planning signal: the plan drew its frame at the link and never checked that a checkout against the current app succeeds at all, the path the link depends on (no environment existed to try it).

## Decision (2026-12-15)

**Triage answer (user, 2026-12-15): fix everything.** Items 1–3 become Steps 5 and 6 with the defaults in the triage table; item 4 (test-mode link) is fixed here too as Step 7 in vorgio-app instead of being filed: `?mode=test` on the url plus a GET mode switch for team members in `ResolveWebTenantFromUrl`.

## Step 5 — started (2026-12-15)

base_sha: e3016a7f7fd1d52fc862330cb0e37c4fc103a5a7
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
dirty: plans/issues/browser-tests/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 5 — implemented (2026-12-15)

base_sha: e3016a7f7fd1d52fc862330cb0e37c4fc103a5a7

### Changed
- `src/Checkout/LineItemMapper.php` — positions in the app's shape (`id`, `date`, `mode: fixed`, `description`, `amount_cents`), no `name`/`quantity`; `amount_cents` is the line subtotal (no per-unit rounding); description "<qty>× <name>", shipping/fee/discount/"Order N" labels kept (empty fee name → "Fee"), clipped to the app's 1000 chars; `id` = `Uuid::v5(NAMESPACE_VORGIO_OP, "<operationId>:wc-item:<item id>")`, `:wc-discount`, `:wc-order` for the fallback; `date` = order created date (`Y-m-d`, site tz), or the operation id's snapshot day when the order has none. Takes the operation id as a new argument.
- `src/Checkout/PayloadBuilder.php` — `build()` takes the operation id and hands it to the mapper; other keys unchanged.
- `src/Checkout/CheckoutHandler.php` — resolves `operationIdFor()` before building the payload and passes it in.
- `tests/Unit/LineItemMapperTest.php` — rewritten: app rule-set check for every position, 3 × 10,00 € → 3000, no per-unit drift (3 × 3,33 → 1000), labels/dates, position sum = order net total (2749) with shipping+fee+discount, identical builds, distinct ids across rows/orders, fallback, date fallback.
- `tests/Unit/PayloadBuilderTest.php` — calls pass an operation id; new test: positions come from the mapper with ids derived from it.
- `tests/Unit/CheckoutHandlerTest.php` — new test: hook fired twice → request body byte-identical, position id derived from the stored operation id.
- `tests/Stubs/wc-classes.php` — item stub `id`/`get_id()`; order stub `dateCreated`/`get_date_created()`, `total`/`get_total()`, `totalTax`/`get_total_tax()`.

All new tests failed on the base code (10 ⨯ with `src` stashed), pass now.

### Fixed alongside
- none

### Carry forward
- bug · M · `src/Checkout/PayloadBuilder.php:52-61` — invoice total ≠ WC order total when the shop does not calculate tax (or prices include tax): walkthrough order 16 = 39,98 € (WC `calc_taxes=no`, total_tax 0), Vorgio invoice TEST-8 = 39,98 net + 19 % = 47,58 €. The plugin always sends the gateway's `tax_rate` on top of net subtotals. Violates "A wrong invoice is worse than none" — needs a decision (derive tax_rate from the order / refuse orders whose net+tax ≠ total / send 0 % when the shop does not tax).
- bug · S · checkout flow (source not traced) — walkthrough order 16 ended `processing` with a WC "Payment complete." note right after the plugin's on-hold note, no Vorgio webhook note; expected to stay on-hold until `invoice.sent`. Unrelated to positions — why not now: outside the step, needs a trace.

### Verification
```
vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php → Tests:    30 passed (147 assertions)
composer stan → [OK] No errors
composer lint → "files":[] (clean)
```
Classic checkout walkthrough (Playwright, local shop + local app) → order 16 created invoice TEST-8 with one position `{"id":"d509476d-359b-5c1b-93e1-9d6979cd667e","date":"2026-12-15…","mode":"fixed","description":"2× Vorgio test product","amount_cents":3998}` · tree 673dddfe216674a2781338d46d0c0c4cc4017679
tree: 673dddfe216674a2781338d46d0c0c4cc4017679

### Self-critique
- Used the SDK's `Vorgio\Util\Uuid::v5` with its `NAMESPACE_VORGIO_OP` instead of `OperationDerivation::positionUuid($index)`: the plan asks for ids from the WC item id, which stay stable if item order changes; the bundled SDK is already scoped (`CheckoutHandler` uses `Uuid::v7`), no new dependency.
- Order date via `WC_DateTime::format('Y-m-d')` — WC sets the site timezone on the object, so the day is the shop's local day; the stub returns a `DateTimeImmutable` with the same contract.
- An order whose earlier checkout already went out with the old body under the same operation id now sends a different body; the old body was always a 422 (missing `id`/`date`), which the idempotency middleware should not cache — least sure about that assumption.
- The mapper does not itself refuse an order whose position sum differs from the order net total; that guard belongs with the tax-rate carry-forward.

### Pressure-test questions for the reviewer
1. Does `sum(line subtotal) − discount_total + shipping + fees` equal WC's net total for orders with percentage coupons and fractional-cent prices (per-line `round()` vs WC's own rounding)?
2. Does the app's idempotency middleware cache 422 responses (would a retry of a pre-fix failed order be refused with 409)?
3. Are ids collision-free between a shipping/fee item and a product item? (All use the WC item id, unique per order.)

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Place order" with "Pay by invoice (Vorgio)", cart 2 × VORGIO-TEST-1 | invoice issued for the cart | first name `WT-5c81e` | order 16 meta `_vorgio_invoice_number` TEST-8, `_vorgio_invoice_url` set, note "Vorgio invoice TEST-8 issued and queued for delivery."; app invoice position "2× Vorgio test product", 3998 cents, UUIDv5 id | `/checkout/order-received/16/?key=…` | pass (positions); see carry forward for tax total and status |

Console: [LOG] JQMIGRATE: Migrate is installed, version 3.6.0 (×3) · [INFO] [WooCommerce] Dependency detection enabled. Warnings will be shown for scripts that access wc.* globals without proper dependencies. — 0 errors, 0 warnings

## Step 5 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `src/Checkout/LineItemMapper.php:84,121` — added the missing `/* translators: … */` comments to the touched `Shipping (%s)` and `Order %s` strings (+2 lines) — `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/PayloadBuilderTest.php tests/Unit/CheckoutHandlerTest.php` → 30 passed (147 assertions); `composer stan` → [OK] No errors; `composer lint` → "files":[]

### Fixed alongside
- none

### Carry forward
- design · S · `src/Checkout/LineItemMapper.php:47` — no guard that the position sum equals the order net total (`round((get_total() − get_total_tax())·100)`); per-line `round()` of unrounded WC line subtotals (round-at-subtotal on) or a coupon split can drift by a cent — decision (refuse with an order note vs. add a rounding row); belongs with the tax/total guard of open issue 01a2644f-6a33-72db-969c-1caa9f270858

### Checked
Goal and every sub-bullet met (shape `id,date,mode,description,amount_cents`, no name/quantity; subtotal as amount; "<qty>× <name>"; order created date; UUIDv5 from op id + WC item id / `wc-discount` / `wc-order`; op id resolved before the payload in CheckoutHandler) · tree MATCH: Verify re-run myself (30 passed, stan OK, lint clean), walkthrough taken from the log (logged, tree match) · static analysis [OK] No errors · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis · shape checked against `vorgio-app/app/Data/InvoicePositionData.php::rules()` (id uuid, date, mode enum, description max 1000, amount_cents integer, negative allowed with net ≥ 0 guard in `ValidatesInvoicePositions`) · `Vorgio\Util\Uuid::v5`, `NAMESPACE_VORGIO_OP`, `OperationDerivation::snapshotDateString` exist in `vorgio-php/src`, which `scoper.inc.php` bundles whole · id keys `<op>:wc-*` cannot collide with the SDK's `<op>:position:<i>` / `<op>:<purpose>` derivations · PayloadBuilder's other keys unchanged · short-pass walkthrough present in the log and reads as evidence · implementer's two carry-forwards are already known to the orchestrator (tax total, on-hold→processing), not re-logged.

### Answers to the pressure-test questions
1. For WC's usual storage (line subtotals and discount_total stored at the shop's price decimals) the sum is exact, as the 2749 test shows; `discount_total` is excl. tax, matching the net subtotals. With "round tax at subtotal" on, WC stores unrounded line values and rounds only the order total, so per-line `round()` can differ by ±1 cent. No guard exists — carried forward with the tax/total guard.
2. No. `vorgio-app/app/Http/Middleware/Idempotency.php:93-107` stores responses only for 2xx; a 422 is not cached, so a retry of a pre-fix failed order with the new body is processed, not refused with 409.
3. Yes. Products, shipping and fees are all `WC_Order_Item` rows with ids unique per order (one table), discount and fallback use fixed non-numeric keys, and the op id differs per order; the test "gives positions ids that differ between rows and between orders" pins it.

## Step 5 — approved (2026-12-15)

snagio: ticked
commit: 157563b

## Decision (2026-12-15)

**Step 8 added (user, 2026-12-15): fix the paid-at-checkout bug here.** Found in the Step 5 walkthrough (order 16 → processing with "Payment complete."). Cause: on-hold set in `woocommerce_checkout_order_processed`, before WC's `needs_payment()` check, so core calls `payment_complete()`. Chosen: issue the invoice from `Gateway::process_payment()` so the order is `pending` until Vorgio answers; alternative "keep the hook but leave the order pending and set on-hold in process_payment" splits one transition over two places and was not chosen.

## Step 6 — started (2026-12-15)

base_sha: 157563bb95fcb132d239d4a77c37af0696cb38c9
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 6 — implemented (2026-12-15)

base_sha: 157563b

### Changed
- `src/Webhook/WebhookController.php` — new `META_HANDLED_EVENTS` (`_vorgio_webhook_events`, JSON list, last 20 via `HANDLED_EVENTS_KEPT`). `dispatch()` checks `wasHandled()` after signature verification and order resolution and before any write: an already-recorded id is logged and acknowledged with 200. `onInvoiceSent`/`onInvoicePaid` call `recordHandled()` first, before `update_status()`/`payment_complete()`, so the id goes out with the first save of the change (also the saves WC runs inside those calls). Events without an id are never deduped or recorded.
- `src/Support/SdkFactory.php` — base URL resolution moved to private `baseUrl()`: empty, or the stored `LEGACY_PLACEHOLDER_BASE_URL` `https://app.vorgio.example` (trailing slash / blanks tolerated), falls back to `DEFAULT_BASE_URL`; any other host is kept.
- `tests/Unit/WebhookControllerTest.php` — 6 tests (all failing before): repeated `invoice.sent` with trigger `invoice.paid` → one note, one save; repeated `invoice.paid` on a `processing` order → one note; a new event id after a repeat is handled; the id is in the meta of the same save; list capped at 20 (oldest dropped); id-less events handled every time and not recorded.
- `tests/Unit/SdkFactoryTest.php` — placeholder with/without trailing slash/blanks → `https://vorgio.app` (failing before); another host on the same domain is kept.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/WebhookControllerTest.php tests/Unit/SdkFactoryTest.php → Tests:    30 passed (73 assertions)
composer stan → [OK] No errors
composer lint → {"files":[]} (clean)
```
tree: f037ff8312a554775624a11c50c304b37c4f7dfe

### Self-critique
- Stored the id list as a JSON string, not a native array: `WC_OrderStub::get_meta()` is typed `string` and every caller relies on it, and a JSON list is just as bounded. `JSON_UNESCAPED_SLASHES` keeps `wp_unslash` in the meta layer from altering the stored text. An id containing `"` or `\` would be unslashed into invalid JSON; decoding then yields `[]`, so dedupe is lost for that order but nothing breaks. Vorgio ids are `evt_…`/UUIDs.
- The acceptance criterion `grep -r "vorgio.example"` now also finds `SdkFactory::LEGACY_PLACEHOLDER_BASE_URL` and its tests. That is what this step asks for (recognising a stored placeholder means naming it). The constant is private, documented as legacy and never used as a default. Splitting the literal to dodge the grep would hide it, not remove it.
- Not handled: two deliveries of the same event racing in parallel requests can both pass `wasHandled()` before either saves. That would need a lock, which is out of scope. Vorgio retries sequentially after a failure.
- Unhandled event types are not recorded. They change nothing, so recording them would only push real ids out of the 20.

### Pressure-test questions for the reviewer
1. Does every write path in `onInvoiceSent`/`onInvoicePaid` run after `recordHandled()`, so that in real WooCommerce `update_status()`'s internal save already carries the id? (The stub's `update_status` does not save, so the "same save" test covers only the explicit `save()`.)
2. Is a duplicate rejected before `storeInvoiceUrl()`, `update_status()`, `add_order_note()` and `payment_complete()`? See the "one save" assertions in the two repeat tests.
3. Is the placeholder check too narrow (only `https://`, exact host) or too wide (does it catch a real custom host)?

## Step 6 — reviewed (2026-12-15)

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
Goal (both triage items) met: dedupe in `dispatch()` after signature check and order resolution, before any write; id recorded first in `onInvoiceSent`/`onInvoicePaid`, so it goes out with the change's save; list capped at 20; id-less events pass undeduped · `vendor/bin/pest tests/Unit/WebhookControllerTest.php tests/Unit/SdkFactoryTest.php` → 30 passed (73 assertions) · `composer stan` → [OK] No errors · `composer lint` → files [] · conventions: Non-negotiables (webhook idempotency now covered; "no placeholder hosts": see below), Framework correctness, Tests & hygiene, Static analysis · self-critique: JSON-string meta is bounded and decodes defensively to []; parallel-delivery race accepted (needs a lock, Vorgio retries sequentially, the issue does not ask for it); unhandled types not recorded, which is correct · grep acceptance criterion: `grep -rn vorgio.example` (outside vendor/dist/build/plans) now finds only `SdkFactory::LEGACY_PLACEHOLDER_BASE_URL` (private, never a default, documented as legacy) and its tests. That literal is the recognition constant triage item 3 (user-approved) requires, not a placeholder host the plugin uses. The criterion and Step 3's `! grep` Verify predate that decision and should be read as "no placeholder host used as a default or in docs" · walkthrough n/a (none).

### Answers to the pressure-test questions
1. Yes. `recordHandled()` is the first statement in both handlers (`src/Webhook/WebhookController.php` onInvoiceSent/onInvoicePaid), before `storeInvoiceUrl()`, `update_status()`, `add_order_note()` and `payment_complete()`. In real WC, `update_status()` and `payment_complete()` call `save()` internally, which persists the pending meta, so the id goes out with the first save of the change. The stub's `update_status` does not save, so the test covers only the explicit `save()`. The code order is what guarantees the real case.
2. Yes. `wasHandled()` returns from `dispatch()` before the `switch`, so no handler runs. The repeat tests assert `get_saved_meta()` count 1 and a single note.
3. It is deliberately exact. Only `https://app.vorgio.example` (trailing slash or blanks) was ever written as the default, and `http://` never was. `staging.vorgio.example` is kept (test). It cannot catch a real host.

## Step 6 — approved (2026-12-15)

snagio: ticked
commit: 8aedba3

## Step 7 — started (2026-12-15)

base_sha: 2677e58045ddcfd1e3dfa1b297d41f2487453c11
repo: ../vorgio-app (this step's files live there; plugin HEAD 8aedba3269d46c8c3338f3f237933d65476f11ac)
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
app dirty: none

## Step 7 — implemented (2026-12-15)

base_sha: 2677e58 (../vorgio-app; full sha in "Step 7 — started")

### Changed
- `../vorgio-app/app/Http/Resources/InvoiceResource.php` — `appUrl()` adds `mode=test` to the route parameters when `$this->mode === Mode::Test`; live invoices keep the bare URL; docblock names the middleware that reads it.
- `../vorgio-app/app/Http/Middleware/ResolveWebTenantFromUrl.php` — new `switchModeFromQuery()`, called only inside the member branch (URL team found and `belongsToTeam`), before `setMode(SetWebTenant::sessionMode())`: on a GET with a session and a string `mode` that `Mode::tryFrom` accepts, it writes the mode into the session. Class docblock names the cross-site flip risk (visible amber badge, same reach as the topbar switcher).
- `../vorgio-app/tests/Feature/Mode/ModeFromInvoiceLinkTest.php` (new) — resource url carries `?mode=test` only for test invoices; member in a live session opens a test invoice by its url → 200 and session `test`; non-member gets the same refusal as the bare url (404 — the foreign test invoice is not found under the live mode before `EnsureTeamMembership` runs) and the session stays `live`; `?mode=bogus` → 404, session unchanged; a live invoice's url from a test session leaves the mode `test`; POST with `?mode=test` straight through the middleware sets the team but leaves mode and session `live`.
- `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php` — `GET /v1/invoices/{id}` with a test-mode token returns `data.url` ending in `?mode=test`.
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md` — one sentence each: a test-mode invoice's link ends in `?mode=test` and opens Vorgio in test mode (DE formal, "Testmodus" as elsewhere in the docs).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
php artisan test --compact tests/Feature/Api/V1/InvoiceUrlApiTest.php tests/Feature/Mode/ModeFromInvoiceLinkTest.php tests/Feature/Mode/ModeScopeTest.php → {"tool":"pest","result":"passed","tests":18,"passed":18,"assertions":51}
vendor/bin/pint --dirty --format agent → {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php app/Http/Middleware/ResolveWebTenantFromUrl.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
php artisan test --compact tests/Feature/Teams/CrossTeamTenantTest.php tests/Feature/Mode/TestModeWebhookRoutingTest.php tests/Feature/Mode/TestModeCheckoutTest.php tests/Feature/Livewire/Invoices/InvoiceDetailTest.php → {"tool":"pest","result":"passed","tests":149,"passed":149,"assertions":527}
composer stan (plugin, whole project) → [OK] No errors
```
Failing first: before the code change, ModeFromInvoiceLinkTest failed 2 (url without `?mode=test`; 404 instead of 200) and the new InvoiceUrlApiTest case failed (url without `?mode=test`); the guard tests (non-member, bogus, live url, POST) passed before and after, as guards should.
Mutation check: removing `! $request->isMethod('GET') ||` makes "switches the mode on a GET only" fail (5/6 passed); restored.
Consumer tests added beyond the plan's Verify: CrossTeamTenantTest (the middleware's team/mode binding), TestModeWebhookRoutingTest and TestModeCheckoutTest (test-mode payloads carrying the resource), InvoiceDetailTest (the page the link opens).
Scribe: not regenerated — field name and type unchanged, the samples are live invoices.
app_tree: 77555ea4d4de2589b6fd720d82b6f082c6bd2072 (vorgio-app working tree incl. untracked, temp index)
tree: c969851cf871aceb9976ea4dcb6b29fd2f5e874f

### Self-critique
- The switch fires on any team-scoped GET with `?mode=…` by a member, not only on the invoice page. Limiting it to `invoices.show` would be narrower but adds a route-name coupling; the reach equals the topbar switcher, so I kept it general as the plan describes.
- `?mode=live` is honoured too (a valid value), which the resource never emits; harmless and symmetric with the switcher.
- The query parameter stays in the address bar after the switch (no redirect to strip it). A reload re-applies the same mode; a member who toggles back to live and then reloads that URL is flipped to test again. Considered a redirect, rejected as scope creep for a step that only has to make the link open.
- HEAD requests do not switch (`isMethod('GET')` is false for HEAD). Intended.
- Least sure: the non-member refusal is 404, not 403, for a foreign test invoice in a live session; the test pins "same as the bare url" and asserts 404 explicitly, so a later change of that order would surface here.

### Pressure-test questions for the reviewer
1. Can a non-member, or a member of a different team in the URL, ever get the session flipped? The call sits inside `if ($team !== null && $user->belongsToTeam($team))` — check no other path reaches `switchModeFromQuery`.
2. Does a POST/PATCH/Livewire update with `?mode=test` stay inert? (Livewire updates are POST to `/livewire/update`, no `{current_team}` param.)
3. Is the session write early enough that the bound `{invoice}` resolves under the new mode — i.e. does `setMode(SetWebTenant::sessionMode($request))` run after the put, and does `SetWebTenant` later read the same session value?

## Step 7 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- design · S · `../vorgio-app/app/Http/Resources/InvoiceResource.php:85` — a live invoice's url stays bare, so a member whose session is in test mode gets a 404 from a live order's "View in Vorgio" link (pinned by ModeFromInvoiceLinkTest "leaves the mode alone when a live invoice is opened by its url"); emitting `?mode=live` too would fix it, and the middleware already honours it. The same `?mode=` left in the address bar also re-flips the session on reload after the user toggles back — why not now: decision (the plan says live links stay bare)

### Checked
Goal: test invoice url carries `?mode=test`, live url bare; middleware writes a valid mode on member GETs only, before `setMode()`; EN/DE docs clause present (DE formal, "Testmodus") · Verify: tree MATCH; ran `php artisan test --compact tests/Feature/Api/V1/InvoiceUrlApiTest.php tests/Feature/Mode/ModeFromInvoiceLinkTest.php tests/Feature/Mode/ModeScopeTest.php` → passed 18/18, 51 assertions; `vendor/bin/pint --dirty --test --format agent` → passed; phpstan on the 2 changed app files → 0 errors; no slow commands · Static analysis: plugin `composer stan` → [OK] No errors (plugin untouched in this step) · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis (plugin rules n/a; app conventions Pint/Larastan applied) · self-critique: verified. The switch is general across team-scoped GETs, `?mode=live` is honoured, HEAD does not switch, non-member gets 404 as with the bare url. Reach equals the topbar switcher (`resources/views/components/⚡mode-switcher.blade.php` writes `session('mode')` with no role check) · scope: only the step's 6 files · walkthrough n/a (none).

### Answers to the pressure-test questions
1. No. `switchModeFromQuery` has one caller, inside `if ($team !== null && $user->belongsToTeam($team))` (ResolveWebTenantFromUrl.php:51-54). A guest or a non-member of the URL's slug never reaches it. The test "gives a non-member the same refusal…" asserts 404 and session `live`.
2. Yes, they stay inert. `! $request->isMethod('GET')` returns early, pinned by "switches the mode on a GET only" (POST through the middleware leaves the session and resolver `live`). Livewire updates go to `/livewire/update` with no `current_team` parameter, so `$slug` is null and the member branch isn't entered at all.
3. Yes. `session()->put('mode', …)` runs inside the member branch, and `$this->resolver->setMode(SetWebTenant::sessionMode($request))` runs right after on the same request (line 57). `SetWebTenant::sessionMode` reads the same `session('mode')`, so a later `SetWebTenant` run reads the same value. The "opens a test invoice by its url from a live session" test gets 200 with the bound test invoice, which proves the binding resolved under `test`.

## Step 7 — approved (2026-12-15)

- App commit: `811494e` (../vorgio-app, branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`)

## Step 7 — approved (2026-12-15)

snagio: ticked
commit: e76634e

## Step 8 — started (2026-12-15)

base_sha: e76634eb757015943dbd752635332de34ad3e67a
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 8 — implemented (2026-12-15)

base_sha: e76634eb757015943dbd752635332de34ad3e67a

### Changed
- `src/Gateway.php` — `process_payment()` now calls `CheckoutHandler::handle()` for the order; success → `success` + return URL (no `payment_complete()`), failure / unknown order → `wc_add_notice` error + `failure`. The old read of `_vorgio_checkout_error` written by the hook is gone; docblocks rewritten.
- `src/Checkout/CheckoutHandler.php` — `register()` (the `woocommerce_checkout_order_processed` hook) removed; `handle(WC_Order $order): bool` (true = issued + on-hold, false = not a Vorgio order or failed → order `failed` with note). Class docblock explains why it must not run before `needs_payment()`.
- `src/Plugin.php` — no longer registers `CheckoutHandler`; docblock updated.
- `tests/Unit/GatewayTest.php` — new: process_payment on a pending order calls Vorgio once, on-hold, `is_paid()` false, no paid date; refused checkout → `failure` + notice, order failed; retry after a 429 replays the same `Idempotency-Key` and ends on-hold; unknown order → failure, no call; `Plugin::boot()` registers no `woocommerce_checkout_order_processed` hook. All four behaviour tests failed before the src change (size 0 / arrays not identical / key mismatch / hook present).
- `tests/Unit/CheckoutHandlerTest.php` — calls the new `handle($order)` signature, asserts its return value (true / false / false for another method); "hook fires twice" titles reworded.
- `tests/Pest.php` — the SDK mock / order / problem / response helpers moved here from CheckoutHandlerTest so GatewayTest can run alone; `vorgio_wc_test_notices` reset per test.
- `tests/Stubs/wc-classes.php` — `WC_OrderStub::get_date_paid()`, set by `payment_complete()`.
- `tests/Stubs/wp-functions.php` — `wc_add_notice()` stub that records notices.
- `readme.txt` — Unreleased changelog line for the fix (outside the step's Files list; one line, user-visible fix). FAQ "failed + friendly retry message" still holds.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/CheckoutHandlerTest.php → Tests:    22 passed (99 assertions)
composer stan → [OK] No errors
composer lint → {"files":[]} (clean)
```
Docker shop classic checkout (/classic-checkout/, VORGIO-TEST-1, Pay by invoice) → order 17 `on-hold`, `is_paid()=false`, `date_paid=NULL`, invoice TEST-9; notes: "Vorgio invoice TEST-9 issued and queued for delivery. Order status changed from Pending payment to On hold." plus two mail-send failures (no MTA in Docker); no "Payment complete." note; mini-cart empty afterwards (core `wc_clear_cart_after_payment`); console 0 errors · tree f2b25478185cdfcaeeb16677c4ae3ebcaec49015
UI walkthrough: deferred to the review's full pass
tree: f2b25478185cdfcaeeb16677c4ae3ebcaec49015

### Self-critique
- WooCommerce flow read from the installed source: `WC_Checkout::process_order_payment()` (class-wc-checkout.php:1253) only redirects on `success`, never calls `payment_complete()`; `process_order_without_payment()` (the old path) did. Store API `Checkout.php:755` checks `needs_payment()` with the order `pending` before `process_payment`, so the block checkout issue is unblocked, not blocked.
- Cart: unlike BACS, the gateway does not empty the cart itself. Core `wc_clear_cart_after_payment` empties it on the order-received page (verified: mini-cart empty after checkout). Kept out to avoid a `WC()` stub; a reviewer may prefer the explicit BACS pattern.
- Zero-total orders: `needs_payment()` is false, core completes them without calling `process_payment`, so no invoice is issued for a 0 € order (before, the hook issued one). Not reachable in practice — gateways are not offered when the cart needs no payment.
- `handle()` still checks the payment method and returns false (→ customer notice) for a non-Vorgio order; only reachable if some caller misroutes, kept as a guard against issuing an invoice for another method.
- Moving helpers into `tests/Pest.php` widens the diff; checked no duplicate function names across tests.

### Pressure-test questions for the reviewer
1. In the classic checkout, does anything after `process_payment` returning `success` for an `on-hold` order still call `payment_complete()` (e.g. a filter on `woocommerce_payment_successful_result`)? Order 17's notes say no.
2. Failure path: the order goes `failed`, WC keeps `order_awaiting_payment`; does the second Place-order reuse the same order (and therefore the same operation id) rather than create a new one?
3. Pay-for-order page (`order-pay`): WC sets the payment method before `process_payment`, so `handle()`'s method check passes — confirm.

## Step 8 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- bug · M · `src/Checkout/LineItemMapper.php:58` — position ids derive from the WC item id (`wc-item:<id>`), but a resumed classic checkout (`WC_Checkout::create_order`, `woocommerce_resume_order` → `$order->remove_order_items()`) recreates the line items with new ids, so a retry after a failure whose first request did reach Vorgio (timeout / 5xx after commit) sends a different body under the same `Idempotency-Key`; predates this step (the old hook ran on the resumed order the same way); in the walkthrough the first attempt never reached the server, so the retry succeeded — over budget, needs a design choice (derive from product id + position index, or reuse the stored body)

### Checked
Goal and every bullet true: `process_payment()` calls `CheckoutHandler::handle()`, hook registration gone (`Plugin::boot()`, test pins it), success → on-hold + return URL, no `payment_complete()`; failure → `failed` + note + `failure` + notice; retry replays the operation id · `vendor/bin/pest tests/Unit/GatewayTest.php tests/Unit/CheckoutHandlerTest.php` → 22 passed (99 assertions) (run myself) · `composer stan` → [OK] No errors · `composer lint` → `{"files":[]}` · Docker classic checkout: implementer's order 17 (logged, tree match) plus my own walkthrough below (order 18) · conventions: Non-negotiables (one order one invoice: replay verified live; no secrets in notes/logs), Framework correctness (`wc_add_notice`, hooks in `boot()`, strict_types), Tests & hygiene (stubs extended: `get_date_paid`, `wc_add_notice`; responses in `data` envelope), Static analysis · self-critique: WC flow claim verified in `class-wc-checkout.php:1253-1300` (no `payment_complete()` on `success`); cart cleared by core on order-received (verified: mini-cart badge empty); zero-total and method-guard notes accepted; helper move to `tests/Pest.php` has no duplicate names (suite green) · readme changelog line is outside Files but is the user-visible note for this fix, FAQ "failed + retry message" still holds; README.md / readme.txt "on-hold" wording now true · no leftover reader of the old `_vorgio_checkout_error` gate in `process_payment` · walkthrough: full pass, Playwright MCP (probe fresh)

### Answers to the pressure-test questions
1. No. `WC_Checkout::process_order_payment()` (class-wc-checkout.php:1253) only applies `woocommerce_payment_successful_result` and redirects; `process_order_without_payment()` is not reached because the order is `pending` at `needs_payment()`. No plugin in `wp-content/plugins` other than WooCommerce (and this plugin's stale `build/` / `dist/` copies) hooks that filter. Live: order 18 `on-hold`, `is_paid()=false`, `date_paid=NULL`, no "Payment complete." note.
2. Yes. `process_order_payment()` stores `order_awaiting_payment` before `process_payment`; `create_order()` (class-wc-checkout.php:419-446) resumes that order when the cart hash matches and the status is `pending`/`failed`. Live: failure then a second Place order both used order 18 with the same `_vorgio_operation_id` 01a27a8e-e131-7122-87e7-f32c436ed8d8. Caveat: the resume recreates line items (see Carry forward).
3. Yes. `class-wc-form-handler.php:606-613`: `$order->set_payment_method($payment_method); $order->save();` then `process_payment($order_id)`, so `handle()`'s `get_payment_method() === Gateway::ID` check passes.

#### UI walkthrough — classic checkout (full pass)
Tier: Playwright MCP (declared, probe fresh). Failure induced by temporarily setting the gateway's `api_base_url` to `http://host.docker.internal:9` (closed port) via WP-CLI, restored to `http://host.docker.internal:8000` right after the failed attempt.

Inventory (template = core `[woocommerce_checkout]`; the gateway adds one radio, `has_fields = false`): billing fields, order notes, payment-method radio (only `vorgio: Pay by invoice` offered), "Place order", coupon / login toggles (core), header/footer links (navigation).

| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Place order" with Vorgio unreachable (class 1: failure keeps the customer on the form) | order placed, or an error and the entered data kept | WT-r8q41 (order notes) | notice "We could not issue your invoice. Please try again or contact us if the problem persists."; order notes still `WT-r8q41`, first name `Wanda`; order 18 `failed`, `is_paid()=false`, note "Vorgio checkout failed: Could not reach Vorgio at http://host.docker.internal:9/api/v1/checkouts: cURL error 7 …" | /classic-checkout/ | ✓ |
| "Place order" retry after restoring the URL | order placed | WT-r8q41 | same order 18 resumed, `on-hold`, `is_paid()=false`, `date_paid=NULL`, invoice TEST-10, same operation id, `_vorgio_checkout_error` cleared, customer note `WT-r8q41`; notes: "Vorgio invoice TEST-10 issued and queued for delivery. Order status changed from Failed to On hold." — no "Payment complete."; mini-cart badge empty | /checkout/order-received/18/?key=wc_order_2B6RCHXDiw3Xm | ✓ |
| "Pay by invoice" radio | selects Vorgio | — | checked; only method offered | /classic-checkout/ | ✓ |
| coupon / login toggles, header/footer links | core navigation | — | inventory only, unchanged by this step | — | to-verify |

Console: `[LOG] JQMIGRATE: Migrate is installed, version 3.6.0` (×3); `[INFO] [WooCommerce] Dependency detection enabled. Warnings will be shown for scripts that access wc.* globals without proper dependencies.` on the order-received page. No errors.
Divergence: the failed attempt sent the "Failed order" admin mail twice (two "failed to send" notes around the one failure note; core mail hooks, no MTA in Docker) — predicted one; harmless, core behaviour on `failed`. Also: the order-received page is `/checkout/order-received/…` (the block checkout page), not under `/classic-checkout/`, because `get_return_url()` uses the shop's checkout page.

## Step 8 — approved (2026-12-15)

snagio: ticked
commit: 767567a

## Browser test (2026-12-15)

- **Result:** BLOCKED — classic checkout, stored url and the team-scoped test-mode link now pass; block checkout (owned by 01a2644f-69f8-72ed-87f8-d5aea884f97f) and webhook delivery (app accepts only https webhook URLs, local shop is http) could not run
- **Guide:** plans/issues/browser-tests/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
- **Base URL / roles:** http://localhost:8080 · guest, admin; app http://localhost:8000 · dev@example.com (Test mode)
- **AC source:** plan + snapshot 2026-12-15 (TC-1, TC-2, TC-7 derived)
- **Tested by:** Claude (Playwright MCP)
- **Re-run:** TC-3, TC-4, TC-5, TC-6 (blocked last run); TC-1, TC-2, TC-7 carried (steps 5–8 changed no settings field, plugin header or `OrderAdmin`)

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | no placeholder host; settings help text | PASS (carried from 2026-12-15) | — |
| TC-2 | plugin header links | PASS (carried from 2026-12-15) | — |
| TC-3 | url stored, "View in Vorgio" renders (classic checkout) | PASS | order #19 "Order received". Admin: On hold (unpaid), note "Vorgio invoice TEST-11 issued…", panel "Number: TEST-11" + **View in Vorgio →**. No console errors |
| TC-4 | link is team-scoped, opens the invoice | PASS | href `…/studio-becker/invoices/01a27a92-…?mode=test`. After login it opens "Rechnung TEST-11" (Order 19) in Test-Modus, no 404. The host is `host.docker.internal:8000` (the request host the container used), not APP_URL. This is a dev artifact |
| TC-5 | block checkout | BLOCKED | "There are no payment methods available", `wcBlocksRegistry` empty. Owned by 01a2644f-69f8-72ed-87f8-d5aea884f97f |
| TC-6 | webhook payload url / D5 backfill | BLOCKED | the app's webhook form validates `url:https` (`Teams\Webhooks::create`), so no webhook for the http local shop. Covered by `WebhookControllerTest` |
| TC-7 | no link without stored url (D4, negative) | PASS (carried from 2026-12-15) | — |

### Carry forward
- none

## Decision (2026-12-15)

**Steps 9 and 10 added (user, 2026-12-15): fix both late findings here.** Step 9: position ids from product/variation + occurrence, not WC item ids (Step 8 review: items are recreated on a retry). Step 10: `?mode=live` on live invoice links (Step 7 review: 404 for a member in a test session). Cent drift with round-at-subtotal stays with open issue 01a2644f-6a33-72db-969c-1caa9f270858.

## Step 9 — started (2026-12-15)

base_sha: 767567a8f853b3f8d15bfc17dd86453bdbe1e03e
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
dirty: plans/issues/browser-tests/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md

## Step 9 — implemented (2026-12-15)

base_sha: 767567a

### Changed
- `src/Checkout/LineItemMapper.php` — position ids no longer use the WC item id; keys are `product:<product id>:<variation id>:<n>`, `shipping:<method id>:<n>`, `fee:<n>` (n = 1-based occurrence of that prefix, counted over emitted positions), via new `occurrenceKey()`; `wc-discount` / `wc-order` unchanged; class docblock updated
- `tests/Stubs/wc-classes.php` — `WC_OrderItemStub` gets `productId` / `variationId` + getters; `WC_ShippingItemStub` gets its own constructor with `methodId` + `get_method_id()`; `WC_OrderStub` gets `remove_order_items()` / `add_item()` mirroring WooCommerce's resume path
- `tests/Unit/LineItemMapperTest.php` — fixtures carry product/method ids; new tests: recreated items with new item ids → byte-identical JSON; variations, repeated product, deleted product (id 0), two shipping lines of one method, two fees → the expected distinct keys
- `tests/Unit/CheckoutHandlerTest.php` — new test: handle, recreate items under new ids, handle again → byte-identical request body and same Idempotency-Key; old `wc-item:21` expectation moved to `product:0:0:1`
- `tests/Unit/PayloadBuilderTest.php` — not listed under **Files**, but it asserted the old `wc-item:9` key; fixture gets `productId: 90`, expectation `product:90:0:1`

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/PayloadBuilderTest.php → Tests:    33 passed (156 assertions)
composer stan → [OK] No errors
composer lint → {"files":[], ...} (clean)
```
Failing first: before the LineItemMapper change the new/updated tests ran `Tests:    5 failed, 22 passed (132 assertions)`.
Verify widened: PayloadBuilderTest.php added to the step's two test files because it pins a position id.
Classic-checkout walkthrough (order #20) · tree 5e48625fb64d9144d292948fe6351839cd4ec24a
tree: 5e48625fb64d9144d292948fe6351839cd4ec24a

### Self-critique
- Checked WooCommerce's real resume path (`WC_Checkout::create_order`, WC in the Docker shop): it resumes a pending/failed order only when `has_cart_hash()` matches (items + total), then `remove_order_items()` and recreates them. So the recreated cart is the same cart in the same order, and a changed cart gets a **new** order with a new operation id. The app's 409 idempotency conflict should therefore not be reachable through a changed cart; if it ever happens, `CheckoutHandler` maps it via `VorgioApiException` to a failed order with note `<message> (409)` and the customer sees the generic "We could not issue your invoice…" notice. Left as is (no change requested).
- Occurrence counted over emitted positions only (zero-cost shipping skipped before counting). Either choice is stable for an unchanged cart.
- Shipping key uses `get_method_id()` only, per plan, not the instance id: two lines of the same method are told apart by `n`. A legacy method id with a colon (`flat_rate:3`) cannot collide, because `n` is always the last, colon-free segment.
- Least sure: the walkthrough proves the new key reaches the app (stored position id = UUIDv5(op:`product:12:0:1`)), but it cannot force a real resume-with-recreation in the browser; that is proven only by the unit tests against the stub's `remove_order_items()` / `add_item()`.

### Pressure-test questions for the reviewer
1. Does any key still depend on WC item ids or on anything a recreated cart would change (the stub models only items; `get_date_created()` survives resume since the order row stays)?
2. Is the 409 reporting in `CheckoutHandler` / `Gateway::process_payment()` acceptable given the cart-hash analysis above?
3. Block checkout (Store API draft orders) has its own item-recreation logic; out of scope here, and the block checkout has no Vorgio method yet (issue 01a2644f-69f8-72ed-87f8-d5aea884f97f).

#### UI walkthrough — classic checkout (short pass)
| control | label promises | nonce | observed after | resulting URL | verdict |
|---|---|---|---|---|---|
| "Place order" with "Pay by invoice (Vorgio)", 1× VORGIO-TEST-1 (product 12), last name "Step9 WT-s9k4q" | invoice issued, order unpaid | WT-s9k4q | order #20 `on-hold`, last name "Step9 WT-s9k4q", operation id 01a27aa1-61cc-72f0-a1a4-48a38ecac99a, invoice TEST-12 (01a27aa1-63e6-7175-96b1-80c87f1926be); app stores position id `9ff58576-7650-5227-8668-f515df7b4d0b` = UUIDv5(op + `:product:12:0:1`) computed locally | /checkout/order-received/20/?key=wc_order_8ZHHFWzEoRBNX | ✓ |

Console: [LOG] JQMIGRATE: Migrate is installed, version 3.6.0 (×3); [INFO] [WooCommerce] Dependency detection enabled. Warnings will be shown for scripts that access wc.* globals without proper dependencies. Errors: 0, Warnings: 0
Divergence: the confirmation page never showed the text "Order number" within 20 s (wait_for timed out); the order itself was placed and read back by WP-CLI. Predicted: same id as the old key would differ; observed the new product key in the app.

## Step 9 — reviewed (2026-12-15)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- design · S · `src/Checkout/CheckoutHandler.php:77` — WooCommerce's cart hash (`WC_Cart::get_cart_hash`) covers cart contents and total only, so a retry with a changed billing address, or another shipping method at the same total, resumes the same order under the same operation id. If the earlier attempt was saved by the app but the plugin never saw the response (timeout), the app returns 409 (`Idempotency` middleware stores only 2xx), the order is marked failed with `<message> (409)`, and the customer gets the generic notice on every retry until the cart changes. This predates the step (the ids this step stabilizes are not involved) — why not now: decision (keep it as is / show a specific customer message / look up the existing invoice for the operation and adopt it)

### Checked
Goal: no key uses WC item ids any more (`product:<pid>:<vid>:<n>`, `shipping:<method>:<n>`, `fee:<n>`; `wc-discount`/`wc-order` unchanged); all three required tests present, plus deleted product (pid 0), shipping and fee duplicates · Verify run (tree MATCH): `vendor/bin/pest tests/Unit/LineItemMapperTest.php tests/Unit/CheckoutHandlerTest.php tests/Unit/PayloadBuilderTest.php` → 33 passed (156 assertions); `composer stan` → [OK] No errors; `composer lint` → files: [] · classic-checkout walkthrough (logged, tree match) · conventions Non-negotiables, Framework correctness, Tests & hygiene, Static analysis: all met (strict_types, stubs extended rather than mocked around, no new baseline/ignore) · scope: PayloadBuilderTest.php outside **Files** but only updates a pinned old key, accepted · self-critique: WC resume path verified in the container (`class-wc-checkout.php:434-446`: resumes only on matching cart hash and pending/failed status, then `remove_order_items()`), and the recreated items follow the cart's order, so the occurrence counters are stable; shipping-key colon claim checked (n is always the last segment, no collision) · walkthrough: short pass present in the log and reads like evidence

### Answers to the pressure-test questions
1. No. The keys use product id, variation id, shipping method id, the type prefix and the occurrence counter. All of them come from the cart, which a resume keeps unchanged (same cart hash). Item ids appear only in the stub's `id` argument, which the mapper no longer reads. The date comes from the order row, which survives the resume.
2. Acceptable for this step: a 409 goes through `VorgioApiException` → `markFailed` with `<message> (409)` in the order note, and the customer sees the generic notice. The cart-hash analysis holds for cart contents, but not for billing data or a shipping method at the same total. That gap predates this step and is carried forward above.
3. Agreed: out of scope, owned by issue 01a2644f-69f8-72ed-87f8-d5aea884f97f.

## Step 9 — approved (2026-12-15)

snagio: ticked
commit: 114f0cc

## Step 10 — started (2026-12-15)

base_sha: 811494ed8810bbad57a1c9460bdccaec788694a6
repo: ../vorgio-app (this step's files live there; plugin HEAD 114f0cc8cd2a8d0e4c2d7185fa1ef9893c86c8b1)
mode: fresh
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.log.md
dirty: plans/issues/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
app dirty: none

## Step 10 — implemented (2026-12-15)

base_sha: 811494e (vorgio-app; full sha in "Step 10 — started")
repo: ../vorgio-app (uncommitted on branch issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f)

### Changed
- `../vorgio-app/app/Http/Resources/InvoiceResource.php` — `appUrl()` always adds `'mode' => $this->mode->value`, so a live invoice's url ends in `?mode=live` (test stays `?mode=test`); docblock updated; the now unused `App\Enums\Mode` import removed. `invoices.mode` is NOT NULL default `live` and `StampsMode` sets it on create, so `->value` cannot hit null.
- `../vorgio-app/app/Http/Middleware/ResolveWebTenantFromUrl.php` — docblock only: the invoice url carries the invoice's mode and so opens from a session in either mode (it said only test-mode links carry it). No code change.
- `../vorgio-app/tests/Feature/Mode/ModeFromInvoiceLinkTest.php` — the resource test now expects `?mode=live` for the live invoice; the old "leaves the mode alone when a live invoice is opened" (which asserted the 404) became "opens a live invoice by its url from a test session and switches the session to live mode": the bare url still 404s from a test session (proves the parameter is what helps), the real url gives 200 and session `live`. File docblock updated.
- `../vorgio-app/tests/Feature/Api/V1/InvoiceUrlApiTest.php` — `invoiceUrlExpectedFor()` takes `Mode $mode = Mode::Live` and puts it in the route; the GET test's literal check now ends in `?mode=live`; the test-mode GET test checks both the helper with `Mode::Test` and a literal `…?mode=test`. Every other case (checkout, webhook payload, both list N+1 tests) goes through the helper and so now pins `?mode=live`.
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/03-checkouts-endpoint.md` — sample url ends in `?mode=live`; the sentence now says the link opens the app in the invoice's mode (`?mode=live` / `?mode=test`) and switches Vorgio to that mode (DE in formal "Sie" register, unchanged surrounding text).
- `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/04-webhooks.md` — sample url ends in `?mode=live` (the prose says "same link as the checkout response", so no other change).

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
php artisan test --compact tests/Feature/Mode/ModeFromInvoiceLinkTest.php → {"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":16}
php artisan test --compact tests/Feature/Api/V1/InvoiceUrlApiTest.php → {"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":30}
vendor/bin/pint --dirty --format agent → {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
vendor/bin/phpstan analyse app/Http/Resources/InvoiceResource.php app/Http/Middleware/ResolveWebTenantFromUrl.php --memory-limit=2G --no-progress → {"tool":"phpstan","result":"passed","errors":0}
vendor/bin/phpstan analyse --memory-limit=2G --no-progress (app, whole project) → {"tool":"phpstan","result":"passed","errors":0}
composer stan (plugin, whole project) → [OK] No errors
```
Verify narrowed: the plan's line passes two paths to one `php artisan test`, which the app conventions forbid ("Too many arguments"); ran one command per file instead.
Failing first: with HEAD's `InvoiceResource.php` restored, ModeFromInvoiceLinkTest failed 2 (url without `?mode=live`; 404 instead of 200) and InvoiceUrlApiTest failed 5 (GET, checkout, webhook payload, both lists: url without `?mode=live`); code restored, both green again.
Consumer tests beyond the plan's Verify (one command each): TestModeWebhookRoutingTest 3/3, TestModeCheckoutTest 5/5, CheckoutYearlyWebhookFlowTest 1/1, CheckoutsRecurringTest 15/15, Prezet/DocsRenderTest 63/63 — all passed.
Pin search (Review hardest): `grep -rnE "invoice\.url|data\.url|data\.\*\.url|toHaveKey\('url'|route\('invoices\.show'" tests` — the only resource-url pins are in the two files above; the other `invoices.show` hits are Livewire redirects, page links and the `LetterDispatchFailed` notification url, none of which read `InvoiceResource`.
Scribe: not regenerated — field name and type unchanged; `public/api-reference` and `.scribe` carry no invoice `url` sample (the only `"url"` there is a `payment_details` Stripe link).
app_tree: ec528b4d8a79caee0c744da624a56b60c82d21a6 (vorgio-app working tree incl. untracked, temp index)
tree: 51c933639ae93c81845fa7b082304a3e97d6f8e6

### Self-critique
- Considered keeping the live link bare and having the middleware fall back across modes instead; rejected — the plan and the user decision say the url carries `?mode=live`, and the middleware already accepts it.
- The webhook payload of every live invoice changes shape of its `url` value (additive query string). The plugin stores `url` verbatim and D5 rewrites `_vorgio_invoice_url` when the value differs, so live orders get one extra meta write on their next event — once, then idempotent. vorgio-php's changelog does not describe the url's query, so no SDK change.
- Least sure: the middleware docblock edit is outside the plan's Files list; it is comment-only and would otherwise misstate that only test links carry a mode.

### Pressure-test questions for the reviewer
1. Does any test outside the two files pin a live invoice's bare `url` (e.g. a webhook payload snapshot or `assertExactJson` on an invoice body)? My grep found none; `SendInvoiceChannelApiTest`'s `assertExactJson` is not an invoice body.
2. Is the DE sentence ("Der Link öffnet die App im Modus der Rechnung: …") in parity with the EN one and in the "Sie" register?
3. Should the plugin's own fixtures (`tests/Unit/*` webhook/checkout urls) show `?mode=live` for realism? They are opaque strings to the plugin, so I left them.

## Step 10 — reviewed (2026-12-15)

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
Goal met: `InvoiceResource::appUrl()` always passes `'mode' => $this->mode->value`, so a live invoice's url ends in `?mode=live`, and the test-mode url is unchanged. Both required tests are there (`ModeFromInvoiceLinkTest`: the resource url carries `?mode=live`, and a test session that opens it gets 200 with the session now `live`, while the bare url still gives 404). The EN/DE `03` sentence and the `03`/`04` samples are updated. Tree MATCH. I re-ran both test files myself, one command each: ModeFromInvoiceLinkTest 6/6 (16 assertions), InvoiceUrlApiTest 7/7 (30). Pint `--test` on the 4 changed PHP files passed. Larastan on InvoiceResource.php and ResolveWebTenantFromUrl.php: 0 errors. Plugin `composer stan`: [OK] No errors (no plugin change). Verify narrowed: the plan's line passes two paths to one `php artisan test`, so I ran one command per file. I took the consumer-test runs and the failing-first proof from the log. Conventions checked: Non-negotiables (server contract, additive field, no placeholder host), Framework, Tests & hygiene, Static analysis. Self-critique claims checked: `Mode` import removed and unused; `mode` is non-null per the implementer's note; the middleware edit is comment-only and corrects a sentence this step made false, so it is accepted as in scope. Review hardest: the only resource-url pins are in the two test files, and `invoiceUrlExpectedFor()` now defaults to `Mode::Live`, so the checkout, webhook and list cases pin `?mode=live`. `Handler.php` embeds the resource but asserts no url. Walkthrough: n/a (`none`).

### Answers to the pressure-test questions
1. None found. `grep` over `tests` for `['url']`, `data.url`, `data.invoice.url` and `"url"` hits only the two changed files and unrelated template/font urls. No `invoices/0193…` sample without `?mode=` is left in `prezet` or `../vorgio-php` docs.
2. Yes. "Der Link öffnet die App im Modus der Rechnung: Er endet bei einer Live-Rechnung auf `?mode=live` und bei einer Testmodus-Rechnung auf `?mode=test` und schaltet Vorgio in diesen Modus." matches the EN sentence clause for clause and uses no direct address, so it is consistent with the surrounding "Sie" text.
3. No. The plugin stores `url` verbatim and treats it as opaque, so its fixtures need no realism change. This is not worth a finding.

## Step 10 — approved (2026-12-15)

- App commit: `8bf63b8` (../vorgio-app, branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`)

## Step 10 — approved (2026-12-15)

snagio: ticked
commit: 011e321

## Browser test (2026-12-15)

- **Result:** BLOCKED — the test-mode link (step 10) passes; a fresh classic checkout hit the local app's free-plan invoice quota (402), and block checkout (01a2644f-69f8-72ed-87f8-d5aea884f97f) and webhook delivery (app accepts only https) still cannot run
- **Guide:** plans/issues/browser-tests/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f-vorgio-for-woocommerce-default-base-url-is-the-placeholder.md
- **Base URL / roles:** http://localhost:8080 · guest, admin; app http://localhost:8000 · dev@example.com (Test mode)
- **AC source:** plan + snapshot 2026-12-15 (TC-1, TC-2, TC-7 derived)
- **Tested by:** Claude (Playwright MCP)
- **Re-run:** TC-5, TC-6 (blocked last run); TC-3 (classic checkout changed in step 9, and its review holds no walkthrough table); TC-4 (invoice link changed in step 10). TC-1, TC-2, TC-7 carried

| TC | AC (short) | Status | Evidence |
|---|---|---|---|
| TC-1 | no placeholder host; settings help text | PASS (carried from 2026-12-15) | — |
| TC-2 | plugin header links | PASS (carried from 2026-12-15) | — |
| TC-3 | url stored, "View in Vorgio" renders (classic checkout) | BLOCKED | fresh order #21 refused by the app: "monthly_invoices quota exceeded on the free plan (5 / 5 used). (402)". The plugin handled it correctly (customer notice, Failed, panel shows the error, no link). Order #20, placed with the step 9 code by its review walkthrough, is On hold with TEST-12 and **View in Vorgio →** |
| TC-4 | link is team-scoped, opens the invoice | PASS | #20 link `…/studio-becker/invoices/01a27aa1-…?mode=test`. On localhost:8000 it returned 200: "Rechnung TEST-12", Test-Modus, Order 20. A live link cannot be produced with the shop's test token; `ModeFromInvoiceLinkTest` covers it |
| TC-5 | block checkout | BLOCKED | still "no payment methods available", registry empty. Owned by 01a2644f-69f8-72ed-87f8-d5aea884f97f |
| TC-6 | webhook payload url / D5 backfill | BLOCKED | `Teams\Webhooks::create()` still `url:https`; local shop is http. Covered by `WebhookControllerTest` |
| TC-7 | no link without stored url (D4, negative) | PASS (carried from 2026-12-15) | — |

### Carry forward
- none

## Full suite (2026-12-15)

- **Result:** GREEN — reported by the user for `composer test` in the plugin and in ../vorgio-app (branch issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f)
