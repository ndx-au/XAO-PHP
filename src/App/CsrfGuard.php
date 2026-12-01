<?php

declare(strict_types=1);

namespace Xao\App;

/**
 * Per-session CSRF token generator and constant-time validator.
 */
final class CsrfGuard
{
    public const SESSION_KEY = '_xao_csrf_token';

    /**
     * Return the current session's CSRF token, generating a 32-byte random hex token if absent.
     *
     * @param array<string, mixed> $session
     */
    public static function token(array &$session): string
    {
        if (isset($session[self::SESSION_KEY]) && is_string($session[self::SESSION_KEY]) && $session[self::SESSION_KEY] !== '') {
            return $session[self::SESSION_KEY];
        }

        $token = bin2hex(random_bytes(32));
        $session[self::SESSION_KEY] = $token;
        return $token;
    }

    /**
     * Validate a submitted CSRF token against session state using hash_equals().
     *
     * @param array<string, mixed> $session
     */
    public static function verify(array $session, ?string $submittedToken): bool
    {
        if ($submittedToken === null || $submittedToken === '') {
            return false;
        }

        $expected = $session[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submittedToken);
    }
}
