<?php

declare(strict_types=1);

namespace Xao\Exceptions;

use Throwable;

/**
 * Thrown when DbToXml fails to execute a query, read a statement, or serialize rows.
 */
class DbToXmlException extends XaoException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        string $errorCode = 'DB_TO_XML_ERROR',
        array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $context, $code, $previous);
    }
}
