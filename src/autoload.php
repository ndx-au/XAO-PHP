<?php

declare(strict_types=1);

if (!function_exists('xao_autoload')) {
    /**
     * Named PSR-4 autoloader for the Xao\ namespace.
     * Uses a named function (not a closure) so PHC worker-mode bootstrap can retain it across requests.
     */
    function xao_autoload(string $class): void
    {
        $prefix = 'Xao\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
}

if (!defined('XAO_AUTOLOADER_REGISTERED')) {
    define('XAO_AUTOLOADER_REGISTERED', true);
    spl_autoload_register('xao_autoload');
}
