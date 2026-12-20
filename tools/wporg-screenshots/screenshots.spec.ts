import { resolve } from 'node:path';
import type { Page } from '@playwright/test';
import { expect, hasNote, test, waitForOrder } from '../../tests/e2e/support/fixtures';
import {
    addToCart,
    blockPaymentOption,
    customerClassicOrder,
    fillBlockCheckoutAsGuest,
    GATEWAY_DESCRIPTION,
    GATEWAY_TITLE,
    logIn,
    logInCustomer,
    openClassicCheckout,
    orderEditUrl,
} from '../../tests/e2e/support/pages';
import { ADMIN, CUSTOMER, orderState, patchGatewaySettings, productIds } from '../../tests/e2e/support/shop';
import { ROOT, wp, wpEvalJson } from '../../tests/e2e/support/wp';

// The four screenshots readme.txt describes under "== Screenshots ==", in its order,
// written to .wordpress-org/screenshot-<n>.png (the SVN `assets` folder). Every picture
// comes from the Docker shop against the API stub: the token and secret are the run's
// throwaway values and are never rendered, the customer is the shop's fixture
// (bin/wp-env.sh) or the suite's fictitious guest.

const SETTINGS_URL = '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio';
/** SdkFactory::DEFAULT_BASE_URL: what a merchant's settings show; the run points the gateway at the stub. */
const DEFAULT_BASE_URL = 'https://vorgio.app';
const STORED_PLACEHOLDER = 'Stored — leave empty to keep';

/** The order mails WooCommerce sends on the way to "processing"; the Docker shop cannot deliver mail. */
const ORDER_EMAILS = ['new_order', 'customer_on_hold_order', 'customer_processing_order'];

/**
 * Writes the whole page to .wordpress-org/screenshot-<n>.png. The viewport is grown to
 * the page's height first: a fullPage screenshot cuts the fixed wp-admin menu off at the
 * first viewport's height.
 */
async function capture(page: Page, n: number): Promise<void> {
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    await page.setViewportSize({ width: page.viewportSize()?.width ?? 1280, height });
    await page.screenshot({ path: resolve(ROOT, `.wordpress-org/screenshot-${n}.png`) });
}

/**
 * Sets the order mails' "enabled" flag and returns the flags they had. Off, the order
 * notes show the plugin's notes only, not WooCommerce's "Email … failed to send" from a
 * shop without a mail server.
 */
function setOrderEmails(enabled: Record<string, string>): Record<string, string> {
    return wpEvalJson<Record<string, string>>(`
        $before = [];
        foreach ($input as $id => $flag) {
            $s = get_option("woocommerce_{$id}_settings", []);
            $s = is_array($s) ? $s : [];
            $before[$id] = (string) ($s['enabled'] ?? 'yes');
            update_option("woocommerce_{$id}_settings", array_merge($s, ['enabled' => $flag]));
        }
        echo wp_json_encode($before);
    `, enabled);
}

test('1: the gateway settings, token and secret stored but never shown', async ({ page, backend }) => {
    patchGatewaySettings({ api_base_url: DEFAULT_BASE_URL });
    try {
        await logIn(page, ADMIN);
        await page.goto(SETTINGS_URL);
        for (const field of ['api_token', 'webhook_secret']) {
            const input = page.locator(`#woocommerce_vorgio_${field}`);
            await expect(input, `${field} is a password field`).toHaveAttribute('type', 'password');
            await expect(input, `${field} is rendered empty`).toHaveValue('');
            await expect(input, `${field} announces the stored value`).toHaveAttribute('placeholder', STORED_PLACEHOLDER);
        }
        await expect(page.locator('#woocommerce_vorgio_api_base_url')).toHaveValue(DEFAULT_BASE_URL);
        await expect(page.locator('#woocommerce_vorgio_fulfilment_trigger')).toBeVisible();
        await expect(page.locator('#woocommerce_vorgio_email_body_template')).toBeVisible();
        await capture(page, 1);
    } finally {
        backend.configureGateway();
    }
});

test('2: "Pay by invoice" in the block checkout', async ({ page }) => {
    const [productId] = productIds('VORGIO-TEST-1');
    await addToCart(page, productId);
    await fillBlockCheckoutAsGuest(page);
    const option = blockPaymentOption(page);
    await expect(option).toContainText(GATEWAY_TITLE);
    await expect(option).toContainText(GATEWAY_DESCRIPTION);
    await capture(page, 2);
});

test('3: "Pay by invoice" in the classic checkout', async ({ page }) => {
    const [productId] = productIds('VORGIO-TEST-1');
    await logInCustomer(page, CUSTOMER);
    await addToCart(page, productId);
    await openClassicCheckout(page);
    await expect(page.locator('label[for="payment_method_vorgio"]')).toContainText(GATEWAY_TITLE);
    await expect(page.locator('.payment_box.payment_method_vorgio')).toContainText(GATEWAY_DESCRIPTION);
    await capture(page, 3);
});

test('4: the order screen with invoice number, "View in Vorgio" link and webhook notes', async ({ page, backend }) => {
    const emailsBefore = setOrderEmails(Object.fromEntries(ORDER_EMAILS.map((id) => [id, 'no'])));
    try {
        const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');
        expect(failed, 'the checkout succeeded').toBe(false);
        const placed = orderState(orderId);

        await backend.event(placed.invoiceId, 'sent');
        await waitForOrder(orderId, (s) => s.status === 'processing', 'invoice.sent moves the order to processing');
        await backend.event(placed.invoiceId, 'paid');
        await waitForOrder(
            orderId,
            (s) => hasNote(s, `Vorgio marked invoice ${placed.invoiceNumber} as paid.`),
            'invoice.paid adds its note',
        );

        // WooCommerce's first-order celebration would cover the order screen.
        wp('user', 'meta', 'update', ADMIN.username, '_wc_egg_opted_out', '1');
        await page.context().clearCookies();
        await logIn(page, ADMIN);
        await page.goto(orderEditUrl(orderId, true));
        const panel = page.locator('.vorgio-order-meta');
        await expect(panel).toContainText(`Number: ${placed.invoiceNumber}`);
        await expect(panel.getByRole('link', { name: 'View in Vorgio →' })).toBeVisible();
        const notes = page.locator('ul.order_notes');
        await expect(notes).toContainText(`Vorgio confirmed invoice ${placed.invoiceNumber} was sent.`);
        await expect(notes).toContainText(`Vorgio marked invoice ${placed.invoiceNumber} as paid.`);
        await expect(notes).not.toContainText('failed to send');
        await capture(page, 4);
    } finally {
        setOrderEmails(emailsBefore);
    }
});
