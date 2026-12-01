<?php

declare(strict_types=1);

namespace Xao\App;

use Xao\Exceptions\InvalidSlugException;

/**
 * Strict allowlist validator for catalog and documentation slugs.
 */
final class SlugValidator
{
    private const MAX_LENGTH = 64;

    /**
     * Validate and return a normalized slug, or throw InvalidSlugException.
     */
    public static function validate(string $slug): string
    {
        if ($slug === '') {
            throw new InvalidSlugException('Slug cannot be empty.', 400, 'INVALID_SLUG');
        }

        if (
            str_contains($slug, '..')
            || str_contains($slug, '/')
            || str_contains($slug, '\\')
            || str_contains($slug, "\0")
        ) {
            throw new InvalidSlugException(
                'Path traversal or illegal separator in slug.',
                403,
                'SLUG_TRAVERSAL',
                ['slug' => $slug]
            );
        }

        if (strlen($slug) > self::MAX_LENGTH) {
            throw new InvalidSlugException(
                'Slug exceeds maximum length.',
                400,
                'INVALID_SLUG',
                ['length' => strlen($slug)]
            );
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new InvalidSlugException(
                'Slug must contain only lowercase ASCII letters, digits, and single hyphens.',
                400,
                'INVALID_SLUG',
                ['slug' => $slug]
            );
        }

        return $slug;
    }
}
