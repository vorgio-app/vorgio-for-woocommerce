import { expect, test } from './support/fixtures';
import { customerClassicOrder, placeClassicOrder } from './support/pages';
import { orderState, reprocessPayment } from './support/shop';

// Smoke scenario 6: reload or retry the same order: still one invoice per order. A failed
// attempt, the customer's retry of the same order, a reload of the order-received page and
// a re-fired process_payment() all carry the order's one operation id.
test.afterEach(({ backend }) => {
    backend.configureGateway();
});

test('a retry, a reload and a re-fired payment keep one invoice per order', async ({ page, backend }) => {
    backend.breakToken();
    const first = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(first.failed).toBe(true);
    const failedState = orderState(first.orderId);
    expect(failedState.status).toBe('failed');

    backend.configureGateway();
    const retry = await placeClassicOrder(page);
    expect(retry.failed).toBe(false);
    expect(retry.orderId, 'the retry pays the same order').toBe(first.orderId);

    await page.reload();
    expect(reprocessPayment(first.orderId)).toBe('success');

    const state = orderState(first.orderId);
    expect(state.status).toBe('on-hold');
    expect(state.operationId).toBe(failedState.operationId);
    const invoices = await backend.invoicesFor(first.orderId);
    expect(invoices.map((i) => i.id)).toEqual([state.invoiceId]);

    const checkouts = await backend.checkoutsFor(first.orderId);
    if (checkouts !== null) {
        expect(checkouts.map((c) => [c.status, c.replayed])).toEqual([[401, false], [201, false], [201, true]]);
        expect(new Set(checkouts.map((c) => c.idempotency_key)).size, 'one Idempotency-Key for every attempt').toBe(1);
    }
});
