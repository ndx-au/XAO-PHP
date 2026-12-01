<?php

declare(strict_types=1);

namespace Xao\Http;

/**
 * Immutable HTTP response value object returned by AppDoc::handle().
 */
class Response
{
    private int $status;
    private string $contentType;
    private string $body;

    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        int $status,
        string $contentType,
        string $body,
        array $headers = []
    ) {
        $this->status = $status;
        $this->contentType = $contentType;
        $this->body = $body;
        $this->headers = $headers;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function emit(): void
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: ' . $this->contentType);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}
