<?php

declare(strict_types=1);

namespace Xao\Xslt;

use Xao\Exceptions\TransformException;

/**
 * Zero-infrastructure XSLT driver that injects an <?xml-stylesheet?> processing
 * instruction for client-side browser transformation.
 */
class ClientSideXslDriver implements XsltDriverInterface
{
    private string $hrefPrefix;

    public function __construct(string $hrefPrefix = '')
    {
        $this->hrefPrefix = rtrim($hrefPrefix, '/');
    }

    /**
     * @param array<string, mixed> $params Unused for client-side PI injection.
     */
    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        $href = $this->validateHref($stylesheetPath);
        if ($this->hrefPrefix !== '') {
            $href = $this->hrefPrefix . '/' . ltrim($href, '/');
        }

        $encodedHref = htmlspecialchars($href, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $pi = '<?xml-stylesheet type="text/xsl" href="' . $encodedHref . '"?>';

        $trimmed = ltrim($xml);
        if (str_starts_with($trimmed, '<?xml')) {
            $declEnd = strpos($xml, '?>');
            if ($declEnd !== false) {
                $before = substr($xml, 0, $declEnd + 2);
                $after = substr($xml, $declEnd + 2);
                return $before . "\n" . $pi . $after;
            }
        }

        return $pi . "\n" . $xml;
    }

    private function validateHref(string $href): string
    {
        if ($href === '') {
            throw new TransformException(
                'Stylesheet href must not be empty.',
                'XSLT_INVALID_HREF',
                400
            );
        }

        if (
            str_contains($href, "\0")
            || str_contains($href, '?>')
            || str_contains($href, '\\')
            || preg_match('/[\x00-\x1F\x7F"\'<>]/', $href) === 1
        ) {
            throw new TransformException(
                'Unsafe characters in stylesheet href.',
                'XSLT_UNSAFE_HREF',
                400,
                ['href' => $href]
            );
        }

        $segments = explode('/', $href);
        foreach ($segments as $segment) {
            if ($segment === '..') {
                throw new TransformException(
                    'Path traversal is not allowed in stylesheet href.',
                    'XSLT_PATH_TRAVERSAL',
                    403,
                    ['href' => $href]
                );
            }
        }

        return $href;
    }
}
