<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\Runtime;

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
}

echo json_encode(Runtime::health(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
