<?php

declare(strict_types=1);

namespace Xao;

final class Runtime
{
    public const VERSION = '2.0.0-alpha.0';
    public const NAME = 'XAO-PHP';

    /**
     * Return a deterministic health/smoke payload suitable for both CLI and HTTP responses.
     *
     * @return array{framework: string, version: string, status: string}
     */
    public static function health(): array
    {
        return [
            'framework' => self::NAME,
            'version' => self::VERSION,
            'status' => 'ok',
        ];
    }
}
