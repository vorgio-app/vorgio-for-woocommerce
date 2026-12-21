import { expect, test } from '@playwright/test';
import { target, WRONG_TOKEN } from './support/backend';

// Not a smoke scenario: pins that the stub refuses an /api/v1 POST without an
// Idempotency-Key the way vorgio.app's `api.idempotency` middleware does (after
// `auth:sanctum`), so a caller that forgets the key fails in CI and not only against
// the real API. Talks to the stub alone: no shop, no page, no order.
const STUB_URL = `http://127.0.0.1:${process.env.E2E_STUB_PORT ?? '8099'}`;
const MISSING_KEY = {
    type: 'https://vorgio.app/problems/bad-request',
    title: 'Bad Request',
    status: 400,
    detail: 'Idempotency-Key header is required for POST requests.',
};
const UNKNOWN_INVOICE = '00000000-0000-7000-8000-000000000000';

interface Answer {
    status: number;
    body: Record<string, unknown>;
}

async function post(path: string, headers: Record<string, string>): Promise<Answer> {
    const response = await fetch(`${STUB_URL}${path}`, {
        method: 'POST',
        headers: { accept: 'application/json', 'content-type': 'application/json', ...headers },
        body: '{}',
    });

    return { status: response.status, body: (await response.json()) as Record<string, unknown> };
}

const bearer = () => ({ authorization: `Bearer ${process.env.E2E_STUB_TOKEN ?? ''}` });

test.describe('the stub requires an Idempotency-Key on /api/v1 POSTs', () => {
    test.skip(() => target() !== 'stub', 'pins the stub; vorgio.app enforces the key itself');

    for (const path of ['/api/v1/checkouts', `/api/v1/invoices/${UNKNOWN_INVOICE}/cancel`]) {
        const route = `POST ${path.replace(UNKNOWN_INVOICE, '{id}')}`;

        test(`${route} without a key is a 400 bad-request problem`, async () => {
            expect(await post(path, bearer())).toEqual({ status: 400, body: MISSING_KEY });
        });

        test(`${route} with a blank key is refused as missing`, async () => {
            expect(await post(path, { ...bearer(), 'idempotency-key': '   ' })).toEqual({ status: 400, body: MISSING_KEY });
        });

        test(`${route} checks the token before the key`, async () => {
            expect(await post(path, { authorization: `Bearer ${WRONG_TOKEN}` })).toEqual({
                status: 401,
                body: { message: 'Unauthenticated.' },
            });
        });
    }

    test('a keyed request passes the guard', async () => {
        const answer = await post(`/api/v1/invoices/${UNKNOWN_INVOICE}/cancel`, { ...bearer(), 'idempotency-key': crypto.randomUUID() });

        expect(answer.status, 'the route itself answers: no such invoice').toBe(404);
    });
});
