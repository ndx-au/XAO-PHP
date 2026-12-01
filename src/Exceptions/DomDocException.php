<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use Throwable;

/**
 * Thrown when a DomDoc manipulation, XPath query, or serialization operation fails.
 */
class DomDocException extends XaoException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        string $errorCode = 'DOMDOC_ERROR',
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $context, $code, $previous);
    }
}
