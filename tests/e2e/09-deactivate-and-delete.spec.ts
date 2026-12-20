import { expect, test } from './support/fixtures';
import { logIn } from './support/pages';
import { ADMIN } from './support/shop';
import { wp, wpStatus } from './support/wp';

// Smoke scenario 9: on the Plugins screen, "Deactivate" keeps the settings; "Delete" runs
// uninstall.php, which removes woocommerce_vorgio_settings, and deletes the plugin files.
// Runs last: afterAll installs the ZIP again (the one bin/wp-env.sh keeps in ZIP mode).
const PLUGIN = 'vorgio-for-woocommerce';
const SETTINGS = 'woocommerce_vorgio_settings';

test.afterAll(({ backend }) => {
    if (wpStatus('plugin', 'is-installed', PLUGIN) !== 0) {
        wp('plugin', 'install', '/var/www/html/wp-content/vorgio-zip/plugin.zip', '--force');
    }
    wp('plugin', 'activate', PLUGIN);
    backend.configureGateway();
});

test('Deactivate keeps the settings, Delete removes them and the plugin files', async ({ page }) => {
    expect(wpStatus('option', 'get', SETTINGS), 'the settings exist before').toBe(0);
    await logIn(page, ADMIN);
    await page.goto('/wp-admin/plugins.php');
    const row = page.locator(`tr[data-slug="${PLUGIN}"]`);

    await row.locator('.deactivate a').click();
    await expect(row).toHaveClass(/inactive/);
    expect(wpStatus('plugin', 'is-active', PLUGIN), 'the plugin is inactive').not.toBe(0);
    expect(wpStatus('option', 'get', SETTINGS), 'Deactivate keeps the settings').toBe(0);

    page.once('dialog', (dialog) => dialog.accept());
    await row.locator('.delete a').click();
    await expect(page.locator(`tr.plugin-deleted-tr[data-slug="${PLUGIN}"]`)).toBeVisible({ timeout: 30_000 });

    expect(wpStatus('option', 'get', SETTINGS), 'Delete removes the settings').not.toBe(0);
    expect(wpStatus('plugin', 'is-installed', PLUGIN), 'Delete removes the plugin files').toBe(1);
});
