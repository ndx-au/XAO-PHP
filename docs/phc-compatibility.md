# PHC Compatibility Report

This report documents every runtime behavior, edge case, and workaround discovered while building, testing, and serving **Xao** on the Rust-based **PHC** application server (`phc check`, `phc run`, `phc serve` in both `isolate` and `worker` modes) across phases `P00`–`P05`, compared against PHP 8.4.

It serves two audiences:
- **Xao contributors**, who must keep `src/`, `public/`, and `tests/` 100% compatible with both PHC and PHP 8.4 (`scripts/test.sh` enforces identical stdout/stderr parity).
- **PHC maintainers** (`../PHC/`), who can use these concrete findings to close runtime gaps in `phc-vm`, `phc-ext`, and `phc-serve`.

---

## Summary of Findings

| # | Area | Severity | Primary Xao Reference | Status |
|---|------|----------|---------------------------|--------|
| 1 | Worker-mode closure autoloader | High | [src/autoload.php](../src/autoload.php) | Workaround in place |
| 2 | `DOMDocument` unnamed root & namespace-aware DOM (`xot`) | High | [src/DomDoc.php](../src/DomDoc.php) | Resolved in PHC `P11` (`xot`) |
| 3 | `DOMXPath` queries, `evaluate()`, `registerNamespace()`, predicates (`xee-xpath`) | Medium | [src/DomDoc.php](../src/DomDoc.php) | Resolved in PHC `P11` (`xee-xpath`) |
| 4 | `LIBXML_NONET` constant / XXE hardening | Medium | [src/DomDoc.php](../src/DomDoc.php), [src/DomFactory.php](../src/DomFactory.php) | Defense-in-depth in place |
| 5 | `phc.toml` relative path resolution | Medium | [phc.toml](../phc.toml), [public/index.php](../public/index.php) | Workaround in place |
| 6 | Environment variable allowlist & sandbox defaults | Medium | [phc.toml](../phc.toml), [public/index.php](../public/index.php), [scripts/smoke-serve.sh](../scripts/smoke-serve.sh) | Documented & configured |
| 7 | Native in-process XSLT 3.0 (`XSLTProcessor`, default-on `xsl3`) | High | [src/Xslt/PhcNativeXsltDriver.php](../src/Xslt/PhcNativeXsltDriver.php), [src/Xslt/Transformer.php](../src/Xslt/Transformer.php) | Implemented in PHC `P10` (default build) & Xao `P05` |
| 8 | CommonMark XML 1.0 (`phc_markdown_to_xml()`, default-on `markdown-xml`) | Medium | [ROADMAP.md](../ROADMAP.md) (`P06`), [PHC Extensions Manual](../../PHC/docs/manual/04-extensions.md) | Enabled in PHC default build; Xao `P06` planned |

---

## 1. Worker-Mode Closure Autoloader Behavior

**Files:** [src/autoload.php](../src/autoload.php), [phc.toml](../phc.toml)

### Observed PHC Behavior
In `phc serve` with `mode = "worker"` and `[worker] bootstrap = "src/autoload.php"`, registering an anonymous closure via `spl_autoload_register(static function (string $class): void { ... })` does not reliably persist across consecutive worker requests once the bootstrap frame completes. Subsequent requests in the same worker can fail to autoload classes under `Xao\`.

### Workaround / Mitigation
Register a **named global function** (`xao_autoload`) guarded by `function_exists()` and a sentinel constant (`XAO_AUTOLOADER_REGISTERED`) so repeated `require_once` calls and persistent worker reuse both resolve `Xao\` classes deterministically:

```php
if (!function_exists('xao_autoload')) {
    function xao_autoload(string $class): void
    {
        $prefix = 'Xao\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
}

if (!defined('XAO_AUTOLOADER_REGISTERED')) {
    define('XAO_AUTOLOADER_REGISTERED', true);
    spl_autoload_register('xao_autoload');
}
```

---

## 2. `DOMDocument` Unnamed Root & `loadXML` Root Binding

**Files:** [src/DomDoc.php](../src/DomDoc.php), [src/DomFactory.php](../src/DomFactory.php), [tests/domdoc_test.php](../tests/dom_doc_test.php)

### Observed PHC Behavior
When constructing a `DOMDocument` and calling `$doc->loadXML($xml)` or inspecting `$doc->documentElement` / `$doc->firstChild`:
- PHP 8.4 always binds `$doc->documentElement` to the parsed root `DOMElement` immediately after `loadXML()`.
- Under PHC's `phc-ext` XML implementation, freshly loaded or programmatically constructed documents can differ in how `documentElement` vs `childNodes` / `firstChild` expose the root element, and in-memory mutations followed by `DOMXPath` evaluation can see a stale tree unless synchronized through XML serialization/reload.

### Workaround / Mitigation
1. `DomDoc::getRoot()` and internal root-extraction helpers in [src/DomDoc.php](../src/DomDoc.php) inspect `documentElement` and fall back to scanning `childNodes` for the first `DOMElement` (`XML_ELEMENT_NODE`), ensuring identical root binding on PHC and PHP 8.4.
2. `DomDoc::parseXmlToDomDocument()` validates non-empty XML, rejects DOCTYPE/entity declarations before parsing, and verifies a valid root element exists before returning the `DOMDocument`.
3. `DomDoc::xpath()` creates a `DOMXPath` over a synchronized snapshot of the document so queries reflect all appended/consumed nodes identically on both runtimes.

---

## 3. `DOMXPath` Predicate Subset Limitations

**Files:** [src/DomDoc.php](../src/DomDoc.php), [tests/domdoc_test.php](../tests/dom_doc_test.php)

### Observed PHC Behavior
PHC's `DOMXPath::query()` supports simple descendant queries (such as `//item`), but complex rooted paths (`/root/items/item`) and attribute equality predicates (`//item[@id="42"]` or `/catalog/item[@slug="domdoc"]`) do not match the full libxml2 XPath 1.0 grammar in all cases.

### Workaround / Mitigation
In [src/DomDoc.php](../src/DomDoc.php), `DomDoc::arrGetByXpath()` and `DomDoc::ndGetOneByXpath()` use a two-tier strategy:
1. **Fast path:** Simple `//tag` descendant queries are delegated directly to `DOMXPath::query()`.
2. **Deterministic fallback:** Rooted paths (`/a/b/c`) and attribute equality predicates (`[@attr="val"]`) are evaluated deterministically over the live DOM tree in pure PHP, guaranteeing byte-for-byte parity between `phc run` and `php` 8.4.

---

## 4. `LIBXML_NONET` Constant & XXE Hardening

**Files:** [src/DomDoc.php](../src/DomDoc.php), [src/DomFactory.php](../src/DomFactory.php), [tools/xslt-sidecar/server.py](../tools/xslt-sidecar/server.py)

### Observed PHC Behavior
`LIBXML_NONET` is a standard PHP `libxml` constant used to disable network access during XML parsing (`$doc->loadXML($xml, LIBXML_NONET)`). Because PHC does not link C `libxml2`, `LIBXML_NONET` may be undefined in PHC environments, which causes an undefined constant error if referenced directly.

### Workaround / Mitigation
1. Guard the constant lookup at runtime in [src/DomDoc.php](../src/DomDoc.php):
   ```php
   $options = defined('LIBXML_NONET') ? (int) constant('LIBXML_NONET') : 0;
   $loaded = @$doc->loadXML($xml, $options);
   ```
2. Enforce defense-in-depth XXE protection before `loadXML()` by explicitly rejecting `<!DOCTYPE` and `<!ENTITY` declarations in `DomDoc::parseXmlToDomDocument()` (throwing `Xao\Exceptions\XmlParseException`).
3. In the XSLT 3.0 sidecar ([tools/xslt-sidecar/server.py](../tools/xslt-sidecar/server.py)), DTD/external entity resolution is disabled independently at the SaxonC-HE processor layer.

---

## 5. `phc.toml` Relative Path Resolution

**Files:** [phc.toml](../phc.toml), [public/index.php](../public/index.php), [scripts/smoke-serve.sh](../scripts/smoke-serve.sh)

### Observed PHC Behavior
In `phc.toml`, paths such as `document_root = "public"`, `bootstrap = "src/autoload.php"`, and `sandbox.allowed_roots = ["public", "src", "stylesheets", "data", "tools/xslt-sidecar/fixtures"]` are resolved relative to the configuration file / server working directory. Inside PHP request handlers (`public/index.php`), relying on the process current working directory (`getcwd()`) can diverge between CLI (`phc run`), `phc serve` isolate mode, and `phc serve` worker mode.

### Workaround / Mitigation
- Keep `phc.toml` at the repository root with explicit relative paths for `document_root`, `bootstrap`, and `sandbox.allowed_roots`.
- Inside PHP entrypoints ([public/index.php](../public/index.php)), always anchor default filesystem paths (`stylesheets/`, `data/catalog.sqlite`, `src/autoload.php`) to `dirname(__DIR__)` rather than `getcwd()`.
- Ensure every directory accessed at runtime (including `data/` for SQLite and `stylesheets/` for XSLT files) is listed in `[sandbox] allowed_roots`.

---

## 6. Environment Variable Allowlist & Sandbox Defaults

**Files:** [phc.toml](../phc.toml), [public/index.php](../public/index.php), [scripts/smoke-serve.sh](../scripts/smoke-serve.sh)

### Observed PHC Behavior
`phc serve` runs PHP code inside a deny-by-default sandbox:
- `phc.toml` sets `allow_network = false` by default because Xao's primary XSLT 3.0 driver (`PhcNativeXsltDriver`) runs in-process.
- Outbound network calls (such as `SaxonHttpDriver` over `curl_exec()` to a local or remote HTTP XSLT 3.0 service, or fetching remote feeds/APIs) require `sandbox.allow_network = true`.
- File-backed SQLite databases (`PDO('sqlite:...')`) fail unless `sandbox.allow_file_databases = true` **and** the database directory is included in `sandbox.allowed_roots`.
- Environment variables (`XAO_XSLT_DRIVER`, `XAO_XSLT_SIDECAR_URL`, `XAO_STYLESHEET_ROOT`, `XAO_DB_PATH`, `XAO_DEBUG`) may be filtered or unset in sandboxed server environments unless explicitly propagated or defaulted.

### Workaround / Mitigation
1. Configure explicit sandbox defaults in [phc.toml](../phc.toml) (keeping `allow_network = false` unless using `SaxonHttpDriver` or remote HTTP feeds):
   ```toml
   [sandbox]
   allowed_roots = ["public", "src", "stylesheets", "data", "tools/xslt-sidecar/fixtures"]
   allow_network = false
   allow_file_databases = true
   ```
2. In [public/index.php](../public/index.php), treat every `getenv('XAO_*')` call as optional and fall back to safe, deterministic defaults (`dirname(__DIR__) . '/stylesheets'`, `dirname(__DIR__) . '/data/catalog.sqlite'`, `http://127.0.0.1:8090/transform` when `SaxonHttpDriver` is selected, and `$debug = false` unless `XAO_DEBUG === '1'`).
3. Keep `display_errors = "0"` in `[ini]` so internal paths or stack traces are never leaked in HTTP responses.

---

## 7. Native In-Process XSLT 3.0 (`xsl3`) & CommonMark XML 1.0 (`markdown-xml`)

**Files:** [src/Xslt/PhcNativeXsltDriver.php](../src/Xslt/PhcNativeXsltDriver.php), [src/Xslt/Transformer.php](../src/Xslt/Transformer.php), [public/index.php](../public/index.php), [scripts/smoke-serve.sh](../scripts/smoke-serve.sh), [PHC Extensions Manual](../../PHC/docs/manual/04-extensions.md)

### PHC Default-On Extensions (`xsl3`, `markdown-xml`, `xee-xpath`/`xot`)
Both `xsl3` (`XSLTProcessor`, pure-Rust `xee-xslt`/`xot`) and `markdown-xml` (`phc_markdown_to_xml()` / `phc_markdown_to_dom()`, CommonMark XML 1.0 via `comrak`) are enabled in **PHC's default build** (`default = ["xsl3", "markdown-xml"]`; disabled only when built with `--no-default-features`), alongside upgraded `xee-xpath`/`xot` XML DOM:
- `extension_loaded('xsl')` is `true` by default and `XSLTProcessor` executes XSLT 3.0 stylesheets (`expand-text="yes"`, `xsl:param`, `xsl:mode`) in-process with zero external sidecar and `allow_network = false`.
- `DomDoc` leverages native `createElementNS()`, `getElementsByTagNameNS()`, `importNode()`, `C14N()`, and `DOMXPath::query()` / `evaluate()` / `registerNamespace()` with full PHP 8.4 parity.
- `Transformer::createDefault()` and [public/index.php](../public/index.php) auto-select `PhcNativeXsltDriver` whenever `extension_loaded('xsl')` is true (overrideable via `$forcedDriver` or `XAO_XSLT_DRIVER`), keeping `SaxonHttpDriver` for distributed/topological HTTP XSLT strategies and `ClientSideXslDriver` as fallback.
- `phc_markdown_to_xml()` and `phc_markdown_to_dom()` emit CommonMark XML 1.0 (`http://commonmark.org/xml/1.0`) with safe `unsafe_html = false` defaults, ready for `Xao\MarkdownToXml` aggregation in `P06`.
- [scripts/smoke-serve.sh](../scripts/smoke-serve.sh) runs in zero-sidecar mode (`allow_network = false`) by default when `extension_loaded('xsl')` is true across both `isolate` and `worker` modes, falling back to the local XSLT sidecar only when `XAO_SMOKE_USE_SIDECAR=1` or when `xsl` is unavailable.

---

## Verification & Parity Tooling

- **Static & unit parity:** [scripts/test.sh](../scripts/test.sh) runs `phc check --exclude docs .` followed by every `tests/*_test.php` under both `phc run` and `php` (8.4), failing on any stdout/stderr diff.
- **Live server smoke tests:** [scripts/smoke-serve.sh](../scripts/smoke-serve.sh) boots `phc serve` in both `isolate` and `worker` modes (zero-sidecar with `allow_network = false` by default when `xsl` is loaded, or sidecar fallback when `XAO_SMOKE_USE_SIDECAR=1` / `xsl` unavailable) and verifies HTML, XML, SQLite-backed routes, CSRF-protected POSTs, `/_phc/health`, and worker-isolation invariants.
