<?php

declare(strict_types=1);

namespace Xao\Xslt;

use DOMDocument;
use Throwable;
use Xao\Exceptions\XsltTransformException;
use XSLTProcessor;

/**
 * In-process XSLT 3.0 driver backed by PHC's native XSLTProcessor (--features xsl3, xee-xslt/xot)
 * or standard PHP's ext-xsl XSLTProcessor.
 *
 * Enforces strict realpath() stylesheet-root containment, disables network entity
 * loading, passes scalar xsl:param bindings, and wraps all failures in
 * Xao\Exceptions\XsltTransformException.
 */
class PhcNativeXsltDriver implements XsltDriverInterface
{
    private string $stylesheetRoot;

    public function __construct(string $stylesheetRoot)
    {
        $realRoot = realpath($stylesheetRoot);
        if ($realRoot === false || !is_dir($realRoot)) {
            throw new XsltTransformException(
                'Configured stylesheet root does not exist or is not a directory.',
                'XSLT_INVALID_ROOT',
                500,
                ['stylesheetRoot' => $stylesheetRoot]
            );
        }

        $this->stylesheetRoot = rtrim($realRoot, DIRECTORY_SEPARATOR);
    }

    public static function isAvailable(): bool
    {
        return extension_loaded('xsl') && class_exists('XSLTProcessor');
    }

    public function getStylesheetRoot(): string
    {
        return $this->stylesheetRoot;
    }

    /**
     * Resolve a requested stylesheet path and enforce strict containment under stylesheetRoot.
     */
    public function resolveStylesheet(string $stylesheetPath): string
    {
        if ($stylesheetPath === '' || str_contains($stylesheetPath, "\0")) {
            throw new XsltTransformException(
                'Invalid stylesheet path.',
                'XSLT_INVALID_PATH',
                400
            );
        }

        if (str_contains($stylesheetPath, '\\')) {
            throw new XsltTransformException(
                'Backslashes are not allowed in stylesheet paths.',
                'XSLT_PATH_TRAVERSAL',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        foreach (explode('/', $stylesheetPath) as $segment) {
            if ($segment === '..') {
                throw new XsltTransformException(
                    'Path traversal is not allowed in stylesheet paths.',
                    'XSLT_PATH_TRAVERSAL',
                    403,
                    ['stylesheet' => $stylesheetPath]
                );
            }
        }

        if (str_starts_with($stylesheetPath, '/')) {
            throw new XsltTransformException(
                'Absolute stylesheet paths are not allowed.',
                'XSLT_PATH_TRAVERSAL',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        $candidate = $this->stylesheetRoot . DIRECTORY_SEPARATOR . $stylesheetPath;
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw new XsltTransformException(
                'Stylesheet not found.',
                'XSLT_STYLESHEET_NOT_FOUND',
                404,
                ['stylesheet' => $stylesheetPath]
            );
        }

        $rootPrefix = $this->stylesheetRoot . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $rootPrefix)) {
            throw new XsltTransformException(
                'Stylesheet resolves outside the configured stylesheet root.',
                'XSLT_PATH_TRAVERSAL',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        if (!self::isAvailable()) {
            throw new XsltTransformException(
                'Native XSLTProcessor extension (xsl) is not available.',
                'XSLT_NATIVE_UNAVAILABLE',
                500
            );
        }

        $resolvedStylesheet = $this->resolveStylesheet($stylesheetPath);

        if (trim($xml) === '') {
            throw new XsltTransformException(
                'XML input is empty.',
                'XSLT_XML_PARSE_ERROR',
                400
            );
        }

        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw new XsltTransformException(
                'DOCTYPE and ENTITY declarations are not permitted in XML input.',
                'XSLT_XXE_REJECTED',
                400
            );
        }

        $xslSource = @file_get_contents($resolvedStylesheet);
        if ($xslSource === false || trim($xslSource) === '') {
            throw new XsltTransformException(
                'Failed to read XSLT stylesheet.',
                'XSLT_STYLESHEET_READ_ERROR',
                500,
                ['stylesheet' => $stylesheetPath]
            );
        }

        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xslSource) === 1) {
            throw new XsltTransformException(
                'DOCTYPE and ENTITY declarations are not permitted in XSLT stylesheets.',
                'XSLT_XXE_REJECTED',
                403,
                ['stylesheet' => $stylesheetPath]
            );
        }

        $xmlDoc = self::loadDomDocument($xml, 'XML input', 'XSLT_XML_PARSE_ERROR', 400);
        $xslDoc = self::loadDomDocument($xslSource, 'XSLT stylesheet', 'XSLT_STYLESHEET_PARSE_ERROR', 500, $resolvedStylesheet);

        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $prevCwd = getcwd();

        try {
            @chdir(dirname($resolvedStylesheet));
            $processor = new XSLTProcessor();

            $imported = @$processor->importStylesheet($xslDoc);
            if ($imported === false) {
                $detail = self::collectLibxmlErrorSummary('Failed to import XSLT stylesheet.');
                throw new XsltTransformException(
                    $detail,
                    'XSLT_STYLESHEET_IMPORT_ERROR',
                    500,
                    ['stylesheet' => $stylesheetPath]
                );
            }

            foreach ($params as $name => $value) {
                if (!is_string($name) || $name === '') {
                    throw new XsltTransformException(
                        'XSLT parameter names must be non-empty strings.',
                        'XSLT_INVALID_PARAM',
                        400
                    );
                }

                if ($value === null) {
                    $strVal = '';
                } elseif (is_bool($value)) {
                    $strVal = $value ? 'true' : 'false';
                } elseif (is_scalar($value)) {
                    $strVal = (string) $value;
                } else {
                    throw new XsltTransformException(
                        'XSLT parameter value must be scalar or null.',
                        'XSLT_INVALID_PARAM',
                        400,
                        ['param' => $name]
                    );
                }

                $processor->setParameter('', $name, $strVal);
            }

            $result = @$processor->transformToXml($xmlDoc);
            if ($result === false || $result === null) {
                $detail = self::collectLibxmlErrorSummary('Native XSLT transformation failed.');
                throw new XsltTransformException(
                    $detail,
                    'XSLT_TRANSFORM_FAILED',
                    500,
                    ['stylesheet' => $stylesheetPath]
                );
            }

            return (string) $result;
        } catch (XsltTransformException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new XsltTransformException(
                'Native XSLT transformation failed: ' . $e->getMessage(),
                'XSLT_TRANSFORM_FAILED',
                500,
                ['stylesheet' => $stylesheetPath],
                0,
                $e
            );
        } finally {
            if (is_string($prevCwd) && $prevCwd !== '') {
                @chdir($prevCwd);
            }
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    private static function loadDomDocument(
        string $source,
        string $label,
        string $errorCode,
        int $httpStatus,
        ?string $documentUri = null
    ): DOMDocument {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;

        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $options = defined('LIBXML_NONET') ? (int) constant('LIBXML_NONET') : 0;
        $loaded = @$doc->loadXML($source, $options);
        $detail = self::collectLibxmlErrorSummary('Malformed ' . $label . '.');
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if ($loaded === false) {
            throw new XsltTransformException(
                'Failed to parse ' . $label . ': ' . $detail,
                $errorCode,
                $httpStatus
            );
        }

        if ($documentUri !== null) {
            $doc->documentURI = $documentUri;
        }

        return $doc;
    }

    private static function collectLibxmlErrorSummary(string $fallback): string
    {
        $errors = libxml_get_errors();
        if (count($errors) === 0) {
            return $fallback;
        }
        $messages = [];
        foreach ($errors as $err) {
            $msg = trim($err->message);
            if ($msg !== '') {
                $messages[] = $msg;
            }
        }
        return count($messages) > 0 ? implode('; ', $messages) : $fallback;
    }
}
