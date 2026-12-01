<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for all XAO-PHP framework errors.
 * Carries a symbolic error code and structured context array suitable for
 * serialization into XAO <error> XML nodes.
 */
class XaoException extends RuntimeException
{
    private string $errorCode;

    /** @var array<string, mixed> */
    private array $context;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        string $errorCode = 'XAO_ERROR',
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->errorCode = $errorCode;
        $this->context = $context;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Return structured error data suitable for serialization into XAO <error> XML nodes.
     *
     * @return array{code: string, message: string, context: array<string, mixed>}
     */
    public function toErrorArray(): array
    {
        return [
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'context' => $this->context,
        ];
    }
}
