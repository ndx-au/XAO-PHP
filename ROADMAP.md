# Roadmap — Xao (PHC-Native Edition)

Plan **what** to build and **done when**. Record session history in [.progress/](.progress/) ([spec](.progress/README.md)). Machine-readable phase and slice state will be tracked in `ROADMAP.state.json` once `P00` workslices are composed.

**Project:** Xao (XML Application Objects, pronounced "Zow") — a zero-dependency, XML/XSLT 3.0 application framework in modern PHP 8 (`DOMDocument`, `DOMXPath`, `PDO`, `curl_exec`), built to run natively on the Rust-based [PHC](../PHC/) application server (`phc serve`, isolate and worker modes) as a reference PHP application. Homepage: [xao.ndx.au](https://xao.ndx.au) · Repository: [ndx-au/Xao](https://github.com/ndx-au/Xao) · Target release: **`v1.0.0`**.

**Direction & audit traceability:** Informed by the overhaul audit (`docs/overhaul-audit.md` at historical commit `7e6daa7`, verdict: `Pivot / Narrow Scope`). Preserves Xao's core XML Application Object (`AppDoc` → `DomDoc` → `DbToXml`) and server-side XSLT 3.0 presentation layer via a pluggable `Transformer` driver (`PhcNativeXsltDriver` backed by PHC's default-on `xsl3` pure-Rust `xee-xslt` extension as the primary zero-sidecar path; `SaxonHttpDriver` for distributed/topological HTTP XSLT strategies; `ClientSideXslDriver` as fallback), plus Markdown content aggregation via PHC's default-on `markdown-xml` (`comrak` CommonMark XML 1.0) extension. Living documentation now resides in [xao-example-apps/XaoDocs](https://github.com/ndx-au/xao-example-apps/tree/main/XaoDocs) (explained in [docs/README.md](docs/README.md)).

**Hard invariants (non-negotiable across all phases):**
- **PHC-first runtime:** Every framework class, test, and reference app entrypoint must pass `phc check` with zero unavailable symbols and execute cleanly under `phc run` / `phc serve` (both `isolate` and `worker` modes).
- **Zero Composer runtime dependencies:** Core framework (`src/`) uses only PHP 8 standard library features implemented natively by PHC (`DOMDocument`, `DOMXPath`, `PDO`, `curl_exec`, sessions) and PHC's default-on `xsl3` and `markdown-xml` extensions.
- **XSLT 3.0 preserved:** Server-side XSL 3.0 transformation remains a first-class capability behind `XsltDriverInterface` (`PhcNativeXsltDriver` default in-process; `SaxonHttpDriver` for HTTP/distributed strategies; `ClientSideXslDriver` fallback).
- **Secure by default:** Strict `realpath()` / slug allowlist containment for XML/XSL files, no unauthenticated `?xao:XML`/`?xao:Text` debug dumps in production mode, and `phc.toml` sandbox defaults (`allow_network = false`).

**Explicit exclusions:**
- Backwards compatibility with PHP 4 `domxml`, Sablotron `xslt_*`, or PEAR `DB`.
- General-purpose full-stack ORM/ecosystem competition with Laravel or Symfony.
- Linking unsafe C `libxslt` into PHC.

---

## M0 — PHC-Native Core Foundation (`P00`–`P01`)

### `P00` — Repository modernization, `phc.toml` bootstrap & test harness *(Completed)*
- **Dependencies:** None.
- **Entry conditions:** `ndx-dev` normalization and overhaul audit (`7e6daa7`) complete.
- **Scope:**
  - Establish modern PSR-4 directory layout (`src/`, `public/`, `tests/`, `tools/xslt-sidecar/`) with a zero-dependency autoloader (`src/autoload.php`) compatible with PHC `[worker] bootstrap`.
  - Add `phc.toml` configured for `phc serve` (`isolate` and `worker` modes, explicit `sandbox` defaults, `document_root = "public"`, `front_controller = "index.php"`).
  - Archive/remove broken PHP 4 hard-kill guards and dead `domxml`/PEAR `DB` stubs (`classes/XAO_XaoRoot.php:17-35`, `classes/XAO_DbToXml_ResultFetcher.php`) and clean up macOS `._*` junk in `docs/api/media/`.
  - Add a PHC-native test runner script (`scripts/test.sh`) running `phc check src public tests`, `phc run` unit tests, and PHP 8.4 parity checks.
- **Workslices:**
  - `P00-S01` — [Purge PHP 4 dead code and macOS AppleDouble junk](https://github.com/ndx-au/Xao/issues/1) *(deps: none)*
  - `P00-S02` — [Establish PSR-4 layout and zero-dependency PHC autoloader](https://github.com/ndx-au/Xao/issues/2) *(deps: none)*
  - `P00-S03` — [Configure phc.toml and verify phc serve in isolate and worker modes](https://github.com/ndx-au/Xao/issues/3) *(deps: `P00-S02`)*
  - `P00-S04` — [Add PHC-native test runner (`scripts/test.sh`) with `phc check` and PHP 8.4 parity](https://github.com/ndx-au/Xao/issues/5) *(deps: `P00-S01`, `P00-S02`, `P00-S03`)*
  - `P00-S05` — [Independent `P00` phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/6) *(deps: `P00-S01`, `P00-S02`, `P00-S03`, `P00-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - `phc check src public tests` exits `0` with zero unavailable functions or classes.
  - `phc serve phc.toml` boots and serves a health/smoke response from `public/index.php` in both `isolate` and `worker` modes.
  - **Known-bad control:** Introducing a call to a non-PHC function (e.g., `domxml_new_doc()`) in `src/` must cause `scripts/test.sh` (`phc check`) to fail non-zero.

### `P01` — PHP 8 `DOMDocument`/`DOMXPath` core & `PDO` `DbToXml` *(Completed)*
- **Dependencies:** `P00`.
- **Scope:**
  - Port `XaoRoot`, `DomDoc`, `DomFactory`, and `Exceptions` to strict PHP 8 (`declare(strict_types=1);`, typed properties, `Xao\` namespace) backed by `DOMDocument` and `DOMXPath`.
  - Replace PEAR `DB` `ResultFetcher` with `PDO` / `PDOStatement` and iterable `array` support in `DbToXml` (tested against SQLite PDO under PHC).
  - Ensure `DomDoc` XML serialization, node consumption (`ndConsumeDoc`/`ndConsumeFile` equivalents), XPath queries, and structured error nodes work identically on PHC and PHP 8.4.
- **Workslices:**
  - `P01-S01` — [Port XaoRoot and Xao\Exceptions hierarchy to strict PHP 8](https://github.com/ndx-au/Xao/issues/7) *(deps: none)*
  - `P01-S02` — [Implement strict PHP 8 DomDoc backed by DOMDocument and DOMXPath](https://github.com/ndx-au/Xao/issues/8) *(deps: `P01-S01`)*
  - `P01-S03` — [Implement DomFactory with safe XML parsing and structured error handling](https://github.com/ndx-au/Xao/issues/9) *(deps: `P01-S02`)*
  - `P01-S04` — [Implement PDO and iterable DbToXml serializer with SQLite parity tests](https://github.com/ndx-au/Xao/issues/10) *(deps: `P01-S02`)*
  - `P01-S05` — [Independent P01 phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/11) *(deps: `P01-S01`, `P01-S02`, `P01-S03`, `P01-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - Full unit test suite for `DomDoc`, `DomFactory`, `DbToXml` (with SQLite PDO), and `Exceptions` passes under both `phc run` and `php` (8.4) with identical output.
  - **Known-bad control:** Passing malformed XML to `DomFactory` or an invalid SQL/PDO query to `DbToXml` must produce a structured Xao error/exception (never an unhandled fatal crash or empty silent success).

---

## M1 — XSLT 3.0 Transformer & Application Framework (`P02`–`P03`)

### `P02` — Pluggable XSLT 3.0 `Transformer` (`SaxonHttpDriver`) & `AppDoc` front controller *(Completed)*
- **Dependencies:** `P01`.
- **Scope:**
  - Define `Xao\Xslt\XsltDriverInterface` (`transform(string $xml, string $stylesheetPath, array $params = []): string`) so drivers are cleanly swappable.
  - Implement **`SaxonHttpDriver`** calling a local loopback XSLT 3.0 sidecar (`tools/xslt-sidecar/`, e.g., Python `saxonche` HTTP server on `127.0.0.1:8090` with compiled stylesheet caching, XXE/DTD disabled, and stylesheet-root containment) via PHC's native `curl_exec()`.
  - Implement **`ClientSideXslDriver`** (`<?xml-stylesheet?>` PI) as a zero-infra fallback.
  - Port `AppDoc` into a stateless, worker-mode-safe front controller with routing, secure path/slug containment, and gated debug mode (disabling `?xao:XML` / `?xao:Text` unless explicitly enabled).
- **Workslices:**
  - `P02-S01` — [Implement XsltDriverInterface, ClientSideXslDriver, and Transformer](https://github.com/ndx-au/Xao/issues/12) *(deps: none)*
  - `P02-S02` — [Build loopback XSLT 3.0 sidecar (tools/xslt-sidecar/) with saxonche](https://github.com/ndx-au/Xao/issues/13) *(deps: none)*
  - `P02-S03` — [Implement SaxonHttpDriver over PHC curl_exec() with XSLT 3.0 parity tests](https://github.com/ndx-au/Xao/issues/14) *(deps: `P02-S01`, `P02-S02`)*
  - `P02-S04` — [Implement stateless, worker-mode-safe AppDoc front controller](https://github.com/ndx-au/Xao/issues/15) *(deps: `P02-S01`, `P02-S03`)*
  - `P02-S05` — [Independent P02 phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/16) *(deps: `P02-S01`, `P02-S02`, `P02-S03`, `P02-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - End-to-end XSLT 3.0 transformation (using XSLT 3.0 features such as `xsl:mode` / `expand-text` / maps or `xsl:param`) transforms a `DomDoc` through `SaxonHttpDriver` under `phc run` and `phc serve`.
  - **Known-bad control:** Requesting a path-traversal stylesheet (`../../etc/passwd`), passing `?xao:XML=1` with debug disabled, or stopping the sidecar must fail closed with a clean error status (400/403/502) and never leak host files or raw internal XML.

### `P03` — PHC Reference Application (`phc serve` isolate + worker modes) *(Completed)*
- **Dependencies:** `P02`.
- **Scope:**
  - Build a realistic, self-contained Xao reference application (e.g., an XML + XSLT 3.0 documentation & catalog app backed by SQLite `PDO` via `DbToXml`, with PHC sessions and CSRF protection).
  - Verify the app runs cleanly under `phc serve` in **both** `mode = "isolate"` and `mode = "worker"` (`[worker] bootstrap = "src/autoload.php"`), with `sandbox.allow_file_databases = true` and `sandbox.allow_network = true` (loopback sidecar).
  - Add automated end-to-end HTTP smoke tests (`scripts/smoke-serve.sh`) exercising HTML (XSL 3.0 transformed), XML, error pages, DB-backed routes, and `/_phc/health`.
- **Workslices:**
  - `P03-S01` — [Build SQLite catalog data layer, sessions, and CSRF protection for the reference app](https://github.com/ndx-au/Xao/issues/17) *(deps: none)*
  - `P03-S02` — [Implement XML/XSLT 3.0 reference app routes, stylesheets, and worker-safe front controller](https://github.com/ndx-au/Xao/issues/18) *(deps: `P03-S01`)*
  - `P03-S03` — [Configure phc.toml for isolate and worker modes with SQLite and loopback sandbox permissions](https://github.com/ndx-au/Xao/issues/19) *(deps: `P03-S02`)*
  - `P03-S04` — [Add end-to-end HTTP smoke test suite (`scripts/smoke-serve.sh`) with worker-isolation and security controls](https://github.com/ndx-au/Xao/issues/20) *(deps: `P03-S02`, `P03-S03`)*
  - `P03-S05` — [Independent `P03` phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/21) *(deps: `P03-S01`, `P03-S02`, `P03-S03`, `P03-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - `scripts/smoke-serve.sh` passes against live `phc serve` in both `isolate` and `worker` modes with zero PHP warnings, zero leaked state across worker requests, and valid XSLT 3.0 HTML output.
  - **Known-bad control:** Mutating a static/global request property in a test route or sending an invalid route/slug must be caught by the worker-isolation / security smoke check and fail the gate.

---

## M2 — PHC Co-Evolution & Quality Gates (`P04`)

### `P04` — PHC compatibility report, `xee-xslt` extension proposal & CI *(Completed)*
- **Dependencies:** `P03`.
- **Scope:**
  - Document every PHC compatibility finding, edge case, or bug surfaced while building and running Xao (`docs/phc-compatibility.md`).
  - Write an architecture & extension design note (`docs/decisions/0001-phc-xee-xslt-extension.md`) specifying how NDX can incorporate pure-Rust **`xee-xslt`** into `../PHC/crates/phc-ext/` (`#![forbid(unsafe_code)]`) and wire `PhcNativeXsltDriver` into Xao as a drop-in replacement for `SaxonHttpDriver`.
  - Replace legacy 2003 phpDocumentor HTML (`docs/api/`) with concise Markdown documentation and wire GitHub Actions CI (`.github/workflows/ci.yml`) to run syntax/lint/unit checks.
- **Workslices:**
  - `P04-S01` — [Write PHC compatibility report (`docs/phc-compatibility.md`)](https://github.com/ndx-au/Xao/issues/22) *(deps: none)*
  - `P04-S02` — [Author PHC `xee-xslt` extension ADR (`docs/decisions/0001-phc-xee-xslt-extension.md`)](https://github.com/ndx-au/Xao/issues/24) *(deps: `P04-S01`)*
  - `P04-S03` — [Replace legacy 2003 phpDocumentor HTML (`docs/api/`) with concise Markdown API docs](https://github.com/ndx-au/Xao/issues/23) *(deps: none)*
  - `P04-S04` — [Wire GitHub Actions CI (`.github/workflows/ci.yml`) on `ubuntu-latest` for PHP 8.4 syntax, lint, and unit checks](https://github.com/ndx-au/Xao/issues/25) *(deps: `P04-S01`, `P04-S02`, `P04-S03`)*
  - `P04-S05` — [Independent `P04` phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/26) *(deps: `P04-S01`, `P04-S02`, `P04-S03`, `P04-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - CI passes on `ubuntu-latest`, all documentation links resolve, and `docs/decisions/0001-phc-xee-xslt-extension.md` maps concrete `XsltDriverInterface` requirements to PHC's `phc-ext` conventions.
  - **Known-bad control:** Breaking a PHP 8.4 parity test or introducing a lint/syntax error must fail CI.
- **External qualification:** Cross-repo review against `../PHC/` maintainers before starting any `xee-xslt` implementation in `PHC`.

---

## M3 — Native PHC XSLT 3.0 & CommonMark XML Aggregation (`P05`–`P06`)

### `P05` — Native PHC `XSLTProcessor` (`PhcNativeXsltDriver`) & `xee-xpath`/`xot` DOM Upgrade *(Completed)*
- **Dependencies:** `P04` (completed) and `../PHC/` `P10` (`xsl3`, now enabled in PHC's default build) + `P11` (`xee-xpath`/`xot`, both completed in `ndx-au/PHC`).
- **Scope:**
  - Implement `Xao\Xslt\PhcNativeXsltDriver` wrapping PHC's native in-process `XSLTProcessor` (default-on `xsl3`, `xee-xslt`/`xot`; disableable only via `--no-default-features`) with parameter passing (`setParameter`), stylesheet-root containment, and structured `XsltTransformException` error handling.
  - Auto-select `PhcNativeXsltDriver` as the default zero-sidecar driver when `extension_loaded('xsl')` is true (keeping `SaxonHttpDriver` for HTTP/distributed strategies and `ClientSideXslDriver` as fallback, so `phc serve` runs the full XSLT 3.0 reference app with zero external sidecar and `allow_network = false`).
  - Upgrade `DomDoc` and tests to leverage PHC's `P11` `xee-xpath` (`DOMXPath::query()`/`evaluate()`, `registerNamespace()`, predicates) and `xot` namespace-aware DOM (`createElementNS`, `getElementsByTagNameNS`, `importNode`, `C14N`), updating `docs/phc-compatibility.md` and marking `docs/decisions/0001-phc-xee-xslt-extension.md` as Implemented.
- **Workslices:**
  - `P05-S01` — [Implement PhcNativeXsltDriver wrapping PHC native XSLTProcessor (--features xsl3)](https://github.com/ndx-au/Xao/issues/27) *(deps: none)*
  - `P05-S02` — [Auto-select PhcNativeXsltDriver as default zero-sidecar driver and update smoke-serve.sh](https://github.com/ndx-au/Xao/issues/29) *(deps: `P05-S01`)*
  - `P05-S03` — [Upgrade DomDoc and tests for PHC P11 xee-xpath and xot namespace-aware DOM](https://github.com/ndx-au/Xao/issues/28) *(deps: none)*
  - `P05-S04` — [Update docs/phc-compatibility.md and mark ADR 0001 as Implemented](https://github.com/ndx-au/Xao/issues/30) *(deps: `P05-S01`, `P05-S02`, `P05-S03`)*
  - `P05-S05` — [Independent P05 phase-exit review and integrated gate verification](https://github.com/ndx-au/Xao/issues/31) *(deps: `P05-S01`, `P05-S02`, `P05-S03`, `P05-S04` — owns integrated exit gate & known-bad control)*
- **Integrated exit gate:**
  - `./scripts/test.sh` and `./scripts/smoke-serve.sh` pass against default-build `phc` (`xsl3` enabled) with **no** `xslt-sidecar` running and `allow_network = false`, exercising real XSLT 3.0 transformations, parameters, and namespace-aware `DOMXPath` in both `isolate` and `worker` modes.
  - **Known-bad control:** A stylesheet attempting path traversal (`../../etc/passwd`) or `xsl:include`/`document()` outside the PHC document-root sandbox must fail closed with zero host file leakage; passing an invalid XPath or malformed stylesheet must raise a structured Xao exception.

### `P06` — CommonMark XML 1.0 Markdown Aggregation & `v1.0.0` Readiness *(Planned)*
- **Dependencies:** `P05` and `../PHC/` `P12` (`markdown-xml`, enabled in PHC's default build alongside `xsl3`: `phc_markdown_to_xml()` / `phc_markdown_to_dom()`).
- **Scope:**
  - Implement `Xao\MarkdownToXml` and `DomDoc::ndConsumeMarkdown()` / `ndConsumeMarkdownFile()` backed by PHC's default-on `markdown-xml` extension (`comrak` CommonMark XML 1.0 `http://commonmark.org/xml/1.0`, GFM options, `front_matter_delimiter`, safe `unsafe_html = false` default, and `realpath()` base-dir containment).
  - Extend the Xao reference application to aggregate **Markdown articles** (CommonMark XML 1.0) alongside **SQLite `PDO` catalog data** (`DbToXml`) into a single `AppDoc` XML conglomeration document transformed in-process by PHC's native `XSLTProcessor` (default PHC build: `xsl3` + `markdown-xml`).
  - Add unit tests, XSLT 3.0 CommonMark rendering templates, and end-to-end `scripts/smoke-serve.sh` coverage for Markdown-aggregated routes, preparing Xao for the **`v1.0.0`** release and **[xao.ndx.au](https://xao.ndx.au)**.
- **Integrated exit gate:**
  - Default-build `phc` (`xsl3` + `markdown-xml` enabled) passes all unit and `phc serve` (`isolate` + `worker`) smoke tests with `allow_network = false`, rendering aggregated Markdown + SQLite XML conglomeration documents through native `XSLTProcessor` with zero sidecar and zero Composer dependencies.
  - **Known-bad control:** Raw `<script>` HTML inside Markdown when `unsafe_html = false` must be stripped/escaped (never rendered raw in transformed HTML), and Markdown file path traversal (`../../etc/passwd`) must fail closed.

---

## Working convention

At phase entry, run `$ndx-compose-workslices Pxx` to create issue-backed `Pxx-Snn` workslices, map them into this file, and refresh `ROADMAP.state.json`. Record every meaningful session in [.progress/](.progress/).
