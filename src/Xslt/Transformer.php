<?php

declare(strict_types=1);

namespace Xao\Xslt;

use Xao\DomDoc;
use Xao\Exceptions\TransformException;

/**
 * Facade for XSLT transformation with strict realpath() stylesheet-root containment.
 */
class Transformer
{
    private XsltDriverInterface $driver;
    private string $stylesheetRoot;

    public function __construct(XsltDriverInterface $driver, string $stylesheetRoot)
    {
        $realRoot = realpath($stylesheetRoot);
        if ($realRoot === false || !is_dir($realRoot)) {
            throw new TransformException(
                'Configured stylesheet root does not exist or is not a directory.',
                'XSLT_INVALID_ROOT',
                500,
                ['stylesheetRoot' => $stylesheetRoot]
            );
        }

        $this->driver = $driver;
        $this->stylesheetRoot = rtrim($realRoot, DIRECTORY_SEPARATOR);
    }

    /**
     * Auto-select the best available XSLT driver:
     * 1. Explicit override ($forcedDriver or XAO_XSLT_DRIVER: 'native'|'saxon'|'client')
     * 2. PhcNativeXsltDriver (in-process, zero-sidecar) when extension_loaded('xsl') is true
     * 3. SaxonHttpDriver when a sidecar URL is provided
     * 4. ClientSideXslDriver fallback
     */
    public static function createDefault(
        string $stylesheetRoot,
        ?string $sidecarUrl = null,
        ?string $forcedDriver = null
    ): self {
        $mode = $forcedDriver !== null ? strtolower(trim($forcedDriver)) : '';
        if ($mode === '') {
            $envDriver = getenv('XAO_XSLT_DRIVER');
            if (is_string($envDriver) && trim($envDriver) !== '') {
                $mode = strtolower(trim($envDriver));
            }
        }

        if ($mode === 'native') {
            $driver = new PhcNativeXsltDriver($stylesheetRoot);
        } elseif ($mode === 'saxon') {
            $url = ($sidecarUrl !== null && $sidecarUrl !== '') ? $sidecarUrl : 'http://127.0.0.1:8090/transform';
            $driver = new SaxonHttpDriver($url, 2, 5);
        } elseif ($mode === 'client') {
            $driver = new ClientSideXslDriver();
        } elseif (PhcNativeXsltDriver::isAvailable()) {
            $driver = new PhcNativeXsltDriver($stylesheetRoot);
        } elseif ($sidecarUrl !== null && $sidecarUrl !== '') {
            $driver = new SaxonHttpDriver($sidecarUrl, 2, 5);
        } else {
            $driver = new ClientSideXslDriver();
        }

        return new self($driver, $stylesheetRoot);
    }

    public function getDriver(): XsltDriverInterface
    {
        return $this->driver;
    }

    public function getStylesheetRoot(): string
    {
        return $this->stylesheetRoot;
    }

    /**
     * Resolve a requested stylesheet path and enforce strict containment under stylesheetRoot.
     * Returns the canonical absolute path on disk.
     */
    public function resolveStylesheet(string $stylesheetPath): string
    {
        if ($stylesheetPath === '' || str_contains($stylesheetPath, "\0")) {
            throw new TransformException(
                'Invalid stylesheet path.',
                'XSLT_INVALID_PATH',
                400
            );
        }

        if (str_contains($stylesheetPath, '\\')) {
            throw new TransformException(
                'Backslashes are not allowed in stylesheet paths.',
                'XSLT_PATH_TRAVERSAL',
                403
            );
        }

        foreach (explode('/', $stylesheetPath) as $segment) {
            if ($segment === '..') {
                throw new TransformException(
                    'Path traversal is not allowed in stylesheet paths.',
                    'XSLT_PATH_TRAVERSAL',
                    403,
                    ['stylesheet' => $stylesheetPath]
                );
            }
        }

        if (str_starts_with($stylesheetPath, '/')) {
            throw new TransformException(
                'Absolute stylesheet paths are not allowed.',
                'XSLT_PATH_TRAVERSAL',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        $candidate = $this->stylesheetRoot . DIRECTORY_SEPARATOR . $stylesheetPath;
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved)) {
            throw new TransformException(
                'Stylesheet not found.',
                'XSLT_STYLESHEET_NOT_FOUND',
                404,
                ['stylesheet' => $stylesheetPath]
            );
        }

        $rootPrefix = $this->stylesheetRoot . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $rootPrefix)) {
            throw new TransformException(
                'Stylesheet resolves outside the configured stylesheet root.',
                'XSLT_PATH_TRAVERSAL',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        return $resolved;
    }

    /**
     * Transform a DomDoc or XML string using the configured driver.
     *
     * @param array<string, mixed> $params
     */
    public function transform(DomDoc|string $source, string $stylesheetPath, array $params = []): string
    {
        $resolvedAbs = $this->resolveStylesheet($stylesheetPath);
        $relative = substr($resolvedAbs, strlen($this->stylesheetRoot) + 1);
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);

        $xml = $source instanceof DomDoc ? $source->toXml() : $source;

        return $this->driver->transform($xml, $relative, $params);
    }
}
