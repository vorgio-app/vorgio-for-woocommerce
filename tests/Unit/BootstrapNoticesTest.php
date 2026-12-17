<?php

declare(strict_types=1);

/*
 * The bootstrap (`vorgio-for-woocommerce.php`) defines constants and registers
 * hooks at file load, so each case loads it in a separate PHP process: nothing
 * leaks into the other tests. The child records every translation and
 * text-domain call in one ordered list and prints it, with the notice HTML, as
 * JSON.
 */

const VORGIO_TEST_BOOTSTRAP_CHILD = <<<'PHP'
<?php

declare(strict_types=1);

[, $stubs, $pluginFile, $hook] = $argv;

$GLOBALS['vorgio_test_events'] = [];

// Defined before the stubs, which then keep these (they only fill gaps).
function load_plugin_textdomain(string $domain, $deprecated = false, $plugin_rel_path = false): bool
{
    $GLOBALS['vorgio_test_events'][] = ['textdomain', $domain, $plugin_rel_path];

    return true;
}

function __(string $text, string $domain = 'default'): string
{
    $GLOBALS['vorgio_test_events'][] = ['translate', $domain, $text];

    return $text;
}

require $stubs;

$GLOBALS['vorgio_wc_test_actions'] = [];

require $pluginFile;

if ($hook !== '') {
    do_action($hook);
}

$beforeNotices = $GLOBALS['vorgio_test_events'];
$GLOBALS['vorgio_test_events'] = [];

ob_start();
do_action('admin_notices');
$html = ob_get_clean();

echo json_encode([
    'before_notices' => $beforeNotices,
    'notices' => $GLOBALS['vorgio_test_events'],
    'html' => $html,
], JSON_THROW_ON_ERROR);
PHP;

/**
 * Loads `$pluginFile` in a child process, fires `$hook` (if any) and then
 * `admin_notices`.
 *
 * @return array{before_notices: list<list<string>>, notices: list<list<string>>, html: string}
 */
function vorgio_test_run_bootstrap(string $pluginFile, string $hook = ''): array
{
    $child = tempnam(sys_get_temp_dir(), 'vorgio-bootstrap-');
    file_put_contents($child, VORGIO_TEST_BOOTSTRAP_CHILD);

    try {
        $output = [];
        exec(implode(' ', array_map('escapeshellarg', [
            PHP_BINARY,
            $child,
            dirname(__DIR__).'/Stubs/wp-functions.php',
            $pluginFile,
            $hook,
        ])).' 2>&1', $output, $exitCode);
    } finally {
        unlink($child);
    }

    $stdout = implode("\n", $output);
    expect($exitCode)->toBe(0, $stdout);

    return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
}

it('loads the text domain before rendering the missing-dependencies notice', function () {
    // A copy of the bootstrap in a folder without vendor/, as in a git checkout
    // nobody ran `composer install` in.
    $dir = sys_get_temp_dir().'/vorgio-bootstrap-'.bin2hex(random_bytes(4)).'/vorgio-for-woocommerce';
    mkdir($dir, recursive: true);
    $pluginFile = $dir.'/vorgio-for-woocommerce.php';
    copy(dirname(__DIR__, 2).'/vorgio-for-woocommerce.php', $pluginFile);

    try {
        $result = vorgio_test_run_bootstrap($pluginFile);
    } finally {
        unlink($pluginFile);
        rmdir($dir);
        rmdir(dirname($dir));
    }

    expect($result['before_notices'])->toBe([])
        ->and($result['notices'])->toBe([
            ['textdomain', 'vorgio-for-woocommerce', 'vorgio-for-woocommerce/languages'],
            ['translate', 'vorgio-for-woocommerce', 'Vorgio for WooCommerce: Composer dependencies are missing. Run `composer install` or download a release ZIP.'],
        ])
        ->and($result['html'])->toContain('Composer dependencies are missing');
});

it('loads the text domain before rendering the WooCommerce-missing notice', function () {
    $root = dirname(__DIR__, 2);
    $result = vorgio_test_run_bootstrap($root.'/vorgio-for-woocommerce.php', 'plugins_loaded');

    // The checkout's own folder name stands in for the plugin folder.
    expect($result['before_notices'])->toBe([])
        ->and($result['notices'])->toBe([
            ['textdomain', 'vorgio-for-woocommerce', basename($root).'/languages'],
            ['translate', 'vorgio-for-woocommerce', 'Vorgio for WooCommerce requires WooCommerce to be installed and active.'],
        ])
        ->and($result['html'])->toContain('requires WooCommerce to be installed and active');
});
