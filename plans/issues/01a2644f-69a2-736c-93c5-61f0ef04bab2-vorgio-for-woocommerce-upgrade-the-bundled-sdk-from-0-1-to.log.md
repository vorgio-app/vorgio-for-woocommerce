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
