# Work log — 01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to

- **Issue:** `01a2644f-69a2-736c-93c5-61f0ef04bab2`

## Issue snapshot (2026-12-11)

- **Id:** `01a2644f-69a2-736c-93c5-61f0ef04bab2`
- **Type:** improvement
- **Group:** SDKs & Integrations
- **Status:** in_progress (was open)
- **Title:** vorgio-for-woocommerce: upgrade the bundled SDK from ^0.1 to ^0.8 with a UUIDv7 operation id per order

## Today
`~/workspace/vorgio-for-woocommerce/composer.json` requires `vorgio-app/vorgio-php: ^0.1` through a `repositories` VCS entry; `composer.lock` holds v0.1.0. The SDK is on Packagist and at 0.7.0 (0.8.0 after the issue with external ref `sdk-int-03`). `CheckoutHandler` passes the string `wc-order-{id}-{order_key}` as the second argument of `checkouts()->create()`; since SDK 0.2.0 that parameter is `$operationId`, must be a UUIDv7 and throws `InvalidArgumentException` otherwise.

`plans/sdk-v0.2.0-upgrade.md` (untracked in that repo) describes the change for 0.2.0; it is the basis, but the target is now `^0.8` (use `^0.7` if 0.8.0 is not tagged yet).

## Instead
- `composer.json`: require `^0.8`, drop the `repositories` VCS entry (Packagist resolves it), update the lock.
- `CheckoutHandler`: one UUIDv7 per order from `Vorgio\Util\Uuid::v7()`, stored in order meta `_vorgio_operation_id` on first use and reused on every retry, passed as `operationId:`.
- Keep the SDK's default retry policy; a comment in `src/Support/SdkFactory.php` is not needed.
- Check `scoper.inc.php` still covers every SDK file the plugin loads (new `Vorgio\Support\…` namespace); the `src/Laravel` part of the SDK must not break the scoped classmap (`composer build` → `dist/vorgio-for-woocommerce/vendor/…`), exclude it from the finder if it does.
- Webhook verification keeps working with a rotated secret (the app signs with two `v1=` values during rotation).

## Why
The plugin cannot be released on an SDK that is seven minor versions old, and the operation id is what makes WooCommerce hook re-fires safe (no second invoice).

## Where
- Repo: `~/workspace/vorgio-for-woocommerce`
- Files: `composer.json`, `composer.lock`, `src/Checkout/CheckoutHandler.php`, `tests/Unit/CheckoutHandlerTest.php`, `tests/Stubs/wc-classes.php`, `scoper.inc.php`, `build/build.sh`

## Acceptance criteria
- [x] Blocked until the issue with external ref `sdk-int-04` is done (it adds `CheckoutHandlerTest`). — sdk-int-04 (`01a2644f-6971-72b7-8ee8-3c4a9b9cef7a`) resolved; sdk-int-03 (0.8.0) resolved too.
- [ ] Tests: the meta is written on the first call; a second `handle()` for the same order sends the same operation id; the id is a UUIDv7.
- [ ] `composer test` passes; `composer build` produces `dist/vorgio-for-woocommerce-<version>.zip`; `php -r "require 'dist/vorgio-for-woocommerce/vendor/autoload.php'; var_dump(class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\VorgioClient'));"` prints `true`.
- [ ] `plans/sdk-v0.2.0-upgrade.md` deleted once done.

## Decision (2026-12-11)

**D1 — Operation id from order meta, generated once, saved before the call.** Alternative: derive a UUIDv7-shaped id from the order id/key deterministically. That lost: a UUIDv7 carries a timestamp, so faking one from order data bends the SDK's contract, and `OperationDerivation` already derives every per-purpose key from one real id. Saving the order before the HTTP call costs one extra `save()`, and it means a PHP fatal or timeout mid-request still leaves the id behind for the re-fire to replay.

**D2 — Keep the SDK's default retry; tests run the same 3-retry policy with zero backoff.** The issue says to keep the default. Alternatives for the tests: `RetryPolicy::disabled()` lost because the tests would no longer exercise the policy the shop runs; the real backoff lost because it adds ~4 s of sleep to the 500 case. `new RetryPolicy(backoffMs: [0,0,0])` keeps the attempt count and drops the sleep. 429 is never retried by the SDK, so the rate-limit case still sends one request.

**D3 — Exclude the SDK's `src/Laravel` from the scoper finder.** The issue allows this "if it breaks the classmap". It is excluded either way: 26 files that reference `Illuminate\…` (migrations returning anonymous classes, lang/config arrays) that the plugin never loads. Scoping them would put dead `Vorgio\WooCommerce\Vendor\Illuminate\…` references in the ZIP. Cost: none at runtime. The build check asserts that the tree is absent.

**D4 — SDK bump and handler change in one step.** On ^0.8 the old `wc-order-…` key throws `InvalidArgumentException`, and the 500 test sees retries. Splitting along the ladder (deps first) would leave a red, uncommittable step. The webhook rotation test rides along because it pins behaviour of the new SDK (`Webhooks::constructEvent` loops over every `v1=` candidate) and shares the Verify command. No plugin code changes for rotation: the shop holds one secret, and the app signs with both during rotation.

**D5 — No version bump, changelog or docs.** Consistent with the reconciliation decision of sdk-int-04: 0.1.0 is unreleased, there is no CHANGELOG.md, and README/readme.txt never mention the idempotency key. The old plan's "CHANGELOG + tag" section is dropped (releases need the maintainer's go-ahead anyway).

## Carry forward (2026-12-11)

- none new — the placeholder host (`SdkFactory.php:31`, `composer.json` homepage) and `_vorgio_invoice_url` are owned by `01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`

## Mode (2026-12-11)

- **Mode:** auto

## Step 1 — started (2026-12-11)

base_sha: 3ae308f8fc77791c997b8b99efe71c3b98067826
mode: fresh
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.log.md
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.md

## Step 1 — implemented (2026-12-11)

base_sha: 3ae308f8fc77791c997b8b99efe71c3b98067826

### Changed
- `composer.json` — `vorgio-app/vorgio-php` `^0.1` → `^0.8`, `repositories` VCS entry removed (Packagist serves it)
- `composer.lock` — `composer update vorgio-app/vorgio-php --with-dependencies`: only the SDK moved (v0.1.0 → v0.8.0), no Guzzle/PSR changes. Note: the lock is gitignored (`.gitignore:5`), so it does not appear in the diff
- `src/Checkout/CheckoutHandler.php` — `META_OPERATION_ID = '_vorgio_operation_id'`; `operationIdFor()` reads the meta, otherwise stores `Uuid::v7()` and `save()`s the order before the request (D1); `create($payload, operationId: …)`; the `wc-order-{id}-{key}` key and its `get_order_key` truncation are gone
- `tests/Stubs/wc-classes.php` — `WC_OrderStub::save()` records a meta snapshot per save, `get_saved_meta()` exposes them (lets the test prove the save happens before the HTTP call)
- `tests/Unit/CheckoutHandlerTest.php` — helper uses `RetryPolicy(backoffMs: [0, 0, 0])` (D2); helpers `vorgio_test_checkout_created()` and `vorgio_test_idempotency_key()`; 500 case now queues four 500s and asserts four requests sharing one non-empty key; new cases: UUIDv7 generated (version nibble 7, variant 10) and saved before the request (snapshot taken inside the MockHandler callable) and key = `OperationDerivation(id)->idempotencyKey('checkout.create')`; two `handle()` calls on the same order object with no meta preset send identical `Idempotency-Key` headers; a preset v7 meta is reused with no save before the request; a non-v7 stored value is replaced
- `tests/Unit/WebhookControllerTest.php` — rotation: `t=…,v1=<old>,v1=<current>` accepted (200, order moves); only foreign `v1=` values → `vorgio_webhook_invalid_signature`, order untouched

### Fixed alongside
- none

### Carry forward
- infra · S · `.gitignore:5` — `composer.lock` is ignored, so the acceptance criterion "the lock holds 0.8.0" holds only locally and the build resolves from the `^0.8` constraint — why not now: decision (whether to commit the lock is the maintainer's call; out of this step's scope)

### Verification
```
composer validate --strict → ./composer.json is valid
vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php → Tests:    19 passed (71 assertions)
composer stan → [OK] No errors
composer lint → {"about":"PHP CS Fixer 3.95.1 …","files":[],…}  (no files to fix)
composer show vorgio-app/vorgio-php | grep versions → versions : * v0.8.0
```
tree: 392b1ed8168a38c3296f7651cf2be38fb401bb3f

### Self-critique
- Added a guard the plan did not name: a stored `_vorgio_operation_id` that is not a canonical UUIDv7 is replaced. Without it the SDK's `OperationDerivation` throws `InvalidArgumentException` (not a `VorgioException`), which escapes `handle()` uncaught and breaks checkout. Replacing is safe because such a value can never have produced a request. Covered by its own test.
- The "save before HTTP" proof relies on the stub's new `get_saved_meta()` snapshot read inside a MockHandler callable, not on call order of mocks.
- The handler still calls the API again on a second hook fire even when `_vorgio_invoice_id` is already set (the server replays by key). That is unchanged behaviour and outside this step.
- `RetryPolicy(backoffMs: [0,0,0])` keeps the retry count tied to the literal length 3 rather than `count(RetryPolicy::DEFAULT_BACKOFF_MS)`. Considered deriving it, but kept it literal to match D2 and the "four requests" assertion.

### Pressure-test questions for the reviewer
1. Does the "same operation id" test really re-run `handle()` on the same order object with no meta preset and compare both `Idempotency-Key` headers? (yes: order 511, `expect(meta)->toBe('')` before the first call)
2. Is the order saved before the HTTP call? Check `$savedBeforeRequest` in the order-510 test: one snapshot that already holds the id.
3. Is replacing a non-v7 stored id acceptable under "one order, one invoice", or should it refuse the order with a note instead?
4. With the lock gitignored, should step 2's build pin 0.8.0 some other way?

## Step 1 — reviewed (2026-12-11)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's `.gitignore:5` lock item is already logged; not repeated)

### Checked
Goal: `composer.json` `^0.8`, VCS repo gone, lock at v0.8.0 locally; `operationIdFor()` reads/creates `_vorgio_operation_id`, saves before the request, `create($payload, operationId:)` matches `Checkouts::create(array, ?string $operationId)` in SDK 0.8; `wc-order-…`/`get_order_key` gone from src · Verify run myself (tree MATCH, all fast): `composer validate --strict` → valid; `vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php` → 19 passed (71 assertions); `composer lint` → no files; `composer show … | grep versions` → v0.8.0 · Static analysis: `composer stan` → [OK] No errors, no ignores/baseline · Conventions: Non-negotiables (one order one invoice, server contract, WC CRUD only via `update_meta_data`/`save`, no PII logged), Framework correctness (strict_types, PHP 8.2 syntax), Tests & hygiene (stub extended not mocked around, `data` envelope responses, filter-injected client) — all hold · Self-critique: the non-v7 guard is right — `OperationDerivation::__construct` calls `Uuid::extractTimestampMs`, which throws `InvalidArgumentException` (not a `VorgioException`) for non-v7, so without the guard it would escape `handle()`; the regex is stricter than the SDK (also requires RFC variant) but only the plugin writes this meta, so no reachable difference · Walkthrough: n/a (none).

### Answers to the pressure-test questions
1. Yes. Test "sends the same Idempotency-Key when the hook fires twice" builds order 511, asserts the meta is `''` before the first call, calls `handle()` twice on the same `$order` object via one handler, and compares `Idempotency-Key` of `$history[0]` and `$history[1]` (and that [0] is non-empty) — a regenerated id would change the derived v5 key and fail it.
2. Yes. In the order-510 test the MockHandler callable snapshots `get_saved_meta()` while the request is in flight: exactly one save, and it already holds the id equal to the final meta. Code-wise `operationIdFor()` calls `$order->save()` before the `try` that sends the request.
3. Acceptable. A non-v7 value can never have produced a request under SDK ≥0.2 (it throws before sending), so no invoice can exist under it and replacing it cannot create a second one. Refusing the order would block a payable checkout for no safety gain. Covered by the order-513 test.
4. No extra pin needed for correctness: `^0.8` on a 0.x version resolves to `>=0.8.0 <0.9.0`, so a fresh build cannot jump to 0.9. Whether to commit the lock for reproducible builds remains the maintainer's decision already carried by the implementer.

## Step 1 — approved (2026-12-11)

snagio: ticked
commit: 7ba6310

## Step 2 — started (2026-12-11)

base_sha: 7ba6310635cb1d18ecd85a1821286151e57add1d
mode: fresh
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.log.md
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.md

## Step 2 — implemented (2026-12-11)

base_sha: 7ba6310

### Changed
- `scoper.inc.php` — SDK finder gets `->notPath('#^Laravel/#')` plus a comment (D3); the anchored regex drops only `src/Laravel/…`, not a path that merely contains "Laravel". `Vorgio\Support\…` needed no config change: it is prefixed like the rest of the SDK (`OperationDerivation` resolves in the dist classmap).
- `build/scope.sh` — the plugin-source import check now flags every `use [function|const] Vorgio\…|GuzzleHttp\…|Psr\…` whose target is not under `Vorgio\WooCommerce\` (which covers the scoped `Vorgio\WooCommerce\Vendor\…`), instead of a fixed list of SDK sub-namespaces that missed `Support`. Trailing `|| true` because under `pipefail` an empty `grep -v` returns 1. The explanatory comment sits above the `$( )`: bash 3.2 (macOS `/usr/bin/env bash`) parses backticks and apostrophes in comments inside a command substitution, which broke my first draft.
- `plans/sdk-v0.2.0-upgrade.md` — deleted. The plan called it untracked, but it is **tracked**, so `git status` shows `D`: the step commit has to include the deletion.

### Fixed alongside
- none

### Carry forward
- infra · S · `build/scope.sh:25` — the EXIT trap (`mv … vendor`) replaces the script's exit status when bash 3.2 hits a parse error inside a `$( )`. Probe: the same parse error gives rc=2 without the trap and rc=0 with it, so `build.sh` went on and zipped an unchecked tree during my broken first draft. Ordinary failures (`exit 1`, `set -e`) keep their status (probe: rc=1 with trap). Fix: `trap 'rc=$?; …; exit $rc' EXIT`. Why not now: outside this step's goal, and there is no shell test harness to give it a failing test.

### Verification
```
composer build && php -r "…var_dump(class_exists(…VorgioClient), class_exists(…Support\OperationDerivation), class_exists(…Util\Uuid));" && ! find dist/vorgio-for-woocommerce/vendor -path '*vorgio-php/src/Laravel*' | grep -q . && grep -q 'Vendor\\Vorgio\\Util\\Uuid' dist/vorgio-for-woocommerce/src/Checkout/CheckoutHandler.php
  → ==> Verifying the prefix / ==> Done. Scoped tree at …/build/output / ==> Built …/dist/vorgio-for-woocommerce-0.1.0.zip
  → bool(true) bool(true) bool(true); exit=0
unzip -l dist/vorgio-for-woocommerce-0.1.0.zip | grep -c Laravel → 0   (…vorgio-php/src/Support → 3 entries)
Negative check: copy of build/output + src/Planted.php (`use Vorgio\WooCommerce\Gateway;` + `use Vorgio\Support\OperationDerivation;`) + src/Planted2.php (`use function Vorgio\Foo\bar;`), running the exact `unscoped="$(…)"` block extracted from scope.sh
  → lists Planted.php and Planted2.php; without them → [] rc=0
dev vendor after the build: build/ holds no vendor-dev, vendor/bin/pest present (`pest --version` is refused by the scoped-tests hook, so I checked that the file exists)
composer lint → {"files":[]} (clean)
composer stan → [OK] No errors
```
composer build is slow (it boots composer + scoper) · tree 669f27fa776d8c01a45ee8c479d89e0fafd68628
tree: 669f27fa776d8c01a45ee8c479d89e0fafd68628

### Self-critique
- I chose `{ grep -rn … || true; } | grep -v '<file>:<line>:use … Vorgio\WooCommerce\'` over a per-file `grep -L` because one file can hold plugin imports and an unscoped import together; `-L` would miss that file. The `^[^:]+:` prefix assumes the output path has no colon. That holds for this repo's paths.
- Only top-of-line `use` imports are checked, as before. Fully qualified `\Vorgio\Foo` references in code bodies are not grepped. The plugin uses none today.
- Least sure: whether `notPath('#^Laravel/#')` holds on Windows separators. Symfony Finder normalises the relative path to `/`, and the build only runs on macOS/Linux anyway.

### Pressure-test questions for the reviewer
1. Run `composer build` yourself: does it pass "Verifying the prefix" with the plugin's own `use Vorgio\WooCommerce\…` imports (the step's "Review hardest")?
2. Does the commit for this step include the deletion of the tracked `plans/sdk-v0.2.0-upgrade.md`?
3. Is `vendor/` the full dev vendor again after the build (`ls build` shows no `vendor-dev`; `vendor/bin/pest` exists)?

## Step 2 — reviewed (2026-12-11)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- none (the implementer's `build/scope.sh:26` EXIT-trap exit-status item stands as logged: confirmed the trap does not re-raise `$?`; a one-line fix, but there is no shell test harness to pin it, so it cannot meet the fixed-alongside test rule)

### Checked
goal: `notPath('#^Laravel/#')` on the SDK finder, and `build/output/vendor/vorgio-app/vorgio-php/src` holds Exception, InvoicePdf.php, Resource, Support, Util, VorgioClient.php, WebhookEvent.php, Webhooks.php and no Laravel · widened prefix check run against the real `build/output/src` → no files listed (all plugin imports are `Vorgio\WooCommerce\…` / `…\Vendor\…`), and against planted files → flags `use Psr\Log\…` and `use const Vorgio\Support\X`, passes `use Vorgio\WooCommerce\Gateway` and `use Vorgio\WooCommerce\Vendor\Vorgio\VorgioClient` · Verify (`composer build` + classmap check, 3× true) (logged, tree match 669f27f) · `composer stan` → [OK] No errors · `composer lint` → files [] · `bash -n` and `/bin/bash -n` (3.2) on scope.sh → ok · `plans/sdk-v0.2.0-upgrade.md` staged as `D` · conventions: Non-negotiables (scoped vendor: source changed, not build/output or dist), Framework correctness, Tests & hygiene (no PHP behaviour changed, no Pest test needed), Static analysis · self-critique: `grep -L` vs per-line filter claim holds (mixed file A.php was flagged); Windows separators moot (build runs on macOS/Linux) · walkthrough n/a

### Answers to the pressure-test questions
1. The build was not re-run (slow, tree match), but the exact `unscoped` pipeline was run against the tree the logged build produced (`build/output/src`, 15 `use Vorgio\WooCommerce\…` imports): it lists nothing, so "Verifying the prefix" passes. The planted negatives prove it is not vacuous.
2. Yes, provided the commit takes the index as it is: `git status` shows `D  plans/sdk-v0.2.0-upgrade.md` (staged). The plan line "(untracked, plain `rm`)" was wrong; the file was tracked.
3. Yes: `ls build` → build.sh, output, scope.sh (no vendor-dev); `vendor/bin/pest` exists, and `composer stan`/`lint` ran from the dev vendor.

## Step 2 — approved (2026-12-11)

snagio: ticked
commit: 08e69bf

## Browser test (2026-12-11)

- **Result:** SKIPPED — backend/build only (SDK bump, scoper config, CheckoutHandler operation id); no browser-visible surface and no UI walkthrough environment declared (user's decision)

## Triage (2026-12-11)

| # | item | from | disposition | why |
|---|---|---|---|---|
| 1 | infra · `.gitignore:5` — `composer.lock` ignored, so SDK v0.8.0 is pinned only locally and the ZIP's vendor depends on resolve time | Step 1 — implemented | fix | default: track the lock (a plugin that ships its vendor needs a reproducible build; the issue asked to "update the lock") · S |
| 2 | infra · `build/scope.sh:26` — EXIT trap turns a bash 3.2 parse error in `$( )` into exit 0, so `build.sh` zips an unchecked tree | Step 2 — implemented | fix | one-line `rc=$?; …; exit $rc`, proven by a probe run · S |

Already done / elsewhere: none
Planning signal: none

## Decision (2026-12-11)

**Triage — as classified (user).** Both items are fixed in Step 3. Default taken for item 1: track `composer.lock`, because a plugin that bundles its vendor in the ZIP needs a reproducible resolve.

## Step 3 — started (2026-12-11)

base_sha: 08e69bf7ea0c0b81ae7b0fe684d326360c537f4d
mode: fresh
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.log.md
dirty: plans/issues/01a2644f-69a2-736c-93c5-61f0ef04bab2-vorgio-for-woocommerce-upgrade-the-bundled-sdk-from-0-1-to.md

## Step 3 — implemented (2026-12-11)

base_sha: 08e69bf7ea0c0b81ae7b0fe684d326360c537f4d

### Changed
- `.gitignore` — dropped `composer.lock`, so the lock is tracked (Fix 1)
- `composer.lock` — now tracked (added intent-to-add); pins `vorgio-app/vorgio-php` v0.8.0, `composer validate` reports it in sync with composer.json (Fix 1)
- `build/scope.sh` — the EXIT trap keeps the script's status (`rc=$?; …; exit "$rc"`) and, via a `completed` flag set on the last line, turns any early exit that reports `$?=0` into 1 (Fix 2). The flag is needed because `/bin/bash` 3.2 hands the EXIT trap `$?=0` after a parse error: proven below, the plain `rc=$?` form still exited 0 on the parse-error case.

### Fixed alongside
- none

### Carry forward
- infra · S · `composer.lock` (packages-dev) — the dev set was resolved on PHP 8.5 and needs PHP >= 8.4 (`symfony/process`/`string` v8.2 `>=8.4.1`, `symfony/event-dispatcher`/`options-resolver`/`stopwatch` v8 `>=8.4`, `fidry/filesystem` `^8.3`), so `composer install` with dev tools fails on 8.2/8.3. The production set is fine for the `^8.2` floor (all non-dev packages require <= 8.2; `composer check-platform-reqs --lock --no-dev` passes) and the ZIP ships no lock. Pinning `config.platform.php: 8.2` would downgrade php-scoper/pest and needs a decision (php-scoper on PHP 8.5 was the cause of the earlier unprefixed-build bug) — decision.

### Verification
```
git ls-files --error-unmatch composer.lock → composer.lock
jq -r '.packages[] | select(.name=="vorgio-app/vorgio-php") | .version' composer.lock → v0.8.0
bash -n build/scope.sh → (no output, rc 0)
composer build → ==> Built …/dist/vorgio-for-woocommerce-0.1.0.zip ; composer build rc=0 ; build/vendor-dev gone afterwards
php -r "require 'dist/vorgio-for-woocommerce/vendor/autoload.php'; var_dump(class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\VorgioClient'));" → bool(true)
composer check-platform-reqs --lock --no-dev → php 8.5.6 success (non-dev requirements)
composer validate --no-check-publish → ./composer.json is valid
composer stan → [OK] No errors
```
Verify narrowed: `vendor/bin/pest --version` is refused by the scoped-tests hook (it reads it as a full suite); ran `test -x vendor/bin/pest` + installed.json `pestphp/pest` → v3.8.6 instead — the dev vendor is back.

Trap proof (`/bin/bash` 3.2.57, scratch copies of scope.sh in a fake ROOT with a stub `composer` and stub `php-scoper`; harness `/private/tmp/claude-501/s/893505951345/scratchpad/trap/run.sh`):
```
old exit3 rc=3 · old parse rc=0 (!) · old ok rc=0 · old unscoped rc=1   — vendor restored in all
new exit3 rc=3 vendor=dev backup=gone
new parse rc=1 vendor=dev backup=gone err=build/scope.sh: line 62: unexpected EOF while looking for matching `''
new ok rc=0 vendor=dev backup=gone
new unscoped rc=1 vendor=dev backup=gone err=PHP-Scoper left these files unprefixed …
```
(An intermediate version with only `rc=$?; …; exit $rc` gave `parse rc=0`, same as old.)
tree: bd4835112dc939fe7336fd0e4f3056ca28993829

### Self-critique
- The plan named the trap form `rc=$?; …; exit $rc`; on bash 3.2 that alone does not satisfy the step's own Verify (parse error still exits 0), hence the `completed` flag. Considered `set -o errtrace`/ERR traps — they do not fire on parse errors either.
- If the trap's `rm`/`mv` fails, `set -e` ends the trap with that command's non-zero status and skips the `exit` — still non-zero, but `vendor/` would then not be restored (same as before this step).
- The lock content was not re-resolved; it is the one Step 1 produced. `composer validate` confirms it matches composer.json.
- Least sure: whether the dev-set PHP >= 8.4 requirement matters to anyone (CI? none found in the repo) — left as carry-forward.

### Pressure-test questions for the reviewer
1. Does every exit path restore `vendor/` and remove `build/vendor-dev`, including success (rc 0) and the unprefixed-tree `exit 1`?
2. Is there any path that reaches `completed=1` without having run the prefix check (e.g. an `exit 0` added earlier)? There is none today.
3. Is the lock's production set really PHP 8.2-installable (`jq '.packages[].require.php'`)?

## Step 3 — reviewed (2026-12-11)

Verdict: approve

### 🔴 Blocking
- none

### Fixed in review
- none

### Fixed alongside
- none

### Carry forward
- infra · S · `composer.lock` (packages-dev) — dev set needs PHP >= 8.4 (`symfony/process`/`string` v8.2.1 `>=8.4.1`, `symfony/event-dispatcher`/`options-resolver`/`stopwatch` v8 `>=8.4`, `fidry/filesystem` 1.3.0 `^8.3`), so `composer install` with dev tools fails on 8.2/8.3; confirmed from the lock, same item the implementer logged — decision (pin `config.platform.php` vs. keep php-scoper/pest on newer PHP)

### Checked
Goal: `.gitignore` no longer ignores `composer.lock`, lock tracked and pins vorgio-php v0.8.0; trap restores `vendor/` and keeps the status · fast Verify run myself: `git ls-files --error-unmatch composer.lock` → composer.lock, `jq … composer.lock` → v0.8.0, `bash -n build/scope.sh` → ok; `composer build` taken from the log (logged, tree match); `vendor/bin/pest --version` narrowed (hook) — Verify narrowed · independent trap proof under /bin/bash 3.2.57 with the exact trap line in a scratch harness: success rc=0, `exit 3` rc=3, early `exit 0` rc=1, parse error with a quote in a comment inside `$( )` rc=1 — `vendor/` restored and backup gone in all four · `build/build.sh` runs `set -euo pipefail` and calls scope.sh, so a non-zero status stops the ZIP · `composer check-platform-reqs --lock --no-dev` → success; production `require.php` all <= ^8.2 · `composer stan` → [OK] No errors · conventions: Non-negotiables (scoped vendor: build passes per log), Framework correctness, Tests & hygiene (no PHP changed, no test needed), Static analysis · self-critique claims verified (plain `rc=$?` insufficient on 3.2 — reproduced; trap rm/mv failure path unchanged from before) · walkthrough n/a (none)

### Answers to the pressure-test questions
1. Yes. The trap is installed right after the backup `mv`; every later exit (success, `exit 1` on an unprefixed tree, any `set -e` failure, a parse error) runs it, and it does `rm -rf vendor; mv build/vendor-dev vendor` before deciding the status. The only earlier exit (php-scoper missing) happens before the backup, so there is nothing to restore. Reproduced for success/exit 3/exit 0/parse error in a 3.2 harness.
2. No. `completed=1` is the last line, after the prefix check and its `exit 1`; no `exit 0` exists earlier. An `exit 0` added later would be turned into rc=1 (proven), which fails safe.
3. Yes. `jq '.packages[].require.php'` gives guzzle/psr7/promises `^7.2.5 || ^8.0`, psr/* `^7…||^8` / `>=7.1`, symfony/deprecation-contracts `>=8.1`, vorgio-php `^8.2`; lock `platform.php` is `^8.2`; `check-platform-reqs --lock --no-dev` passes.

## Step 3 — approved (2026-12-11)

snagio: ticked
commit: 20de63f

## Reconciliation (2026-12-11)

- Version / changelog: unchanged (D5 — 0.1.0 unreleased, "Initial release" covers it).
- Docs: README.md / readme.txt unaffected. The app page `10-woocommerce.md` (en/de, line 62) still names the `wc-order-{id}-{order_key}` key; that is owned by the open docs issue `01a2644f-6ac8-721d-a633-db87bf247908`, whose criteria list exactly that line, so no new issue.
- `composer build`: rc 0, `dist/vorgio-for-woocommerce-0.1.0.zip`; the classmap check prints `bool(true)`.
- `composer stan`: `[OK] No errors`.
- Deploy tasks: none (`suspects` → none; unreleased plugin).
- Post-triage carry-forward (Step 3): the lock's dev packages need PHP ≥ 8.4. Owned by the release-hygiene issue `01a2644f-6a52-7144-be3c-933d8546f4b7`, whose CI matrix runs PHP 8.2–8.5 with dev tools. Noted, not filed.

## Full suite (2026-12-11)

- **Result:** GREEN — reported by the user (`composer test`)
