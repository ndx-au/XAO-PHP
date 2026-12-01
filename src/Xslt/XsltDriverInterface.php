<?php

declare(strict_types=1);

namespace Xao\Xslt;

/**
 * Pluggable XSLT transformation driver contract.
 *
 * Implementations include SaxonHttpDriver (loopback XSLT 3.0 sidecar),
 * ClientSideXslDriver (zero-infra browser PI fallback), and future native
 * PHC extensions (e.g., xee-xslt).
 */
interface XsltDriverInterface
{
    /**
     * Transform an XML payload using the specified stylesheet and parameters.
     *
     * @param string               $xml            UTF-8 XML document string.
     * @param string               $stylesheetPath Relative stylesheet path (validated by Transformer).
     * @param array<string, mixed> $params         Top-level stylesheet parameters.
     */
    public function transform(string $xml, string $stylesheetPath, array $params = []): string;
}
