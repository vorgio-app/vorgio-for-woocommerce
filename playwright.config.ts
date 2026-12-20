import { randomBytes } from 'node:crypto';
import { defineConfig, devices } from '@playwright/test';

// The e2e suite (tests/e2e, README "End-to-end suite"). It drives the local Docker shop
// (bin/wp-env.sh, ZIP mode) through the smoke-test scenarios, by default against the
// Vorgio API stub in tests/e2e/stub/server.mjs. E2E_TARGET=vorgio runs it against the
// backend in .env instead (vorgio.app test mode, needs the webhook tunnel; never in CI).
//
// The config is loaded by the runner and again by every worker: values generated here
// go into process.env once, so the stub, global-setup and the workers share them.

const target = process.env.E2E_TARGET === 'vorgio' ? 'vorgio' : 'stub';
const stubPort = (process.env.E2E_STUB_PORT ??= '8099');
// A throwaway token and webhook secret per run: the stub never sees a real one.
process.env.E2E_STUB_TOKEN ??= `act_e2e_${randomBytes(16).toString('hex')}`;
process.env.E2E_WEBHOOK_SECRET ??= randomBytes(32).toString('hex');
process.env.E2E_RUN_STARTED_AT ??= new Date().toISOString();

const shopUrl = `http://localhost:${process.env.WP_PORT ?? '8080'}`;

export default defineConfig({
    testDir: 'tests/e2e',
    testMatch: '*.spec.ts',
    // One shop, one gateway configuration: the specs run one after another, in file order.
    workers: 1,
    fullyParallel: false,
    retries: 0,
    forbidOnly: !!process.env.CI,
    timeout: 180_000,
    expect: { timeout: 15_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    globalSetup: './tests/e2e/global-setup.ts',
    globalTeardown: './tests/e2e/global-teardown.ts',
    use: {
        baseURL: shopUrl,
        locale: 'en-US',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        ...devices['Desktop Chrome'],
    },
    webServer:
        target === 'stub'
            ? {
                  command: 'node tests/e2e/stub/server.mjs',
                  url: `http://127.0.0.1:${stubPort}/__stub/health`,
                  reuseExistingServer: false,
                  stdout: 'pipe',
                  env: {
                      E2E_STUB_PORT: stubPort,
                      E2E_STUB_TOKEN: process.env.E2E_STUB_TOKEN,
                      E2E_WEBHOOK_SECRET: process.env.E2E_WEBHOOK_SECRET,
                      E2E_WEBHOOK_URL: `${shopUrl}/wp-json/vorgio/v1/webhook`,
                  },
              }
            : undefined,
});
