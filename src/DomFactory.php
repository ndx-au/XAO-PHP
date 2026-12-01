<?php

declare(strict_types=1);

namespace Xao;

use Xao\Exceptions\XmlParseException;

/**
 * Factory for creating validated Xao\DomDoc instances from XML strings,
 * XML files (with optional realpath base-directory containment), or root element names.
 */
final class DomFactory
{
    /**
     * Create a DomDoc from an XML string.
     * Throws XmlParseException on empty or malformed XML.
     */
    public static function fromXml(string $xml): DomDoc
    {
        $doc = DomDoc::parseXmlToDomDocument($xml);
        return new DomDoc($doc);
    }

    /**
     * Create a DomDoc from an XML file on disk.
     * When $baseDir is provided, enforces realpath() containment inside $baseDir.
     * Throws XmlParseException on missing/unreadable files, path traversal, or malformed XML.
     */
    public static function fromFile(string $filePath, ?string $baseDir = null): DomDoc
    {
        $resolved = DomDoc::resolveSafeFilePath($filePath, $baseDir);
        $contents = file_get_contents($resolved);
        if ($contents === false) {
            throw new XmlParseException(
                'Failed to read XML file: ' . $filePath,
                'XML_FILE_READ_ERROR',
                ['file' => $filePath]
            );
        }

        return self::fromXml($contents);
    }

    /**
     * Create an empty DomDoc initialized with the given root element name.
     */
    public static function fromRoot(string $rootTag, string $version = '1.0', string $encoding = 'UTF-8'): DomDoc
    {
        return new DomDoc($rootTag, $version, $encoding);
    }
}
