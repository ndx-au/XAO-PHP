<?php

declare(strict_types=1);

namespace Xao\App;

/**
 * PHC-compatible session helper.
 *
 * Starts a PHP session when running under an HTTP SAPI (e.g. `phc serve`)
 * and closes it cleanly at request end so persistent workers do not leak
 * session state across requests.
 */
final class SessionManager
{
    public static function start(): void
    {
        if (PHP_SAPI === 'cli') {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function close(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
