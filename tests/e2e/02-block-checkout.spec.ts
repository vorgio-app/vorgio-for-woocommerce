import { expect, hasNote, test, waitForOrder } from './support/fixtures';
import { addToCart, blockPaymentOption, fillBlockCheckoutAsGuest, GATEWAY_DESCRIPTION, GATEWAY_TITLE, placeBlockOrder } from './support/pages';
import { orderState, productIds } from './support/shop';

// Smoke scenario 2: block checkout as a guest: as scenario 1, with the gateway's title and
// description shown in the block checkout.
test('block checkout as a guest shows the gateway texts and issues one invoice', async ({ page, backend }) => {
    const [productId] = productIds('VORGIO-TEST-1');
    await addToCart(page, productId);

    await fillBlockCheckoutAsGuest(page);
    const option = blockPaymentOption(page);
    await expect(option).toContainText(GATEWAY_TITLE);
    await expect(option).toContainText(GATEWAY_DESCRIPTION);
    const orderId = await placeBlockOrder(page);

    const placed = orderState(orderId);
    expect(placed.paymentMethod).toBe('vorgio');
    if (backend.controlsWebhooks) {
        expect(placed.status).toBe('on-hold');
    }
    expect(hasNote(placed, `Vorgio invoice ${placed.invoiceNumber} issued and queued for delivery.`)).toBe(true);
    expect(placed.mailEventId).not.toBe('');

    const invoices = await backend.invoicesFor(orderId);
    expect(invoices.map((i) => i.id)).toEqual([placed.invoiceId]);
    expect(invoices[0].amount_total, 'invoice total = order total').toBe(placed.totalCents);

    await backend.event(placed.invoiceId, 'sent');
    const after = await waitForOrder(orderId, (s) => s.status === 'processing', 'invoice.sent moves the order to processing');
    expect(hasNote(after, `Vorgio confirmed invoice ${placed.invoiceNumber} was sent.`)).toBe(true);
});
