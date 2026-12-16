#!/usr/bin/env bash
#
# Produce dist/vorgio-for-woocommerce-<version>.zip — the artefact uploaded
# to wordpress.org or distributed manually.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(grep -oE "Version: [0-9]+\.[0-9]+\.[0-9]+" vorgio-for-woocommerce.php | awk '{print $2}')"
SLUG="vorgio-for-woocommerce"
STAGING="$ROOT/dist/$SLUG"
ZIP_PATH="$ROOT/dist/$SLUG-$VERSION.zip"

echo "==> Scoping vendor + plugin source"
bash "$ROOT/build/scope.sh"

echo "==> Staging plugin tree"
rm -rf "$STAGING" "$ZIP_PATH"
mkdir -p "$STAGING"

cp \
    vorgio-for-woocommerce.php \
    uninstall.php \
    readme.txt \
    LICENSE 2>/dev/null \
    "$STAGING/" || true

# Plugin source + bundled vendor — both already scoped.
cp -R "$ROOT/build/output/src" "$STAGING/src"
cp -R "$ROOT/build/output/vendor" "$STAGING/vendor"

# Browser assets (the block-checkout payment method script).
cp -R "$ROOT/assets" "$STAGING/assets"

# Languages dir (may be empty in v0.x).
if [ -d "$ROOT/languages" ]; then
    cp -R "$ROOT/languages" "$STAGING/languages"
fi

# Build a fresh classmap autoloader inside the staged tree so the scoped
# namespaces get picked up.
echo "==> Regenerating staged autoloader"
(
    cd "$STAGING"
    rm -f composer.json composer.lock
    cat > composer.json <<'JSON'
{
    "name": "vorgio-app/vorgio-for-woocommerce-dist",
    "type": "wordpress-plugin",
    "autoload": {
        "classmap": ["src/", "vendor/"]
    },
    "config": {
        "vendor-dir": "vendor-dump"
    }
}
JSON
    composer dump-autoload --classmap-authoritative --no-interaction --quiet

    # Replace vendor/composer (carry-over from PHP-Scoper finder pass) and
    # vendor/autoload.php with the freshly dumped scoped autoloader.
    rm -rf vendor/composer vendor/autoload.php
    mv vendor-dump/autoload.php vendor/autoload.php
    mv vendor-dump/composer vendor/composer
    rm -rf vendor-dump composer.json
)

echo "==> Zipping"
mkdir -p "$ROOT/dist"
cd "$ROOT/dist"
zip -rq "$SLUG-$VERSION.zip" "$SLUG"
cd "$ROOT"

echo "==> Built $ZIP_PATH"
