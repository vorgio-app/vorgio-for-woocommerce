import { expect, hasNote, test, waitForOrder } from './support/fixtures';
import { customerClassicOrder } from './support/pages';
import { orderState, patchGatewaySettings } from './support/shop';

// Smoke scenario 4: with the trigger "On invoice paid", the unpaid invoice of an on-hold
// order is cancelled in Vorgio (a Stornorechnung): order note, order cancelled.
test('a cancelled invoice cancels its on-hold order', async ({ page, backend }) => {
    patchGatewaySettings({ fulfilment_trigger: 'invoice.paid' });
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(failed).toBe(false);
    const placed = orderState(orderId);

    await backend.event(placed.invoiceId, 'sent');
    const sent = await waitForOrder(
        orderId,
        (s) => hasNote(s, `Vorgio confirmed invoice ${placed.invoiceNumber} was sent.`),
        'invoice.sent adds its note',
    );
    expect(sent.status).toBe('on-hold');

    const cancelled = await backend.event(placed.invoiceId, 'cancelled');
    test.skip('skip' in cancelled, 'skip' in cancelled ? cancelled.skip : '');
    const after = await waitForOrder(orderId, (s) => s.status === 'cancelled', 'invoice.cancelled cancels the order');
    expect(hasNote(after, `Vorgio invoice ${placed.invoiceNumber} was cancelled.`)).toBe(true);

    const invoices = await backend.invoicesFor(orderId);
    expect(invoices.filter((i) => i.cancels_invoice_id === placed.invoiceId), 'one Stornorechnung').toHaveLength(1);
});
