import { expect, test } from './support/fixtures';
import { addToCart, BLOCK_CHECKOUT, blockPaymentOption, CLASSIC_CHECKOUT, customerClassicOrder, GATEWAY_TITLE, logInCustomer, openClassicCheckout, placeClassicOrder } from './support/pages';
import { createCouponAndShipping, CUSTOMER, orderState, productIds, removeCouponAndShipping } from './support/shop';

// Smoke scenario 7: VORGIO-TEST-7 alone is invoiced at 7 %; with VORGIO-TEST-1 in the same
// cart (19 % + 7 %), a coupon and shipping, the gateway is offered in both checkouts and the
// invoice has the order's total.
test('a 7 % cart is invoiced at 7 %', async ({ page, backend }) => {
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-7');
    expect(failed).toBe(false);

    const state = orderState(orderId);
    const invoices = await backend.invoicesFor(orderId);
    expect(invoices.map((i) => i.id)).toEqual([state.invoiceId]);
    expect(invoices[0].tax_rate).toBe(7);
    expect(invoices[0].amount_total, 'invoice total = order total').toBe(state.totalCents);
});

test('a cart mixing 19 % and 7 % with a coupon and shipping is invoiced at the order total', async ({ page, backend }) => {
    const fixture = createCouponAndShipping(10, '4.90');
    try {
        await logInCustomer(page, CUSTOMER);
        for (const productId of productIds('VORGIO-TEST-1', 'VORGIO-TEST-7')) {
            await addToCart(page, productId);
        }

        await page.goto(CLASSIC_CHECKOUT);
        await page.locator('.showcoupon').click();
        await page.locator('#coupon_code').fill(fixture.couponCode);
        await page.locator('button[name="apply_coupon"]').click();
        await expect(page.locator('#order_review .cart-discount')).toBeVisible();

        await page.goto(BLOCK_CHECKOUT);
        await expect(blockPaymentOption(page)).toContainText(GATEWAY_TITLE);

        await openClassicCheckout(page);
        await expect(page.locator('#order_review .cart-discount')).toBeVisible();
        await expect(page.locator('#order_review .woocommerce-shipping-totals')).toContainText('4,90');
        const { orderId, failed } = await placeClassicOrder(page);
        expect(failed).toBe(false);

        const state = orderState(orderId);
        const [invoice, ...others] = await backend.invoicesFor(orderId);
        expect(others).toEqual([]);
        expect(invoice.id).toBe(state.invoiceId);
        expect(invoice.amount_total, 'invoice total = order total').toBe(state.totalCents);
        expect(invoice.tax_rate).toBe(19);
        // 19,99 + 4,90 shipping − 2,00 at 19 %, 10,00 − 1,00 at 7 %.
        expect(invoice.tax_breakdown).toEqual([
            { rate: 19, net: 2289, tax: 435 },
            { rate: 7, net: 900, tax: 63 },
        ]);
        expect(invoice.positions.filter((p) => p.amount_cents < 0).map((p) => [p.amount_cents, p.tax_rate])).toEqual([[-200, null], [-100, 7]]);
    } finally {
        removeCouponAndShipping(fixture);
    }
});
