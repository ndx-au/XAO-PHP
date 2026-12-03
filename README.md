# Xao

**Xao** (pronounced "Zow") is **XML Application Objects** for PHP — a zero-dependency, XML/XSLT 3.0 web application framework for content-centric applications, engineered to run natively on the Rust-based **PHC** application server. The spelling keeps XML in the lead: capital **X**, then lowercase. Source: [ndx-au/Xao](https://github.com/ndx-au/Xao).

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
  External Feeds & HTTP APIs   ───┤    (Conglomeration)         • SaxonHttpDriver (loopback)
  Domain DomDoc Objects        ───┤                             • ClientSideXslDriver (fallback)
  Markdown to XML (CommonMark) ───┘                             • PhcNativeXsltDriver (xee-xslt)
```

### Core Building Blocks

- **`DomDoc` & `DomFactory`** — Strict PHP 8 wrappers around `DOMDocument` and `DOMXPath` for constructing, querying, and composing XML trees (`ndConsumeDoc` / `ndConsumeFile` semantics) with structured, predictable error nodes instead of silent failures.
- **`DbToXml`** — Converts `PDO` / `PDOStatement` result sets and PHP iterables directly into clean, structured XML fragments ready to be grafted into the application document.
- **`AppDoc`** — A stateless, worker-safe front controller that orchestrates routing, aggregates domain `DomDoc` fragments into the page conglomeration, and delegates final rendering to the configured XSLT 3.0 driver.
- **`XsltDriverInterface`** — A minimal, swappable contract (`transform(string $xml, string $stylesheetPath, array $params = []): string`) decoupling application code from the underlying XSLT 3.0 engine.

---

## PHC-Native Architecture

Xao is being modernized as a **PHC-native reference application** for the Rust-based [PHC](../PHC/) server runtime:

- **Zero Composer runtime dependencies.** Core framework code (`src/`) uses only PHP 8 standard library primitives implemented natively by PHC (`DOMDocument`, `DOMXPath`, `PDO`, `curl_exec`, sessions) with a lightweight PSR-4 autoloader (`src/autoload.php`).
- **First-class `phc serve` support.** Designed and verified to run cleanly under both **`isolate`** and **`worker`** modes (`[worker] bootstrap = "src/autoload.php"`) with zero leaked request state and full `phc check` / PHP 8.4 parity.
- **Pluggable XSLT 3.0 without unsafe C `libxslt`.**
  - **Today:** `SaxonHttpDriver` talks over loopback `curl_exec()` to a lightweight local XSLT 3.0 sidecar (`tools/xslt-sidecar/`, backed by SaxonC-HE with compiled stylesheet caching, XXE/DTD disabled, and stylesheet-root containment).
  - **Zero-infra fallback:** `ClientSideXslDriver` emits `<?xml-stylesheet?>` processing instructions when server-side transformation is not required.
  - **Next:** A clean seam for `PhcNativeXsltDriver` once pure-Rust **`xee-xslt`** (`#![forbid(unsafe_code)]`) is integrated into PHC's `phc-ext` layer—giving Xao in-process XSLT 3.0 with zero C dependencies.
- **Secure by default.** Strict `realpath()` and slug-allowlist containment for XML/XSL assets, `phc.toml` sandbox compatibility, and gated debug output (no unauthenticated `?xao:XML` or `?xao:Text` dumps in production).

---

## Documentation & Development Workflow

- [docs/api/README.md](docs/api/README.md) — Concise Markdown API reference for the PHP 8 `Xao\` framework and reference app.
- [docs/phc-compatibility.md](docs/phc-compatibility.md) — PHC runtime compatibility findings, edge cases, and workarounds (`P00`–`P03`).
- [docs/decisions/0001-phc-xee-xslt-extension.md](docs/decisions/0001-phc-xee-xslt-extension.md) — ADR for incorporating pure-Rust `xee-xslt` into PHC's `phc-ext` crate.
- [docs/overhaul-audit.md](docs/overhaul-audit.md) — Technical and competitive viability audit informing the PHC-native direction.
- [AGENTS.md](AGENTS.md) — Authoritative delivery workflow, verification standards, and conventions.
- [ROADMAP.md](ROADMAP.md) — Milestones (`M0`–`M2`), phases (`P00`–`P04`), and workslice tracking.
- [.progress/README.md](.progress/README.md) — Append-only session progress log (`dotProgress`).

---

## Attribution

The bundled dotProgress specification and optional agent integration come from upstream revision `64c6d08`. Its MIT notice covers those materials. [Progress specification](.progress/README.md) · [Upstream](https://github.com/ndx-au/dotProgress) · [License](.progress/LICENSE)
