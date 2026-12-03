<?php

declare(strict_types=1);

namespace Xao;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Throwable;
use Xao\Exceptions\DomDocException;
use Xao\Exceptions\XaoException;
use Xao\Exceptions\XmlParseException;

/**
 * Core XML Application Object document backed by PHP 8 DOMDocument and DOMXPath.
 * Provides deterministic UTF-8 serialization, node/document/XML/file consumption,
 * XPath querying, and structured <error> node generation with identical behavior
 * on both PHC and PHP 8.4.
 */
class DomDoc extends XaoRoot
{
    private DOMDocument $doc;
    private DOMNode $ndRoot;

    /** @var list<array{string, callable, array<string, string>}> */
    private array $contentCallbacks = [];

    /**
     * @param string|DOMDocument $root Root element name or an existing DOMDocument.
     */
    public function __construct(string|DOMDocument $root = 'root', string $version = '1.0', string $encoding = 'UTF-8')
    {
        if ($root instanceof DOMDocument) {
            $rootNode = self::extractRootNode($root);
            if ($rootNode === null) {
                throw new DomDocException('Provided DOMDocument has no root element.', 'DOMDOC_EMPTY_DOCUMENT');
            }
            $this->doc = $root;
            $this->ndRoot = $rootNode;
            return;
        }

        $tagName = trim($root);
        if ($tagName === '' || !self::isValidXmlName($tagName)) {
            throw new DomDocException(
                'Invalid root element name: ' . $root,
                'DOMDOC_INVALID_ROOT',
                ['root' => $root]
            );
        }

        $doc = new DOMDocument($version, $encoding);
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;

        try {
            $element = $doc->createElement($tagName);
        } catch (Throwable $e) {
            throw new DomDocException(
                'Invalid root element name: ' . $tagName,
                'DOMDOC_INVALID_ROOT',
                ['root' => $tagName],
                0,
                $e
            );
        }

        $doc->appendChild($element);
        $this->doc = $doc;
        $this->ndRoot = $element;
    }

    public function getDocument(): DOMDocument
    {
        return $this->doc;
    }

    public function getRoot(): DOMNode
    {
        return $this->ndRoot;
    }

    /**
     * Serialize the document to a deterministic UTF-8 XML string.
     */
    public function toXml(bool $formatOutput = false): string
    {
        $body = self::serializeNode($this->ndRoot, $formatOutput, 0);
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" . $body . "\n";
    }

    /**
     * Legacy Xao alias for toXml().
     */
    public function xmlGetDoc(bool $formatOutput = false): string
    {
        return $this->toXml($formatOutput);
    }

    /**
     * Create and append an element with optional text content and attributes to a parent node.
     *
     * @param array<string, string|int|float|bool> $attributes
     */
    public function ndAppendToNode(
        DOMNode $parent,
        string $tagName,
        ?string $text = null,
        array $attributes = []
    ): DOMElement {
        if (!self::isValidXmlName($tagName)) {
            throw new DomDocException(
                'Invalid element name: ' . $tagName,
                'DOMDOC_INVALID_ELEMENT',
                ['tag' => $tagName]
            );
        }

        try {
            $el = $this->doc->createElement($tagName);
        } catch (Throwable $e) {
            throw new DomDocException(
                'Invalid element name: ' . $tagName,
                'DOMDOC_INVALID_ELEMENT',
                ['tag' => $tagName],
                0,
                $e
            );
        }

        foreach ($attributes as $attrName => $attrVal) {
            $val = is_bool($attrVal) ? ($attrVal ? 'true' : 'false') : (string) $attrVal;
            $el->setAttribute((string) $attrName, $val);
        }

        if ($text !== null) {
            $el->appendChild($this->doc->createTextNode($text));
            if ($el->textContent !== $text) {
                $el->textContent = $text;
            }
        }

        $parent->appendChild($el);
        return $el;
    }

    /**
     * Create and append an element directly to the document root.
     *
     * @param array<string, string|int|float|bool> $attributes
     */
    public function ndAppendToRoot(
        string $tagName,
        ?string $text = null,
        array $attributes = []
    ): DOMElement {
        return $this->ndAppendToNode($this->ndRoot, $tagName, $text, $attributes);
    }

    /**
     * Deep-copy and append an arbitrary DOMNode into the target node (default: root).
     */
    public function ndConsumeNode(DOMNode $node, ?DOMNode $target = null): DOMNode
    {
        $dest = $target ?? $this->ndRoot;
        $copied = $this->copyNodeIntoDocument($node);
        $dest->appendChild($copied);
        return $copied;
    }

    /**
     * Deep-copy and append the root element of another DomDoc into the target node (default: root).
     */
    public function ndConsumeDoc(DomDoc $source, ?DOMNode $target = null): DOMElement
    {
        $copied = $this->ndConsumeNode($source->getRoot(), $target);
        if (!$copied instanceof DOMElement) {
            throw new DomDocException('Imported document root is not a DOMElement.', 'DOMDOC_IMPORT_ERROR');
        }
        return $copied;
    }

    /**
     * Parse an XML string safely and append its root element into the target node (default: root).
     */
    public function ndConsumeXml(string $xml, ?DOMNode $target = null): DOMElement
    {
        $parsed = self::parseXmlToDomDocument($xml);
        $source = new self($parsed);
        return $this->ndConsumeDoc($source, $target);
    }

    /**
     * Safely load an XML file (with optional base-directory realpath containment) and consume its root element.
     */
    public function ndConsumeFile(string $filePath, ?DOMNode $target = null, ?string $baseDir = null): DOMElement
    {
        $resolved = self::resolveSafeFilePath($filePath, $baseDir);
        $contents = file_get_contents($resolved);
        if ($contents === false) {
            throw new XmlParseException(
                'Failed to read XML file: ' . $filePath,
                'XML_FILE_READ_ERROR',
                ['file' => $filePath]
            );
        }

        return $this->ndConsumeXml($contents, $target);
    }

    /**
     * Create and append a namespace-aware element using DOMDocument::createElementNS().
     *
     * @param array<string, string|int|float|bool> $attributes
     */
    public function ndAppendToNodeNS(
        DOMNode $parent,
        string $namespaceUri,
        string $qualifiedName,
        ?string $text = null,
        array $attributes = []
    ): DOMElement {
        if (!self::isValidXmlName($qualifiedName)) {
            throw new DomDocException(
                'Invalid qualified element name: ' . $qualifiedName,
                'DOMDOC_INVALID_ELEMENT',
                ['tag' => $qualifiedName, 'namespace' => $namespaceUri]
            );
        }

        try {
            $el = $this->doc->createElementNS($namespaceUri, $qualifiedName);
        } catch (Throwable $e) {
            throw new DomDocException(
                'Failed to create namespaced element: ' . $qualifiedName,
                'DOMDOC_INVALID_ELEMENT',
                ['tag' => $qualifiedName, 'namespace' => $namespaceUri],
                0,
                $e
            );
        }

        if ($text !== null) {
            $el->appendChild($this->doc->createTextNode($text));
        }

        foreach ($attributes as $attrName => $attrValue) {
            if (!self::isValidXmlName((string) $attrName)) {
                throw new DomDocException(
                    'Invalid attribute name: ' . (string) $attrName,
                    'DOMDOC_INVALID_ATTRIBUTE',
                    ['attribute' => (string) $attrName]
                );
            }
            $strVal = is_bool($attrValue) ? ($attrValue ? 'true' : 'false') : (string) $attrValue;
            $el->setAttribute((string) $attrName, $strVal);
        }

        $parent->appendChild($el);
        return $el;
    }

    /**
     * Create and append a namespace-aware element directly to the document root.
     *
     * @param array<string, string|int|float|bool> $attributes
     */
    public function ndAppendToRootNS(
        string $namespaceUri,
        string $qualifiedName,
        ?string $text = null,
        array $attributes = []
    ): DOMElement {
        return $this->ndAppendToNodeNS($this->ndRoot, $namespaceUri, $qualifiedName, $text, $attributes);
    }

    /**
     * Return all elements matching a namespace URI and local name via getElementsByTagNameNS().
     *
     * @return array<int, DOMNode>
     */
    public function arrGetElementsByTagNameNS(string $namespaceUri, string $localName): array
    {
        $synced = self::parseXmlToDomDocument($this->toXml());
        $list = $synced->getElementsByTagNameNS($namespaceUri, $localName);
        $nodes = [];
        for ($i = 0; $i < $list->length; $i++) {
            $item = $list->item($i);
            if ($item !== null) {
                $nodes[] = $item;
            }
        }
        return $nodes;
    }

    /**
     * Import an external DOMNode into this document via DOMDocument::importNode() and append it.
     */
    public function ndImportNode(DOMNode $node, bool $deep = true, ?DOMNode $target = null): DOMNode
    {
        try {
            $imported = $this->doc->importNode($node, $deep);
        } catch (Throwable $e) {
            throw new DomDocException(
                'Failed to import DOMNode: ' . $e->getMessage(),
                'DOMDOC_IMPORT_ERROR',
                [],
                0,
                $e
            );
        }

        if ($imported === false) {
            throw new DomDocException('Failed to import DOMNode.', 'DOMDOC_IMPORT_ERROR');
        }

        $dest = $target ?? $this->ndRoot;
        $dest->appendChild($imported);
        return $imported;
    }

    /** Register a handler for an expanded element name, independent of source prefix. */
    public function onElement(string $localName, callable $handler, string $namespaceUri = ''): void
    {
        if (!self::isValidXmlName($localName) || str_contains($localName, ':')) {
            throw new DomDocException('Expected an XML local name.', 'DOMDOC_INVALID_ELEMENT');
        }
        $namespaces = $namespaceUri === '' ? [] : ['content' => $namespaceUri];
        $selector = $namespaceUri === '' ? '//' . $localName : '//content:' . $localName;
        $this->onXPath($selector, $handler, $namespaces);
    }

    /** @param array<string, string> $namespaces */
    public function onXPath(string $selector, callable $handler, array $namespaces = []): void
    {
        if (trim($selector) === '') {
            throw new DomDocException('XPath query cannot be empty.', 'DOMDOC_XPATH_ERROR');
        }
        $this->contentCallbacks[] = [$selector, $handler, $namespaces];
    }

    /** Run application-registered rules explicitly, snapshotting matches before dispatch. */
    public function processContentCallbacks(): void
    {
        $pending = [];
        foreach ($this->contentCallbacks as [$selector, $handler, $namespaces]) {
            $pending[] = [$handler, $this->contentNodes($selector, $namespaces)];
        }
        foreach ($pending as [$handler, $nodes]) {
            foreach ($nodes as $node) {
                $handler($node);
            }
        }
    }

    /** @return list<DOMNode> */
    private function contentNodes(string $selector, array $namespaces): array
    {
        if (defined('PHC_VERSION') || str_contains(strtolower(PHP_VERSION), 'phc')) {
            return $this->phcContentNodes($selector, $namespaces);
        }

        $xpath = new DOMXPath($this->doc);
        foreach ($namespaces as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }
        $result = @$xpath->evaluate($selector, null, false);
        if (!$result instanceof DOMNodeList) {
            throw new DomDocException('Expected an XPath node selection.', 'DOMDOC_XPATH_ERROR');
        }
        return iterator_to_array($result);
    }

    /** PHC XPath returns copies. Resolve matches against the live aggregate by document order. */
    private function phcContentNodes(string $selector, array $namespaces): array
    {
        $locations = $this->evaluateXpath(
            'string-join(for $n in (' . $selector . ') return '
            . 'if ($n instance of document-node()) then "doc" else '
            . 'let $owner := if ($n instance of element()) then $n else $n/parent::* '
            . 'return concat(count($owner/preceding::* | $owner/ancestor::*), "/", '
            . 'if ($n instance of element()) then "" '
            . 'else if ($n instance of attribute()) then concat("@", name($n)) '
            . 'else string(count($n/preceding-sibling::node()))), "|")',
            null,
            $namespaces
        );
        if (!is_string($locations)) {
            throw new DomDocException('Expected an XPath node selection.', 'DOMDOC_XPATH_ERROR');
        }
        if ($locations === '') {
            return [];
        }

        $elements = [];
        $this->collectContentElements($this->ndRoot, $elements);
        $matches = [];
        foreach (explode('|', $locations) as $location) {
            if ($location === 'doc') {
                $matches[] = $this->doc;
                continue;
            }
            [$position, $part] = explode('/', $location, 2);
            $node = $elements[(int) $position] ?? null;
            if (!$node instanceof DOMNode) {
                throw new DomDocException('Cannot resolve XPath owner.', 'DOMDOC_XPATH_ERROR');
            }
            if (str_starts_with($part, '@')) {
                $node = $node->attributes->getNamedItem(substr($part, 1));
            } elseif ($part !== '') {
                // PHC can store leaf text on the element without a DOMText child.
                $node = $part === '0' && $node->childNodes->length === 0
                    ? $this->doc->createTextNode($node->textContent)
                    : $node->childNodes->item((int) $part);
            }
            if (!$node instanceof DOMNode) {
                throw new DomDocException('Cannot resolve XPath match.', 'DOMDOC_XPATH_ERROR');
            }
            $matches[] = $node;
        }
        return $matches;
    }

    /** @param list<DOMNode> $elements */
    private function collectContentElements(DOMNode $node, array &$elements): void
    {
        if ($node->nodeType === 1) {
            $elements[] = $node;
            for ($i = 0; $i < $node->childNodes->length; $i++) {
                $this->collectContentElements($node->childNodes->item($i), $elements);
            }
        }
    }

    /**
     * Canonicalize the document to C14N XML via DOMDocument::C14N().
     */
    public function toCanonicalXml(bool $exclusive = false, bool $withComments = false): string
    {
        $synced = self::parseXmlToDomDocument($this->toXml());
        $c14n = $synced->C14N($exclusive, $withComments);
        if ($c14n === false) {
            throw new DomDocException('Failed to canonicalize document (C14N).', 'DOMDOC_C14N_ERROR');
        }
        return $c14n;
    }

    /**
     * Create a DOMXPath evaluator bound to a synchronized snapshot of this document
     * with optional namespace registrations.
     *
     * @param array<string, string> $namespaces Map of prefix => namespace URI.
     */
    public function xpath(array $namespaces = []): DOMXPath
    {
        $synced = self::parseXmlToDomDocument($this->toXml());
        $xpath = new DOMXPath($synced);
        foreach ($namespaces as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }
        return $xpath;
    }

    /**
     * Evaluate an XPath query and return all matching DOMNode instances as a PHP array.
     * Backed by DOMXPath::query() (PHC xee-xpath / PHP libxml2) with namespace registration
     * and structured DomDocException on invalid XPath expressions.
     *
     * @param array<string, string> $namespaces Map of prefix => namespace URI.
     * @return array<int, DOMNode>
     */
    public function arrGetByXpath(string $query, ?DOMNode $contextNode = null, array $namespaces = []): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            throw new DomDocException('XPath query cannot be empty.', 'DOMDOC_XPATH_ERROR', ['query' => $query]);
        }

        $xpath = $this->xpath($namespaces);
        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $result = $contextNode !== null
                ? @$xpath->query($trimmed, $contextNode)
                : @$xpath->query($trimmed);
        } catch (Throwable $e) {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
            throw new DomDocException(
                'Invalid XPath query: ' . $query,
                'DOMDOC_XPATH_ERROR',
                ['query' => $query],
                0,
                $e
            );
        }

        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if ($result === false || !($result instanceof DOMNodeList)) {
            throw new DomDocException('Invalid XPath query: ' . $query, 'DOMDOC_XPATH_ERROR', ['query' => $query]);
        }

        // For non-namespaced simple rooted paths without functions, return live DOM nodes
        // so textContent preserves exact whitespace around decoded entities identically on PHC & PHP 8.4.
        if (
            $namespaces === []
            && preg_match('/^\/[A-Za-z0-9_.:\/@="\'\[\]-]+$/', $trimmed) === 1
            && !str_contains($trimmed, '//')
        ) {
            $start = $contextNode ?? $this->ndRoot;
            return self::evaluateSimpleXpath($trimmed, $start, $contextNode === null);
        }

        $nodes = [];
        for ($i = 0; $i < $result->length; $i++) {
            $item = $result->item($i);
            if ($item !== null) {
                $nodes[] = $item;
            }
        }
        return $nodes;
    }

    /**
     * Evaluate an XPath expression returning a typed scalar (float, string, bool) or DOMNodeList.
     *
     * @param array<string, string> $namespaces Map of prefix => namespace URI.
     */
    public function evaluateXpath(string $expression, ?DOMNode $contextNode = null, array $namespaces = []): mixed
    {
        $trimmed = trim($expression);
        if ($trimmed === '') {
            throw new DomDocException('XPath expression cannot be empty.', 'DOMDOC_XPATH_ERROR', ['expression' => $expression]);
        }

        $xpath = $this->xpath($namespaces);
        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $result = $contextNode !== null
                ? @$xpath->evaluate($trimmed, $contextNode)
                : @$xpath->evaluate($trimmed);
        } catch (Throwable $e) {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
            throw new DomDocException(
                'Invalid XPath expression: ' . $expression,
                'DOMDOC_XPATH_ERROR',
                ['expression' => $expression],
                0,
                $e
            );
        }

        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if ($result === false && count($errors) > 0) {
            throw new DomDocException('Invalid XPath expression: ' . $expression, 'DOMDOC_XPATH_ERROR', ['expression' => $expression]);
        }

        return $result;
    }

    /**
     * Evaluate an XPath query and return the first matching DOMNode, or null if none match.
     *
     * @param array<string, string> $namespaces Map of prefix => namespace URI.
     */
    public function ndGetOneByXpath(string $query, ?DOMNode $contextNode = null, array $namespaces = []): ?DOMNode
    {
        $nodes = $this->arrGetByXpath($query, $contextNode, $namespaces);
        return $nodes[0] ?? null;
    }

    /**
     * Append a structured <error> node to the document and record the error on XaoRoot.
     *
     * @param array<string, mixed> $context
     */
    public function ndAppendError(
        string $message,
        string $errorCode = 'DOMDOC_ERROR',
        array $context = [],
        ?DOMNode $target = null
    ): DOMElement {
        $this->addError($message, $errorCode, $context);

        $dest = $target ?? $this->ndRoot;
        $errNode = $this->ndAppendToNode($dest, 'error', null, ['code' => $errorCode]);
        $this->ndAppendToNode($errNode, 'message', $message);

        if (count($context) > 0) {
            $ctxNode = $this->ndAppendToNode($errNode, 'context');
            foreach ($context as $key => $value) {
                $strVal = is_scalar($value) || $value === null
                    ? (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value)
                    : json_encode($value);
                $this->ndAppendToNode(
                    $ctxNode,
                    'item',
                    $strVal === false ? '' : $strVal,
                    ['key' => (string) $key]
                );
            }
        }

        return $errNode;
    }

    /**
     * Append a XaoException as a structured <error> node.
     */
    public function ndAppendException(XaoException $exception, ?DOMNode $target = null): DOMElement
    {
        $data = $exception->toErrorArray();
        return $this->ndAppendError($data['message'], $data['code'], $data['context'], $target);
    }

    /**
     * Safely parse an XML string into a DOMDocument.
     * Disables network entity loading and captures parse failures as XmlParseException.
     */
    public static function parseXmlToDomDocument(string $xml): DOMDocument
    {
        if (trim($xml) === '') {
            throw new XmlParseException('XML input is empty.', 'XML_EMPTY_INPUT');
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;

        $prevUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $options = defined('LIBXML_NONET') ? (int) constant('LIBXML_NONET') : 0;
        $loaded = @$doc->loadXML($xml, $options);
        $libxmlErrors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $rootNode = $loaded ? self::extractRootNode($doc) : null;
        if ($loaded === false || $rootNode === null) {
            $messages = [];
            foreach ($libxmlErrors as $err) {
                $messages[] = trim($err->message);
            }
            $detail = count($messages) > 0 ? implode('; ', $messages) : 'Malformed XML input.';
            throw new XmlParseException(
                'Failed to parse XML: ' . $detail,
                'XML_PARSE_ERROR',
                ['error_count' => count($libxmlErrors)]
            );
        }

        return $doc;
    }

    /**
     * Resolve a file path and enforce optional base-directory containment via realpath().
     */
    public static function resolveSafeFilePath(string $filePath, ?string $baseDir = null): string
    {
        if (trim($filePath) === '') {
            throw new XmlParseException('XML file path cannot be empty.', 'XML_FILE_NOT_FOUND');
        }

        $resolved = realpath($filePath);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw new XmlParseException(
                'XML file not found or unreadable: ' . $filePath,
                'XML_FILE_NOT_FOUND',
                ['file' => $filePath]
            );
        }

        if ($baseDir !== null) {
            $resolvedBase = realpath($baseDir);
            if ($resolvedBase === false || !is_dir($resolvedBase)) {
                throw new XmlParseException(
                    'Invalid base directory: ' . $baseDir,
                    'XML_BASE_DIR_INVALID',
                    ['base_dir' => $baseDir]
                );
            }

            $prefix = rtrim($resolvedBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($resolved, $prefix)) {
                throw new XmlParseException(
                    'XML file path escapes allowed base directory.',
                    'XML_PATH_TRAVERSAL',
                    ['file' => $filePath]
                );
            }
        }

        return $resolved;
    }

    /**
     * Extract the root element node from a DOMDocument across both PHP 8.4 and PHC.
     */
    private static function extractRootNode(DOMDocument $doc): ?DOMNode
    {
        if (isset($doc->documentElement) && $doc->documentElement !== null) {
            return $doc->documentElement;
        }
        if (isset($doc->nodeName) && $doc->nodeName !== '' && $doc->nodeName !== '#document') {
            return $doc;
        }
        return null;
    }

    private static function isValidXmlName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]*$/', $name) === 1;
    }

    private function copyNodeIntoDocument(DOMNode $source): DOMNode
    {
        $nodeName = $source->nodeName;
        if ($nodeName === '#text') {
            return $this->doc->createTextNode($source->nodeValue ?? '');
        }

        $el = $this->doc->createElement($nodeName);
        if (isset($source->attributes) && $source->attributes !== null) {
            for ($i = 0; $i < $source->attributes->length; $i++) {
                $attr = $source->attributes->item($i);
                if ($attr !== null) {
                    $el->setAttribute($attr->nodeName, $attr->nodeValue ?? '');
                }
            }
        }

        if (isset($source->childNodes) && $source->childNodes !== null) {
            for ($i = 0; $i < $source->childNodes->length; $i++) {
                $child = $source->childNodes->item($i);
                if ($child !== null) {
                    $el->appendChild($this->copyNodeIntoDocument($child));
                }
            }
        }
        if (isset($source->textContent) && $source->textContent !== '' && $el->textContent !== $source->textContent) {
            $el->textContent = $source->textContent;
        }

        return $el;
    }

    private static function serializeNode(DOMNode $node, bool $formatOutput, int $depth): string
    {
        $nodeName = $node->nodeName;
        if ($nodeName === '#text') {
            return self::escapeXmlText($node->nodeValue ?? '');
        }

        $indent = $formatOutput ? str_repeat('  ', $depth) : '';
        $attrs = '';
        $nsUri = $node->namespaceURI ?? null;
        if (is_string($nsUri) && $nsUri !== '') {
            $prefix = $node->prefix ?? '';
            $xmlnsAttr = ($prefix !== '') ? ('xmlns:' . $prefix) : 'xmlns';
            $hasXmlns = false;
            if (isset($node->attributes) && $node->attributes !== null) {
                for ($i = 0; $i < $node->attributes->length; $i++) {
                    $attr = $node->attributes->item($i);
                    if ($attr !== null && $attr->nodeName === $xmlnsAttr) {
                        $hasXmlns = true;
                        break;
                    }
                }
            }
            if (!$hasXmlns) {
                $attrs .= ' ' . $xmlnsAttr . '="' . self::escapeXmlAttr($nsUri) . '"';
            }
        }
        if (isset($node->attributes) && $node->attributes !== null) {
            for ($i = 0; $i < $node->attributes->length; $i++) {
                $attr = $node->attributes->item($i);
                if ($attr !== null) {
                    $attrs .= ' ' . $attr->nodeName . '="' . self::escapeXmlAttr($attr->nodeValue ?? '') . '"';
                }
            }
        }

        $children = [];
        if (isset($node->childNodes) && $node->childNodes !== null) {
            for ($i = 0; $i < $node->childNodes->length; $i++) {
                $child = $node->childNodes->item($i);
                if ($child !== null) {
                    $children[] = $child;
                }
            }
        }

        if (count($children) === 0) {
            if (isset($node->textContent) && $node->textContent !== '') {
                return $indent . '<' . $nodeName . $attrs . '>' . self::escapeXmlText($node->textContent) . '</' . $nodeName . '>';
            }
            return $indent . '<' . $nodeName . $attrs . '/>';
        }

        $hasElementChild = false;
        foreach ($children as $child) {
            if ($child->nodeName !== '#text') {
                $hasElementChild = true;
                break;
            }
        }

        if (!$formatOutput || !$hasElementChild) {
            $inner = '';
            foreach ($children as $child) {
                $inner .= self::serializeNode($child, false, $depth + 1);
            }
            return $indent . '<' . $nodeName . $attrs . '>' . $inner . '</' . $nodeName . '>';
        }

        $inner = "\n";
        foreach ($children as $child) {
            $inner .= self::serializeNode($child, true, $depth + 1) . "\n";
        }
        return $indent . '<' . $nodeName . $attrs . '>' . $inner . $indent . '</' . $nodeName . '>';
    }

    private static function escapeXmlText(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    private static function escapeXmlAttr(string $text): string
    {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $text);
    }

    /**
     * Evaluate a rooted or relative XPath expression with optional [@attr="val"] predicates.
     *
     * @return array<int, DOMNode>
     */
    private static function evaluateSimpleXpath(string $expr, DOMNode $root, bool $isDocumentRoot): array
    {
        $isDescendantStart = str_starts_with($expr, '//');
        $isRooted = !$isDescendantStart && str_starts_with($expr, '/');
        $path = ltrim($expr, '/');
        if ($path === '') {
            return [$root];
        }

        $segments = explode('/', $path);
        $current = [];

        if ($isRooted && $isDocumentRoot) {
            $first = array_shift($segments);
            if ($first !== null && self::nodeMatchesSegment($root, $first)) {
                $current = [$root];
            } else {
                return [];
            }
        } elseif ($isDescendantStart) {
            $first = array_shift($segments);
            if ($first !== null) {
                self::collectMatchingDescendants($root, $first, $current, true);
            }
        } else {
            $current = [$root];
        }

        foreach ($segments as $segment) {
            $next = [];
            foreach ($current as $node) {
                if (isset($node->childNodes) && $node->childNodes !== null) {
                    for ($i = 0; $i < $node->childNodes->length; $i++) {
                        $child = $node->childNodes->item($i);
                        if ($child !== null && $child->nodeName !== '#text' && self::nodeMatchesSegment($child, $segment)) {
                            $next[] = $child;
                        }
                    }
                }
            }
            $current = $next;
            if (count($current) === 0) {
                break;
            }
        }

        return $current;
    }

    /**
     * @param array<int, DOMNode> $out
     */
    private static function collectMatchingDescendants(DOMNode $node, string $segment, array &$out, bool $includeSelf): void
    {
        if ($includeSelf && $node->nodeName !== '#text' && self::nodeMatchesSegment($node, $segment)) {
            $out[] = $node;
        }
        if (isset($node->childNodes) && $node->childNodes !== null) {
            for ($i = 0; $i < $node->childNodes->length; $i++) {
                $child = $node->childNodes->item($i);
                if ($child !== null && $child->nodeName !== '#text') {
                    self::collectMatchingDescendants($child, $segment, $out, true);
                }
            }
        }
    }

    private static function nodeMatchesSegment(DOMNode $node, string $segment): bool
    {
        $tag = $segment;
        $attrName = null;
        $attrVal = null;

        if (preg_match('/^([^\[]+)\[@([A-Za-z_][A-Za-z0-9_.:-]*)=(["\'])(.*)\3\]$/', $segment, $m) === 1) {
            $tag = $m[1];
            $attrName = $m[2];
            $attrVal = $m[4];
        }

        if ($tag !== '*' && $node->nodeName !== $tag) {
            return false;
        }

        if ($attrName !== null) {
            if (!isset($node->attributes) || $node->attributes === null) {
                return false;
            }
            $matched = false;
            for ($i = 0; $i < $node->attributes->length; $i++) {
                $attr = $node->attributes->item($i);
                if ($attr !== null && $attr->nodeName === $attrName && ($attr->nodeValue ?? '') === $attrVal) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        return true;
    }
}
