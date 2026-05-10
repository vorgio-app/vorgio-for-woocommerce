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

trap 'rm -rf "$ROOT/vendor"; mv "$ROOT/build/vendor-dev" "$ROOT/vendor"' EXIT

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

echo "==> Done. Scoped tree at $OUTPUT"
