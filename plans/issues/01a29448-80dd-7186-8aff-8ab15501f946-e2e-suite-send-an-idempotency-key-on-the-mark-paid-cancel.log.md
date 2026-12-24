# Work log — 01a29448-80dd-7186-8aff-8ab15501f946-e2e-suite-send-an-idempotency-key-on-the-mark-paid-cancel

- **Issue:** `01a29448-80dd-7186-8aff-8ab15501f946`

## Issue snapshot (2026-12-21)

- **Id:** `01a29448-80dd-7186-8aff-8ab15501f946`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** e2e suite: send an Idempotency-Key on the mark-paid/cancel calls so E2E_TARGET=vorgio works, and make the stub require it

## What happens
Run against vorgio.app (`E2E_TARGET=vorgio`), the e2e suite's "invoice paid" and "invoice cancelled" scenarios fail. `VorgioBackend.event()` in `tests/e2e/support/backend.ts` (around line 133–139) POSTs to `/api/v1/invoices/{id}/mark-paid` or `/api/v1/invoices/{id}/cancel` without an `Idempotency-Key` header. vorgio.app answers:

`400 Idempotency-Key header is required for POST requests.`

So the paid/cancel scenarios throw before any webhook reaches the shop. Found on 2026-12-20 by the browser test of `01a2644f-6a6f-71b7-a03b-88cebfe6f589`, which called `mark-paid` through the test token by hand. The suite itself has never run in vorgio mode.

The stub target (the default and the only one CI runs) is not affected. That's also why the gap went unnoticed: `tests/e2e/stub/server.mjs` accepts a POST with no `Idempotency-Key` (it reads `req.headers['idempotency-key'] ?? ''` around line 240 and only uses a non-empty key for replay), while vorgio.app requires one.

## What should happen
Every POST the suite sends to the Vorgio API carries a fresh `Idempotency-Key` (e.g. `crypto.randomUUID()`), the same way the plugin's own client does. The stub refuses a POST without one with the same 400 as vorgio.app, so the stub cannot drift from the real API on this point again.

## Reproduction
1. Shop up in ZIP mode (`bin/wp-env.sh up` with `VORGIO_WC_PLUGIN_ZIP`), `.env` pointing at vorgio.app test mode, the cloudflared tunnel registered as the test webhook (see README "Smoke test before a release").
2. `E2E_TARGET=vorgio npm run test:e2e` (or one paid/cancel spec by name).
3. → The paid spec (scenario 3) fails at `VorgioBackend.event(…, 'paid')` with the 400 above. The cancel spec (scenario 4) would fail the same way, and additionally needs a token with `invoices:cancel`, which production lacks until `01a2930c-8354-7007-a7b2-46061bb98d8c` is deployed.

## Environment
- Files: `tests/e2e/support/backend.ts` (`VorgioBackend.event()`, `headers()`), `tests/e2e/stub/server.mjs` (POST handling around lines 240–275)
- Target: `E2E_TARGET=vorgio` only. The default stub target and the CI `e2e` job in `.github/workflows/ci.yml` pass today.
- API: vorgio.app routes with the `api.idempotency` middleware (`mark-paid`, `cancel`, `checkouts`, …)

## Acceptance criteria
- [ ] `VorgioBackend` sends a fresh `Idempotency-Key` on every POST (mark-paid, cancel and any other).
- [ ] The stub answers a POST without `Idempotency-Key` with `400` and the detail "Idempotency-Key header is required for POST requests.", and a spec (e.g. in `tests/e2e/00-webhook-signature.spec.ts` or a new one) pins that.
- [ ] The whole suite still passes against the stub (`npm run test:e2e`), and the CI `e2e` job stays green.
- [ ] Against vorgio.app test mode, the paid scenario passes (`E2E_TARGET=vorgio`, one spec named). The cancel scenario passes once a token with `invoices:cancel` exists (after `01a2930c-8354-7007-a7b2-46061bb98d8c`); until then it is skipped with that reason, not failed.
- [ ] No real token or secret appears in the repo, in argv or in CI logs.

## Decision (2026-12-21)

**D1 — The stub enforces the key on every `/api/v1` POST, after the Bearer check, as the app's problem shape.** Read from `vorgio-app`: `routes/api.php` puts `auth:sanctum` on the group and `api.idempotency` on each POST route, so a keyless request with a bad token answers 401, not 400. `Idempotency::handle()` treats null and `trim($key) === ''` as missing and `abort(400, …)`; `Exceptions\Handler` renders any `HttpExceptionInterface` as RFC 7807 with `type` `https://vorgio.app/problems/bad-request` and title `Bad Request`. Copying only the status and detail (the issue's minimum) would leave the stub drifting on type/title again. Control routes stay keyless: they are not the Vorgio API and the specs call them without headers.

**D2 — One shared guard in the stub.** Alternative: a check in the dispatcher on `/^\/api\/v1\//` + POST — rejected because it would run before the per-route Bearer check and invert the 401/400 order. A helper per route after `bearerOk` keeps the order and is one line per route.

**D3 — New stub-only spec file without a shop.** Considered extending `00-webhook-signature.spec.ts` (the issue's suggestion); rejected: that spec places an order through the browser and is about signatures. A fetch-only spec runs in seconds and documents the stub's API contract on its own. Named `10-…` so it runs after the scenarios in file order and does not shift their numbering.

**D4 — Key in `headers()` for POST.** Covers `event()` and any future POST through `api()` (the sibling). Per request, not per instance: two `event()` calls on one backend must not replay each other. No retry logic: a fresh key per call means a retry would not replay anyway, and the spec should fail loudly.

**D5 — Skip reason names the ability.** The issue asks for the cancel scenario to skip "with that reason" until `01a2930c-8354-7007-a7b2-46061bb98d8c` is deployed. Production answers 403 for a missing ability, which `event()` already maps to `skip`; only the wording changes.

**D6 — No CHANGELOG entry.** Test suite only; not in the shipped ZIP, and the CHANGELOG describes plugin behaviour. README's e2e section already lists the stub's idempotency rules (line ~129), so it gets the new one.

**Two steps, not three.** The stub change and the backend change have different Verify targets (stub vs vorgio.app), so they split; docs are one sentence and ride with Step 2. No spec in the suite drives the plugin's own orphan cancel, so the stub's stricter `/cancel` route is only exercised by the new spec; the plugin's key on that call is covered by its Pest tests.

## Mode (2026-12-21)

- **Mode:** auto

## Step 1 — started (2026-12-21)

base_sha: 7a4dde1a88070f2394646258d7bdcf3093c61135
mode: fresh
dirty: plans/issues/01a29448-80dd-7186-8aff-8ab15501f946-e2e-suite-send-an-idempotency-key-on-the-mark-paid-cancel.log.md
dirty: plans/issues/01a29448-80dd-7186-8aff-8ab15501f946-e2e-suite-send-an-idempotency-key-on-the-mark-paid-cancel.md

## Step 1 — implemented (2026-12-21)

base_sha: 7a4dde1a88070f2394646258d7bdcf3093c61135

### Changed
- `tests/e2e/stub/server.mjs` — new shared guard `refusedWithoutKey(req, res)` (D2): a missing or whitespace-only `Idempotency-Key` answers `400 {type: https://vorgio.app/problems/bad-request, title: "Bad Request", status: 400, detail: "Idempotency-Key header is required for POST requests."}` (D1, same as `App\Http\Middleware\Idempotency` + `Exceptions\Handler`); called after `bearerOk` in `POST /api/v1/checkouts` (records the refused request with status 400) and `POST /api/v1/invoices/{id}/cancel` (before the invoice lookup). The now-dead `key === ''` branches in the checkouts route are gone. Header comment states the rule and that `/__stub/*` needs no key.
- `tests/e2e/10-stub-idempotency-key.spec.ts` — new stub-only spec (D3), plain `@playwright/test` + `fetch`, no shop fixture: for checkouts and cancel — no key → exact 400 problem body; blank key (`'   '`) → same 400; wrong Bearer without key → 401 `Unauthenticated.` (auth first); plus a keyed cancel of an unknown invoice → 404 (the guard lets a keyed request through). Skips when `target() !== 'stub'`.

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
npx playwright test tests/e2e/10-stub-idempotency-key.spec.ts  (old stub, before the fix) → 4 failed, 3 passed — the 4 no-key / blank-key cases (old stub answered 422 / 404)
npx playwright test tests/e2e/10-stub-idempotency-key.spec.ts tests/e2e/01-classic-checkout.spec.ts tests/e2e/06-retry.spec.ts → 9 passed (1.6m)
node --check tests/e2e/stub/server.mjs → ok
composer stan → [OK] No errors
```
npx playwright test tests/e2e/10-stub-idempotency-key.spec.ts tests/e2e/01-classic-checkout.spec.ts tests/e2e/06-retry.spec.ts → 9 passed (1.6m) · tree aabf806a14075e0e8e895d4c092d87c78ae3d0d3
tree: aabf806a14075e0e8e895d4c092d87c78ae3d0d3
No JS formatter/linter is configured in the repo (package.json has only `@playwright/test`); `composer format`/`lint` cover PHP, which this step does not touch.

### Self-critique
- The spec skips via `target()` from `support/backend.ts` rather than the `backend` fixture's `backend.name`: the fixtures' `test` has an auto fixture that patches the shop's gateway settings and skips without Docker, which D3 ("needs no shop") rules out. Same condition, no shop dependency.
- Guard returns a boolean ("did it answer") instead of the key, so both routes read the same; the checkouts route keeps reading the raw key itself for its record and the idempotency map (the app also stores the raw, untrimmed key).
- Refused keyless checkouts are recorded with `wc_order_id` from the body; the spec's `{}` body gives `null`, so `checkoutsFor(<order>)` in 06-retry never sees them — 06-retry stayed green.
- Least sure: the plugin's orphan-cancel path (`OrphanReconciler::cancel()`, sends a derived key at `src/Checkout/OrphanReconciler.php:369`) is not exercised by the three Verify specs; the whole suite (Step-level AC "whole suite still passes") runs once before the resolve.

### Pressure-test questions for the reviewer
1. Order: Bearer before key in both routes — matches `auth:sanctum` before `api.idempotency` in vorgio-app's route middleware?
2. Does any plugin POST through the stub go out without a key (SDK `Checkouts`, `OrphanReconciler::cancel()`)? The inventory says no; a keyless one would now fail in CI.
3. Is the 400 body byte-for-byte the app's problem shape (`type` prefix, `title`, `detail`) — compare `vorgio-app/app/Exceptions/Handler.php` `problem()`.

## Step 1 — reviewed (2026-12-21)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- `tests/e2e/10-stub-idempotency-key.spec.ts:2,49` — the wrong-token test used the literal `'act_e2e_wrong_token'`; now imports `WRONG_TOKEN` from `support/backend.ts` (already imported for `target`), +2/−2 — `npx playwright test tests/e2e/10-stub-idempotency-key.spec.ts` → 7 passed (29.6s)

### Fixed alongside
- none

### Carry forward
- none

### Checked
Goal met: both `/api/v1` POST routes call `refusedWithoutKey` after `bearerOk`; `/__stub/*` routes untouched; header comment states the rule · Verify: the three e2e specs taken from the log (logged, tree match: 9 passed); the new spec re-run after the review edit → 7 passed · `composer stan` → [OK] No errors · conventions: Non-negotiables, Framework correctness, Tests & hygiene, Static analysis (no PHP touched) · self-critique: `target()` skip instead of the `backend` fixture is right (no shop needed); refused checkouts recorded with `wc_order_id: null` for the `{}` body, so `checkoutsFor()` in 06-retry is unaffected; removal of the `key === ''` branches is safe because the guard returns before them · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. `../vorgio-app/routes/api.php:26` puts `auth:sanctum` on the group, `api.idempotency` is added per route (lines 31–62), so auth runs first; the stub checks `bearerOk` before `refusedWithoutKey` in both routes, and the spec pins 401 for a wrong token without key.
2. No. The SDK auto-attaches a key on every POST/PATCH/PUT/DELETE (`../vorgio-php/src/VorgioClient.php:198-202`); the plugin's checkouts go through `checkouts()->create(..., operationId:)` (`src/Checkout/CheckoutHandler.php:149,165`), which derives one (`AbstractResource.php:54`), and `OrphanReconciler::cancel()` passes a derived key explicitly (`src/Checkout/OrphanReconciler.php:369`).
3. Yes. `Idempotency::handle()` aborts 400 with `Idempotency-Key header is required for POST requests.` when the key is null or `trim()` empty; `Handler` maps an HttpException to `problem(type: PROBLEM_BASE.'bad-request', title: 'Bad Request', status: 400, detail: <message>)` with keys in the order type/title/status/detail — the stub's body matches field for field, and `json()` sends `application/problem+json` because the body has `type`.

## Step 1 — approved (2026-12-21)

snagio: ticked
commit: a544237

## Step 2 — started (2026-12-21)

base_sha: a5442377072777de3acd193a85496807417c951c
mode: fresh
dirty: plans/issues/01a29448-80dd-7186-8aff-8ab15501f946-e2e-suite-send-an-idempotency-key-on-the-mark-paid-cancel.log.md
dirty: plans/issues/01a29448-80dd-7186-8aff-8ab15501f946-e2e-suite-send-an-idempotency-key-on-the-mark-paid-cancel.md

## Step 2 — implemented (2026-12-21)

base_sha: a5442377072777de3acd193a85496807417c951c

### Changed
- `tests/e2e/support/backend.ts` — `VorgioBackend.headers(method)` adds a fresh `randomUUID()` (`node:crypto`) as `idempotency-key` on POST only, built per call (D4); `event()` passes `'POST'`, `api()` passes its method, so GET stays keyless
- `tests/e2e/support/backend.ts` — the 403 skip reason names the ability for the path (`invoices:mark-paid` or `invoices:cancel`) and issue `01a2930c-8354-7007-a7b2-46061bb98d8c` instead of "do it by hand" (D5); no token in it
- `README.md` — the e2e section's stub sentence says the stub refuses an `/api/v1` POST without `Idempotency-Key` with `400`, as the app does

### Fixed alongside
- none

### Carry forward
- none

### Verification
```
bash .claude/scripts/issue-loop.sh warm-wait; composer stan → [OK] No errors
```
npx playwright test tests/e2e/03-invoice-paid.spec.ts tests/e2e/04-invoice-cancelled.spec.ts → 3 passed (1.9m) (backend stub) · tree b843dee41abd728598975d0c629917da7acfdabd
E2E_TARGET=vorgio npx playwright test tests/e2e/03-invoice-paid.spec.ts tests/e2e/04-invoice-cancelled.spec.ts → not run: no tunnel is running (`pgrep cloudflared` empty; `.env` points at https://vorgio.app with a token set). Per the step's Verify line, the user runs it before the resolve: paid must pass, cancelled pass or skip with the `invoices:cancel` reason, never fail with 400.
No TypeScript type-check exists in the repo (no tsconfig, no tsc); Playwright transpiled the file for the run above.
tree: b843dee41abd728598975d0c629917da7acfdabd

### Self-critique
- Considered the global `crypto.randomUUID()` the plan names; used the `node:crypto` import instead, so it does not depend on the DOM/Node global typing — same function.
- Header name lower-case `idempotency-key` to match the other keys in the object; HTTP header names are case-insensitive, and fetch sends them lower-case anyway.
- Least sure: the vorgio.app path is unverified in this step (no tunnel). The stub run proves only that the stub path still works, not that vorgio.app now accepts mark-paid.
- The `method.toUpperCase()` guard covers a caller passing `'post'`; only `'GET'` and `'POST'` occur today.

### Pressure-test questions for the reviewer
1. Is the key new per request, not per backend instance? (`headers()` builds a fresh object and calls `randomUUID()` on each call; no field caches it.)
2. Does the token stay out of every output — skip reason, thrown error message, any log? (Skip reason and error carry only the path with `{id}`; no `console.log` added.)
3. Does the 403 reason name the right ability for each path (`mark-paid` → `invoices:mark-paid`, `cancel` → `invoices:cancel`)?

## Step 2 — reviewed (2026-12-21)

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
Goal: `headers(method)` adds a fresh `randomUUID()` key on POST only, `event()` passes `'POST'`, `api()` passes its method (only GET callers, lines 120/125), 403 skip names `invoices:${action}` and issue 01a2930c-8354-7007-a7b2-46061bb98d8c, README states the stub's 400 rule (matches `tests/e2e/stub/server.mjs:216-228`) · `npx playwright test tests/e2e/03-invoice-paid.spec.ts tests/e2e/04-invoice-cancelled.spec.ts` → 3 passed (logged, tree match) · `E2E_TARGET=vorgio …` not run (no tunnel) — stays with the user before the resolve, as the Verify line allows · `composer stan` → [OK] No errors · conventions: Non-negotiables (secrets: token never logged or in messages), Tests & hygiene (e2e-only change, no Pest test applies), Static analysis · self-critique claims verified (node:crypto import, lower-case header, toUpperCase guard) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Per request: `headers()` builds a new object and calls `randomUUID()` on every call (`tests/e2e/support/backend.ts:159-169`); no field holds a key, and each `fetch` calls `this.headers(...)` inline (lines 141, 173).
2. Yes: the skip reason (line 144) and the thrown errors (line 148, and `getJson` line 58) carry only method, path with `{id}` and status; no `console` call exists in the file; headers are passed only to `fetch`.
3. Yes: `action` is `'mark-paid'` for `kind === 'paid'`, else `'cancel'`, and the reason interpolates `invoices:${action}` from the same variable that builds the path, so path and ability cannot drift.

## Step 2 — approved (2026-12-21)

snagio: ticked
commit: 5e19c54

## Browser test (2026-12-21)

- **Result:** SKIPPED — test tooling only (e2e stub, VorgioBackend, spec, README); no plugin or browser-visible change. The user chose to skip.

## Reconciliation (2026-12-21)

- Version bump, `readme.txt` changelog, app docs page, `composer build`: skipped — no plugin code, dependency or shipped file changed (test suite + README only; D6).
- README.md: updated in Step 2 (stub's Idempotency-Key rule).
- Static analysis: `composer stan` → `[OK] No errors`.
- Deploy tasks: none — `deploy-tasks.sh suspects` printed `none`; nothing happens at release.

## Issue snapshot (2026-12-23)

- **Id:** `01a29448-80dd-7186-8aff-8ab15501f946`
- **Type:** bugfix
- **Group:** SDKs & Integrations
- **Status:** in_progress
- **Title:** e2e suite: send an Idempotency-Key on the mark-paid/cancel calls so E2E_TARGET=vorgio works, and make the stub require it

## What happens
Run against vorgio.app (`E2E_TARGET=vorgio`), the e2e suite's "invoice paid" and "invoice cancelled" scenarios fail. `VorgioBackend.event()` in `tests/e2e/support/backend.ts` (around line 133–139) POSTs to `/api/v1/invoices/{id}/mark-paid` or `/api/v1/invoices/{id}/cancel` without an `Idempotency-Key` header. vorgio.app answers:

`400 Idempotency-Key header is required for POST requests.`

So the paid/cancel scenarios throw before any webhook reaches the shop. Found on 2026-12-20 by the browser test of `01a2644f-6a6f-71b7-a03b-88cebfe6f589`, which called `mark-paid` through the test token by hand. The suite itself has never run in vorgio mode.

The stub target (the default and the only one CI runs) is not affected. That's also why the gap went unnoticed: `tests/e2e/stub/server.mjs` accepts a POST with no `Idempotency-Key` (it reads `req.headers['idempotency-key'] ?? ''` around line 240 and only uses a non-empty key for replay), while vorgio.app requires one.

## What should happen
Every POST the suite sends to the Vorgio API carries a fresh `Idempotency-Key` (e.g. `crypto.randomUUID()`), the same way the plugin's own client does. The stub refuses a POST without one with the same 400 as vorgio.app, so the stub cannot drift from the real API on this point again.

## Reproduction
1. Shop up in ZIP mode (`bin/wp-env.sh up` with `VORGIO_WC_PLUGIN_ZIP`), `.env` pointing at vorgio.app test mode, the cloudflared tunnel registered as the test webhook (see README "Smoke test before a release").
2. `E2E_TARGET=vorgio npm run test:e2e` (or one paid/cancel spec by name).
3. → The paid spec (scenario 3) fails at `VorgioBackend.event(…, 'paid')` with the 400 above. The cancel spec (scenario 4) would fail the same way, and additionally needs a token with `invoices:cancel`, which production lacks until `01a2930c-8354-7007-a7b2-46061bb98d8c` is deployed.

## Environment
- Files: `tests/e2e/support/backend.ts` (`VorgioBackend.event()`, `headers()`), `tests/e2e/stub/server.mjs` (POST handling around lines 240–275)
- Target: `E2E_TARGET=vorgio` only. The default stub target and the CI `e2e` job in `.github/workflows/ci.yml` pass today.
- API: vorgio.app routes with the `api.idempotency` middleware (`mark-paid`, `cancel`, `checkouts`, …)

## Acceptance criteria
- [ ] `VorgioBackend` sends a fresh `Idempotency-Key` on every POST (mark-paid, cancel and any other).
- [ ] The stub answers a POST without `Idempotency-Key` with `400` and the detail "Idempotency-Key header is required for POST requests.", and a spec (e.g. in `tests/e2e/00-webhook-signature.spec.ts` or a new one) pins that.
- [ ] The whole suite still passes against the stub (`npm run test:e2e`), and the CI `e2e` job stays green.
- [ ] Against vorgio.app test mode, the paid scenario passes (`E2E_TARGET=vorgio`, one spec named). The cancel scenario passes once a token with `invoices:cancel` exists (after `01a2930c-8354-7007-a7b2-46061bb98d8c`); until then it is skipped with that reason, not failed.
- [ ] No real token or secret appears in the repo, in argv or in CI logs.

## Full suite (2026-12-23)

- **Result:** GREEN — `composer test`, run by the user (result line not pasted)

## vorgio.app run (2026-12-24)

- **Result:** PASSED — run by the user against vorgio.app test mode, shop in ZIP mode (1.0.2), cloudflared tunnel.
- First run, `03-invoice-paid` + `04-invoice-cancelled`: 2 passed, 1 failed. Mark-paid and cancel were accepted (no 400, no skip). The failure was setup: the team is a Kleinunternehmer team, so the invoice total was 19.99 EUR and the order total 23.79 EUR, and the plugin keeps such an order on hold after `invoice.sent`.
- Second run, `03-invoice-paid`, with WooCommerce taxes off and the fallback tax rate at 0 in the local shop: 2 passed (39.1s).
- The cancelled spec passed in the first run, so the token already has the cancel ability.
