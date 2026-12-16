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
    $entries = vorgio_test_scoper_config()['exclude-functions'];

    $scoped = [];
    foreach (vorgio_test_global_function_calls(__DIR__.'/../../src') as $name) {
        if (function_exists($name) && (new ReflectionFunction($name))->isInternal()) {
            continue;
        }

        $excluded = array_filter($entries, static fn (string $entry): bool => vorgio_test_scoper_entry_matches($entry, $name));
        if ($excluded === []) {
            $scoped[] = $name;
        }
    }

    expect($scoped)->toBe([]);
});

/**
 * The same holds for classes: a global class the plugin imports with `use`,
 * names fully qualified or passes to `class_exists()` is rewritten to
 * `Vorgio\WooCommerce\Vendor\<name>` unless `exclude-classes` covers it. An
 * `instanceof` check against that name is then always false and a static
 * call is fatal. Every such class that PHP itself does not provide must be
 * excluded.
 */
it('leaves every WordPress and WooCommerce class the source references unscoped', function () {
    $entries = vorgio_test_scoper_config()['exclude-classes'];

    $scoped = [];
    foreach (vorgio_test_global_class_references(__DIR__.'/../../src') as $name) {
        if ((class_exists($name) || interface_exists($name)) && (new ReflectionClass($name))->isInternal()) {
            continue;
        }

        $excluded = array_filter($entries, static fn (string $entry): bool => vorgio_test_scoper_entry_matches($entry, $name));
        if ($excluded === []) {
            $scoped[] = $name;
        }
    }

    expect($scoped)->toBe([]);
});

it('reads every way the source can reference a global class, and nothing else', function () {
    $dir = sys_get_temp_dir().'/vorgio-scoper-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/Sample.php', <<<'PHP'
        <?php
        namespace Vorgio\WooCommerce\Sample;

        use Vorgio\WooCommerce\Vendor\GuzzleHttp\Client;
        use Vorgio\Sdk\VorgioClient;
        use Imported_By_Use;
        use Aliased_Import as Alias, Second_Import;
        use Vorgio\Grouped\{First_Grouped, Second_Grouped};
        use Single\{Grouped_Alone};
        use function Vorgio\helper;
        use const Vorgio\FLAG;

        class Sample extends \Extended_Global implements \Implemented_Global
        {
            use LocalTrait;

            public function run(\Typed_Param $param, ?\Nullable_Param $other): \Returned_Global
            {
                $fn = function () use ($param) {
                    return $param;
                };
                $a = new \Constructed_Global();
                $b = $param instanceof \Checked_Global;
                $c = \Static_Global::call();
                $d = class_exists('Probed_Global') && interface_exists('\Probed_Interface');
                $e = class_exists('Vorgio\Namespaced');
                $f = \sprintf('%s', \PHP_EOL);
                $g = new LocalClass();
                $h = "{$param->value}";
                try {
                } catch (\Caught_Global $exception) {
                }

                return $a;
            }
        }
        PHP);

    try {
        $names = vorgio_test_global_class_references($dir);
    } finally {
        unlink($dir.'/Sample.php');
        rmdir($dir);
    }

    expect($names)->toBe([
        'Aliased_Import',
        'Caught_Global',
        'Checked_Global',
        'Constructed_Global',
        'Extended_Global',
        'Implemented_Global',
        'Imported_By_Use',
        'Nullable_Param',
        'Probed_Global',
        'Probed_Interface',
        'Returned_Global',
        'Second_Import',
        'Static_Global',
        'Typed_Param',
    ]);
});

/**
 * The PHP-Scoper config, as the build reads it.
 *
 * @return array<string, mixed>
 */
function vorgio_test_scoper_config(): array
{
    if (! class_exists('Isolated\Symfony\Component\Finder\Finder')) {
        // The config builds its finders with the copy bundled in the scoper phar.
        class_alias(Symfony\Component\Finder\Finder::class, 'Isolated\Symfony\Component\Finder\Finder');
    }

    return require __DIR__.'/../../scoper.inc.php';
}

/**
 * Whether an `exclude-functions` / `exclude-classes` entry covers a name: an
 * entry in slashes is a regex (matched as written, so case-sensitive unless
 * it carries the `i` flag), anything else an exact name (function and class
 * names are case-insensitive in PHP, and so is PHP-Scoper's comparison).
 */
function vorgio_test_scoper_entry_matches(string $entry, string $name): bool
{
    if (strlen($entry) > 1 && $entry[0] === '/') {
        return preg_match($entry, $name) === 1;
    }

    return strcasecmp($entry, $name) === 0;
}

/**
 * Global (namespace-less) class names in the PHP files under `$dir`: names
 * imported with a top-level `use`, names written fully qualified (`\Foo` in
 * `new`, `instanceof`, a static call, a type or a `catch`), and names passed
 * to `class_exists()` / `interface_exists()` as a string literal.
 *
 * A name with a namespace separator is never global, so the plugin's own
 * `Vorgio\WooCommerce\…` classes and the scoped vendor's are left out. Every
 * other way to reach a global class from a namespaced file goes through one
 * of these three forms: an unqualified name resolves to the file's own
 * namespace.
 *
 * @return array<int, string>
 */
function vorgio_test_global_class_references(string $dir): array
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
        $depth = 0;
        foreach ($tokens as $i => $token) {
            if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;

                continue;
            }
            if ($token === '}') {
                $depth--;

                continue;
            }
            if (! is_array($token)) {
                continue;
            }

            // A top-level import; `use` inside a class body is a trait, `use function` / `use const` no class.
            if ($token[0] === T_USE && $depth === 0) {
                $next = $tokens[$i + 1] ?? null;
                if (is_array($next) && in_array($next[0], [T_FUNCTION, T_CONST], true)) {
                    continue;
                }
                $imported = [];
                $expectName = true;
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j] !== ';'; $j++) {
                    $part = $tokens[$j];
                    if ($part === '{') {
                        // A group import (`use Foo\{A, B}`) is always namespaced.
                        $imported = [];

                        break;
                    }
                    if ($expectName && is_array($part) && $part[0] === T_STRING) {
                        $imported[] = $part[1];
                    }
                    $expectName = $part === ',';
                }
                array_push($names, ...$imported);

                continue;
            }

            if ($token[0] === T_NAME_FULLY_QUALIFIED && substr_count($token[1], '\\') === 1) {
                $name = ltrim($token[1], '\\');
                $previous = $tokens[$i - 1] ?? null;
                $next = $tokens[$i + 1] ?? null;
                $afterNew = is_array($previous) && in_array($previous[0], [T_NEW, T_INSTANCEOF], true);
                $isStatic = is_array($next) && $next[0] === T_DOUBLE_COLON;
                // `\sprintf(…)` is a function call, `\PHP_EOL` a constant: neither is a class.
                $isCall = $next === '(' && ! $afterNew;
                $isConstant = ! $afterNew && ! $isStatic && preg_match('/^[A-Z0-9_]+$/', $name) === 1;
                if (! $isCall && ! $isConstant) {
                    $names[] = $name;
                }

                continue;
            }

            $argument = $tokens[$i + 2] ?? null;
            if ($token[0] === T_STRING
                && in_array($token[1], ['class_exists', 'interface_exists'], true)
                && ($tokens[$i + 1] ?? null) === '('
                && is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING) {
                $class = ltrim(trim($argument[1], '\'"'), '\\');
                if (! str_contains($class, '\\')) {
                    $names[] = $class;
                }
            }
        }
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}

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
