#!/usr/bin/env bash
#
# Run PHP-Scoper over the plugin source + production vendor.
#
# Inputs:  src/, vendor/   (the plugin's checkout)
# Outputs: build/output/   (scoped tree — src/ + vendor/ with prefixes applied)
#
# This script is destructive against build/output/. Re-run safely.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [ ! -f vendor/bin/php-scoper ]; then
    echo "PHP-Scoper not installed. Run 'composer install' first." >&2
    exit 1
fi

OUTPUT="$ROOT/build/output"

echo "==> Backing up dev vendor"
rm -rf "$ROOT/build/vendor-dev"
mv "$ROOT/vendor" "$ROOT/build/vendor-dev"

# Restore the dev vendor on every exit and keep the script's own status, so
# a failure anywhere below (also inside the prefix check) stops build.sh.
# bash 3.2 (macOS) hands the trap $?=0 after a parse error, so leaving
# before the last line counts as a failure even when $? says otherwise.
completed=0
trap 'rc=$?; rm -rf "$ROOT/vendor"; mv "$ROOT/build/vendor-dev" "$ROOT/vendor"; if [ "$rc" -eq 0 ] && [ "$completed" -ne 1 ]; then rc=1; fi; exit "$rc"' EXIT

echo "==> Installing production-only vendor"
composer install --no-dev --no-interaction --no-progress --quiet

echo "==> Running PHP-Scoper"
rm -rf "$OUTPUT"
"$ROOT/build/vendor-dev/bin/php-scoper" add-prefix \
    --config="$ROOT/scoper.inc.php" \
    --output-dir="$OUTPUT" \
    --force \
    --no-interaction \
    --quiet

# PHP-Scoper copies a file verbatim when it cannot process it and still
# reports success (0.18.18 did that for every file on PHP 8.5). Refuse a
# tree whose bundled vendor or plugin imports were left unprefixed. In the
# plugin source, any Vorgio\ import outside Vorgio\WooCommerce\ (which also
# holds the scoped Vorgio\WooCommerce\Vendor\) is unscoped. No comments
# inside the substitution: bash 3.2 (macOS) parses quotes in them.
echo "==> Verifying the prefix"
unscoped="$(
    grep -rlE '^namespace (Vorgio|GuzzleHttp|Psr)(\\|;)' \
        "$OUTPUT/vendor/vorgio-app" "$OUTPUT/vendor/guzzlehttp" "$OUTPUT/vendor/psr" \
        | xargs grep -LE '^namespace Vorgio\\WooCommerce\\Vendor(\\|;)' || true
    { grep -rnE '^use (function |const )?(Vorgio|GuzzleHttp|Psr)\\' "$OUTPUT/src" || true; } \
        | grep -vE '^[^:]+:[0-9]+:use (function |const )?Vorgio\\WooCommerce\\' \
        | cut -d: -f1 | sort -u || true
)"
if [ -n "$unscoped" ]; then
    echo 'PHP-Scoper left these files unprefixed (expected Vorgio\WooCommerce\Vendor\…):' >&2
    echo "$unscoped" | sed "s|^$OUTPUT/|  |" | head -20 >&2
    exit 1
fi

echo "==> Done. Scoped tree at $OUTPUT"
completed=1
