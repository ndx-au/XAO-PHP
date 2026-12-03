# Xao API Reference

Concise API reference for **Xao** (XML Application Objects, pronounced "Zow"), the modern PHP 8 / PHC-native **`Xao\`** framework (`src/`). All classes use `declare(strict_types=1);`, zero Composer runtime dependencies, and pass full `phc check` + PHP 8.4 parity tests.

Autoloading is provided by [src/autoload.php](../../src/autoload.php) (compatible with `phc serve` `[worker] bootstrap = "src/autoload.php"`).

---

## Core XML & Application Classes (`Xao\`)

### `Xao\XaoRoot`
Source: [src/XaoRoot.php](../../src/XaoRoot.php)

Base class providing structured, inspectable error tracking without silent failures.

- `addError(string $message, string $errorCode = 'XAO_ERROR', array $context = []): void`
- `addException(XaoException $exception): void`
- `hasErrors(): bool`
- `getErrors(): array`
- `getLastError(): ?array`
- `clearErrors(): void`
- `throwError(string $message, string $errorCode = 'XAO_ERROR', array $context = []): void`

### `Xao\DomDoc` (extends `XaoRoot`)
Source: [src/DomDoc.php](../../src/DomDoc.php)

Core XML Application Object backed by `DOMDocument` and `DOMXPath` with deterministic PHC + PHP 8.4 parity.

- `__construct(string|DOMDocument $root = 'root', string $version = '1.0', string $encoding = 'UTF-8')`
- `getDocument(): DOMDocument`
- `getRoot(): DOMNode`
- `toXml(bool $formatOutput = false): string` / `xmlGetDoc(bool $formatOutput = false): string`
- `ndAppendToNode(DOMNode $target, string $name, ?string $value = null, array $attributes = []): DOMElement`
- `ndAppendToRoot(string $name, ?string $value = null, array $attributes = []): DOMElement`
- `ndConsumeNode(DOMNode $node, ?DOMNode $target = null): DOMNode`
- `ndConsumeDoc(DomDoc $source, ?DOMNode $target = null): DOMElement`
- `ndConsumeXml(string $xml, ?DOMNode $target = null): DOMElement`
- `ndConsumeFile(string $filePath, ?DOMNode $target = null, ?string $baseDir = null): DOMElement`
- `xpath(): DOMXPath`
- `arrGetByXpath(string $query, ?DOMNode $contextNode = null): array`
- `ndGetOneByXpath(string $query, ?DOMNode $contextNode = null): ?DOMNode`
- `ndAppendError(string $message, string $errorCode = 'XAO_ERROR', array $context = [], ?DOMNode $target = null): DOMElement`
- `ndAppendException(XaoException $exception, ?DOMNode $target = null): DOMElement`
- `static parseXmlToDomDocument(string $xml): DOMDocument` — rejects empty XML, `<!DOCTYPE` / `<!ENTITY` (XXE protection), and malformed input with `XmlParseException`.
- `static resolveSafeFilePath(string $filePath, ?string $baseDir = null): string` — enforces `realpath()` containment inside `$baseDir`.

### `Xao\DomFactory`
Source: [src/DomFactory.php](../../src/DomFactory.php)

Safe factory methods for constructing `DomDoc` instances.

- `static fromXml(string $xml): DomDoc`
- `static fromFile(string $filePath, ?string $baseDir = null): DomDoc`
- `static fromRoot(string $rootTag, string $version = '1.0', string $encoding = 'UTF-8'): DomDoc`

### `Xao\DbToXml` (extends `XaoRoot`)
Source: [src/DbToXml.php](../../src/DbToXml.php)

Serializes `PDO` queries, `PDOStatement` objects, and PHP iterables into structured `DomDoc` XML trees.

- `fromQuery(PDO $pdo, string $sql, array $params = [], string $rootTag = 'result', string $rowTag = 'row'): DomDoc`
- `fromStatement(PDOStatement $statement, string $rootTag = 'result', string $rowTag = 'row'): DomDoc`
- `fromIterable(iterable $rows, string $rootTag = 'result', string $rowTag = 'row'): DomDoc`

### `Xao\AppDoc`
Source: [src/AppDoc.php](../../src/AppDoc.php)

Stateless, worker-mode-safe front controller for XML conglomeration and XSLT 3.0 rendering.

- `__construct(Transformer $transformer, bool $debug = false)`
- `isDebugEnabled(): bool`
- `registerRoute(string $path, callable $handler, ?string $stylesheet = null): void`
- `handle(string $rawPath, array $query = []): Response` — routes requests, gates `?xao:XML=1` / `?xao:Text=1` behind `$debug === true`, and returns an immutable `Xao\Http\Response`.

### `Xao\Runtime`
Source: [src/Runtime.php](../../src/Runtime.php)

- `VERSION` (`'1.0.0-dev'`, targeting `v1.0.0`)
- `NAME` (`'Xao'`)
- `static health(): array` — returns runtime health metadata (`framework`, `version`, `status`).

---

## XSLT 3.0 Layer (`Xao\Xslt\`) & PHC Extensions

Default PHC builds include `xsl3` (`XSLTProcessor` via `xee-xslt`/`xot`) and `markdown-xml` (`phc_markdown_to_xml()`, `phc_markdown_to_dom()`, CommonMark XML 1.0 via `comrak`). See [PHC Extensions Manual](../../../PHC/docs/manual/04-extensions.md).

### `Xao\Xslt\XsltDriverInterface`
Source: [src/Xslt/XsltDriverInterface.php](../../src/Xslt/XsltDriverInterface.php)

Minimal swappable contract decoupling Xao from the XSLT 3.0 engine:

```php
interface XsltDriverInterface
{
    public function transform(string $xml, string $stylesheetPath, array $params = []): string;
}
```

### `Xao\Xslt\Transformer`
Source: [src/Xslt/Transformer.php](../../src/Xslt/Transformer.php)

Enforces stylesheet-root `realpath()` containment and delegates transformation to the configured driver.

- `__construct(XsltDriverInterface $driver, string $stylesheetRoot)`
- `static createDefault(string $stylesheetRoot, ?string $sidecarUrl = null, ?string $forcedDriver = null): self` — auto-selects the driver in order: explicit override (`$forcedDriver` or `XAO_XSLT_DRIVER`: `'native'` | `'saxon'` | `'client'`), `PhcNativeXsltDriver` when `extension_loaded('xsl')` is true, `SaxonHttpDriver` when `$sidecarUrl` is provided, or `ClientSideXslDriver` fallback.
- `getDriver(): XsltDriverInterface`
- `getStylesheetRoot(): string`
- `resolveStylesheet(string $stylesheetPath): string`
- `transform(DomDoc|string $source, string $stylesheetPath, array $params = []): string`

### `Xao\Xslt\PhcNativeXsltDriver` (implements `XsltDriverInterface`)
Source: [src/Xslt/PhcNativeXsltDriver.php](../../src/Xslt/PhcNativeXsltDriver.php)

Primary in-process, zero-sidecar driver backed by PHC's default-on `xsl3` extension (`XSLTProcessor`, pure-Rust `xee-xslt`/`xot`) or PHP's `ext-xsl`. Enforces `realpath()` stylesheet-root containment, rejects `<!DOCTYPE`/`<!ENTITY`, binds scalar `xsl:param` values, and wraps errors in `XsltTransformException`.

- `__construct(string $stylesheetRoot)`
- `static isAvailable(): bool`
- `getStylesheetRoot(): string`
- `resolveStylesheet(string $stylesheetPath): string`
- `transform(string $xml, string $stylesheetPath, array $params = []): string`

### `Xao\Xslt\SaxonHttpDriver` (implements `XsltDriverInterface`)
Source: [src/Xslt/SaxonHttpDriver.php](../../src/Xslt/SaxonHttpDriver.php)

HTTP driver for distributed/topological XSLT 3.0 strategies or a local loopback sidecar ([tools/xslt-sidecar/server.py](../../tools/xslt-sidecar/server.py)) over PHC-native `curl_exec()` (requires `sandbox.allow_network = true` in `phc.toml`).

- `__construct(string $endpointUrl = 'http://127.0.0.1:8090/transform', int $timeoutSeconds = 5)`
- `getEndpointUrl(): string`
- `transform(string $xml, string $stylesheetPath, array $params = []): string`

### `Xao\Xslt\ClientSideXslDriver` (implements `XsltDriverInterface`)
Source: [src/Xslt/ClientSideXslDriver.php](../../src/Xslt/ClientSideXslDriver.php)

Zero-infra fallback that injects a `<?xml-stylesheet type="text/xsl" href="..."?>` processing instruction.

- `__construct(string $hrefPrefix = '')`
- `transform(string $xml, string $stylesheetPath, array $params = []): string`

---

## HTTP & Exceptions (`Xao\Http\`, `Xao\Exceptions\`)

### `Xao\Http\Response`
Source: [src/Http/Response.php](../../src/Http/Response.php)

Immutable HTTP response value object.

- `__construct(int $status, string $contentType, string $body, array $headers = [])`
- `getStatus(): int`
- `getContentType(): string`
- `getBody(): string`
- `getHeaders(): array`
- `emit(): void`

### Exceptions (`src/Exceptions/`)

All exceptions extend `Xao\Exceptions\XaoException` (which extends `RuntimeException` and exposes `getErrorCode(): string`, `getContext(): array`, and `toErrorArray(): array`):

- `Xao\Exceptions\XaoException` ([src/Exceptions/XaoException.php](../../src/Exceptions/XaoException.php))
- `Xao\Exceptions\DomDocException` ([src/Exceptions/DomDocException.php](../../src/Exceptions/DomDocException.php))
- `Xao\Exceptions\XmlParseException` ([src/Exceptions/XmlParseException.php](../../src/Exceptions/XmlParseException.php))
- `Xao\Exceptions\DbToXmlException` ([src/Exceptions/DbToXmlException.php](../../src/Exceptions/DbToXmlException.php))
- `Xao\Exceptions\TransformException` ([src/Exceptions/TransformException.php](../../src/Exceptions/TransformException.php)) — adds `getHttpStatus(): int`
- `Xao\Exceptions\XsltTransformException` ([src/Exceptions/XsltTransformException.php](../../src/Exceptions/XsltTransformException.php)) — extends `TransformException` for native/driver XSLT errors
- `Xao\Exceptions\InvalidSlugException` ([src/Exceptions/InvalidSlugException.php](../../src/Exceptions/InvalidSlugException.php)) — adds `getHttpStatus(): int`

---

## Reference Application (`Xao\App\`) & Entrypoint

The PHC reference application is served from [public/index.php](../../public/index.php) via [phc.toml](../../phc.toml) (`phc serve phc.toml` in `isolate` or `worker` mode) and composed from:

- `Xao\App\ReferenceApp` ([src/App/ReferenceApp.php](../../src/App/ReferenceApp.php)) — stateless route dispatcher (`GET /`, `GET /item/{slug}`, `POST /item/{slug}/note`, `GET /health`, `GET /xml`).
- `Xao\App\CatalogRepository` ([src/App/CatalogRepository.php](../../src/App/CatalogRepository.php)) — SQLite `PDO` data layer returning `DomDoc` trees via `DbToXml` (`open()`, `initializeSchema()`, `seedIfEmpty()`, `listItems()`, `getItemBySlug()`, `addNote()`).
- `Xao\App\SlugValidator` ([src/App/SlugValidator.php](../../src/App/SlugValidator.php)) — strict allowlist slug validation (`validate(string $slug): string`).
- `Xao\App\SessionManager` ([src/App/SessionManager.php](../../src/App/SessionManager.php)) — PHC-compatible session lifecycle (`start()`, `close()`).
- `Xao\App\CsrfGuard` ([src/App/CsrfGuard.php](../../src/App/CsrfGuard.php)) — per-session CSRF token generation and constant-time verification (`token(array &$session): string`, `verify(array $session, ?string $submittedToken): bool`).

### Minimal Usage Example

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Xslt\Transformer;

$doc = new DomDoc('catalog');
$doc->ndAppendToRoot('item', 'Xao', ['slug' => 'xao']);

$transformer = Transformer::createDefault(__DIR__ . '/stylesheets');
echo $transformer->transform($doc, 'catalog.xsl');
```
