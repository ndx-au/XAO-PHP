<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';
// Verify idempotent re-inclusion (as happens when PHC worker bootstrap + per-request script both require_once)
require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\Runtime;

if (!function_exists('xao_autoload')) {
    fwrite(STDERR, "Expected named autoloader function xao_autoload()\n");
    exit(1);
}

$health = Runtime::health();
if ($health['framework'] !== 'XAO-PHP' || $health['status'] !== 'ok' || $health['version'] === '') {
    fwrite(STDERR, "Unexpected Runtime::health() payload\n");
    exit(1);
}

echo "autoload_test: ok\n";
