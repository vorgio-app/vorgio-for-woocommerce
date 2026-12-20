<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Support;

/**
 * Thin wrapper over `wc_get_logger()` that no-ops when debug logging is off.
 * Source of the gate is the `debug_logging` gateway setting.
 */
final class Logger
{
    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        // Warnings name something the merchant has to settle: always logged.
        self::write('warning', $message, $context, force: true);
    }

    public static function error(string $message, array $context = []): void
    {
        // Errors are always logged.
        self::write('error', $message, $context, force: true);
    }

    public static function debug(string $message, array $context = []): void
    {
        self::write('debug', $message, $context);
    }

    private static function write(string $level, string $message, array $context, bool $force = false): void
    {
        if (! function_exists('wc_get_logger')) {
            return;
        }

        if (! $force && ! self::enabled()) {
            return;
        }

        $logger = wc_get_logger();
        if ($logger === null) {
            return;
        }

        $payload = $context !== [] ? $message.' '.wp_json_encode($context) : $message;
        $logger->log($level, $payload, ['source' => 'vorgio-for-woocommerce']);
    }

    private static function enabled(): bool
    {
        $settings = SdkFactory::settings();

        return ($settings['debug_logging'] ?? 'no') === 'yes';
    }
}
