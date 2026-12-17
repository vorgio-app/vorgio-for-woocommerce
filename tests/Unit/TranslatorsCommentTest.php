<?php

declare(strict_types=1);

/**
 * WordPress's Plugin Check reports a translatable string with placeholders
 * as an error unless a `translators:` comment on the line above explains
 * them. It runs on the release ZIP, so the comment has to be in the source:
 * PHP-Scoper keeps a comment only where it stands on its own line above the
 * call or the array item that holds it.
 */
it('explains every placeholder in a translatable string with a translators comment on the line above', function () {
    $gettext = '/\b(?:__|_e|_x|_ex|_n|_nx|esc_html__|esc_html_e|esc_html_x|esc_attr__|esc_attr_e|esc_attr_x)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/';

    $unexplained = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
        foreach ($lines as $index => $line) {
            if (! preg_match_all($gettext, $line, $matches)) {
                continue;
            }

            $placeholders = array_filter($matches[1], static fn (string $text): bool => preg_match('/%(\d+\$)?[sdf]/', $text) === 1);
            if ($placeholders === []) {
                continue;
            }

            $above = $index > 0 ? $lines[$index - 1] : '';
            if (! str_contains($above, 'translators:')) {
                $unexplained[] = basename($file->getPathname()).':'.($index + 1);
            }
        }
    }

    expect($unexplained)->toBe([]);
});
