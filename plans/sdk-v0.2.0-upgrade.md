# vorgio-for-woocommerce — SDK v0.2.0 upgrade

## Context

`vorgio-app/vorgio-php` v0.2.0 ships a breaking rename: the `?string $idempotencyKey` parameter on every POST method (`Checkouts::create`, `Invoices::create`, `Invoices::send`, `Invoices::markPaid`, `Clients::create`) is now `?string $operationId` and **must be a UUIDv7**. The SDK derives a stable per-purpose `Idempotency-Key` from the operation id via `OperationDerivation`; non-UUIDv7 input throws `InvalidArgumentException` at construction time.

This plugin is the only known one-shot-checkout consumer in the wild. Currently `src/Checkout/CheckoutHandler.php:61-68` builds an opaque idempotency key from the WooCommerce order key:

```php
$idempotencyKey = sprintf(
    'wc-order-%d-%s',
    (int) $order->get_id(),
    substr((string) $order->get_order_key(), 0, 16),
);
$response = $client->checkouts()->create($payload, $idempotencyKey);
```

That value is not a UUIDv7. Under v0.2.0 this call throws before any HTTP is sent. The plugin must either upgrade to the new SDK with a real operation id, or pin to `^0.1`.

The right move is to upgrade and lean on the SDK's new internal retry: WooCommerce's order-status hook may re-fire (admin manually marks → un-marks → re-marks the order; queue retry on a `wc_orders` action; checkout page reload races) and the SDK will replay the cached 2xx instead of generating a second invoice. Today's "construct a deterministic key by hand" pattern was solving exactly this problem, just imperfectly — UUIDv7-via-order-meta solves it cleanly.

The plugin doesn't use anything else that changed in v0.2.0 (no recurring billing, no Laravel layer, no `Invoices::cancel`). The upgrade surface is one constructor call and one composer constraint.

## Scope

### 1. Bump the SDK constraint

```diff
- "vorgio-app/vorgio-php": "^0.1"
+ "vorgio-app/vorgio-php": "^0.2.0"
```

Run `composer update vorgio-app/vorgio-php --with-dependencies`. Verify the new SDK is included in the scoped vendor bundle (`scoper.inc.php` may need a re-run depending on how the build works) and that `dist/` is rebuilt.

**Files:** `composer.json`, `composer.lock`, plus whatever the plugin's build pipeline produces under `dist/vorgio-for-woocommerce/vendor/vorgio-app/vorgio-php/`.

### 2. Persist a UUIDv7 operation id in order meta

Replace the `'wc-order-{id}-{key}'` derivation with a UUIDv7 generated once per order and persisted in WooCommerce order meta. Retries pick it up; first-time creation generates a fresh one.

```php
use Vorgio\Util\Uuid;

private function operationIdFor(WC_Order $order): string
{
    $opId = (string) $order->get_meta('_vorgio_operation_id');
    if ($opId === '') {
        $opId = Uuid::v7();
        $order->update_meta_data('_vorgio_operation_id', $opId);
        $order->save();
    }

    return $opId;
}
```

Then the checkout call:

```php
$operationId = $this->operationIdFor($order);
$response = $client->checkouts()->create($payload, operationId: $operationId);
```

Named-argument style matches the rest of the SDK's documentation and survives any future signature additions.

**Files:**
- `src/Checkout/CheckoutHandler.php` — replace the old `$idempotencyKey` block; remove the unused `substr(get_order_key, 0, 16)` truncation.
- `tests/Checkout/CheckoutHandlerTest.php` — extend to assert (a) meta is set on first call, (b) re-running the action with the same order reuses the same op id, (c) the SDK call receives `operationId:` as a named argument. May require extending `tests/Stubs/wc-classes.php`'s `WC_Order` stub to handle `get_meta` / `update_meta_data` if it doesn't already.

### 3. Optional: opt out of the SDK's internal retry

By default v0.2.0 retries up to 3× on 5xx / transport errors. WooCommerce's checkout flow runs inside the order-creation request — a 7-second retry sequence (200 + 800 + 3200 ms backoff plus the actual request time) may cause the customer's browser to time out. Two options:

- **Keep retry on (recommended)** — Vorgio responds in ~1s for typical payloads, so even three retries fit inside WordPress's default 30s `max_execution_time`. The retry is what makes the WooCommerce-side hook re-fire safe.
- **Opt out** — pass `retry: RetryPolicy::disabled()` to `SdkFactory`. The plugin still benefits from the order-meta operation id (queue retries / admin double-clicks).

Decision goes in `src/Sdk/SdkFactory.php`. Recommend keeping retry on unless there's a measured timeout regression.

**Files:** `src/Sdk/SdkFactory.php` (if opting out).

### 4. Smoke-test against vorgio.app sandbox

Run the existing PHPUnit suite plus a manual end-to-end:

```bash
composer install
vendor/bin/phpunit --colors=always
```

Then on a local WooCommerce + WordPress install (or the staging blog the plugin uses today):

- Place an order using the Vorgio gateway → invoice arrives.
- Hit "Reload" on the WC admin order page (which sometimes re-runs the hook depending on plugin config) → no duplicate invoice on Vorgio (verify in vorgio.app dashboard).
- Manually call the order-status transition hook twice via WP-CLI or the admin → still one invoice on Vorgio (cached 2xx replay).
- Trigger an order with a malformed VAT id → still a `VorgioValidationException`; UI behaves identically.

### 5. CHANGELOG + tag

Bump the plugin's `Version:` header (in `vorgio-for-woocommerce.php`) and `Stable tag:` in `readme.txt`. Add a CHANGELOG entry:

```
= 1.x =
* Upgrade vorgio-php SDK to ^0.2.0.
* Idempotency now uses a UUIDv7 persisted in order meta (`_vorgio_operation_id`)
  instead of a derived `wc-order-{id}-{key}` string. Retries reliably replay
  Vorgio's cached 2xx response.
* The SDK retries up to 3× on transient 5xx / network failures with the same
  Idempotency-Key.
```

Tag, build the `dist/` artifact, ship.

**Files:** `vorgio-for-woocommerce.php` (version header), `readme.txt` (Stable tag + changelog), `CHANGELOG.md` if one exists.

## Verification

- All existing PHPUnit tests still pass.
- New tests cover the order-meta operation-id round-trip and the named-arg SDK call.
- Manual smoke against vorgio.app sandbox passes the four scenarios in §4.
- `dist/vorgio-for-woocommerce/vendor/vorgio-app/vorgio-php/composer.json` shows version `0.2.0`.

## Critical files

- `src/Checkout/CheckoutHandler.php` — the only consumer of the renamed SDK parameter.
- `src/Sdk/SdkFactory.php` — if opting out of internal retry.
- `composer.json` / `composer.lock` — SDK constraint bump.
- `tests/Stubs/wc-classes.php` — may need extending if the existing stub doesn't model `get_meta` / `update_meta_data`.
- `scoper.inc.php` — verify the PHP-Scoper config still bundles the new SDK files (the renamed parameter doesn't change the type signature in any incompatible way; the `Vorgio\Support\OperationDerivation` namespace is new and needs to be scoped under the plugin's prefix).

## Coordination with the SDK release

- The SDK is already at `vorgio-app/vorgio-php@v0.2.0` (published to Packagist via the public GitHub repo).
- The plugin can land its bump independently — there's no shared environment that requires lockstep.
- If a hotfix to the SDK is needed for any reason this plan surfaces, raise it in the SDK repo first; the plugin reverts trivially to `^0.1` until v0.2.x stabilises.

## Out of scope

- Migrating any of this plugin's logic into the SDK's Laravel `Billable` trait — the plugin is not a Laravel app, and one-shot checkouts don't need Cashier-style state.
- Recurring billing in WooCommerce — separate plan, separate plugin (if it ever exists).
- Replacing the `_vorgio_operation_id` meta key with a custom WooCommerce data store — overkill for one string per order.
