<?php

declare(strict_types=1);

ob_start();
require dirname(__DIR__) . '/public/index.php';
$output = ob_get_clean();

if (!is_string($output)) {
    fwrite(STDERR, "Failed to capture public/index.php output\n");
    exit(1);
}

$decoded = json_decode(trim($output), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($decoded) || ($decoded['framework'] ?? null) !== 'XAO-PHP' || ($decoded['status'] ?? null) !== 'ok') {
    fwrite(STDERR, "Unexpected public/index.php JSON output: {$output}\n");
    exit(1);
}

echo "smoke_index_test: ok\n";
