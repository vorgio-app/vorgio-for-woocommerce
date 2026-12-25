#!/usr/bin/env bash
#
# Produce dist/vorgio-for-woocommerce-<version>.zip — the artefact uploaded
# to wordpress.org or distributed manually.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(grep -oE "Version: [0-9]+\.[0-9]+\.[0-9]+" vorgio-for-woocommerce.php | awk '{print $2}' || true)"
SLUG="vorgio-for-woocommerce"
STAGING="$ROOT/dist/$SLUG"
ZIP_PATH="$ROOT/dist/$SLUG-$VERSION.zip"

# Top-level files every release ZIP must carry. A missing one fails the
# build instead of producing an artefact wordpress.org would reject.
REQUIRED_FILES=(
    vorgio-for-woocommerce.php
    uninstall.php
    readme.txt
    LICENSE
)

# Compiled translations every release ZIP must carry (bin/i18n.sh writes them).
# WordPress has no locale fallback, so every German locale has its own file.
REQUIRED_TRANSLATIONS=(
    "languages/$SLUG-de_DE.mo"
    "languages/$SLUG-de_DE_formal.mo"
    "languages/$SLUG-de_AT.mo"
    "languages/$SLUG-de_CH.mo"
    "languages/$SLUG-de_CH_informal.mo"
)

if [ -z "$VERSION" ]; then
    echo "Could not read the Version header from vorgio-for-woocommerce.php." >&2
    exit 1
fi

for file in "${REQUIRED_FILES[@]}" "${REQUIRED_TRANSLATIONS[@]}"; do
    if [ ! -f "$ROOT/$file" ]; then
        echo "Required file missing: $file" >&2
        exit 1
    fi
done

echo "==> Scoping vendor + plugin source"
bash "$ROOT/build/scope.sh"

echo "==> Staging plugin tree"
rm -rf "$STAGING" "$ZIP_PATH"
mkdir -p "$STAGING"

cp "${REQUIRED_FILES[@]}" "$STAGING/"

# Plugin source + bundled vendor — both already scoped.
cp -R "$ROOT/build/output/src" "$STAGING/src"
cp -R "$ROOT/build/output/vendor" "$STAGING/vendor"

# Browser assets (the block-checkout payment method script).
cp -R "$ROOT/assets" "$STAGING/assets"

# Translations: the .pot for translators, the .po sources and the compiled .mo files.
cp -R "$ROOT/languages" "$STAGING/languages"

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

# Ship the project's composer.json next to the bundled vendor/: wordpress.org's
# Plugin Check warns (missing_composer_json_file) when a plugin carries a vendor
# folder without the manifest that says where it came from. Copied after the
# autoloader dump, which needs its own throwaway composer.json in that folder.
cp "$ROOT/composer.json" "$STAGING/composer.json"

echo "==> Zipping"
mkdir -p "$ROOT/dist"
cd "$ROOT/dist"
zip -rq "$SLUG-$VERSION.zip" "$SLUG"
cd "$ROOT"

echo "==> Checking ZIP contents"
ZIP_LISTING="$(unzip -Z1 "$ZIP_PATH")"
for file in "${REQUIRED_FILES[@]}" "${REQUIRED_TRANSLATIONS[@]}" composer.json; do
    if ! grep -qxF "$SLUG/$file" <<<"$ZIP_LISTING"; then
        echo "ZIP is missing $SLUG/$file" >&2
        exit 1
    fi
done

echo "==> Built $ZIP_PATH"
