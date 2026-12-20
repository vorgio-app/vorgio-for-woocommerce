import { expect, hasNote, test } from './support/fixtures';
import { customerClassicOrder, FAILURE_NOTICE } from './support/pages';
import { orderState } from './support/shop';

// Smoke scenario 5: a wrong token: the customer sees a notice, the order is failed, and no
// invoice exists for it.
test.afterEach(({ backend }) => {
    backend.configureGateway();
});

test('a token Vorgio refuses fails the order with a notice and no invoice', async ({ page, backend }) => {
    backend.breakToken();
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');

    expect(failed, 'the customer stays on the checkout').toBe(true);
    await expect(page.locator('.woocommerce-NoticeGroup-checkout')).toContainText(FAILURE_NOTICE);

    const state = orderState(orderId);
    expect(state.status).toBe('failed');
    expect(state.invoiceId).toBe('');
    expect(hasNote(state, 'Vorgio checkout failed:')).toBe(true);
    expect(hasNote(state, '(401)')).toBe(true);

    expect(await backend.invoicesFor(orderId)).toEqual([]);
    const checkouts = await backend.checkoutsFor(orderId);
    if (checkouts !== null) {
        expect(checkouts.map((c) => c.status)).toEqual([401]);
    }
});
