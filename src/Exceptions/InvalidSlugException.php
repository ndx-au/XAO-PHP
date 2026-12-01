<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use Throwable;

/**
 * Thrown when a catalog/document slug fails strict allowlist validation.
 */
class InvalidSlugException extends XaoException
{
    private int $httpStatus;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        int $httpStatus = 400,
        string $errorCode = 'INVALID_SLUG',
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $context, $code, $previous);
        $this->httpStatus = $httpStatus;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
