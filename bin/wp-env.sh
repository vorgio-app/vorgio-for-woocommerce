#!/usr/bin/env bash
#
# Local WordPress + WooCommerce for trying the plugin in a browser.
#
#   bin/wp-env.sh up        boot the containers and provision the shop (safe to re-run)
#   bin/wp-env.sh gateway   (re)write the Vorgio gateway settings from .env
#   bin/wp-env.sh wp …      run WP-CLI inside the stack, e.g. `bin/wp-env.sh wp plugin list`
#   bin/wp-env.sh logs      tail wp-content/debug.log
#   bin/wp-env.sh down      stop the containers, keep the data
#   bin/wp-env.sh reset     stop and delete all data (fresh install on the next `up`)
#
# Shop:  http://localhost:${WP_PORT:-8080}      Admin: /wp-admin, user `admin`, password `password`
#
# Gateway settings come from .env (gitignored), read as plain KEY=VALUE lines:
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
    wp plugin activate vorgio-for-woocommerce >/dev/null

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

    gateway
}

gateway() {
    VORGIO_WC_API_TOKEN="$(env_value VORGIO_WC_API_TOKEN)"
    VORGIO_WC_WEBHOOK_SECRET="$(env_value VORGIO_WC_WEBHOOK_SECRET)"
    VORGIO_WC_BASE_URL="$(env_value VORGIO_WC_BASE_URL)"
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
        docker compose up -d --wait db wordpress
        wait_for_db
        provision
        echo
        echo "Shop:  $URL"
        echo "Admin: $URL/wp-admin  (admin / password)"
        echo "Webhook endpoint for the local app: $URL/wp-json/vorgio/v1/webhook"
        ;;
    gateway) gateway ;;
    wp) shift; wp "$@" ;;
    logs) docker compose exec wordpress sh -c 'touch wp-content/debug.log && tail -f wp-content/debug.log' ;;
    down) docker compose down ;;
    reset) docker compose down -v ;;
    *) sed -n '3,20p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
