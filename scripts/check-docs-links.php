<?php

declare(strict_types=1);

/**
 * Verify that all in-repository relative Markdown links in README.md, ROADMAP.md,
 * and docs/**\/*.md resolve to existing files or directories.
 */

$root = dirname(__DIR__);

$files = [
    $root . '/README.md',
    $root . '/ROADMAP.md',
];

$docsDir = $root . '/docs';
if (is_dir($docsDir)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($docsDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $entry) {
        if ($entry->isFile() && strtolower($entry->getExtension()) === 'md') {
            $files[] = $entry->getPathname();
        }
    }
}

sort($files);

$checked = 0;
$broken = [];

foreach ($files as $file) {
    $content = file_get_contents($file);
    if ($content === false) {
        $broken[] = sprintf('%s: unable to read file', $file);
        continue;
    }

    // Strip fenced code blocks so example snippets are not treated as links.
    $content = preg_replace('/```.*?```/s', '', $content) ?? $content;

    if (!preg_match_all('/!?\[[^\]]*\]\(([^)]+)\)/', $content, $matches)) {
        continue;
    }

    $dir = dirname($file);
    $relFile = ltrim(str_replace($root, '', $file), '/');

    foreach ($matches[1] as $rawTarget) {
        $target = trim($rawTarget);
        // Strip optional title: (path "title")
        if (preg_match('/^(\S+)\s+["\']/', $target, $m)) {
            $target = $m[1];
        }
        $target = trim($target, '<>');

        if (
            $target === '' ||
            str_starts_with($target, '#') ||
            str_starts_with($target, 'http://') ||
            str_starts_with($target, 'https://') ||
            str_starts_with($target, 'mailto:')
        ) {
            continue;
        }

        // Strip anchor/query fragments
        $pathOnly = preg_replace('/[#?].*$/', '', $target) ?? $target;
        if ($pathOnly === '') {
            continue;
        }

        // Explicit cross-repository sibling reference (../PHC/, ../../PHC/, etc.) is outside this repo checkout in CI
        if (preg_match('#^(?:\.\./)+PHC(?:/|$)#', $pathOnly) === 1) {
            continue;
        }

        $checked++;
        $resolved = realpath($dir . DIRECTORY_SEPARATOR . $pathOnly);
        if ($resolved === false || (!is_file($resolved) && !is_dir($resolved))) {
            $broken[] = sprintf('%s -> %s', $relFile, $target);
        }
    }
}

if ($broken !== []) {
    fwrite(STDERR, "FAIL: Broken relative Markdown link(s) found:\n");
    foreach ($broken as $err) {
        fwrite(STDERR, "  - {$err}\n");
    }
    exit(1);
}

echo sprintf("OK: Checked %d relative Markdown link(s) across %d file(s) — 0 broken.\n", $checked, count($files));
