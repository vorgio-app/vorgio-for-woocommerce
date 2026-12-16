<?php

declare(strict_types=1);

/**
 * PHP-Scoper rewrites a call to a global function it was not told to leave
 * alone, and the name in a `function_exists()` check, to
 * `Vorgio\WooCommerce\Vendor\<name>`, which no plugin defines: the release
 * build then never calls it. Every global function the plugin source calls
 * that PHP itself does not provide must match `exclude-functions`.
 */
it('leaves every WordPress, WooCommerce and Action Scheduler function the source calls unscoped', function () {
    if (! class_exists('Isolated\Symfony\Component\Finder\Finder')) {
        // The config builds its finders with the copy bundled in the scoper phar.
        class_alias(Symfony\Component\Finder\Finder::class, 'Isolated\Symfony\Component\Finder\Finder');
    }
    $config = require __DIR__.'/../../scoper.inc.php';
    $patterns = $config['exclude-functions'];

    $scoped = [];
    foreach (vorgio_test_global_function_calls(__DIR__.'/../../src') as $name) {
        if (function_exists($name) && (new ReflectionFunction($name))->isInternal()) {
            continue;
        }

        $excluded = array_filter($patterns, static fn (string $pattern): bool => preg_match($pattern, $name) === 1);
        if ($excluded === []) {
            $scoped[] = $name;
        }
    }

    expect($scoped)->toBe([]);
});

/**
 * Unqualified function calls in the PHP files under `$dir`, plus the names
 * passed to `function_exists()` as a string literal.
 *
 * @return array<int, string>
 */
function vorgio_test_global_function_calls(string $dir): array
{
    $names = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $tokens = array_values(array_filter(
            token_get_all((string) file_get_contents($file->getPathname())),
            static fn ($token): bool => ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
        foreach ($tokens as $i => $token) {
            if (! is_array($token) || $token[0] !== T_STRING || ($tokens[$i + 1] ?? null) !== '(') {
                continue;
            }

            $previous = $tokens[$i - 1] ?? null;
            if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                continue;
            }

            $names[] = $token[1];
            $argument = $tokens[$i + 2] ?? null;
            if ($token[1] === 'function_exists' && is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING) {
                $names[] = trim($argument[1], '\'"');
            }
        }
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}
