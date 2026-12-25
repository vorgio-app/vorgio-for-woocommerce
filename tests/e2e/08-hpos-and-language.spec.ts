import { expect, hasNote, test } from './support/fixtures';
import {
    addToCart,
    CLASSIC_CHECKOUT,
    customerClassicOrder,
    FAILURE_NOTICE,
    fillBlockCheckoutAsGuest,
    GATEWAY_TITLE,
    logIn,
    orderEditUrl,
    placeBlockOrder,
} from './support/pages';
import { ADMIN, CUSTOMER, emptyCustomerCart, orderState, productIds } from './support/shop';
import { wpEnv } from './support/wp';

// Smoke scenario 8: scenarios 1 and 2 with HPOS off (the "Vorgio invoice" panel on the
// legacy post.php screen), then with HPOS on and the site switched from de_DE to en_US:
// gateway texts, notices and order notes in English.
test.describe.configure({ mode: 'serial' });

test.afterAll(({ backend }) => {
    wpEnv(['hpos', 'on']);
    wpEnv(['lang', 'en']);
    backend.configureGateway();
});

test('HPOS off: both checkouts invoice, the panel shows on the legacy order screen', async ({ page, browser, backend }) => {
    wpEnv(['hpos', 'off']);

    const classic = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(classic.failed).toBe(false);

    const guestContext = await browser.newContext();
    const guest = await guestContext.newPage();
    const [productId] = productIds('VORGIO-TEST-1');
    await addToCart(guest, productId);
    await fillBlockCheckoutAsGuest(guest);
    const blockOrderId = await placeBlockOrder(guest);
    await guestContext.close();

    for (const orderId of [classic.orderId, blockOrderId]) {
        const state = orderState(orderId);
        // Vorgio sends invoice.sent by itself, which may already have moved the order on.
        expect(backend.controlsWebhooks ? ['on-hold'] : ['on-hold', 'processing']).toContain(state.status);
        expect((await backend.invoicesFor(orderId)).map((i) => i.id)).toEqual([state.invoiceId]);
    }

    await page.context().clearCookies();
    await logIn(page, ADMIN);
    const state = orderState(blockOrderId);
    await page.goto(orderEditUrl(blockOrderId, false));
    await expect(page).toHaveURL(/post\.php/);
    const panel = page.locator('.vorgio-order-meta');
    await expect(panel).toContainText('Vorgio invoice');
    await expect(panel).toContainText(`Number: ${state.invoiceNumber}`);
});

test('HPOS on, de_DE then en_US: the texts follow the site language', async ({ page, backend }) => {
    wpEnv(['hpos', 'on']);
    wpEnv(['lang', 'de']);
    emptyCustomerCart(CUSTOMER.username);
    await logIn(page, CUSTOMER);
    const [productId] = productIds('VORGIO-TEST-1');
    await addToCart(page, productId);
    await page.goto(CLASSIC_CHECKOUT);
    await expect(page.locator('label[for="payment_method_vorgio"]')).toContainText('Kauf auf Rechnung');

    wpEnv(['lang', 'en']);
    await page.context().clearCookies();
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(failed).toBe(false);
    await expect(page.locator('body')).toContainText('Pay by invoice');
    const state = orderState(orderId);
    expect(hasNote(state, `Vorgio invoice ${state.invoiceNumber} issued and queued for delivery.`)).toBe(true);

    backend.breakToken();
    await page.context().clearCookies();
    const refused = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(refused.failed).toBe(true);
    await expect(page.locator('.woocommerce-NoticeGroup-checkout')).toContainText(FAILURE_NOTICE);
    expect(hasNote(orderState(refused.orderId), 'Vorgio checkout failed:')).toBe(true);
    await expect(page.locator('label[for="payment_method_vorgio"]')).toContainText(GATEWAY_TITLE);

    backend.configureGateway();
    await page.context().clearCookies();
    await logIn(page, ADMIN);
    await page.goto(orderEditUrl(orderId, true));
    await expect(page.locator('.vorgio-order-meta')).toContainText(`Number: ${state.invoiceNumber}`);
});
