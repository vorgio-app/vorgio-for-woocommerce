import { expect, hasNote, test, waitForOrder } from './support/fixtures';
import { customerClassicOrder } from './support/pages';
import { orderState, patchGatewaySettings } from './support/shop';

// Smoke scenario 3: the invoice is marked paid in Vorgio: `invoice.paid` adds a note and
// stores the invoice number as the transaction id; with the trigger "On invoice paid" the
// order waits on-hold for it and only then moves on.
test.describe('invoice.paid', () => {
    test('trigger "On invoice sent": the paid note on an order already processing', async ({ page, backend }) => {
        const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');
        expect(failed).toBe(false);
        const placed = orderState(orderId);

        await backend.event(placed.invoiceId, 'sent');
        await waitForOrder(orderId, (s) => s.status === 'processing', 'invoice.sent moves the order to processing');

        const paid = await backend.event(placed.invoiceId, 'paid');
        test.skip('skip' in paid, 'skip' in paid ? paid.skip : '');
        const after = await waitForOrder(
            orderId,
            (s) => hasNote(s, `Vorgio marked invoice ${placed.invoiceNumber} as paid.`),
            'invoice.paid adds its note',
        );
        expect(after.status).toBe('processing');
        expect(after.transactionId).toBe(placed.invoiceNumber);
    });

    test('trigger "On invoice paid": the order waits for the payment, then moves on', async ({ page, backend }) => {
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
        expect(sent.status, 'the order waits for the payment').toBe('on-hold');
        expect(sent.transactionId).toBe('');

        const paid = await backend.event(placed.invoiceId, 'paid');
        test.skip('skip' in paid, 'skip' in paid ? paid.skip : '');
        const after = await waitForOrder(orderId, (s) => s.status === 'processing', 'invoice.paid moves the order to processing');
        expect(hasNote(after, `Vorgio marked invoice ${placed.invoiceNumber} as paid.`)).toBe(true);
        expect(after.transactionId).toBe(placed.invoiceNumber);
    });
});
