# Xao

**Xao** (pronounced "Zow") is **XML Application Objects** for PHP — a zero-dependency, XML/XSLT 3.0 web application framework for content-centric applications, engineered to run natively on the Rust-based **PHC** application server. The spelling keeps XML in the lead: capital **X**, then lowercase. Homepage: [xao.ndx.au](https://xao.ndx.au) · Source: [ndx-au/Xao](https://github.com/ndx-au/Xao) · Target release: **`v1.0.0`**.

---

## XML Is Not Dead (And Neither Is XSLT)

Markdown has effectively become the defacto for raw text content on IT systems, and modern web stacks routinely spend megabytes of JavaScript, layers of JSON serializers, and fragile string-concatenation templates just to assemble structured content from a few sources and render HTML. But markdown does not have the structural integrity of flexibility of XML in either of it's two flavours - "Well Formed" and "Schema Validated". And so XML will never become obsolete in the near future for text-based content. With the pedigree of SGML and the ubiquity of HTML fused into a formalised machine/human hybrid, It has no peer.

**Xao** takes a different, battle-tested thesis: **for content-centric web applications—publishing platforms, documentation portals, catalogs, knowledge bases, and multi-channel feeds—XML conglomeration plus XSLT 3.0 is still one of the cleanest architectures ever designed. Markdown is part of Xao's context aggregation story with the native support of CommonMark 1.0 in the underlying PHC binary (written in Rust) that Xao's PHP scripts run on**

- **Declarative tree transformation beats imperative templating.** XSLT 3.0 matches patterns against a real document tree rather than interleaving control flow and HTML strings. Templates compose naturally, handle optional or deeply nested structures gracefully, and produce HTML5, Atom/RSS, SVG, or JSON from the exact same data tree without touching PHP.
- **True separation of concerns.** PHP does what it is good at: querying databases, fetching upstream feeds, enforcing access control, and assembling a clean domain document. XSLT 3.0 owns 100% of presentation—no database handles leaking into views, no HTML fragments buried inside controllers.
- **Inspectable, schema-backed contracts.** Because the boundary between application logic and presentation is a well-formed XML document, the entire page state is inspectable, diffable, cacheable, and validatable as a single artifact.
- **XSLT 3.0 is not XSLT 1.0.** Text value templates (`expand-text="yes"`), `xsl:mode`, maps and arrays, higher-order functions, and native JSON support make XSLT 3.0 a concise, expressive functional language for transforming structured content.

---

## The XML Content Aggregation Pattern

Xao is built around a single unifying idea: every request builds an **XML conglomeration document** by aggregating heterogeneous data sources into one structured DOM tree, then transforms that tree into the final representation.

```text
  Relational DB (PDO / DbToXml) ──┐
  Static / File XML Fragments  ───┼──▶  DomDoc / AppDoc  ──▶  XsltDriverInterface (XSLT 3.0)  ──▶  HTML / XML / RSS / JSON
  External Feeds & HTTP APIs   ───┤    (Conglomeration)         • PhcNativeXsltDriver (default, built-in xee-xslt)
  Domain DomDoc Objects        ───┤                             • SaxonHttpDriver (HTTP / distributed)
  Markdown to XML (CommonMark) ───┘                             • ClientSideXslDriver (fallback)
```

### Content Callbacks

Register application handlers on a request's `DomDoc`, import the content, then call `processContentCallbacks()` before transformation. For example, a trail guide can mark every equipment mention with a link to its packing-list entry.

```php
$trail->onElement('gear', static function (DOMElement $gear): void {
    $gear->setAttribute('checklist-ref', 'pack-' . $gear->getAttribute('id'));
}, 'urn:xao:trail');

$trail->ndImportNode($stop->getRoot());
$trail->processContentCallbacks();
```

Use `onXPath($expression, $handler, $namespaces)` for predicates or to select attributes and text. Each pass selects all matches before invoking handlers in registration order. Another explicit pass evaluates the current document again. Application code supplies the selectors and callables. For portable edits, select and modify the owning element. PHC can represent leaf text directly on its element and supplies a text value node for such selections.

### Core Building Blocks

- **`DomDoc` & `DomFactory`** — Strict PHP 8 wrappers around `DOMDocument` and `DOMXPath` for constructing, querying, and composing XML trees (`ndConsumeDoc` / `ndConsumeFile` semantics) with structured, predictable error nodes instead of silent failures.
- **`DbToXml`** — Converts `PDO` / `PDOStatement` result sets and PHP iterables directly into clean, structured XML fragments ready to be grafted into the application document.
- **Markdown (CommonMark XML 1.0)** — First-class content aggregation source via PHC's default-on `markdown-xml` extension (`phc_markdown_to_xml()` / `phc_markdown_to_dom()` powered by `comrak`, with `Xao\MarkdownToXml` and `DomDoc::ndConsumeMarkdown()` planned in `P06`).
- **`AppDoc`** — A stateless, worker-safe front controller that orchestrates routing, aggregates domain `DomDoc` fragments into the page conglomeration, and delegates final rendering to the configured XSLT 3.0 driver.
- **`XsltDriverInterface` & `Transformer::createDefault()`** — A minimal, swappable contract (`transform(string $xml, string $stylesheetPath, array $params = []): string`) that automatically selects `PhcNativeXsltDriver` when `extension_loaded('xsl')` is true, decoupling application code from the underlying XSLT 3.0 engine.

---

## PHC-Native Architecture

Xao is being modernized as a **PHC-native reference application** for the Rust-based [PHC](../PHC/) server runtime:

- **Zero Composer runtime dependencies.** Core framework code (`src/`) uses only PHP 8 standard library primitives implemented natively by PHC (`DOMDocument`, `DOMXPath`, `PDO`, `curl_exec`, sessions) alongside PHC's default-on `xsl3` (`XSLTProcessor` via `xee-xslt`/`xot`), `markdown-xml` (CommonMark XML 1.0 via `comrak`), and upgraded `xee-xpath`/`xot` XML DOM, with a lightweight PSR-4 autoloader (`src/autoload.php`).
- **First-class `phc serve` support.** Designed and verified to run cleanly under both **`isolate`** and **`worker`** modes (`[worker] bootstrap = "src/autoload.php"`) with zero leaked request state and full `phc check` / PHP 8.4 parity.
- **Pluggable XSLT 3.0 without unsafe C `libxslt`.**
  - **Primary (in-process, zero sidecar):** `PhcNativeXsltDriver` wraps PHC's built-in `XSLTProcessor` (`xsl3`, enabled by default via pure-Rust `xee-xslt`/`xot`, `#![forbid(unsafe_code)]`) and is selected automatically by `Transformer::createDefault()` when `extension_loaded('xsl')` is true.
  - **Distributed / HTTP strategy:** `SaxonHttpDriver` talks over `curl_exec()` to a remote or local HTTP XSLT 3.0 service (`tools/xslt-sidecar/`, backed by SaxonC-HE with compiled stylesheet caching, XXE/DTD disabled, and stylesheet-root containment) for distributed or topological XSLT deployments (`allow_network = true`).
  - **Zero-infra fallback:** `ClientSideXslDriver` emits `<?xml-stylesheet?>` processing instructions when server-side transformation is not required.
- **Secure by default.** Strict `realpath()` and slug-allowlist containment for XML/XSL assets, `phc.toml` sandbox defaults (`allow_network = false`, `allow_file_databases = true`), and gated debug output (no unauthenticated `?xao:XML` or `?xao:Text` dumps in production).

---

## Documentation & Development Workflow

- [docs/README.md](docs/README.md) — How Xao dogfoods itself: 100% Markdown documentation served by **XaoDocs** across five structural & accessibility XSLT 3.0 themes.
- [XaoDocs Example App & Docs](https://github.com/ndx-au/xao-example-apps/tree/main/XaoDocs) — Flat-file Markdown + XSLT 3.0 CMS (`../xao-example-apps/XaoDocs/content/`).
- [xao.ndx.au](https://xao.ndx.au) — Project homepage.
- [../PHC/docs/manual/04-extensions.md](../PHC/docs/manual/04-extensions.md) — PHC built-in and default-on extensions manual (`xsl3`, `markdown-xml`, `xee-xpath`/`xot`).
- [AGENTS.md](AGENTS.md) — Authoritative delivery workflow, verification standards, and conventions.
- [ROADMAP.md](ROADMAP.md) — Milestones (`M0`–`M3`), phases (`P00`–`P06`), targeting `v1.0.0`.
- [.progress/README.md](.progress/README.md) — Append-only session progress log (`dotProgress`).

---

## Attribution

The bundled dotProgress specification and optional agent integration come from upstream revision `64c6d08`. Its MIT notice covers those materials. [Progress specification](.progress/README.md) · [Upstream](https://github.com/ndx-au/dotProgress) · [License](.progress/LICENSE)

## Caching rendered content

Use `Xao\Cache\PageCache::forApp($appRoot)->remember($key, $render)` around an expensive XML assembly or HTML transformation. The callback returns a string on a miss. Include the representation, theme and other inputs that affect the output in the key. Cache public, successful renders after route and access checks.

The default TTL is 60 seconds. Set `XAO_CACHE_TTL=0` to bypass reads and writes. Provide a writable app-private directory with `XAO_CACHE_DIR` or create `var/cache` under the app root. Allow the directory and environment variables in the PHC sandbox. Entries are scoped to the deployed entry point path. Immutable release directories therefore start cold. For separate pipeline stages, use distinct keys or use `get()` and `put()` directly.

Use `getEntry($key)` when a response needs cache metadata. A hit returns an array with `body` and `remainingTtl` in seconds. Expired or missing entries return `null`. Use `ttlSeconds()` for a freshly rendered response.
