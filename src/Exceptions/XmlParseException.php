<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use Throwable;

/**
 * Thrown when XML parsing or XML file loading fails.
 */
class XmlParseException extends XaoException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        string $errorCode = 'XML_PARSE_ERROR',
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $context, $code, $previous);
    }
}
