<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__.'/');
}

if (! function_exists('apply_filters')) {
    function apply_filters(string $hook, $value, ...$args)
    {
        $callbacks = $GLOBALS['vorgio_wc_test_filters'][$hook] ?? [];
        foreach ($callbacks as $callback) {
            $value = $callback($value, ...$args);
        }

        return $value;
    }
}

if (! function_exists('add_filter')) {
    function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        $GLOBALS['vorgio_wc_test_filters'][$hook][] = $callback;

        return true;
    }
}

if (! function_exists('do_action')) {
    function do_action(string $hook, ...$args): void
    {
        $callbacks = $GLOBALS['vorgio_wc_test_actions'][$hook] ?? [];
        foreach ($callbacks as $callback) {
            $callback(...$args);
        }
    }
}

if (! function_exists('add_action')) {
    function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        $GLOBALS['vorgio_wc_test_actions'][$hook][] = $callback;

        return true;
    }
}

if (! function_exists('get_option')) {
    function get_option(string $name, $default = false)
    {
        return $GLOBALS['vorgio_wc_test_options'][$name] ?? $default;
    }
}

if (! function_exists('wc_date_format')) {
    function wc_date_format(): string
    {
        return (string) get_option('date_format', 'F j, Y');
    }
}

if (! function_exists('wp_date')) {
    /** Without WordPress's translation of month names. */
    function wp_date(string $format, ?int $timestamp = null, ?DateTimeZone $timezone = null)
    {
        return (new DateTimeImmutable('@'.($timestamp ?? time())))
            ->setTimezone($timezone ?? new DateTimeZone((string) get_option('timezone_string', 'UTC')))
            ->format($format);
    }
}

if (! function_exists('update_option')) {
    function update_option(string $name, $value): bool
    {
        $GLOBALS['vorgio_wc_test_options'][$name] = $value;

        return true;
    }
}

if (! function_exists('delete_option')) {
    function delete_option(string $name): bool
    {
        unset($GLOBALS['vorgio_wc_test_options'][$name]);

        return true;
    }
}

if (! function_exists('__')) {
    /**
     * Returns the text untranslated and records it in
     * `$GLOBALS['vorgio_wc_test_translated']`, so a test can tell whether
     * code translated anything (WordPress wants no translation before `init`).
     */
    function __(string $text, string $domain = 'default'): string
    {
        $GLOBALS['vorgio_wc_test_translated'][] = $text;

        return $text;
    }
}

if (! function_exists('load_plugin_textdomain')) {
    /**
     * Records the call in `$GLOBALS['vorgio_wc_test_textdomains']` as
     * `{domain, path}`, the path relative to the plugins directory.
     */
    function load_plugin_textdomain(string $domain, $deprecated = false, $plugin_rel_path = false): bool
    {
        $GLOBALS['vorgio_wc_test_textdomains'][] = ['domain' => $domain, 'path' => $plugin_rel_path];

        return true;
    }
}

if (! function_exists('plugin_basename')) {
    /**
     * The plugin's folder and main file, as WordPress names it relative to
     * the plugins directory.
     */
    function plugin_basename(string $file): string
    {
        return basename(dirname($file)).'/'.basename($file);
    }
}

if (! function_exists('_e')) {
    function _e(string $text, string $domain = 'default'): void
    {
        echo $text;
    }
}

if (! function_exists('esc_html')) {
    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('esc_attr')) {
    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('esc_url')) {
    function esc_url(string $url): string
    {
        return filter_var($url, FILTER_SANITIZE_URL) ?: '';
    }
}

if (! function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = 'default'): string
    {
        return esc_html(__($text, $domain));
    }
}

if (! function_exists('esc_attr__')) {
    function esc_attr__(string $text, string $domain = 'default'): string
    {
        return esc_attr(__($text, $domain));
    }
}

if (! function_exists('wp_json_encode')) {
    function wp_json_encode($value, int $flags = 0): string
    {
        return json_encode($value, $flags) ?: '';
    }
}

if (! function_exists('wc_get_logger')) {
    /**
     * Records every log line in `$GLOBALS['vorgio_wc_test_logs']` as
     * `{level, message}`, so a test can read what the plugin logged.
     */
    function wc_get_logger(): ?object
    {
        return new class () {
            public function log(string $level, string $message, array $context = []): void
            {
                $GLOBALS['vorgio_wc_test_logs'][] = ['level' => $level, 'message' => $message];
            }
        };
    }
}

if (! function_exists('wc_get_order')) {
    function wc_get_order($id)
    {
        return \Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub::find((int) $id);
    }
}

if (! function_exists('wc_add_notice')) {
    /**
     * Records the notice instead of queueing it in the session.
     */
    function wc_add_notice(string $message, string $notice_type = 'success', array $data = []): void
    {
        $GLOBALS['vorgio_wc_test_notices'][] = ['type' => $notice_type, 'message' => $message];
    }
}

if (! function_exists('wc_get_orders')) {
    function wc_get_orders(array $args = []): array
    {
        $metaKey = $args['meta_key'] ?? null;
        $metaValue = $args['meta_value'] ?? null;
        if ($metaKey === null || $metaValue === null) {
            return [];
        }

        return \Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub::findByMeta((string) $metaKey, (string) $metaValue);
    }
}

if (! function_exists('register_rest_route')) {
    function register_rest_route(string $namespace, string $route, array $args = []): bool
    {
        $GLOBALS['vorgio_wc_test_rest_routes'][$namespace.$route] = $args;

        return true;
    }
}

if (! function_exists('get_bloginfo')) {
    function get_bloginfo(string $key): string
    {
        return $GLOBALS['vorgio_wc_test_blog'][$key] ?? '';
    }
}

if (! function_exists('plugin_dir_path')) {
    function plugin_dir_path(string $file): string
    {
        return dirname($file).'/';
    }
}

if (! function_exists('plugin_dir_url')) {
    function plugin_dir_url(string $file): string
    {
        return 'https://example.test/';
    }
}

if (! function_exists('as_schedule_single_action')) {
    /**
     * Records the action in `$GLOBALS['vorgio_wc_test_scheduled']` as
     * `{timestamp, hook, args, group}`. With `$unique` it behaves like
     * Action Scheduler before 4.0, which older WooCommerce bundles: it skips an
     * action whose hook and group match one already recorded, whatever the
     * args (the stub never runs them, so all stay pending).
     */
    function as_schedule_single_action($timestamp, $hook, $args = [], $group = '', $unique = false, $priority = 10): int
    {
        $scheduled = $GLOBALS['vorgio_wc_test_scheduled'] ?? [];
        if ($unique) {
            foreach ($scheduled as $action) {
                if ($action['hook'] === $hook && $action['group'] === $group) {
                    return 0;
                }
            }
        }

        $GLOBALS['vorgio_wc_test_scheduled'][] = ['timestamp' => $timestamp, 'hook' => $hook, 'args' => $args, 'group' => $group];

        return count($GLOBALS['vorgio_wc_test_scheduled']);
    }
}

if (! function_exists('as_has_scheduled_action')) {
    /**
     * Whether an action recorded by the `as_schedule_single_action` stub
     * matches hook, group and, unless `$args` is null, args.
     */
    function as_has_scheduled_action($hook, $args = null, $group = ''): bool
    {
        foreach ($GLOBALS['vorgio_wc_test_scheduled'] ?? [] as $action) {
            if ($action['hook'] === $hook && $action['group'] === $group && ($args === null || $action['args'] === $args)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('wc_tax_enabled')) {
    /**
     * WooCommerce's "Enable tax rates and calculations". On unless a test
     * sets `$GLOBALS['vorgio_wc_test_tax_enabled']` to false.
     */
    function wc_tax_enabled(): bool
    {
        return $GLOBALS['vorgio_wc_test_tax_enabled'] ?? true;
    }
}

if (! function_exists('wp_register_script')) {
    /**
     * Records the script in `$GLOBALS['vorgio_wc_test_scripts']` by handle as
     * `{src, deps, ver, args}`, like WordPress keeping the first registration
     * of a handle.
     */
    function wp_register_script(string $handle, $src, array $deps = [], $ver = false, $args = []): bool
    {
        if (isset($GLOBALS['vorgio_wc_test_scripts'][$handle])) {
            return false;
        }

        $GLOBALS['vorgio_wc_test_scripts'][$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'args' => $args];

        return true;
    }
}
