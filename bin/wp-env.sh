#!/usr/bin/env bash
#
# Local WordPress + WooCommerce for trying the plugin in a browser.
#
#   bin/wp-env.sh up        boot the containers and provision the shop (safe to re-run)
#   bin/wp-env.sh gateway   (re)write the Vorgio gateway settings from .env
#   bin/wp-env.sh hpos on|off   switch WooCommerce order storage to HPOS / posts
#   bin/wp-env.sh lang de|en    switch the site language to de_DE / en_US
#   bin/wp-env.sh wp …      run WP-CLI inside the stack, e.g. `bin/wp-env.sh wp plugin list`
#   bin/wp-env.sh logs      tail wp-content/debug.log
#   bin/wp-env.sh down      stop the containers, keep the data
#   bin/wp-env.sh reset     stop and delete all data (fresh install on the next `up`)
#
# Shop:  http://localhost:${WP_PORT:-8080}      Admin: /wp-admin, user `admin`, password `password`
#
# ZIP mode runs an installed plugin ZIP instead of this checkout, with the smoke-test
# fixtures (customer `customer` / `password`, taxes on with DE 19 % and 7 %, the 7 %
# product VORGIO-TEST-7):
#   bin/wp-env.sh reset && VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-1.0.0.zip bin/wp-env.sh up
# The mode is kept in .wp-env/ until the next `reset`, so later commands need no variable;
# `up` with a new VORGIO_WC_PLUGIN_ZIP reinstalls that ZIP over the old one.
#
# Gateway settings come from .env (gitignored), read as plain KEY=VALUE lines; a variable
# set in the environment wins over its .env line:
#   VORGIO_WC_API_TOKEN      a test-mode token from the local app (act_…)
#   VORGIO_WC_WEBHOOK_SECRET optional, from the webhook registered in the local app
#   VORGIO_WC_BASE_URL       optional, default http://host.docker.internal:8000
# Docker Desktop forwards host.docker.internal to the host's localhost, so the local app
# needs no extra flags:
#   (cd ../vorgio-app && php artisan serve)

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

PORT="${WP_PORT:-8080}"
URL="http://localhost:$PORT"

# ZIP mode: the ZIP is copied here, and this folder is mounted where docker-compose.yml
# would otherwise mount the checkout over the plugin directory.
ZIP_STATE_DIR="$ROOT/.wp-env"
ZIP_STATE_FILE="$ZIP_STATE_DIR/plugin.zip"
ZIP_IN_CONTAINER="/var/www/html/wp-content/vorgio-zip"
PLUGIN_SLUG="vorgio-for-woocommerce"

zip_mode() {
    [ -f "$ZIP_STATE_FILE" ]
}

# VORGIO_WC_PLUGIN_ZIP enters ZIP mode only through `up`; on other commands it is ignored.
if zip_mode || { [ "${1:-}" = up ] && [ -n "${VORGIO_WC_PLUGIN_ZIP:-}" ]; }; then
    export VORGIO_WC_PLUGIN_SRC="$ZIP_STATE_DIR"
    export VORGIO_WC_PLUGIN_TARGET="$ZIP_IN_CONTAINER"
fi

wp() {
    docker compose run --rm -T --no-deps \
        -e VORGIO_WC_API_TOKEN -e VORGIO_WC_WEBHOOK_SECRET -e VORGIO_WC_BASE_URL \
        cli php -d memory_limit=512M /usr/local/bin/wp "$@"
}

env_value() {
    # Read KEY=VALUE from .env without executing it; strips surrounding quotes.
    [ -f "$ROOT/.env" ] || return 0
    sed -n "s/^$1=//p" "$ROOT/.env" | tail -n1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

wait_for_db() {
    echo "==> Waiting for WordPress files and database"
    for _ in $(seq 1 60); do
        if docker compose exec -T wordpress test -f /var/www/html/wp-config.php 2>/dev/null \
            && wp db query 'SELECT 1' >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done
    echo "WordPress did not come up; see: docker compose logs wordpress" >&2
    exit 1
}

provision() {
    if ! wp core is-installed >/dev/null 2>&1; then
        echo "==> Installing WordPress"
        wp core install --url="$URL" --title="Vorgio WC dev shop" \
            --admin_user=admin --admin_password=password --admin_email=admin@example.test --skip-email
    fi

    wp rewrite structure '/%postname%/' >/dev/null  # the image ships the matching .htaccess
    wp option update blogdescription 'Local test shop for Vorgio for WooCommerce' >/dev/null

    if ! wp plugin is-installed woocommerce; then
        echo "==> Installing WooCommerce"
        wp plugin install woocommerce
    fi
    wp plugin activate woocommerce >/dev/null
    # WooCommerce's activation sets a redirect to its setup wizard; the next WP-CLI command
    # that loads the admin (such as `plugin install`) follows it and exits silently with 0.
    wp transient delete _wc_activation_redirect >/dev/null 2>&1 || true
    if zip_mode; then
        echo "==> Installing the plugin ZIP"
        wp plugin install "$ZIP_IN_CONTAINER/plugin.zip" --force >/dev/null
    fi
    wp plugin activate "$PLUGIN_SLUG" >/dev/null
    if ! wp plugin is-active "$PLUGIN_SLUG"; then
        echo "The plugin is not active; see: bin/wp-env.sh wp plugin list" >&2
        exit 1
    fi

    echo "==> Configuring the store (EUR, Germany, no onboarding, no coming-soon mode)"
    wp option update woocommerce_default_country 'DE:BE' >/dev/null
    wp option update woocommerce_store_address 'Teststraße 1' >/dev/null
    wp option update woocommerce_store_city 'Berlin' >/dev/null
    wp option update woocommerce_store_postcode '10115' >/dev/null
    wp option update woocommerce_currency 'EUR' >/dev/null
    wp option update woocommerce_price_decimal_sep ',' >/dev/null
    wp option update woocommerce_price_thousand_sep '.' >/dev/null
    wp option update woocommerce_calc_taxes 'no' >/dev/null
    wp option update woocommerce_enable_guest_checkout 'yes' >/dev/null
    wp option update woocommerce_coming_soon 'no' >/dev/null
    wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json >/dev/null
    wp wc tool run install_pages --user=admin >/dev/null

    # A shortcode page to exercise the classic checkout next to the block one.
    if [ -z "$(wp post list --post_type=page --name=classic-checkout --field=ID)" ]; then
        wp post create --post_type=page --post_status=publish --post_title='Classic checkout' \
            --post_name=classic-checkout --post_content='[woocommerce_checkout]' >/dev/null
    fi

    if [ -z "$(wp wc product list --user=admin --sku=VORGIO-TEST-1 --field=id)" ]; then
        echo "==> Creating the test product"
        wp wc product create --user=admin --name='Vorgio test product' --sku=VORGIO-TEST-1 \
            --regular_price=19.99 --status=publish >/dev/null
    fi

    if zip_mode; then
        smoke_fixtures
    fi

    gateway
}

# Fixtures for the end-to-end smoke test, provisioned in ZIP mode only, so the default
# shop keeps taxes off for the other walkthroughs. Safe to re-run.
smoke_fixtures() {
    echo "==> Smoke-test fixtures: customer account, taxes 19 % / 7 %, 7 % product"
    if ! wp user get customer --field=ID >/dev/null 2>&1; then
        wp wc customer create --user=admin --username=customer --password=password \
            --email=customer@example.test --first_name=Erika --last_name=Mustermann \
            --billing='{"first_name":"Erika","last_name":"Mustermann","address_1":"Musterweg 2","city":"Berlin","postcode":"10117","country":"DE","email":"customer@example.test"}' \
            --shipping='{"first_name":"Erika","last_name":"Mustermann","address_1":"Musterweg 2","city":"Berlin","postcode":"10117","country":"DE"}' \
            >/dev/null
    fi

    wp option update woocommerce_calc_taxes 'yes' >/dev/null
    tax_rate standard 19 'MwSt. 19 %'
    tax_rate reduced-rate 7 'MwSt. 7 %'

    if [ -z "$(wp wc product list --user=admin --sku=VORGIO-TEST-7 --field=id)" ]; then
        wp wc product create --user=admin --name='Vorgio test product 7 %' --sku=VORGIO-TEST-7 \
            --regular_price=10.00 --tax_class=reduced-rate --status=publish >/dev/null
    fi
}

# tax_rate <class> <percent> <name> — one DE rate per tax class, created once.
tax_rate() {
    if [ "$(wp wc tax list --user=admin --class="$1" --format=count)" = "0" ]; then
        wp wc tax create --user=admin --country=DE --rate="$2" --name="$3" --class="$1" >/dev/null
    fi
}

# hpos on|off — WooCommerce refuses the switch while the two order stores differ, so
# existing orders are synced into the other store first (compatibility mode on for the
# sync, off again afterwards).
hpos() {
    case "${1:-}" in
        on) action=enable ;;
        off) action=disable ;;
        *) echo "Usage: bin/wp-env.sh hpos on|off" >&2; exit 1 ;;
    esac
    wp wc hpos compatibility-mode enable >/dev/null
    wp wc hpos sync >/dev/null
    wp wc hpos "$action" >/dev/null
    wp wc hpos compatibility-mode disable >/dev/null
    echo "HPOS: $(wp option get woocommerce_custom_orders_table_enabled)"
}

lang() {
    case "${1:-}" in
        de)
            wp language core install de_DE >/dev/null
            wp language plugin install woocommerce de_DE >/dev/null
            wp site switch-language de_DE >/dev/null
            ;;
        en) wp site switch-language en_US >/dev/null ;;
        *) echo "Usage: bin/wp-env.sh lang de|en" >&2; exit 1 ;;
    esac
    echo "Language: $(wp eval 'echo get_locale();')"
}

# use_zip — enter ZIP mode or replace its ZIP; switching an existing shop needs a reset.
use_zip() {
    if [ ! -f "$VORGIO_WC_PLUGIN_ZIP" ]; then
        echo "VORGIO_WC_PLUGIN_ZIP: no such file: $VORGIO_WC_PLUGIN_ZIP" >&2
        exit 1
    fi
    if ! zip_mode && docker volume inspect vorgio-wc_wp >/dev/null 2>&1; then
        echo "The shop runs the mounted checkout; run 'bin/wp-env.sh reset' before switching to ZIP mode." >&2
        exit 1
    fi
    mkdir -p "$ZIP_STATE_DIR"
    cp "$VORGIO_WC_PLUGIN_ZIP" "$ZIP_STATE_FILE"
}

# A variable already set in the environment wins over .env: the e2e suite points the
# gateway at its stub that way without touching .env.
gateway() {
    VORGIO_WC_API_TOKEN="${VORGIO_WC_API_TOKEN:-$(env_value VORGIO_WC_API_TOKEN)}"
    VORGIO_WC_WEBHOOK_SECRET="${VORGIO_WC_WEBHOOK_SECRET:-$(env_value VORGIO_WC_WEBHOOK_SECRET)}"
    VORGIO_WC_BASE_URL="${VORGIO_WC_BASE_URL:-$(env_value VORGIO_WC_BASE_URL)}"
    export VORGIO_WC_API_TOKEN VORGIO_WC_WEBHOOK_SECRET VORGIO_WC_BASE_URL

    echo "==> Writing the Vorgio gateway settings"
    # Values travel as container env vars (not argv) and are never printed.
    wp eval '
        $s = get_option("woocommerce_vorgio_settings", []);
        $s = is_array($s) ? $s : [];
        $s["enabled"] = "yes";
        $s["api_base_url"] = getenv("VORGIO_WC_BASE_URL") ?: "http://host.docker.internal:8000";
        if (getenv("VORGIO_WC_API_TOKEN")) { $s["api_token"] = getenv("VORGIO_WC_API_TOKEN"); }
        if (getenv("VORGIO_WC_WEBHOOK_SECRET")) { $s["webhook_secret"] = getenv("VORGIO_WC_WEBHOOK_SECRET"); }
        update_option("woocommerce_vorgio_settings", $s);
        echo "   base URL: ".$s["api_base_url"]."\n";
        echo "   token: ".(empty($s["api_token"]) ? "MISSING — set VORGIO_WC_API_TOKEN in .env, then: bin/wp-env.sh gateway" : "set")."\n";
        echo "   webhook secret: ".(empty($s["webhook_secret"]) ? "not set" : "set")."\n";
    '
}

case "${1:-}" in
    up)
        if [ -n "${VORGIO_WC_PLUGIN_ZIP:-}" ]; then
            use_zip
        fi
        docker compose up -d --wait db wordpress
        wait_for_db
        provision
        echo
        echo "Shop:  $URL"
        echo "Admin: $URL/wp-admin  (admin / password)"
        echo "Webhook endpoint for the local app: $URL/wp-json/vorgio/v1/webhook"
        if zip_mode; then
            echo "Plugin: installed from the ZIP (ZIP mode until 'bin/wp-env.sh reset')"
        fi
        ;;
    gateway) gateway ;;
    hpos) shift; hpos "$@" ;;
    lang) shift; lang "$@" ;;
    wp) shift; wp "$@" ;;
    logs) docker compose exec wordpress sh -c 'touch wp-content/debug.log && tail -f wp-content/debug.log' ;;
    down) docker compose down ;;
    reset) docker compose down -v; rm -rf "$ZIP_STATE_DIR" ;;
    *) awk 'NR > 2 && /^#/ { sub(/^# ?/, ""); print; next } NR > 2 { exit }' "$0"; exit 1 ;;
esac
