import { expect, type Page } from '@playwright/test';
import { CUSTOMER, emptyCustomerCart, GUEST, latestOrderId, productIds } from './shop';

/** The two checkouts the provisioned shop offers (bin/wp-env.sh). */
export const CLASSIC_CHECKOUT = '/classic-checkout/';
export const BLOCK_CHECKOUT = '/checkout/';

/** The gateway's default checkout texts (Gateway::defaultTitle() / defaultDescription(), en_US). */
export const GATEWAY_TITLE = 'Pay by invoice';
export const GATEWAY_DESCRIPTION = 'You will receive an invoice by email after placing the order.';

/** The notice Gateway::process_payment() shows when no invoice could be issued (en_US). */
export const FAILURE_NOTICE = 'We could not issue your invoice. Please try again or contact us if the problem persists.';

const ORDER_RECEIVED = /\/order-received\/(\d+)\//;

/**
 * Logs in through wp-login.php's form endpoint with the page's own cookie jar. Posted
 * rather than typed: the login page's focus script can clear a field filled early.
 */
export async function logIn(page: Page, user: { username: string; password: string }): Promise<void> {
    await page.goto('/wp-login.php'); // sets WordPress's test cookie, which the login checks
    const response = await page.request.post('/wp-login.php', {
        form: { log: user.username, pwd: user.password, testcookie: '1', 'wp-submit': 'Log In' },
        maxRedirects: 0,
    });
    expect(response.status(), `wp-login.php accepts ${user.username}`).toBe(302);
    const cookies = await page.context().cookies();
    expect(cookies.some((c) => c.name.startsWith('wordpress_logged_in_')), `${user.username} is logged in`).toBe(true);
}

/** Logs the smoke-test customer in with an empty cart. */
export async function logInCustomer(page: Page, user: { username: string; password: string }): Promise<void> {
    emptyCustomerCart(user.username);
    await logIn(page, user);
}

export async function addToCart(page: Page, productId: number, quantity = 1): Promise<void> {
    const response = await page.goto(`/?add-to-cart=${productId}&quantity=${quantity}`);
    expect(response?.ok()).toBeTruthy();
}

/** The order id of the order-received page the browser is on. */
export function orderIdFromUrl(page: Page): number {
    const match = page.url().match(ORDER_RECEIVED);
    if (!match) {
        throw new Error(`Not on an order-received page: ${new URL(page.url()).pathname}`);
    }

    return Number(match[1]);
}

/** Opens the classic checkout and selects the Vorgio gateway; the customer's billing address is prefilled. */
export async function openClassicCheckout(page: Page): Promise<void> {
    await page.goto(CLASSIC_CHECKOUT);
    const radio = page.locator('#payment_method_vorgio');
    await expect(radio).toHaveCount(1);
    // WooCommerce hides the radio when the gateway is the only one; checking it still selects it.
    await radio.check({ force: true });
}

/**
 * Clicks "Place order" in the classic checkout and waits for the order-received page or
 * the error notice. A notice from an earlier attempt is removed first, so only this
 * attempt's answer counts.
 */
export async function placeClassicOrder(page: Page): Promise<{ orderId: number; failed: boolean }> {
    const before = latestOrderId();
    const notice = page.locator('.woocommerce-NoticeGroup-checkout');
    await page.evaluate(() => document.querySelectorAll('.woocommerce-NoticeGroup-checkout').forEach((n) => n.remove()));
    await page.locator('#place_order').click();
    await Promise.race([
        page.waitForURL(ORDER_RECEIVED, { timeout: 60_000 }),
        notice.waitFor({ state: 'visible', timeout: 60_000 }),
    ]);
    if (ORDER_RECEIVED.test(page.url())) {
        return { orderId: orderIdFromUrl(page), failed: false };
    }
    const orderId = latestOrderId();
    expect(orderId, 'the failed checkout created or reused an order').toBeGreaterThanOrEqual(before);

    return { orderId, failed: true };
}

/** Fills the block checkout's contact and address fields for a guest; whichever address form it shows. */
export async function fillBlockCheckoutAsGuest(page: Page): Promise<void> {
    await page.goto(BLOCK_CHECKOUT);
    await page.locator('#email').fill(GUEST.email);
    const prefix = (await page.locator('#shipping-first_name').count()) > 0 ? 'shipping' : 'billing';
    await page.locator(`#${prefix}-first_name`).fill(GUEST.firstName);
    await page.locator(`#${prefix}-last_name`).fill(GUEST.lastName);
    await page.locator(`#${prefix}-address_1`).fill(GUEST.address);
    await page.locator(`#${prefix}-postcode`).fill(GUEST.postcode);
    await page.locator(`#${prefix}-city`).fill(GUEST.city);
    // The address form validates on blur; give the Store API update time to settle.
    await page.locator(`#${prefix}-city`).blur();
}

/** The Vorgio option in the block checkout's payment methods. */
export function blockPaymentOption(page: Page) {
    return page.locator('.wc-block-checkout__payment-method');
}

export async function placeBlockOrder(page: Page): Promise<number> {
    await page.locator('.wc-block-components-checkout-place-order-button').click();
    await expect(page).toHaveURL(ORDER_RECEIVED, { timeout: 30_000 });

    return orderIdFromUrl(page);
}

/** Admin order edit screen: HPOS (`admin.php?page=wc-orders`) or the legacy post screen. */
export function orderEditUrl(orderId: number, hpos: boolean): string {
    return hpos
        ? `/wp-admin/admin.php?page=wc-orders&action=edit&id=${orderId}`
        : `/wp-admin/post.php?post=${orderId}&action=edit`;
}

/** The customer logs in, puts one of each SKU in the cart and places the order in the classic checkout. */
export async function customerClassicOrder(page: Page, ...skus: string[]): Promise<{ orderId: number; failed: boolean }> {
    await logInCustomer(page, CUSTOMER);
    for (const productId of productIds(...skus)) {
        await addToCart(page, productId);
    }
    await openClassicCheckout(page);

    return placeClassicOrder(page);
}
