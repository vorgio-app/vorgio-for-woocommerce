import { createHmac } from 'node:crypto';
import { expect, test } from './support/fixtures';
import { customerClassicOrder } from './support/pages';
import { orderState } from './support/shop';

// Not a smoke scenario: proves the stub's webhooks pass the plugin's real verification
// (Webhooks::constructEvent, no test bypass) and that a delivery without a valid signature
// changes nothing. Stub only: it signs with the run's E2E_WEBHOOK_SECRET.
const STUB_URL = `http://127.0.0.1:${process.env.E2E_STUB_PORT ?? '8099'}`;

function sign(body: string, secret: string, timestamp = Math.floor(Date.now() / 1000)): string {
    return `t=${timestamp},v1=${createHmac('sha256', secret).update(`${timestamp}.${body}`).digest('hex')}`;
}

async function deliverRaw(body: string, signature: string): Promise<number> {
    const response = await fetch(`${STUB_URL}/__stub/webhooks/raw`, { method: 'POST', body: JSON.stringify({ body, signature }) });

    return ((await response.json()) as { delivery: { status: number } }).delivery.status;
}

test('only a delivery signed with the webhook secret changes the order', async ({ page, backend }) => {
    test.skip(backend.name !== 'stub', 'needs the stub, which signs with the run\'s secret');
    const secret = process.env.E2E_WEBHOOK_SECRET ?? '';
    const { orderId, failed } = await customerClassicOrder(page, 'VORGIO-TEST-1');
    expect(failed).toBe(false);
    const placed = orderState(orderId);
    const [invoice] = await backend.invoicesFor(orderId);

    const event = (id: string) => JSON.stringify({
        id,
        type: 'invoice.sent',
        created_at: new Date().toISOString(),
        data: { invoice, client: null },
        metadata: invoice.metadata,
    });
    const body = event('evt_e2e_signature_check');

    expect(await deliverRaw(body, ''), 'no signature').toBe(400);
    expect(await deliverRaw(body, sign(body, 'not-the-secret')), 'another secret').toBe(400);
    expect(await deliverRaw(body, sign(event('evt_e2e_other'), secret)), 'the signature of another body').toBe(400);
    expect(await deliverRaw(body, sign(body, secret, Math.floor(Date.now() / 1000) - 600)), 'older than 5 minutes').toBe(400);
    expect(orderState(orderId).status, 'no refused delivery changed the order').toBe('on-hold');
    expect(orderState(orderId).notes).toEqual(placed.notes);

    expect(await deliverRaw(body, sign(body, secret)), 'the valid signature').toBe(200);
    expect(orderState(orderId).status).toBe('processing');
});
