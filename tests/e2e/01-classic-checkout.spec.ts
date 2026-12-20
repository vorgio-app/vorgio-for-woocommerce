import { expect, hasNote, test, waitForOrder } from './support/fixtures';
import { addToCart, GATEWAY_DESCRIPTION, GATEWAY_TITLE, logInCustomer, openClassicCheckout, placeClassicOrder } from './support/pages';
import { CUSTOMER, orderState, productIds } from './support/shop';

// Smoke scenario 1: classic checkout as `customer`: order on-hold, one invoice with the
// order's total, the mail queued, `invoice.sent` moves the order per "Fulfilment trigger".
test('classic checkout as the customer issues one invoice and invoice.sent moves the order on', async ({ page, backend }) => {
    const [productId] = productIds('VORGIO-TEST-1');
    await logInCustomer(page, CUSTOMER);
    await addToCart(page, productId, 2);

    await openClassicCheckout(page);
    await expect(page.locator('label[for="payment_method_vorgio"]')).toContainText(GATEWAY_TITLE);
    await expect(page.locator('.payment_box.payment_method_vorgio')).toContainText(GATEWAY_DESCRIPTION);
    const { orderId, failed } = await placeClassicOrder(page);
    expect(failed, 'the checkout succeeded').toBe(false);

    const placed = orderState(orderId);
    expect(placed.paymentMethod).toBe('vorgio');
    if (backend.controlsWebhooks) {
        expect(placed.status).toBe('on-hold');
    }
    expect(placed.invoiceNumber).not.toBe('');
    expect(hasNote(placed, `Vorgio invoice ${placed.invoiceNumber} issued and queued for delivery.`)).toBe(true);
    // The checkout queued the invoice mail: Vorgio answered with its mail event.
    expect(placed.mailEventId).not.toBe('');

    const invoices = await backend.invoicesFor(orderId);
    expect(invoices.map((i) => i.id)).toEqual([placed.invoiceId]);
    expect(invoices[0].amount_total, 'invoice total = order total').toBe(placed.totalCents);
    expect(invoices[0].tax_rate).toBe(19);
    const checkouts = await backend.checkoutsFor(orderId);
    if (checkouts !== null) {
        expect(checkouts.map((c) => [c.status, c.send])).toEqual([[201, true]]);
    }

    const sent = await backend.event(placed.invoiceId, 'sent');
    if ('delivered' in sent) {
        expect(sent.delivered).toBe(200);
    }
    const after = await waitForOrder(orderId, (s) => s.status === 'processing', 'invoice.sent moves the order to processing');
    expect(hasNote(after, `Vorgio confirmed invoice ${placed.invoiceNumber} was sent.`)).toBe(true);
});
