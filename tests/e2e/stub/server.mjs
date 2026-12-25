// Stub of the Vorgio API for the e2e suite (tests/e2e). Plain Node, no dependencies.
//
// The shop's gateway talks to it instead of https://vorgio.app (base URL
// http://host.docker.internal:<port>, set by tests/e2e/global-setup.ts). It answers
// the calls the plugin makes, in the API's shapes (app/Http/Resources/InvoiceResource.php
// and app/Actions/CreateCheckout.php in vorgio-app, wrapped in `data`):
//
//   POST /api/v1/checkouts              201 {data: {client_id, invoice, mail_event_id}}
//   GET  /api/v1/invoices               200 {data: [invoice…]}  (metadata[wc_order_id] filter)
//   POST /api/v1/invoices/{id}/cancel   201 {data: <Stornorechnung>}
//
// with the API's Bearer authentication (401 `Unauthenticated.`) and its Idempotency
// middleware, in the app's order (`auth:sanctum` first): every /api/v1 POST needs an
// Idempotency-Key, a missing or blank one answers the 400 bad-request problem; the same
// key with the same body replays the stored answer, the same key with another body
// answers the 409 idempotency-key-conflict problem. The control API below needs no key.
//
// Webhooks are never sent on their own: a spec asks for one through the control API,
// and the stub signs it exactly as app/Jobs/DispatchWebhook.php does
// (`Vorgio-Signature: t=<unix>,v1=<hex hmac-sha256 of "<unix>.<body>">`) with
// E2E_WEBHOOK_SECRET, posts it to E2E_WEBHOOK_URL and answers with the shop's reply.
//
// Control API (for the specs only, never called by the plugin):
//   GET  /__stub/health
//   GET  /__stub/invoices?wc_order_id=<id>    invoices of an order, Stornorechnungen included
//   GET  /__stub/checkouts?wc_order_id=<id>   checkout requests for an order: status, key, tax rate
//   POST /__stub/invoices/{id}/events/{sent|paid|cancelled|reminder_sent}
//   POST /__stub/webhooks/raw                  {body, signature} posted as they are (signature tests)
//
// Environment: E2E_STUB_PORT (8099), E2E_STUB_TOKEN, E2E_WEBHOOK_SECRET (both required),
// E2E_WEBHOOK_URL (http://localhost:8080/wp-json/vorgio/v1/webhook). Nothing secret is
// logged; request bodies are kept in memory only.

import { createHash, createHmac, randomUUID } from 'node:crypto';
import { createServer } from 'node:http';

const PORT = Number(process.env.E2E_STUB_PORT || 8099);
const TOKEN = process.env.E2E_STUB_TOKEN || '';
const SECRET = process.env.E2E_WEBHOOK_SECRET || '';
const WEBHOOK_URL = process.env.E2E_WEBHOOK_URL || 'http://localhost:8080/wp-json/vorgio/v1/webhook';

if (TOKEN === '' || SECRET === '') {
    console.error('vorgio stub: E2E_STUB_TOKEN and E2E_WEBHOOK_SECRET must be set.');
    process.exit(1);
}

const PROBLEM_IDEMPOTENCY_CONFLICT = 'https://vorgio.app/problems/idempotency-key-conflict';
const PROBLEM_BAD_REQUEST = 'https://vorgio.app/problems/bad-request';
const TEAM_ID = 1;

/** @type {Map<string, object>} invoice id → invoice resource */
const invoices = new Map();
/** @type {Map<string, {bodyHash: string, status: number, body: object}>} Idempotency-Key → stored answer */
const idempotency = new Map();
/** @type {Array<object>} every POST /api/v1/checkouts, answered or refused */
const checkouts = [];
let invoiceSequence = 0;

function today() {
    return new Date().toISOString().slice(0, 10);
}

function invoiceResource(fields) {
    const now = new Date().toISOString();

    return {
        id: randomUUID(),
        team_id: TEAM_ID,
        client_id: fields.client_id,
        type: 'invoice',
        number: `STUB-${String(++invoiceSequence).padStart(4, '0')}`,
        url: null,
        is_draft: false,
        subject: fields.subject ?? null,
        positions: fields.positions.map((p) => ({ ...p, tax_rate: p.tax_rate ?? null })),
        tax_rate: fields.tax_rate,
        vat_exempt: false,
        vat_treatment: 'domestic',
        amount_net: fields.amount_net,
        tax_amount: fields.tax_amount,
        tax_breakdown: fields.tax_breakdown,
        amount_total: fields.amount_net + fields.tax_amount,
        billing_date: today(),
        due_offset_days: fields.due_offset_days ?? 14,
        paid_at: null,
        cancels_invoice_id: fields.cancels_invoice_id ?? null,
        metadata: fields.metadata ?? null,
        sent_on: today(),
        created_at: now,
        updated_at: now,
        deleted_at: null,
    };
}

function withUrl(invoice) {
    invoice.url = `http://127.0.0.1:${PORT}/invoices/${invoice.id}?mode=test`;

    return invoice;
}

/** Net and tax per rate, highest first; a position without its own rate is taxed at the invoice's. */
function taxBreakdown(positions, taxRate) {
    const nets = new Map();
    for (const { amount_cents, tax_rate } of positions) {
        const rate = tax_rate ?? taxRate;
        nets.set(rate, (nets.get(rate) ?? 0) + amount_cents);
    }

    return [...nets]
        .sort(([a], [b]) => b - a)
        .map(([rate, net]) => ({ rate, net, tax: Math.round(net * (rate / 100)) }));
}

/** The app's arithmetic: net = Σ position amounts, tax = Σ round(net × rate / 100) per rate. */
function totals(positions, taxRate) {
    const tax_breakdown = taxBreakdown(positions, taxRate);

    return {
        amount_net: tax_breakdown.reduce((sum, { net }) => sum + net, 0),
        tax_amount: tax_breakdown.reduce((sum, { tax }) => sum + tax, 0),
        tax_breakdown,
    };
}

/** Whether the app takes `rate` as a position's own rate: 0 to 100 with at most two decimals, or none. */
function isPositionRate(rate) {
    return rate === undefined || rate === null
        || (typeof rate === 'number' && rate >= 0 && rate <= 100 && Number(rate.toFixed(2)) === rate);
}

function validationErrors(body) {
    const errors = {};
    const invoice = body?.invoice;
    if (!body?.client || typeof body.client.external_id !== 'string') {
        errors['client.external_id'] = ['The client.external_id field is required.'];
    }
    if (typeof invoice?.tax_rate !== 'number') {
        errors['invoice.tax_rate'] = ['The invoice.tax_rate field is required.'];
    }
    if (!Array.isArray(invoice?.positions) || invoice.positions.length === 0) {
        errors['invoice.positions'] = ['The invoice.positions field is required.'];
    } else {
        invoice.positions.forEach((p, i) => {
            if (!Number.isInteger(p?.amount_cents)) {
                errors[`invoice.positions.${i}.amount_cents`] = ['The amount_cents field must be an integer.'];
            }
            if (!isPositionRate(p?.tax_rate)) {
                errors[`invoice.positions.${i}.tax_rate`] = ['The tax_rate field must have 0-2 decimal places.'];
            }
        });
        if (Object.keys(errors).length === 0 && taxBreakdown(invoice.positions, invoice.tax_rate).some(({ net }) => net < 0)) {
            errors['invoice.positions'] = ['The positions at one tax rate must not add up to a negative amount.'];
        }
    }

    return errors;
}

function createCheckout(body) {
    const errors = validationErrors(body);
    if (Object.keys(errors).length > 0) {
        return { status: 422, body: { message: 'The given data was invalid.', errors } };
    }

    const { amount_net, tax_amount, tax_breakdown } = totals(body.invoice.positions, body.invoice.tax_rate);
    const invoice = withUrl(invoiceResource({
        client_id: `cli_${createHash('sha256').update(body.client.external_id).digest('hex').slice(0, 12)}`,
        subject: body.invoice.subject,
        positions: body.invoice.positions,
        tax_rate: body.invoice.tax_rate,
        due_offset_days: body.invoice.due_offset_days,
        amount_net,
        tax_amount,
        tax_breakdown,
        metadata: body.metadata ?? null,
    }));
    invoices.set(invoice.id, invoice);

    return {
        status: 201,
        body: { data: { client_id: invoice.client_id, invoice, mail_event_id: body.send ? randomUUID() : null } },
    };
}

/** Cancels `invoice` with a Stornorechnung, as POST /invoices/{id}/cancel does. */
function cancelInvoice(invoice) {
    invoice.cancelled_at = new Date().toISOString();
    const storno = withUrl(invoiceResource({
        client_id: invoice.client_id,
        subject: invoice.subject,
        positions: invoice.positions.map((p) => ({ ...p, amount_cents: -p.amount_cents })),
        tax_rate: invoice.tax_rate,
        amount_net: -invoice.amount_net,
        tax_amount: -invoice.tax_amount,
        tax_breakdown: invoice.tax_breakdown.map(({ rate, net, tax }) => ({ rate, net: -net, tax: -tax })),
        cancels_invoice_id: invoice.id,
        metadata: null,
    }));
    invoices.set(storno.id, storno);

    return storno;
}

function sign(body, timestamp = Math.floor(Date.now() / 1000)) {
    return `t=${timestamp},v1=${createHmac('sha256', SECRET).update(`${timestamp}.${body}`).digest('hex')}`;
}

async function deliver(body, signature) {
    const response = await fetch(WEBHOOK_URL, {
        method: 'POST',
        headers: { 'content-type': 'application/json', 'vorgio-signature': signature },
        body,
    });

    return { status: response.status, body: await response.text() };
}

/** Builds, signs and delivers the webhook `invoice.<kind>` for `invoice`. */
async function sendEvent(invoice, kind) {
    const data = { invoice, client: null };
    if (kind === 'paid') {
        invoice.paid_at = today();
    } else if (kind === 'cancelled') {
        cancelInvoice(invoice);
    } else if (kind === 'reminder_sent') {
        const payBy = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
        data.reminder = { id: 1, level: 'reminder', fee: 0, interest: null, flat_fee: null, total_due: invoice.amount_total, pay_by: payBy };
    }

    const event = {
        id: `evt_${randomUUID().replace(/-/g, '')}`,
        type: `invoice.${kind}`,
        created_at: new Date().toISOString(),
        data,
        metadata: invoice.metadata,
    };
    const body = JSON.stringify(event);
    const reply = await deliver(body, sign(body));

    return { event_id: event.id, type: event.type, delivery: reply };
}

function bearerOk(req) {
    return req.headers.authorization === `Bearer ${TOKEN}`;
}

/**
 * Answers the app's 400 problem when the request carries no Idempotency-Key, as
 * App\Http\Middleware\Idempotency does for every POST (blank counts as missing).
 * Call it after the Bearer check. Returns whether it answered.
 */
function refusedWithoutKey(req, res) {
    if (String(req.headers['idempotency-key'] ?? '').trim() !== '') {
        return false;
    }
    json(res, 400, {
        type: PROBLEM_BAD_REQUEST,
        title: 'Bad Request',
        status: 400,
        detail: 'Idempotency-Key header is required for POST requests.',
    });

    return true;
}

function json(res, status, body) {
    res.writeHead(status, {
        'content-type': status >= 400 && body?.type ? 'application/problem+json' : 'application/json',
        // No keep-alive: a client reusing a socket the server just timed out reads ECONNRESET.
        connection: 'close',
    });
    res.end(JSON.stringify(body));
}

async function readBody(req) {
    const chunks = [];
    for await (const chunk of req) {
        chunks.push(chunk);
    }

    return Buffer.concat(chunks).toString('utf8');
}

function forOrder(list, orderId, metadataOf) {
    if (orderId === null) {
        return list;
    }

    return list.filter((item) => String(metadataOf(item)?.wc_order_id ?? '') === orderId);
}

const routes = [
    ['POST', /^\/api\/v1\/checkouts$/, async (req, res, _m, raw) => {
        const key = String(req.headers['idempotency-key'] ?? '');
        let body;
        try {
            body = JSON.parse(raw);
        } catch {
            body = null;
        }
        const record = {
            at: new Date().toISOString(),
            idempotency_key: key,
            wc_order_id: body?.metadata?.wc_order_id ?? null,
            tax_rate: body?.invoice?.tax_rate ?? null,
            positions: Array.isArray(body?.invoice?.positions) ? body.invoice.positions.length : 0,
            send: Boolean(body?.send),
            status: 0,
            replayed: false,
            invoice_id: null,
        };
        checkouts.push(record);

        if (!bearerOk(req)) {
            record.status = 401;

            return json(res, 401, { message: 'Unauthenticated.' });
        }
        if (refusedWithoutKey(req, res)) {
            record.status = 400;

            return;
        }

        const bodyHash = createHash('sha256').update(raw).digest('hex');
        const stored = idempotency.get(key);
        if (stored && stored.bodyHash !== bodyHash) {
            record.status = 409;

            return json(res, 409, {
                type: PROBLEM_IDEMPOTENCY_CONFLICT,
                title: 'Idempotency key conflict',
                status: 409,
                detail: 'This Idempotency-Key was already used with a different request body.',
            });
        }
        if (stored) {
            record.status = stored.status;
            record.replayed = true;
            record.invoice_id = stored.body?.data?.invoice?.id ?? null;
            res.setHeader('idempotent-replayed', 'true');

            return json(res, stored.status, stored.body);
        }

        const answer = createCheckout(body);
        record.status = answer.status;
        record.invoice_id = answer.body?.data?.invoice?.id ?? null;
        if (answer.status < 300) {
            idempotency.set(key, { bodyHash, ...answer });
        }

        return json(res, answer.status, answer.body);
    }],

    ['GET', /^\/api\/v1\/invoices$/, async (req, res, _m, _raw, url) => {
        if (!bearerOk(req)) {
            return json(res, 401, { message: 'Unauthenticated.' });
        }
        const orderId = url.searchParams.get('metadata[wc_order_id]');

        return json(res, 200, { data: forOrder([...invoices.values()], orderId, (i) => i.metadata) });
    }],

    ['POST', /^\/api\/v1\/invoices\/([^/]+)\/cancel$/, async (req, res, m) => {
        if (!bearerOk(req)) {
            return json(res, 401, { message: 'Unauthenticated.' });
        }
        if (refusedWithoutKey(req, res)) {
            return;
        }
        const invoice = invoices.get(decodeURIComponent(m[1]));
        if (!invoice) {
            return json(res, 404, { message: 'Not found.' });
        }
        if (invoice.cancelled_at || invoice.cancels_invoice_id) {
            return json(res, 422, { message: 'The invoice cannot be cancelled.', errors: {} });
        }

        return json(res, 201, { data: cancelInvoice(invoice) });
    }],

    ['GET', /^\/__stub\/health$/, async (_req, res) => json(res, 200, { ok: true })],

    ['GET', /^\/__stub\/invoices$/, async (_req, res, _m, _raw, url) => {
        const orderId = url.searchParams.get('wc_order_id');
        const own = forOrder([...invoices.values()], orderId, (i) => i.metadata);
        const ids = new Set(own.map((i) => i.id));
        const stornos = [...invoices.values()].filter((i) => ids.has(i.cancels_invoice_id));

        return json(res, 200, { data: [...own, ...stornos] });
    }],

    ['GET', /^\/__stub\/checkouts$/, async (_req, res, _m, _raw, url) => {
        const orderId = url.searchParams.get('wc_order_id');

        return json(res, 200, { data: forOrder(checkouts, orderId, (c) => ({ wc_order_id: c.wc_order_id })) });
    }],

    ['POST', /^\/__stub\/invoices\/([^/]+)\/events\/(sent|paid|cancelled|reminder_sent)$/, async (_req, res, m) => {
        const invoice = invoices.get(decodeURIComponent(m[1]));
        if (!invoice) {
            return json(res, 404, { message: 'No such invoice in the stub.' });
        }

        return json(res, 200, await sendEvent(invoice, m[2]));
    }],

    ['POST', /^\/__stub\/webhooks\/raw$/, async (_req, res, _m, raw) => {
        const { body, signature } = JSON.parse(raw);

        return json(res, 200, { delivery: await deliver(body, signature) });
    }],
];

const server = createServer(async (req, res) => {
    const url = new URL(req.url ?? '/', 'http://stub');
    try {
        const raw = await readBody(req);
        for (const [method, pattern, handler] of routes) {
            const match = req.method === method ? url.pathname.match(pattern) : null;
            if (match) {
                return await handler(req, res, match, raw, url);
            }
        }

        return json(res, 404, { message: `The stub has no route ${req.method} ${url.pathname}.` });
    } catch (error) {
        // A 4xx on purpose: the SDK retries 5xx, which would hide the stub's own bug.
        return json(res, 418, { message: `Stub error: ${error instanceof Error ? error.message : String(error)}` });
    }
});

// 0.0.0.0: the shop reaches the stub from its container through host.docker.internal.
server.listen(PORT, '0.0.0.0', () => {
    console.log(`vorgio stub listening on :${PORT}, webhooks to ${WEBHOOK_URL}`);
});
