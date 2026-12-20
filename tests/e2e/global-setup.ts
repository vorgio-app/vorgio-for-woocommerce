import { backend, target } from './support/backend';
import { GATEWAY_DEFAULTS, hposEnabled, locale, patchGatewaySettings } from './support/shop';
import { dockerAvailable, wp, wpEnv, wpStatus, zipMode } from './support/wp';

const PLUGIN = 'vorgio-for-woocommerce';
const ZIP_IN_CONTAINER = '/var/www/html/wp-content/vorgio-zip/plugin.zip';

/**
 * Checks the shop and brings it to the state every spec starts from: the plugin ZIP
 * installed and active, HPOS on, en_US, the gateway pointed at the backend with the
 * default trigger. Without Docker the specs are skipped (E2E_SKIP_REASON), not failed.
 */
export default async function globalSetup(): Promise<void> {
    if (!dockerAvailable()) {
        process.env.E2E_SKIP_REASON = 'Docker is not available: the e2e suite needs the Docker shop (bin/wp-env.sh).';
        console.warn(`e2e skipped: ${process.env.E2E_SKIP_REASON}`);

        return;
    }

    if (!zipMode()) {
        throw new Error(
            'The shop is not in ZIP mode. Run: composer build && bin/wp-env.sh reset && '
                + 'VORGIO_WC_PLUGIN_ZIP=dist/vorgio-for-woocommerce-<version>.zip bin/wp-env.sh up',
        );
    }

    const shop = await fetch(`http://localhost:${process.env.WP_PORT ?? '8080'}/`).catch(() => null);
    if (!shop?.ok) {
        throw new Error('The shop does not answer on localhost. Run: bin/wp-env.sh up');
    }

    // A run that stopped inside the uninstall spec leaves the plugin deleted.
    if (wpStatus('plugin', 'is-installed', PLUGIN) !== 0) {
        wp('plugin', 'install', ZIP_IN_CONTAINER, '--force');
    }
    if (wpStatus('plugin', 'is-active', PLUGIN) !== 0) {
        wp('plugin', 'activate', PLUGIN);
    }
    if (!hposEnabled()) {
        wpEnv(['hpos', 'on']);
    }
    if (locale() !== 'en_US') {
        wpEnv(['lang', 'en']);
    }

    backend().configureGateway();
    patchGatewaySettings({ ...GATEWAY_DEFAULTS });
    console.log(`e2e: shop ready, backend ${target()}`);
}
