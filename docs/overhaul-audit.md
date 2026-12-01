# Project Overhaul Audit — XAO-PHP

- **Audited UTC:** 2026-12-01T17:04:00Z · **Revision:** `7e6daa7` (`main`)
- **Viability verdict:** `Pivot / Narrow Scope`

## Executive critique

As a general-purpose PHP web framework in 2026, XAO-PHP (originally authored in 2003 around PHP 4 `domxml` + Sablotron XSLT + PEAR `DB`) is **not** competitive with FlightPHP, Slim, Symfony, or Laravel, and currently **does not execute on either PHP 8.4 or PHC**. Every core entrypoint either hard-exits on a PHP 4 version check (`classes/XAO_XaoRoot.php:19`) or calls extensions removed in PHP 5.0 (`domxml_*`, `xpath_*`, `xslt_*`).

However, the user's stated goal — **turning XAO-PHP into a lean, zero-dependency XML/document-centric PHP 8 framework designed specifically to run on the [`../PHC/`](../PHC/) server runtime as a reference PHC application** — is a **viable, high-leverage pivot** if we narrow scope deliberately:

1. **PHC XSLT 3.0 strategy (`SaxonHttpDriver` now → `xee-xslt` in PHC long-term):** `../PHC/` currently has no built-in XSLT engine (`XSLTProcessor` / `libxslt` are absent because PHC enforces `#![forbid(unsafe_code)]` with no C extension ABI) and does not yet expose `proc_open`/`exec`. However, PHC **does** ship native safe-Rust `DOMDocument`, `DOMXPath`, `SimpleXMLElement`, `XMLParser`, `PDO` (SQLite/PostgreSQL), `mysqli`, `curl_exec`, sessions, HTTP/FastCGI (`phc serve`), `phc.toml` sandboxing, and worker mode.
2. **Preserve XAO's XSLT core via pluggable `Transformer` drivers:** We are **not** ditching XSL. Instead, `XAO\Transformer` will keep XSLT 3.0 as a first-class presentation layer using a pluggable driver interface:
   - **`SaxonHttpDriver` (immediate, works on PHC today):** Calls a local loopback XSLT 3.0 sidecar (wrapping `saxonche` / SaxonC-HE with compiled stylesheet caching) over PHC's native `curl_exec()` (`sandbox.allow_network = true`), avoiding per-request process-spawn overhead and fitting PHC's sandboxed server model.
   - **`ClientSideXslDriver` (zero-infra fallback):** Emits `<?xml-stylesheet?>` PI for browser-side XSL when explicitly enabled.
   - **`PhcNativeXsltDriver` (future PHC-native path):** Since NDX owns `../PHC/`, we can evaluate incorporating pure-Rust **`xee-xslt`** directly into `phc-ext` following PHC's `#![forbid(unsafe_code)]` extension conventions — giving XAO-PHP native in-process XSLT 3.0 with zero sidecar.
3. **High ecosystem value for PHC:** PHC currently tests WordPress and Drupal (heavy legacy CMSs), but lacks a clean, idiomatic, self-contained **PHC-first framework & reference app** that exercises `DOMDocument`, `DOMXPath`, `PDO` (SQLite/PostgreSQL), `curl_exec`, `phc serve` worker mode, `phc.toml` sandbox boundaries, and `phc compat-test`. Overhauling XAO-PHP into that reference framework serves both repos.

## Required fixes (prioritized)

### Blocker
1. **PHP 4 version & `domxml` hard-kill guard** — `classes/XAO_XaoRoot.php:17-35`
   - **Observed:** Running `php classes/XAO_XaoRoot.php` or `../PHC/target/release/phc run classes/XAO_XaoRoot.php` immediately prints `Currently XAO only supports PHP version 4` and exits. Even if bypassed, lines 21–30 `die()` because `ext-domxml` was removed in PHP 5.0.
   - **Fix:** Replace with a PHP 8.2+ / `DOMDocument` (`dom`) capability check (or remove global side-effect `die()` on include and validate in runtime bootstrap).
2. **Removed PHP 4 `domxml` / `xpath` / `xslt` API calls** — `classes/XAO_DomDoc.php:209, 260, 804`, `classes/XAO_DomFactory.php:116`, `classes/XAO_Transformer.php:383, 431, 435, 469, 477`
   - **Observed:** `../PHC/target/release/phc check classes` reports 13 unavailable functions: `domxml_new_doc()`, `dom_import_simplexml()`, `xpath_eval()`, `xpath_new_context()`, `domxml_open_mem()`, `domxml_xslt_stylesheet_doc()`, `xslt_create()`, `xslt_set_error_handler()`, `xslt_set_base()`, `xslt_process()`, plus PHP 4 constructor calls (`Transformer()`, `TextDebugger()`, `DomFactory()`).
   - **Fix:** Rewrite `DomDoc` and `DomFactory` onto standard PHP 8 `DOMDocument` / `DOMXPath` (which PHC natively implements in `crates/phc-ext/src/xml.rs`). Replace legacy Sablotron/`domxml` XSLT calls in `Transformer` with a pluggable XSLT 3.0 driver interface led by `SaxonHttpDriver` (local loopback XSLT 3.0 sidecar via PHC's `curl_exec()`) plus `ClientSideXslDriver`, designed to swap cleanly to a native PHC `xee-xslt` extension if/when NDX incorporates it into `../PHC/`.
3. **Broken `ResultFetcher` & dead PEAR `DB` dependency** — `classes/XAO_DbToXml_ResultFetcher.php:37, 51, 59, 65-68, 80-92`
   - **Observed:** `php -l` emits `PHP Warning: The use statement with non-compound name 'XaoRoot' has no effect` (line 37); lines 51/65/81 call non-existent `$this->throwError()` / `$this->setError()` instead of `XaoRoot::Throw()`; line 67 references undefined variable `$objDBResult`; lines 59 & 80 depend on unmaintained PEAR `DB` / `DB_Result`.
   - **Fix:** Replace PEAR `DB` with native `PDO` / `PDOStatement` (SQLite + PostgreSQL, both first-class in PHC) and iterable `array` rows, using proper PHP 8 exceptions.
4. **Broken tutorial/demo entrypoint & PHP 4 constructors** — `docs/tutorials/tutor.php:1-8`, `docs/tutorials/_classes/reader.php:2, 22-24`, `docs/tutorials/_classes/article.php:5`
   - **Observed:** Running `../PHC/target/release/phc run docs/tutorials/tutor.php` fails with `exit=255` (`Failed to open stream: ../../classes/XAO_AppDoc.php` and `Class "DomDoc" not found`), and `reader.php:22-24` uses PHP 4 constructors (`function reader()`, `parent::AppDoc()`), which are ignored in PHP 8.
   - **Fix:** Replace with a clean `public/index.php` front controller + `phc.toml` + PSR-4 autoloader (`src/`) and modern `__construct()` / `parent::__construct()`.

### Major
5. **Path traversal in tutorial reader** — `docs/tutorials/_classes/reader.php:34-46, 64-69`
   - **Observed:** `$_REQUEST["article"]` and `$_REQUEST["skin"]` are concatenated directly into file paths (`$this->strArticle.".xml"`, `"_skins/".$this->strSkin.".xsl"`) without allowlisting or `realpath()` prefix checks.
   - **Fix:** Enforce strict route/slug allowlists (`^[a-z0-9/_-]+$`), canonical `realpath()` containment inside the content root, and rely on PHC's `sandbox.allowed_roots` as defense-in-depth.
6. **Unauthenticated debug / raw XML override via query string** — `classes/XAO_AppDoc.php:457-460, 505-511`
   - **Observed:** `$_GET["xao:XML"]`, `$_GET["xao:Text"]`, and `$_GET["xao:XSL"]` alter response content-type and dump raw internal XML/debug data directly from query parameters.
   - **Fix:** Disable debug/raw-XML overrides by default; gate them behind an explicit `APP_DEBUG` / config flag and never expose stack traces or raw internals in production mode.
7. **Zero automated tests, no CI, no `phc.toml`, no static analysis**
   - **Observed:** The repository has no test suite, no `composer.json`, no `phc.toml`, and no runnable verification harness.
   - **Fix:** Add a PHC-native test runner (`phc run` / `phc compat-test` / HTTP smoke tests against `phc serve`) plus `phc check` in CI.

### Minor
8. **PHP 4 `var` property declarations & untyped signatures** — `classes/*.php` (50+ `var` declarations flagged by `phc check`)
   - **Fix:** Migrate to PHP 8.2+ `public`/`protected`/`private` typed properties, `declare(strict_types=1);`, and PSR-4 namespacing (`Xao\...`).
9. **Stale generated phpDocumentor HTML & macOS `._*` metadata files** — `docs/api/media/._*`
   - **Observed:** `docs/api/media/` contains macOS AppleDouble junk files (`._background.png`, `._CVS`, etc.) and 2003 phpDocumentor HTML for PHP 4 APIs.
   - **Fix:** Clean up `._*` junk and replace stale API HTML with concise Markdown docs aligned to the overhauled PHP 8 / PHC API.

## Viability & external ecosystem research

**Functional domain:** A lightweight, zero-dependency PHP 8 web application framework built around a structured XML/DOM document model (`AppDoc` -> `DomDoc` -> `DbToXml`) and designed to run natively on the Rust-based **PHC** application server (`phc serve`, isolate & worker modes).

| Alternative | Maturity & Velocity | Fit for PHC Reference App | Build-vs-Adopt Takeaway |
|---|---|---|---|
| **FlightPHP** ([flightphp.com](https://flightphp.com)) | Active, zero-dependency PHP 8 micro-framework | High (minimal footprint, easy to run on PHC) | Superior if you only want a generic micro-router; lacks XAO's XML-document-first model. |
| **Slim 4** ([slimframework.com](https://www.slimframework.com)) | Mature, PSR-7/11/15 standard | Medium (requires Composer + PSR-7/17 packages) | Great for generic REST APIs, heavier dependency tree for a standalone PHC showcase. |
| **Symfony Micro / Laravel** | Industry-leading full-stack ecosystems | Heavy (PHC tracks them separately in `P07`) | Overkill for a clean, self-contained PHC reference framework. |
| **FrankenPHP** | Production Go/Caddy PHP app server (worker mode) | Peer runtime to PHC (not a framework) | Useful inspiration: PHC's `mode = "worker"` mirrors FrankenPHP's worker-mode architecture. |
| **XAO-PHP (Overhauled for PHC)** | Legacy 2003 codebase; needs clean PHP 8 rewrite | **Purpose-built** (zero deps, exercises PHC DOM/XPath/PDO/sessions/worker mode) | **Pivot & invest narrowly** as a PHC-first XML/document micro-framework + reference app, NOT as a general Laravel/Symfony competitor. |

### Opportunities for improvement drawn from peers
- **Worker-mode safety (inspired by FrankenPHP & PHC `mode = "worker"`):** Keep all application classes stateless across requests; boot autoloader/routes once in `[worker] bootstrap`, and isolate per-request `AppDoc`, `PDO`, and `$_SESSION` state.
- **Minimalist zero-dependency ergonomics (inspired by FlightPHP):** Zero required Composer packages so `phc serve .` works out of the box with a single `phc.toml`.
- **Safe, structured rendering (inspired by Twig/Latte):** Context-aware HTML escaping in the native PHP/DOM view renderer, plus automatic XML/JSON content negotiation from the same `DomDoc` model.
- **PHC-first developer experience:** First-class `phc.toml`, `/_phc/health` compatibility, `phc check` zero-missing-symbols gate, and `phc compat-test` differential fixtures.

## Capability & quality gaps

- **Runtime compatibility:** 100% of core classes currently fail on both PHP 8.4 and PHC due to PHP 4 `domxml`/Sablotron/PEAR `DB` calls.
- **Architecture:** No front controller, no router, no PSR-4 autoloading, no separation between framework (`src/`) and demo app (`public/` / `examples/`).
- **Database layer:** No PDO support (SQLite/PostgreSQL); `DbToXml` cannot query modern databases.
- **Security:** Path traversal in tutorial reader, unauthenticated `?xao:XML` debug exposure, no CSRF/session helpers.
- **Testing & CI:** Zero unit/integration tests, no `phc check` or `phc serve` smoke tests.

## Low-hanging fruit (highest ROI first)

1. **Create `phc.toml` + `public/index.php` smoke entrypoint** — *Effort: S · Impact: High · Area: Runtime/DX.* Immediately proves `phc serve` boots XAO-PHP cleanly in both isolate and worker modes.
2. **Rewrite `DomDoc` & `DomFactory` onto PHP 8 `DOMDocument` / `DOMXPath`** — *Effort: M · Impact: High · Area: Core.* Eliminates all 13 `phc check` missing-function blockers and exercises PHC's `quick-xml`-backed DOM/XPath engine.
3. **Replace PEAR `DB` in `DbToXml` with `PDO` (SQLite + PostgreSQL)** — *Effort: S · Impact: High · Area: Data.* Unlocks real database-to-XML demos on PHC with zero external dependencies.
4. **Replace Sablotron `Transformer` with pluggable XSLT 3.0 `SaxonHttpDriver` + local sidecar** — *Effort: M · Impact: High · Area: Presentation.* Restores real server-side XSLT 3.0 on PHC today via `curl_exec()` while keeping the driver seam ready for future native `xee-xslt` in PHC.
5. **Add a `phc check` + `phc run` + `phc serve` test script** — *Effort: S · Impact: High · Area: QA/CI.* Gives immediate regression protection for both XAO-PHP and PHC as PHC evolves.

## Proposed upgrade themes (for roadmap planning)

- **M0 — PHC-Native Core Foundation (`P00`–`P01`):**
  - `P00`: Modernize repo layout (`src/`, `public/`, `phc.toml`, PSR-4 autoloader), purge PHP 4 `domxml`/PEAR `DB` dead code, and establish a passing `phc check` + `phc run` test harness.
  - `P01`: Implement PHP 8 `DOMDocument`/`DOMXPath` `DomDoc`, `DomFactory`, and `PDO`-backed `DbToXml` with full unit tests running on PHC (and parity-checked against PHP 8.4).
- **M1 — XSLT 3.0 Transformer & Application Framework (`P02`–`P03`):**
  - `P02`: Implement `AppDoc` front controller, routing, secure input/path handling, and pluggable XSLT 3.0 `Transformer` (`SaxonHttpDriver` + local loopback `saxonche` sidecar with stylesheet caching, `ClientSideXslDriver` fallback, and driver seam for future PHC-native `xee-xslt`).
  - `P03`: Build a realistic, database-backed XAO-PHP reference application (XML + XSLT 3.0 documentation/catalog app using SQLite PDO + sessions) running under `phc serve` in both `isolate` and `worker` modes, with `phc.toml` sandbox hardening and end-to-end HTTP smoke tests.
- **M2 — PHC Co-Evolution & Quality Gates (`P04`):**
  - `P04`: Document PHC compatibility findings and `xee-xslt` PHC extension design proposal, add CI verification, and clean up legacy 2003 API HTML / `._*` artifacts.
