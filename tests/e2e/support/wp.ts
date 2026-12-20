import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';

/** The repository root: every bin/wp-env.sh call runs from here. */
export const ROOT = resolve(import.meta.dirname, '../../..');

const WP_ENV = resolve(ROOT, 'bin/wp-env.sh');

/** The gateway variables bin/wp-env.sh prefers over .env when they are set. */
const GATEWAY_VARS = ['VORGIO_WC_API_TOKEN', 'VORGIO_WC_WEBHOOK_SECRET', 'VORGIO_WC_BASE_URL'] as const;

export type GatewayEnv = Partial<Record<(typeof GATEWAY_VARS)[number], string>>;

/** Whether the Docker CLI is installed and its daemon answers. */
export function dockerAvailable(): boolean {
    return spawnSync('docker', ['info'], { stdio: 'ignore' }).status === 0;
}

/** Whether the shop runs an installed plugin ZIP with the smoke-test fixtures (bin/wp-env.sh ZIP mode). */
export function zipMode(): boolean {
    return existsSync(resolve(ROOT, '.wp-env/plugin.zip'));
}

/** The environment without the gateway variables, so bin/wp-env.sh reads .env alone. */
function envWithoutGatewayVars(): NodeJS.ProcessEnv {
    const env = { ...process.env };
    for (const name of GATEWAY_VARS) {
        delete env[name];
    }

    return env;
}

/** Runs WP-CLI in the shop (`bin/wp-env.sh wp …`) and returns its trimmed stdout; throws on a non-zero exit. */
export function wp(...args: string[]): string {
    try {
        return execFileSync(WP_ENV, ['wp', ...args], {
            cwd: ROOT,
            env: envWithoutGatewayVars(),
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
        }).trim();
    } catch (error) {
        const stderr = (error as { stderr?: string }).stderr ?? '';
        throw new Error(`bin/wp-env.sh wp ${args[0]} failed: ${stderr.trim()}`);
    }
}

/** The exit status of a WP-CLI command, for commands whose answer is their status (`plugin is-installed`). */
export function wpStatus(...args: string[]): number {
    return spawnSync(WP_ENV, ['wp', ...args], { cwd: ROOT, env: envWithoutGatewayVars(), stdio: 'ignore' }).status ?? 1;
}

/**
 * Runs PHP in the shop with `$input` decoded from `input` (passed base64-encoded, so no
 * quoting reaches the shell) and returns what the code echoes, JSON-decoded.
 */
export function wpEvalJson<T>(php: string, input: unknown = null): T {
    const encoded = Buffer.from(JSON.stringify(input)).toString('base64');
    const out = wp('eval', `$input = json_decode(base64_decode('${encoded}'), true); ${php}`);

    return JSON.parse(out) as T;
}

/** A bin/wp-env.sh subcommand other than `wp` (`hpos on`, `lang en`, `gateway`), with optional gateway variables. */
export function wpEnv(args: string[], gateway: GatewayEnv = {}): void {
    try {
        execFileSync(WP_ENV, args, {
            cwd: ROOT,
            // Secrets travel as environment variables, never argv, and the script prints none.
            env: { ...envWithoutGatewayVars(), ...gateway },
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
        });
    } catch (error) {
        const stderr = (error as { stderr?: string }).stderr ?? '';
        throw new Error(`bin/wp-env.sh ${args[0]} failed: ${stderr.trim()}`);
    }
}
