import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { patchGatewaySettings } from './shop';
import { ROOT, wpEnv } from './wp';

/** The invoice fields the specs read; the API's InvoiceResource carries more. */
export interface Invoice {
    id: string;
    number: string;
    amount_total: number;
    tax_rate: number;
    /** `tax_rate` is the position's own rate, null when it is taxed at the invoice's. */
    positions: { amount_cents: number; tax_rate: number | null }[];
    /** Net and tax in cents per rate, highest rate first. */
    tax_breakdown: { rate: number; net: number; tax: number }[];
    metadata: Record<string, unknown> | null;
    cancels_invoice_id: string | null;
    created_at: string;
}

/** One POST /api/v1/checkouts as the stub recorded it (no customer data). */
export interface CheckoutRecord {
    idempotency_key: string;
    wc_order_id: number | null;
    tax_rate: number | null;
    send: boolean;
    status: number;
    replayed: boolean;
    invoice_id: string | null;
}

export type EventKind = 'sent' | 'paid' | 'cancelled';

/** What an event request did: delivered (stub), triggered in Vorgio, or not possible with this backend. */
export type EventResult = { delivered: number } | { triggered: true } | { skip: string };

export interface Backend {
    readonly name: 'stub' | 'vorgio';
    /** Whether webhooks wait for {@see event()} (stub) or Vorgio sends them by itself. */
    readonly controlsWebhooks: boolean;
    /** Points the shop's gateway at this backend with a working token. */
    configureGateway(): void;
    /** Gives the gateway a token the backend refuses. */
    breakToken(): void;
    /** The order's invoices created since this run started, cancellation invoices included. */
    invoicesFor(orderId: number): Promise<Invoice[]>;
    /** The checkout requests for the order (stub only; null for Vorgio, which does not list them). */
    checkoutsFor(orderId: number): Promise<CheckoutRecord[] | null>;
    /** Makes Vorgio's side of `invoice.<kind>` happen for the invoice. */
    event(invoiceId: string, kind: EventKind): Promise<EventResult>;
}

export const WRONG_TOKEN = 'act_e2e_wrong_token';

const STUB_URL = `http://127.0.0.1:${process.env.E2E_STUB_PORT ?? '8099'}`;
const RUN_STARTED_AT = process.env.E2E_RUN_STARTED_AT ?? new Date().toISOString();

async function getJson<T>(url: string, init?: RequestInit): Promise<T> {
    const response = await fetch(url, init);
    if (!response.ok) {
        throw new Error(`${init?.method ?? 'GET'} ${new URL(url).pathname} answered ${response.status}`);
    }

    return (await response.json()) as T;
}

class StubBackend implements Backend {
    readonly name = 'stub' as const;
    readonly controlsWebhooks = true;

    configureGateway(): void {
        wpEnv(['gateway'], {
            VORGIO_WC_BASE_URL: `http://host.docker.internal:${process.env.E2E_STUB_PORT ?? '8099'}`,
            VORGIO_WC_API_TOKEN: process.env.E2E_STUB_TOKEN ?? '',
            VORGIO_WC_WEBHOOK_SECRET: process.env.E2E_WEBHOOK_SECRET ?? '',
        });
    }

    breakToken(): void {
        patchGatewaySettings({ api_token: WRONG_TOKEN });
    }

    async invoicesFor(orderId: number): Promise<Invoice[]> {
        return (await getJson<{ data: Invoice[] }>(`${STUB_URL}/__stub/invoices?wc_order_id=${orderId}`)).data;
    }

    async checkoutsFor(orderId: number): Promise<CheckoutRecord[]> {
        return (await getJson<{ data: CheckoutRecord[] }>(`${STUB_URL}/__stub/checkouts?wc_order_id=${orderId}`)).data;
    }

    async event(invoiceId: string, kind: EventKind): Promise<EventResult> {
        const result = await getJson<{ delivery: { status: number } }>(
            `${STUB_URL}/__stub/invoices/${encodeURIComponent(invoiceId)}/events/${kind}`,
            { method: 'POST' },
        );

        return { delivered: result.delivery.status };
    }
}

/**
 * https://vorgio.app in test mode (E2E_TARGET=vorgio): the token, secret and base URL come
 * from .env through `bin/wp-env.sh gateway`, and Vorgio delivers the webhooks through the
 * maintainer's tunnel. The token is read here only to list and change the run's invoices;
 * it is never printed.
 */
class VorgioBackend implements Backend {
    readonly name = 'vorgio' as const;
    readonly controlsWebhooks = false;

    private readonly env = VorgioBackend.readEnv();

    configureGateway(): void {
        wpEnv(['gateway']);
    }

    breakToken(): void {
        patchGatewaySettings({ api_token: WRONG_TOKEN });
    }

    async invoicesFor(orderId: number): Promise<Invoice[]> {
        const query = new URLSearchParams({ 'metadata[wc_order_id]': String(orderId), limit: '100' });
        const own = (await this.api<{ data: Invoice[] }>('GET', `/api/v1/invoices?${query}`)).data
            // Checked here too: a server without the metadata filter answers with every invoice.
            // Order ids restart with every `bin/wp-env.sh reset`; older runs' invoices carry them too.
            .filter((invoice) => String(invoice.metadata?.wc_order_id ?? '') === String(orderId) && invoice.created_at >= RUN_STARTED_AT);
        const ids = new Set(own.map((invoice) => invoice.id));
        const recent = (await this.api<{ data: Invoice[] }>('GET', '/api/v1/invoices?limit=100')).data;

        return [...own, ...recent.filter((invoice) => invoice.cancels_invoice_id !== null && ids.has(invoice.cancels_invoice_id))];
    }

    async checkoutsFor(): Promise<null> {
        return null;
    }

    async event(invoiceId: string, kind: EventKind): Promise<EventResult> {
        if (kind === 'sent') {
            return { triggered: true };
        }

        const action = kind === 'paid' ? 'mark-paid' : 'cancel';
        const path = `/api/v1/invoices/${encodeURIComponent(invoiceId)}/${action}`;
        const response = await fetch(`${this.env.baseUrl}${path}`, { method: 'POST', headers: this.headers('POST'), body: '{}' });
        if (response.status === 403) {
            return {
                skip: `the .env token lacks the ability invoices:${action} for POST ${path.replace(invoiceId, '{id}')}; `
                    + 'a test-mode token with it needs vorgio.app issue 01a2930c-8354-7007-a7b2-46061bb98d8c',
            };
        }
        if (!response.ok) {
            throw new Error(`POST ${path.replace(invoiceId, '{id}')} answered ${response.status}`);
        }

        return { triggered: true };
    }

    /**
     * The API's headers; a POST also gets a fresh Idempotency-Key, which vorgio.app requires
     * on every POST (400 without one). New per request, so no two calls replay each other.
     */
    private headers(method: string): Record<string, string> {
        const headers: Record<string, string> = {
            authorization: `Bearer ${this.env.token}`,
            accept: 'application/json',
            'content-type': 'application/json',
        };
        if (method.toUpperCase() === 'POST') {
            headers['idempotency-key'] = randomUUID();
        }

        return headers;
    }

    private async api<T>(method: string, path: string): Promise<T> {
        return getJson<T>(`${this.env.baseUrl}${path}`, { method, headers: this.headers(method) });
    }

    private static readEnv(): { baseUrl: string; token: string } {
        const values: Record<string, string> = {};
        for (const line of readFileSync(resolve(ROOT, '.env'), 'utf8').split('\n')) {
            const match = line.match(/^(VORGIO_WC_[A-Z_]+)=(.*)$/);
            if (match) {
                values[match[1]] = match[2].replace(/^(['"])(.*)\1$/, '$2');
            }
        }

        return { baseUrl: (values.VORGIO_WC_BASE_URL || 'https://vorgio.app').replace(/\/$/, ''), token: values.VORGIO_WC_API_TOKEN ?? '' };
    }
}

export function target(): 'stub' | 'vorgio' {
    return process.env.E2E_TARGET === 'vorgio' ? 'vorgio' : 'stub';
}

export function backend(): Backend {
    return target() === 'vorgio' ? new VorgioBackend() : new StubBackend();
}
