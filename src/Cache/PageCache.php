<?php

declare(strict_types=1);

namespace Xao\Cache;

final class PageCache
{
    public function __construct(private string $directory, private int $ttlSeconds, private string $scope = '')
    {
    }

    /** Use an app-private directory and isolate entries by deployed application path. */
    public static function forApp(string $appRoot, int $defaultTtl = 60, ?string $directory = null): self
    {
        $directory ??= getenv('XAO_CACHE_DIR') ?: $appRoot . '/var/cache';
        $ttl = getenv('XAO_CACHE_TTL');
        $scope = realpath($appRoot . '/public/index.php') ?: $appRoot;
        return new self($directory, $ttl === false ? $defaultTtl : (int) $ttl, $scope);
    }

    /** Cache successful string renders. Exceptions propagate without creating an entry. */
    public function remember(string $key, callable $render): string
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $body = $render();
        $this->put($key, $body);
        return $body;
    }

    public function ttlSeconds(): int
    {
        return max(0, $this->ttlSeconds);
    }

    public function get(string $key): ?string
    {
        $entry = $this->getEntry($key);
        return $entry === null ? null : $entry['body'];
    }

    /** @return array{body: string, remainingTtl: int}|null */
    public function getEntry(string $key): ?array
    {
        if ($this->ttlSeconds <= 0) {
            return null;
        }
        $path = $this->path($key);
        clearstatcache(true, $path);
        $written = @filemtime($path);
        if ($written === false || $written <= time() - $this->ttlSeconds) {
            return null;
        }
        $body = @file_get_contents($path);
        $remaining = $this->ttlSeconds - max(0, time() - $written);
        if (!is_string($body) || $remaining <= 0) {
            return null;
        }
        return ['body' => $body, 'remainingTtl' => $remaining];
    }

    public function put(string $key, string $body): void
    {
        if ($this->ttlSeconds <= 0 || !is_writable($this->directory)) {
            return;
        }
        $tmp = @tempnam($this->directory, 'render-');
        if ($tmp === false) {
            return;
        }
        try {
            if (@file_put_contents($tmp, $body) === strlen($body)) {
                @rename($tmp, $this->path($key));
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $this->scope . "\0" . $key) . '.page';
    }
}
