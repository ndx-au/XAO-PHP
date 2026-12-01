<?php

declare(strict_types=1);

namespace Xao;

use Xao\Exceptions\XaoException;

/**
 * Base class for XAO-PHP framework components.
 * Provides typed error collection and structured error reporting without
 * any Composer or legacy PHP 4 dependencies.
 */
class XaoRoot
{
    /**
     * @var array<int, array{code: string, message: string, context: array<string, mixed>}>
     */
    protected array $errors = [];

    /**
     * Record a structured error on this instance.
     *
     * @param array<string, mixed> $context
     */
    public function addError(string $message, string $errorCode = 'XAO_ERROR', array $context = []): void
    {
        $this->errors[] = [
            'code' => $errorCode,
            'message' => $message,
            'context' => $context,
        ];
    }

    /**
     * Record a XaoException's structured error payload on this instance.
     */
    public function addException(XaoException $exception): void
    {
        $this->errors[] = $exception->toErrorArray();
    }

    public function hasErrors(): bool
    {
        return count($this->errors) > 0;
    }

    /**
     * @return array<int, array{code: string, message: string, context: array<string, mixed>}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array{code: string, message: string, context: array<string, mixed>}|null
     */
    public function getLastError(): ?array
    {
        if (count($this->errors) === 0) {
            return null;
        }

        return $this->errors[count($this->errors) - 1];
    }

    public function clearErrors(): void
    {
        $this->errors = [];
    }

    /**
     * Record an error and throw a typed XaoException.
     *
     * @param array<string, mixed> $context
     */
    public function throwError(string $message, string $errorCode = 'XAO_ERROR', array $context = []): void
    {
        $this->addError($message, $errorCode, $context);
        throw new XaoException($message, $errorCode, $context);
    }
}
