<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use Throwable;

/**
 * Exception thrown during XSLT stylesheet resolution or transformation.
 * Carries an HTTP status code suitable for fail-closed front-controller mapping.
 */
class TransformException extends XaoException
{
    private int $httpStatus;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        string $errorCode = 'TRANSFORM_ERROR',
        int $httpStatus = 500,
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
