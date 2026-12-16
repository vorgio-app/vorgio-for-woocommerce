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
 * A namespaced class from outside the bundled vendor is rewritten to
 * `Vorgio\WooCommerce\Vendor\<name>` unless `exclude-namespaces` covers its
 * namespace: extending such a class is then fatal at load. Every namespaced
 * class the source references must either be bundled (and so scoped on
 * purpose) or sit in an excluded namespace.
 */
it('leaves every namespaced class the source references from outside the bundle unscoped', function () {
    $scoped = vorgio_test_unbundled_scoped_classes(
        vorgio_test_namespaced_class_references(__DIR__.'/../../src'),
        vorgio_test_scoper_config()['exclude-namespaces'],
    );

    expect($scoped)->toBe([]);
});

it('leaves the WooCommerce block-checkout payment API unscoped', function () {
    $scoped = vorgio_test_unbundled_scoped_classes([
        'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType',
        'Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry',
    ], vorgio_test_scoper_config()['exclude-namespaces']);

    expect($scoped)->toBe([]);
});

it('reads every way the source can reference a namespaced class, and reports only the unbundled, unexcluded ones', function () {
    $dir = sys_get_temp_dir().'/vorgio-scoper-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/Sample.php', <<<'PHP'
        <?php
        namespace Vorgio\WooCommerce\Sample;

        use Vorgio\WooCommerce\Gateway;
        use Vorgio\Exception\VorgioException;
        use \GuzzleHttp\Client;
        use Psr\Http\Message\RequestInterface as Request, Foreign\Imported;
        use Foreign\Grouped\{First, Sub\Second as Aliased};
        use Global_Import;
        use function Foreign\helper;
        use const Foreign\FLAG;

        class Sample extends \Foreign\Base\Extended implements \Foreign\Implemented
        {
            use LocalTrait;

            public function run(\Foreign\Typed $param): ?\Foreign\Returned
            {
                $fn = function () use ($param) {
                    return $param;
                };
                $a = new \Foreign\Constructed();
                $b = $param instanceof \Foreign\Checked;
                $c = \Foreign\Statics::call();
                $d = class_exists('Foreign\Probed') && interface_exists('\\Foreign\\Probed_Interface');
                $e = class_exists('Global_Probed');
                $f = \Foreign\helper_call(\Foreign\CONSTANT_VALUE);
                $g = new Relative\Local();
                $h = \Automattic\WooCommerce\Utilities\FeaturesUtil::class;
                try {
                } catch (\Foreign\Caught $exception) {
                }

                return $a;
            }
        }
        PHP);

    try {
        $names = vorgio_test_namespaced_class_references($dir);
    } finally {
        unlink($dir.'/Sample.php');
        rmdir($dir);
    }

    expect($names)->toBe([
        'Automattic\WooCommerce\Utilities\FeaturesUtil',
        'Foreign\Base\Extended',
        'Foreign\Caught',
        'Foreign\Checked',
        'Foreign\Constructed',
        'Foreign\Grouped\First',
        'Foreign\Grouped\Sub\Second',
        'Foreign\Implemented',
        'Foreign\Imported',
        'Foreign\Probed',
        'Foreign\Probed_Interface',
        'Foreign\Returned',
        'Foreign\Statics',
        'Foreign\Typed',
        'GuzzleHttp\Client',
        'Psr\Http\Message\RequestInterface',
        'Vorgio\Exception\VorgioException',
        'Vorgio\WooCommerce\Gateway',
    ]);

    expect(vorgio_test_unbundled_scoped_classes($names, ['Vorgio\WooCommerce', 'Automattic\WooCommerce']))->toBe([
        'Foreign\Base\Extended',
        'Foreign\Caught',
        'Foreign\Checked',
        'Foreign\Constructed',
        'Foreign\Grouped\First',
        'Foreign\Grouped\Sub\Second',
        'Foreign\Implemented',
        'Foreign\Imported',
        'Foreign\Probed',
        'Foreign\Probed_Interface',
        'Foreign\Returned',
        'Foreign\Statics',
        'Foreign\Typed',
    ]);
    // An exclusion matches as PHP-Scoper does, by substring: `Automattic\WooCommerceBlocks` stays unscoped too.
    expect(vorgio_test_unbundled_scoped_classes([
        'Automattic\WooCommerce\Utilities\FeaturesUtil',
        'Automattic\WooCommerceBlocks\Foo',
        'Automattic\Jetpack\Bar',
    ], ['Automattic\WooCommerce']))->toBe([
        'Automattic\Jetpack\Bar',
    ]);
    // A bundled namespace covers its sub-namespaces only: `PsrExtra\…` is no PSR package.
    expect(vorgio_test_unbundled_scoped_classes(['PsrExtra\Foo\Bar'], []))->toBe(['PsrExtra\Foo\Bar']);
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
 * Namespaces of the packages the build bundles and scopes on purpose (the
 * `vendor/` finders in `scoper.inc.php`: the SDK, Guzzle, PSR). A reference
 * into one of them is meant to be prefixed; the plugin's own
 * `Vorgio\WooCommerce\…` falls under `Vorgio` too and is excluded anyway.
 *
 * @return array<int, string>
 */
function vorgio_test_bundled_namespaces(): array
{
    return ['Vorgio', 'GuzzleHttp', 'Psr'];
}

/**
 * Whether a namespace (or a sub-namespace of it) holds `$class`: `Foo\Bar`
 * covers `Foo\Bar\Baz` and `Foo\Bar\Sub\Baz`, not `Foo\BarBaz\Qux`. Compared
 * case-insensitively. An entry in slashes or tildes is a regex matched
 * against the class's namespace.
 *
 * With `$asScoper`, an entry matches as PHP-Scoper's `exclude-namespaces`
 * does (`NamespaceRegistry::isRegisteredNamespace`): wherever the lowercased
 * entry occurs in the lowercased namespace, so `Foo\Bar` also covers
 * `Foo\BarBaz\Qux` and `Pre\Foo\Bar`.
 */
function vorgio_test_namespace_covers(string $namespace, string $class, bool $asScoper = false): bool
{
    $classNamespace = substr($class, 0, (int) strrpos($class, '\\'));
    if (strlen($namespace) > 1 && in_array($namespace[0], ['/', '~'], true)) {
        return preg_match($namespace, $classNamespace) === 1;
    }

    if ($asScoper) {
        return str_contains(strtolower($classNamespace), strtolower(trim($namespace, '\\')));
    }

    return str_starts_with(strtolower($classNamespace.'\\'), strtolower(trim($namespace, '\\').'\\'));
}

/**
 * The names in `$names` that PHP-Scoper would prefix although no bundled
 * package defines them: neither in a bundled namespace nor covered by an
 * `exclude-namespaces` entry.
 *
 * @param  array<int, string>  $names
 * @param  array<int, string>  $excludedNamespaces
 * @return array<int, string>
 */
function vorgio_test_unbundled_scoped_classes(array $names, array $excludedNamespaces): array
{
    $covered = static fn (string $name, array $namespaces, bool $asScoper): bool => array_filter(
        $namespaces,
        static fn (string $namespace): bool => vorgio_test_namespace_covers($namespace, $name, $asScoper),
    ) !== [];

    return array_values(array_filter(
        $names,
        static fn (string $name): bool => ! $covered($name, $excludedNamespaces, true) && ! $covered($name, vorgio_test_bundled_namespaces(), false),
    ));
}

/**
 * Namespaced class names in the PHP files under `$dir`, without the leading
 * backslash: names imported with a top-level `use` (group imports expanded),
 * names written fully qualified (`\Foo\Bar` in `new`, `instanceof`, a static
 * call or `::class`, a type, a `catch`, `extends` / `implements`), and names
 * passed to `class_exists()` / `interface_exists()` as a string literal.
 *
 * A single-segment name is global (see `vorgio_test_global_class_references`).
 * A relative name (`Sub\Foo`, `Foo`) resolves into the file's own namespace
 * or through an import, and that import is already listed, so neither adds
 * a name of its own.
 *
 * @return array<int, string>
 */
function vorgio_test_namespaced_class_references(string $dir): array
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
        $isName = static fn ($token): bool => is_array($token) && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true);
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
                $prefix = '';
                $expectName = true;
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j] !== ';'; $j++) {
                    $part = $tokens[$j];
                    if (is_array($part) && $part[0] === T_NS_SEPARATOR && ($tokens[$j + 1] ?? null) === '{') {
                        // `use Foo\{A, B}`: the name just read is the group's prefix, not an import.
                        $prefix = array_pop($names).'\\';

                        continue;
                    }
                    if ($part === '}') {
                        $prefix = '';
                    }
                    if ($expectName && $isName($part)) {
                        $names[] = $prefix.ltrim($part[1], '\\');
                    }
                    $expectName = $part === ',' || $part === '{';
                }

                continue;
            }

            if ($token[0] === T_NAME_FULLY_QUALIFIED) {
                $previous = $tokens[$i - 1] ?? null;
                $next = $tokens[$i + 1] ?? null;
                $afterNew = is_array($previous) && in_array($previous[0], [T_NEW, T_INSTANCEOF], true);
                $isStatic = is_array($next) && $next[0] === T_DOUBLE_COLON;
                $short = substr($token[1], (int) strrpos($token[1], '\\') + 1);
                // `\Foo\bar(…)` is a function call, `\Foo\BAR` a constant: neither is a class.
                $isCall = $next === '(' && ! $afterNew;
                $isConstant = ! $afterNew && ! $isStatic && preg_match('/^[A-Z0-9_]+$/', $short) === 1;
                if (! $isCall && ! $isConstant) {
                    $names[] = ltrim($token[1], '\\');
                }

                continue;
            }

            $argument = $tokens[$i + 2] ?? null;
            if ($token[0] === T_STRING
                && in_array($token[1], ['class_exists', 'interface_exists'], true)
                && ($tokens[$i + 1] ?? null) === '('
                && is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING) {
                // In the literal, `\\` is one backslash; a lone `\` before a letter stays as written.
                $names[] = ltrim(str_replace('\\\\', '\\', trim($argument[1], '\'"')), '\\');
            }
        }
    }

    // Single-segment names are global and belong to the other helper.
    $names = array_filter($names, static fn (string $name): bool => str_contains($name, '\\'));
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
