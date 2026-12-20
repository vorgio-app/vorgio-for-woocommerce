import { resolve } from 'node:path';
import { defineConfig } from '@playwright/test';
import e2e from '../../playwright.config';

// Captures the four wordpress.org screenshots (readme.txt "== Screenshots ==") into
// .wordpress-org/. It is the e2e suite's config with another testDir: the same Docker
// shop in ZIP mode, the same Vorgio API stub with a throwaway token and secret, and the
// suite's global setup and teardown, so the shop is left as the suite leaves it. The
// e2e config's testDir is tests/e2e, so the suite never picks up this spec.
//
//   npx playwright test --config=tools/wporg-screenshots/playwright.config.ts

if (process.env.E2E_TARGET === 'vorgio') {
    // Against vorgio.app the order screen would show a real account's invoice data.
    throw new Error('The wordpress.org screenshots are taken against the stub only: unset E2E_TARGET.');
}

const ROOT = resolve(import.meta.dirname, '../..');

export default defineConfig({
    ...e2e,
    testDir: import.meta.dirname,
    testMatch: 'screenshots.spec.ts',
    outputDir: resolve(ROOT, 'test-results/wporg-screenshots'),
    // The e2e config names these relative to the repository root.
    globalSetup: resolve(ROOT, 'tests/e2e/global-setup.ts'),
    globalTeardown: resolve(ROOT, 'tests/e2e/global-teardown.ts'),
    webServer: e2e.webServer && { ...e2e.webServer, cwd: ROOT },
    use: {
        ...e2e.use,
        viewport: { width: 1280, height: 900 },
    },
});
