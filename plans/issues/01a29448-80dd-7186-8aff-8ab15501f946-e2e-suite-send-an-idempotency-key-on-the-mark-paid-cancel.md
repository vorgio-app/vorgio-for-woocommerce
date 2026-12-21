# Plan: e2e suite: send an Idempotency-Key on the mark-paid/cancel calls so E2E_TARGET=vorgio works, and make the stub require it

- **Issue:** `01a29448-80dd-7186-8aff-8ab15501f946`
- **Type:** bugfix
- **Plan written:** 2026-12-21

## Context

In vorgio mode (`E2E_TARGET=vorgio`) the e2e suite's paid and cancelled scenarios fail:
`VorgioBackend.event()` (`tests/e2e/support/backend.ts:133–148`) POSTs to
`/api/v1/invoices/{id}/mark-paid|cancel` without an `Idempotency-Key`, and vorgio.app's
`api.idempotency` middleware answers `400 Idempotency-Key header is required for POST
requests.` The stub (`tests/e2e/stub/server.mjs`), the only target CI runs, accepts such a
POST, which is why nobody noticed. The fix is test-tooling only — no plugin code changes:
the stub refuses a keyless `/api/v1` POST exactly as the app does (after auth, as a
`bad-request` problem), a spec pins that, and `VorgioBackend` sends a fresh key on every
POST. The plugin itself already sends a key on both of its POSTs (checkouts through the SDK,
the orphan cancel in `OrphanReconciler::cancel()`), so the stricter stub must not break it.

## Design decisions

**D1 — The stub enforces the key on every `/api/v1` POST, after the Bearer check, as the app's problem shape.** Same order and body as vorgio.app: 401 first, then `400 {type: https://vorgio.app/problems/bad-request, title: "Bad Request", status: 400, detail: "Idempotency-Key header is required for POST requests."}`; a blank or whitespace-only key counts as missing. The `/__stub/*` control routes stay keyless.

**D2 — One shared guard in the stub, not a per-route copy.** A helper both `/api/v1` POST routes call after `bearerOk`, so a future stub POST route gets it by calling it; the checkouts route still records the refused request (status 400).

**D3 — The pinning spec is a new stub-only file that needs no shop.** `tests/e2e/10-stub-idempotency-key.spec.ts` talks to the stub with `fetch` only (no page, no order) and skips in vorgio mode; it does not grow `00-webhook-signature.spec.ts`, which is about signatures.

**D4 — `VorgioBackend` adds the key in `headers()` for POST, so `api()` and `event()` share it.** A fresh `crypto.randomUUID()` per request; GET stays keyless. A retry is not needed — a failed `event()` throws and the spec fails.

**D5 — The cancel scenario's skip names the missing ability.** The existing 403 → `skip` path stays; its reason says the token lacks `invoices:cancel` (or `invoices:mark-paid`) and points at issue `01a2930c-8354-7007-a7b2-46061bb98d8c`, instead of the generic "do it by hand".

**D6 — No CHANGELOG entry.** The change touches only the test suite, which the plugin ZIP does not ship; the README's e2e section gets the stub rule.

## Acceptance criteria

- [ ] `VorgioBackend` sends a fresh `Idempotency-Key` on every POST (mark-paid, cancel and any other).
- [ ] The stub answers a POST without `Idempotency-Key` with `400` and the detail "Idempotency-Key header is required for POST requests.", and a spec pins that.
- [ ] The whole suite still passes against the stub (`npm run test:e2e`), and the CI `e2e` job stays green.
- [ ] Against vorgio.app test mode, the paid scenario passes (`E2E_TARGET=vorgio`, one spec named). The cancel scenario passes once a token with `invoices:cancel` exists (after `01a2930c-8354-7007-a7b2-46061bb98d8c`); until then it is skipped with that reason, not failed.
- [ ] No real token or secret appears in the repo, in argv or in CI logs.

**Sibling inventory — a POST to the Vorgio API without `Idempotency-Key`, and a stub POST route that accepts one** (`grep -rnE "method: '?POST|'POST'" tests/e2e --include=*.ts --include=*.mjs` and `grep -rn "api/v1" tests/e2e --include=*.ts`)

| call site | same defect? | handled in |
|---|---|---|
| `tests/e2e/support/backend.ts:139` `VorgioBackend.event()` mark-paid / cancel | yes — the reported one | Step 2 |
| `tests/e2e/support/backend.ts:154` `VorgioBackend.api()` | not today (GET only), but takes any method — gets the key through `headers()` | Step 2 |
| `tests/e2e/support/backend.ts:90` `StubBackend.event()` → `/__stub/…/events` | no — stub control API, not the Vorgio API | — |
| `tests/e2e/00-webhook-signature.spec.ts:16` → `/__stub/webhooks/raw` | no — stub control API | — |
| `tests/e2e/stub/server.mjs:239` route `POST /api/v1/checkouts` | yes — accepts an empty key | Step 1 |
| `tests/e2e/stub/server.mjs:306` route `POST /api/v1/invoices/{id}/cancel` | yes — never reads the key | Step 1 |
| `src/Checkout/OrphanReconciler.php` `cancel()` (plugin) | no — sends a derived key | — |
| plugin checkout via SDK `Checkouts` | no — SDK attaches the key | — |

## Steps

<!-- Ladder: 2 Behaviour (test tooling: stub, then the vorgio backend) → 4 Docs (rides with Step 2) -->

### Step 1 — The stub refuses an /api/v1 POST without Idempotency-Key, pinned by a spec — ✅ done

- **Goal:** both `/api/v1` POST routes of the stub answer a missing or blank `Idempotency-Key` with the app's 400 problem, after the 401 check; a stub-only spec pins it; the plugin's real checkout still goes through.
- **Files:** `tests/e2e/stub/server.mjs` — shared guard (D2), called by the checkouts and cancel routes, header comment lists the rule; `tests/e2e/10-stub-idempotency-key.spec.ts` — new: checkouts and cancel without key → 400 + `type`/`detail`; blank key → 400; wrong Bearer without key → 401 (auth first); skips when `backend.name !== 'stub'`.
- **Verify:** `npx playwright test tests/e2e/10-stub-idempotency-key.spec.ts tests/e2e/01-classic-checkout.spec.ts tests/e2e/06-retry.spec.ts` — the new spec fails against the old stub (seen once before the fix) and passes after; the checkout and retry/replay specs stay green.
- **Review hardest:** the order — Bearer before key, as the app's route middleware runs `auth:sanctum` before `api.idempotency`; and the refused checkout is still recorded with status 400 without breaking `checkoutsFor()` counts in `06-retry`.
- **Risks:** a plugin POST path without a key would now fail in CI — the inventory says there is none; the guard must not touch `/__stub/*` routes.
- **Walkthrough:** none

### Step 2 — VorgioBackend sends a fresh Idempotency-Key on every POST; README states the stub rule — ✅ done

- **Goal:** `VorgioBackend.headers()` adds a fresh `crypto.randomUUID()` key for POST (D4), so mark-paid and cancel reach vorgio.app; a 403 skips with the ability and issue named (D5); README's e2e section says the stub refuses a POST without a key.
- **Files:** `tests/e2e/support/backend.ts` — `headers(method)` with the key on POST, `event()` and `api()` pass the method, skip reason; `README.md` — line ~129, the stub's rules.
- **Verify:** `npx playwright test tests/e2e/03-invoice-paid.spec.ts tests/e2e/04-invoice-cancelled.spec.ts` — green against the stub. Then, with the vorgio.app `.env` and the tunnel up (maintainer's setup; if it is not up, the user runs it before the resolve): `E2E_TARGET=vorgio npx playwright test tests/e2e/03-invoice-paid.spec.ts tests/e2e/04-invoice-cancelled.spec.ts` — paid passes, cancelled passes or skips with the `invoices:cancel` reason, never fails with 400.
- **Review hardest:** the token never leaves the process — no `console.log` of headers, no token in an error message or skip reason; the key is new per request, not per backend instance.
- **Risks:** a 403 from a missing ability on mark-paid is skipped too — intended, but the reason must name the right ability for the path.
- **Walkthrough:** none
