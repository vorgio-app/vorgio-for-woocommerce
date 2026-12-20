import { GATEWAY_DEFAULTS, patchGatewaySettings } from './support/shop';
import { wpEnv } from './support/wp';

/**
 * Leaves the gateway as .env defines it (`bin/wp-env.sh gateway` with no variables set),
 * whichever backend the run used, with the default trigger.
 */
export default async function globalTeardown(): Promise<void> {
    if (process.env.E2E_SKIP_REASON) {
        return;
    }

    wpEnv(['gateway']);
    patchGatewaySettings({ ...GATEWAY_DEFAULTS });
}
