import { expect, test } from './support/fixtures';
import { addToCart, BLOCK_CHECKOUT, blockPaymentOption, CLASSIC_CHECKOUT, customerClassicOrder, GATEWAY_TITLE, logInCustomer } from './support/pages';
import { CUSTOMER, orderState, productIds } from './support/shop';

// Smoke scenario 7: VORGIO-TEST-7 alone is invoiced at 7 %; with VORGIO-TEST-1 in the same
// cart (19 % + 7 %) the gateway is hidden in both checkouts.
test('a 7 % cart is invoiced at 7 %', async ({ page, backend }) => {
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-7');
    expect(failed).toBe(false);

    const state = orderState(orderId);
    const invoices = await backend.invoicesFor(orderId);
    expect(invoices.map((i) => i.id)).toEqual([state.invoiceId]);
    expect(invoices[0].tax_rate).toBe(7);
    expect(invoices[0].amount_total, 'invoice total = order total').toBe(state.totalCents);
});

test('a cart mixing 19 % and 7 % is not offered the gateway in either checkout', async ({ page }) => {
    await logInCustomer(page, CUSTOMER);
    for (const productId of productIds('VORGIO-TEST-1', 'VORGIO-TEST-7')) {
        await addToCart(page, productId);
    }

    await page.goto(CLASSIC_CHECKOUT);
    await expect(page.locator('#order_review')).toBeVisible();
    await expect(page.locator('#payment')).toBeVisible();
    await expect(page.locator('#payment_method_vorgio')).toHaveCount(0);

    await page.goto(BLOCK_CHECKOUT);
    await expect(page.locator('.wc-block-checkout__payment-method')).toBeVisible();
    await expect(blockPaymentOption(page)).not.toContainText(GATEWAY_TITLE);
});
