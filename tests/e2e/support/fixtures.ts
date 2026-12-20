import { test as base, expect } from '@playwright/test';
import { backend as createBackend, type Backend } from './backend';
import { GATEWAY_DEFAULTS, orderState, patchGatewaySettings, type OrderState } from './shop';

export const SKIP_REASON = process.env.E2E_SKIP_REASON ?? '';

/**
 * The specs' `test`: skipped as a whole when global-setup found no Docker, with the
 * gateway reset to its non-secret defaults (trigger "On invoice sent", status
 * processing) before every test, so a spec that changes them leaves no trace.
 */
export const test = base.extend<{ backend: Backend; gatewayDefaults: void }>({
    backend: async ({}, use) => {
        await use(createBackend());
    },
    gatewayDefaults: [
        async ({}, use, testInfo) => {
            testInfo.skip(SKIP_REASON !== '', SKIP_REASON);
            patchGatewaySettings({ ...GATEWAY_DEFAULTS });
            await use();
        },
        { auto: true },
    ],
});

export { expect };

/** Polls the order until `predicate` holds and returns that state (webhooks land asynchronously). */
export async function waitForOrder(
    orderId: number,
    predicate: (state: OrderState) => boolean,
    message: string,
    timeout = 30_000,
): Promise<OrderState> {
    let state: OrderState | undefined;
    await expect
        .poll(() => {
            state = orderState(orderId);

            return predicate(state);
        }, { message, timeout, intervals: [500, 1_000, 2_000] })
        .toBe(true);

    return state as OrderState;
}

/** Whether any note of the order contains `text`. */
export function hasNote(state: OrderState, text: string): boolean {
    return state.notes.some((note) => note.includes(text));
}
