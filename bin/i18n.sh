#!/usr/bin/env bash
#
# Translations in languages/.
#
#   bin/i18n.sh          extract the strings into vorgio-for-woocommerce.pot, merge them
#                        into the de_DE .po, write its copies for the other German
#                        locales and compile every .mo file
#   bin/i18n.sh --check  change nothing; fail when the .pot is stale, a de_DE entry is
#                        untranslated or fuzzy or drops a placeholder, or a copy
#                        or a .mo does not match the de_DE .po
#
# German is written in formal "Sie" once, in the de_DE .po. WordPress has no locale
# fallback: a shop set to German (Austria) or German (Switzerland) would show English.
# So every other German locale of WordPress gets a generated copy that names its own
# locale; the Swiss ones also write "ss" for "ß". Edit the de_DE .po and run this
# script, never a copy.
#
# Runs wp-cli's i18n commands. A `wp` on PATH is used when it is exactly the pinned
# version; otherwise the pinned phar is fetched into .cache/ (gitignored) and its
# checksum verified. Pinning keeps the .pot and .mo files byte-identical whoever
# generates them, so --check compares like with like.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

WP_CLI_VERSION="3.0.1"
WP_CLI_SHA512="1483f4d6e463633adf961044b8dee3d231e74a5b44351cc37705ae42d48314262bd8f026218347211fab8b515d270f678d9665b97359de90c050403c70b6b66d"
WP_CLI_PHAR="$ROOT/.cache/wp-cli-$WP_CLI_VERSION.phar"

DOMAIN="vorgio-for-woocommerce"
LANG_DIR="languages"
POT="$LANG_DIR/$DOMAIN.pot"
PO="$LANG_DIR/$DOMAIN-de_DE.po"
# The other German locales WordPress offers; build/build.sh requires their .mo files.
COPY_LOCALES=(de_DE_formal de_AT de_CH de_CH_informal)

# Everything that is not shipped plugin source. dist/ and build/output/ hold copies
# of src/ and would add their paths to every entry.
EXCLUDE="vendor,vendor-scoped,build,dist,tests,.cache,.claude,.github,plans,deploy"

CHECK=false
case "${1:-}" in
    "") ;;
    --check) CHECK=true ;;
    *)
        echo "Usage: bin/i18n.sh [--check]" >&2
        exit 2
        ;;
esac

sha512_of() {
    if command -v sha512sum >/dev/null 2>&1; then
        sha512sum "$1" | awk '{print $1}'
    else
        shasum -a 512 "$1" | awk '{print $1}'
    fi
}

ensure_phar() {
    if [ -f "$WP_CLI_PHAR" ] && [ "$(sha512_of "$WP_CLI_PHAR")" = "$WP_CLI_SHA512" ]; then
        return 0
    fi
    echo "==> Fetching wp-cli $WP_CLI_VERSION into .cache/" >&2
    mkdir -p "$ROOT/.cache"
    curl -fsSL -o "$WP_CLI_PHAR.part" \
        "https://github.com/wp-cli/wp-cli/releases/download/v$WP_CLI_VERSION/wp-cli-$WP_CLI_VERSION.phar"
    if [ "$(sha512_of "$WP_CLI_PHAR.part")" != "$WP_CLI_SHA512" ]; then
        rm -f "$WP_CLI_PHAR.part"
        echo "The downloaded wp-cli $WP_CLI_VERSION does not match its pinned checksum." >&2
        exit 1
    fi
    mv "$WP_CLI_PHAR.part" "$WP_CLI_PHAR"
}

WP=()
if command -v wp >/dev/null 2>&1 && [ "$(wp --version 2>/dev/null)" = "WP-CLI $WP_CLI_VERSION" ]; then
    WP=(wp)
else
    ensure_phar
    WP=(php "$WP_CLI_PHAR")
fi

wp_i18n() {
    "${WP[@]}" i18n "$@" --quiet
}

make_pot() {
    wp_i18n make-pot . "$1" --domain="$DOMAIN" --exclude="$EXCLUDE"
}

# write_copy <de_DE .po> <locale> <target>: the .po with its Language header naming
# <locale>, for the Swiss locales with "ss" instead of "ß".
write_copy() {
    local spelling=""
    case "$2" in
        de_CH*) spelling='s/ß/ss/g' ;;
    esac
    sed -e 's/^"Language: de_DE\\n"$/"Language: '"$2"'\\n"/' -e "$spelling" "$1" >"$3"
    if ! grep -qxF "\"Language: $2\\n\"" "$3"; then
        echo "$1 has no \"Language: de_DE\" header to turn into $2." >&2
        exit 1
    fi
}

# A .pot or .po without the date lines wp-cli rewrites on every run.
stable() {
    grep -v -e '^"POT-Creation-Date: ' -e '^"PO-Revision-Date: ' "$1"
}

# Moves $1 over $2 only when it differs in more than the date lines, so a run
# without string changes leaves languages/ untouched.
replace_if_changed() {
    if [ -f "$2" ] && diff -q <(stable "$1") <(stable "$2") >/dev/null; then
        rm -f "$1"
    else
        mv "$1" "$2"
    fi
}

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

if ! $CHECK; then
    mkdir -p "$LANG_DIR"
    make_pot "$TMP/new.pot"
    replace_if_changed "$TMP/new.pot" "$POT"
    cp "$PO" "$TMP/new.po"
    wp_i18n update-po "$POT" "$TMP/new.po"
    replace_if_changed "$TMP/new.po" "$PO"
    for locale in "${COPY_LOCALES[@]}"; do
        write_copy "$PO" "$locale" "$LANG_DIR/$DOMAIN-$locale.po"
    done
    wp_i18n make-mo "$LANG_DIR"
    echo "==> Updated $LANG_DIR/. Translate any new entry in $PO (formal \"Sie\"), then run bin/i18n.sh again."
fi

# The checks run after a regeneration too, so an untranslated string shows at once.
FAILED=false

make_pot "$TMP/$DOMAIN.pot"
if ! diff -u <(stable "$POT") <(stable "$TMP/$DOMAIN.pot") >"$TMP/pot.diff"; then
    echo "$POT is stale; run bin/i18n.sh:" >&2
    cat "$TMP/pot.diff" >&2
    FAILED=true
fi

cp "$PO" "$TMP/merged.po"
wp_i18n update-po "$POT" "$TMP/merged.po"
if ! diff -u <(stable "$PO") <(stable "$TMP/merged.po") >"$TMP/po.diff"; then
    echo "$PO does not carry the entries of $POT; run bin/i18n.sh:" >&2
    cat "$TMP/po.diff" >&2
    FAILED=true
fi

PO_FILES=("$PO")
for locale in "${COPY_LOCALES[@]}"; do
    copy="$LANG_DIR/$DOMAIN-$locale.po"
    PO_FILES+=("$copy")
    write_copy "$PO" "$locale" "$TMP/copy.po"
    if ! cmp -s "$copy" "$TMP/copy.po"; then
        echo "$copy is not the generated copy of $PO; run bin/i18n.sh." >&2
        FAILED=true
    fi
done

for po in "${PO_FILES[@]}"; do
    mo="${po%.po}.mo"
    wp_i18n make-mo "$po" "$TMP/$(basename "$mo")"
    if ! cmp -s "$mo" "$TMP/$(basename "$mo")"; then
        echo "$mo is missing or not compiled from $po; run bin/i18n.sh." >&2
        FAILED=true
    fi
done

# Every entry translated, none fuzzy, and every printf placeholder of the source
# (%s, %d, %1$s, …) kept in the translation, by position and type.
if ! php -- "$PO" <<'PHP'; then
<?php
$file = $argv[1];
$entries = preg_split('/\n\s*\n/', trim((string) file_get_contents($file)));

$unquote = static function (array $lines): string {
    return implode('', array_map(
        static fn (string $line): string => stripcslashes((string) preg_replace('/^"(.*)"$/', '$1', $line)),
        $lines,
    ));
};

$placeholders = static function (string $text): array {
    $text = str_replace('%%', '', $text);
    preg_match_all('/%(?:(\d+)\$)?[-+ 0\'#]*\d*(?:\.\d+)?([bcdeEfFgGosuxX])/', $text, $matches, PREG_SET_ORDER);
    $found = [];
    foreach ($matches as $index => $match) {
        $found[] = ($match[1] !== '' ? (int) $match[1] : $index + 1).':'.$match[2];
    }
    sort($found);

    return $found;
};

$problems = [];
foreach ($entries as $entry) {
    $fields = [];
    $current = null;
    $fuzzy = false;
    foreach (explode("\n", $entry) as $line) {
        if (str_starts_with($line, '#,') && str_contains($line, 'fuzzy')) {
            $fuzzy = true;
        } elseif (preg_match('/^(msgid_plural|msgid|msgstr(?:\[\d+\])?|msgctxt) (".*")$/', $line, $m)) {
            $current = $m[1];
            $fields[$current] = [$m[2]];
        } elseif ($current !== null && str_starts_with($line, '"')) {
            $fields[$current][] = $line;
        }
    }
    if (! isset($fields['msgid'])) {
        continue; // obsolete (#~) entries only
    }
    $msgid = $unquote($fields['msgid']);
    if ($msgid === '') {
        continue; // header
    }
    $label = '"'.(strlen($msgid) > 60 ? substr($msgid, 0, 57).'...' : $msgid).'"';
    if ($fuzzy) {
        $problems[] = "fuzzy: $label";
    }
    $source = $placeholders($msgid);
    foreach ($fields as $key => $lines) {
        if (! str_starts_with($key, 'msgstr')) {
            continue;
        }
        $translation = $unquote($lines);
        if ($translation === '') {
            $problems[] = "untranslated: $label";
        } elseif ($placeholders($translation) !== $source) {
            $problems[] = "placeholders differ: $label";
        }
    }
}

foreach ($problems as $problem) {
    fwrite(STDERR, "$file: $problem\n");
}
exit($problems === [] ? 0 : 1);
PHP
    FAILED=true
fi

if $FAILED; then
    exit 1
fi

echo "==> $LANG_DIR/ is current: .pot up to date, de_DE complete (0 untranslated, 0 fuzzy), the copies (${COPY_LOCALES[*]}) and .mo files match."
