# Plan: vorgio-for-woocommerce: upgrade the bundled SDK from ^0.1 to ^0.8 with a UUIDv7 operation id per order

- **Issue:** `01a2644f-69a2-736c-93c5-61f0ef04bab2`
- **Type:** improvement
- **Plan written:** 2026-12-11

## Context

The plugin requires `vorgio-app/vorgio-php: ^0.1` through a `repositories` VCS entry; the lock holds v0.1.0. Packagist serves v0.8.0 (checked: `repo.packagist.org/p2/vorgio-app/vorgio-php.json`). Since SDK 0.2.0 the second argument of `Checkouts::create()` is `$operationId` and must be a UUIDv7. `CheckoutHandler.php:61-68` still passes `wc-order-{id}-{key}`, so on 0.8 every checkout would throw before any HTTP request. The SDK now also retries 5xx and transport failures (3 retries, 200/800/3200 ms) by default, which changes what the existing 500 test sees. The scoped build must keep working with the new `Vorgio\Support\…` namespace and with the SDK's `src/Laravel` tree, which the plugin never loads. Webhook verification must keep accepting a header that carries two `v1=` values during secret rotation.

## Design decisions

**D1 — Operation id from order meta, generated once, saved before the call.** `operationIdFor()` reads `_vorgio_operation_id`, otherwise stores `Uuid::v7()` and saves the order before `checkouts()->create(…, operationId:)`, so a crash mid-request still replays.

**D2 — Keep the SDK's default retry; tests use the same 3-retry policy with zero delay.** The test helper passes `retry: new RetryPolicy(backoffMs: [0, 0, 0])`, the 500 case queues four 500s and asserts four requests with one `Idempotency-Key`.

**D3 — Exclude `vendor/vorgio-app/vorgio-php/src/Laravel` from the scoper finder.** The plugin is not a Laravel app; those 26 files reference `Illuminate\…` and would only bloat the ZIP and the classmap.

**D4 — The SDK bump and the handler change share one step.** On ^0.8 the current handler throws, so neither half is green or committable alone.

**D5 — No version bump, no changelog, no docs change.** 0.1.0 is unreleased (same decision as the previous issue); README/readme.txt say nothing about idempotency keys.

## Acceptance criteria

- [x] Blocked until sdk-int-04 is done — resolved (`01a2644f-6971-72b7-8ee8-3c4a9b9cef7a`).
- [ ] Tests: the meta is written on the first call; a second `handle()` for the same order sends the same operation id; the id is a UUIDv7.
- [ ] `composer test` passes.
- [ ] `composer build` produces `dist/vorgio-for-woocommerce-<version>.zip`; `php -r "require 'dist/vorgio-for-woocommerce/vendor/autoload.php'; var_dump(class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\VorgioClient'));"` prints `true`.
- [ ] `composer.json` requires `^0.8`, the `repositories` VCS entry is gone, the lock holds 0.8.0.
- [ ] Webhook verification keeps working with a rotated secret (two `v1=` values).
- [ ] `plans/sdk-v0.2.0-upgrade.md` deleted once done.

## Steps

<!-- Ladder: 1 Dependencies + 2 Behaviour (one step, D4) → 1 Dependencies / build -->

**Sibling inventory — SDK calls that take an operation id** (`grep -rnE "\$client->|->(checkouts|invoices|clients|checkoutIntents)\(\)|idempotency|Idempotency" src`)

| call site | same defect? | handled in |
|---|---|---|
| `src/Checkout/CheckoutHandler.php:61-68` | yes — the only POST, non-UUIDv7 key | Step 1 |
| `src/Checkout/PayloadBuilder.php:12` | no — docblock only | — |
| `src/Webhook/WebhookController.php:77` | no — `Webhooks::constructEvent`, no operation id; rotation pinned by a test | Step 1 |

### Step 1 — Require SDK ^0.8 from Packagist and send one UUIDv7 operation id per order — ✅ done

- **Goal:** `composer.json` requires `vorgio-app/vorgio-php: ^0.8` without the `repositories` entry and the lock holds v0.8.0. `CheckoutHandler` gets the operation id from `_vorgio_operation_id`, generating and saving a `Uuid::v7()` on first use (D1), and passes it as `operationId:`. The `wc-order-…` key and its `get_order_key` truncation are gone. Tests cover: meta written on the first call, a second `handle()` on the same order sends the same `Idempotency-Key` as the first, the stored id is a UUIDv7 (version nibble 7, RFC variant), and a pre-set meta value is reused. The 500 case gets four requests with one key (D2). `WebhookControllerTest` gains a rotation case: a header `t=…,v1=<old>,v1=<current>` is accepted, and a header with only foreign `v1=` values is rejected.
- **Files:** `composer.json`, `composer.lock` — constraint, drop VCS repo, `composer update vorgio-app/vorgio-php --with-dependencies`; `src/Checkout/CheckoutHandler.php` — `operationIdFor()`, `META_OPERATION_ID`; `tests/Unit/CheckoutHandlerTest.php` — zero-delay retry policy in the helper, new cases, 500 case; `tests/Unit/WebhookControllerTest.php` — rotation cases
- **Verify:** `composer validate --strict && vendor/bin/pest tests/Unit/CheckoutHandlerTest.php tests/Unit/WebhookControllerTest.php && composer stan && composer lint`. All pass, and `composer show vorgio-app/vorgio-php | grep versions` shows `v0.8.0`.
- **Review hardest:** that the "same operation id" test re-runs `handle()` on the *same* order object after the first call, with no meta pre-set, and compares the `Idempotency-Key` headers of both requests. If it only checks meta, a regenerated id could slip through. Also check that the order is saved before the HTTP call.
- **Risks:** the lock update pulling other packages (Guzzle/PSR) to new minors; `get_meta` on the stub returning `''` vs `null`; Pest's filter reset between tests.
- **Walkthrough:** none

### Step 2 — Scope SDK 0.8 into the build without its Laravel layer and delete the old upgrade plan — ✅ done

- **Goal:** `scoper.inc.php` excludes `vendor/vorgio-app/vorgio-php/src/Laravel` (D3) and scopes `Vorgio\Support\…`. The prefix check in `build/scope.sh` also catches an unprefixed `use Vorgio\Support\…` (and any other non-`WooCommerce` `Vorgio\` import). `composer build` produces the ZIP, and the classmap check prints `true`. `plans/sdk-v0.2.0-upgrade.md` is deleted.
- **Files:** `scoper.inc.php` — `->notPath('Laravel')` on the SDK finder; `build/scope.sh` — widen the `use Vorgio\\(…)` pattern; `plans/sdk-v0.2.0-upgrade.md` — deleted (untracked, plain `rm`)
- **Verify:** `composer build && php -r "require 'dist/vorgio-for-woocommerce/vendor/autoload.php'; var_dump(class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\VorgioClient'), class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\Support\\OperationDerivation'), class_exists('Vorgio\\WooCommerce\\Vendor\\Vorgio\\Util\\Uuid'));" && ! find dist/vorgio-for-woocommerce/vendor -path '*vorgio-php/src/Laravel*' | grep -q . && grep -q 'Vendor\\Vorgio\\Util\\Uuid' dist/vorgio-for-woocommerce/src/Checkout/CheckoutHandler.php`. Prints three `true`s, there is no Laravel tree in the ZIP, and the shipped handler imports the scoped `Uuid`.
- **Review hardest:** that the widened grep in `scope.sh` does not match the plugin's own `use Vorgio\WooCommerce\…` imports, which would make every build fail. Prove it by running the build, not by reading the regex.
- **Risks:** `composer build` swaps `vendor/` out and back (trap); an interrupted run leaves `build/vendor-dev`. The dev vendor must be intact afterwards (`vendor/bin/pest --version`).
- **Walkthrough:** none

### Step 3 — Track composer.lock and keep build/scope.sh's exit status through its trap — ✅ done

- **Goal:** Triage fixes, user-approved "as classified".
  - Fix 1: `composer.lock` is removed from `.gitignore` and committed, so it pins `vorgio-app/vorgio-php` v0.8.0 for every build.
  - Fix 2: the EXIT trap in `build/scope.sh` restores `vendor/` and then exits with the script's own status (`trap 'rc=$?; …; exit $rc' EXIT`). A parse or command error inside the prefix check therefore stops `build.sh` instead of zipping an unchecked tree.
- **Files:** `.gitignore` — drop `composer.lock`; `composer.lock` — now tracked; `build/scope.sh` — trap keeps `$?`
- **Verify:** `git ls-files --error-unmatch composer.lock && jq -r '.packages[] | select(.name=="vorgio-app/vorgio-php") | .version' composer.lock && bash -n build/scope.sh && composer build && vendor/bin/pest --version`. The lock is tracked and names `v0.8.0`, the build still passes, and the dev vendor is back. The trap must also be proven: in a scratch copy of `scope.sh` with a forced `exit 3` (and, under `/bin/bash` 3.2, a parse error inside the `$( )`), the script must exit non-zero, and `vendor/` must be restored.
- **Review hardest:** that `vendor/` is still restored on every exit path, including success, and that the status of a successful build stays 0.
- **Risks:** the committed lock was resolved on PHP 8.5 locally; a lock with packages above the `^8.2` floor would break installs on 8.2. Check `composer check-platform-reqs --lock` or the lock's `platform` and `php` requirements.
- **Walkthrough:** none
