<?php

declare(strict_types=1);

if (!defined('XAO_AUTOLOADER_REGISTERED')) {
    define('XAO_AUTOLOADER_REGISTERED', true);

    spl_autoload_register(static function (string $class): void {
        $prefix = 'Xao\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    });
}
