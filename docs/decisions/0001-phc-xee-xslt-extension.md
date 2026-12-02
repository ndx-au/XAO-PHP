# ADR 0001: Pure-Rust `xee-xslt` Extension for PHC (`phc-ext`) & `PhcNativeXsltDriver`

- **Status:** Proposed (pending cross-repo external qualification with `../PHC/` maintainers)
- **Date:** 2026-12-02
- **Phase / Slice:** `P04-S02` ([Issue #24](https://github.com/ndx-au/XAO-PHP/issues/24))
- **Related Docs:** [ROADMAP.md](../../ROADMAP.md), [docs/phc-compatibility.md](../phc-compatibility.md), [src/Xslt/XsltDriverInterface.php](../../src/Xslt/XsltDriverInterface.php), [src/Xslt/SaxonHttpDriver.php](../../src/Xslt/SaxonHttpDriver.php)

---

## Context

XAO-PHP's core architectural thesis is **XML conglomeration + XSLT 3.0 presentation** running natively on the Rust-based **PHC** application server (`../PHC/`).

Today (phases `P02`–`P03`), XAO-PHP achieves XSLT 3.0 transformation via two drivers behind [XsltDriverInterface](../../src/Xslt/XsltDriverInterface.php):
1. **[SaxonHttpDriver](../../src/Xslt/SaxonHttpDriver.php)** — calls a local Python `saxonche` HTTP sidecar ([tools/xslt-sidecar/server.py](../../tools/xslt-sidecar/server.py)) over loopback `curl_exec()`.
2. **[ClientSideXslDriver](../../src/Xslt/ClientSideXslDriver.php)** — emits `<?xml-stylesheet?>` processing instructions as a zero-infra fallback.

While `SaxonHttpDriver` provides full XSLT 3.0 semantics today, it requires operating a separate Python/SaxonC-HE sidecar process and enabling `sandbox.allow_network = true` in [phc.toml](../../phc.toml). At the same time, linking C `libxslt` into PHC is explicitly excluded:
- `libxslt` only supports XSLT 1.0 (lacking XSLT 3.0 `expand-text`, `xsl:mode`, maps/arrays, and modern functions).
- `../PHC/crates/phc-ext/src/lib.rs` enforces `#![forbid(unsafe_code)]`, ruling out unsafe C FFI bindings.

The pure-Rust **`xee-xslt`** crate family (XPath 3.1 / XSLT 3.0 in safe Rust) provides a path to embed XSLT 3.0 directly inside PHC's `phc-ext` crate without violating `#![forbid(unsafe_code)]` or requiring an external sidecar.

---

## Decision

We propose adding a safe-Rust XSLT 3.0 extension module (`crates/phc-ext/src/xslt.rs`) to PHC and pairing it with a drop-in `Xao\Xslt\PhcNativeXsltDriver` in XAO-PHP.

### 1. Mapping `XsltDriverInterface` to `phc-ext` Conventions

XAO-PHP's [XsltDriverInterface](../../src/Xslt/XsltDriverInterface.php) defines a minimal, stateless contract:

```php
interface XsltDriverInterface
{
    /**
     * @param array<string, scalar> $params
     * @throws TransformException
     */
    public function transform(string $xml, string $stylesheetPath, array $params = []): string;
}
```

The table below maps each XAO-PHP requirement to `../PHC/crates/phc-ext/` conventions:

| XAO-PHP Requirement | `SaxonHttpDriver` (Today) | Proposed `phc-ext` (`xslt.rs`) Implementation |
|---------------------|---------------------------|-----------------------------------------------|
| **Memory safety** | Isolated in Python sidecar | `#![forbid(unsafe_code)]` in `phc-ext`; pure-Rust `xee-xslt` crate |
| **Extension registration** | N/A (`curl_exec` via `http.rs`) | `xslt::register(&mut reg)` in `phc-ext/src/lib.rs` registering native `fn` pointers into `ExtensionRegistry` (matching `xml::register`, `pdo::register`) |
| **Transformation call** | HTTP POST JSON `{xml, stylesheet, params}` to `127.0.0.1:8090/transform` | Native PHP function `phc_xslt_transform(string $xml, string $stylesheetPath, array $params = []): string` (or `Phc\Xslt\Processor::transform(...)`) |
| **Parameter passing** | JSON string/scalar map | `PhpArray` iteration converting scalar `PhpValue` entries (`String`, `Int`, `Float`, `Bool`) to XSLT 3.0 `xsl:param` bindings; reject non-scalar values with a clean `ValueError` |
| **XXE / DTD blocking** | Disabled in `saxonche` + pre-check in `DomDoc` | Disable external entity & DTD resolution in `xee-xslt` XML parser; reject `<!DOCTYPE` / `<!ENTITY` |
| **Stylesheet-root containment** | `realpath()` containment in `Transformer::resolveStylesheet()` + sidecar root check | Enforce PHC's existing `[sandbox] allowed_roots` check (same path policy used by `fs.rs`) on `$stylesheetPath` and any `xsl:include` / `xsl:import` targets |
| **Compiled stylesheet caching** | In-memory LRU/dict cache keyed by `(path, mtime)` in `server.py` | Process-scoped `Arc<RwLock<...>>` compiled stylesheet cache keyed by `(canonical_path, mtime, size)` shared safely across `phc serve` worker requests |
| **Error handling** | HTTP 4xx/5xx mapped to `TransformException` with HTTP status | Return structured `VmSignal::Exception` (`Phc\Xslt\TransformException` or `RuntimeException` with code) caught and wrapped by `PhcNativeXsltDriver` into `Xao\Exceptions\TransformException` |

### 2. Proposed PHP-Facing API Surface in PHC

To keep the initial PHC surface small, auditable, and easy to register in `ExtensionRegistry`, we recommend exposing a single native function (with an optional thin `Phc\Xslt\Processor` class wrapper later):

```php
/**
 * Transform an XML string using a compiled XSLT 3.0 stylesheet.
 *
 * @param string $xml Well-formed XML input document.
 * @param string $stylesheetPath Canonical path to an XSL 3.0 file inside sandbox.allowed_roots.
 * @param array<string, string|int|float|bool> $params Top-level xsl:param bindings.
 * @return string Transformed output (HTML/XML/text).
 * @throws \RuntimeException On parse, compile, sandbox, or runtime XSLT error.
 */
function phc_xslt_transform(string $xml, string $stylesheetPath, array $params = []): string;
```

### 3. `PhcNativeXsltDriver` Adapter in XAO-PHP

Once `phc_xslt_transform()` is available in PHC, XAO-PHP adds `src/Xslt/PhcNativeXsltDriver.php` implementing `XsltDriverInterface`:

```php
namespace Xao\Xslt;

use Xao\Exceptions\TransformException;

final class PhcNativeXsltDriver implements XsltDriverInterface
{
    public static function isAvailable(): bool
    {
        return function_exists('phc_xslt_transform');
    }

    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        if (!self::isAvailable()) {
            throw new TransformException('Native PHC XSLT extension (phc_xslt_transform) is not available.', 500);
        }

        try {
            return phc_xslt_transform($xml, $stylesheetPath, $params);
        } catch (\Throwable $e) {
            throw new TransformException('Native XSLT transformation failed: ' . $e->getMessage(), 502, $e);
        }
    }
}
```

Because [Transformer](../../src/Xslt/Transformer.php) already enforces `resolveStylesheet()` path containment and accepts any `XsltDriverInterface`, `PhcNativeXsltDriver` plugs in as a zero-change drop-in replacement for `SaxonHttpDriver` in [public/index.php](../../public/index.php).

### 4. Migration & Fallback Strategy

1. **Auto-selection order in `public/index.php`:**
   - If `PhcNativeXsltDriver::isAvailable()` → use `PhcNativeXsltDriver` (in-process, zero network, `sandbox.allow_network` can be set to `false`).
   - Else if `XAO_XSLT_SIDECAR_URL` is configured / reachable → use `SaxonHttpDriver`.
   - Else → fall back to `ClientSideXslDriver`.
2. **Parity testing:** Keep `SaxonHttpDriver` in the test suite as a reference oracle so `xee-xslt` output can be diffed against SaxonC-HE for all XAO-PHP stylesheets (`stylesheets/catalog.xsl`, `stylesheets/item.xsl`, `stylesheets/error.xsl`).

---

## Consequences

### Positive
- Eliminates the Python + `saxonche` sidecar process in production PHC deployments.
- Removes the need for `sandbox.allow_network = true` when an app only needs local XML/XSLT + SQLite.
- Preserves `#![forbid(unsafe_code)]` across `phc-ext` and keeps XSLT 3.0 as a first-class capability.
- Eliminates loopback HTTP serialization overhead per request; compiled stylesheet caching runs in-process.

### Negative / Risks
- **`xee-xslt` feature coverage:** `xee-xslt` is actively evolving; specific XSLT 3.0 features used by XAO-PHP (`expand-text="yes"`, `xsl:mode`, `xsl:param`, HTML5 serialization) must be validated against the exact `xee-xslt` crate version before switching defaults.
- **Binary size & compile time:** Adding `xee-xslt` to `phc-ext` increases PHC's dependency tree; gating it behind a Cargo feature flag (`xslt`, enabled in default features) mitigates build impact for minimal PHC builds.
- **PHP 8.4 CLI parity:** Standard PHP 8.4 does not ship `phc_xslt_transform()`, so `scripts/test.sh` must continue testing `SaxonHttpDriver` / `ClientSideXslDriver` for PHP 8.4 parity while running `PhcNativeXsltDriver` tests conditionally when `function_exists('phc_xslt_transform')`.

---

## External Qualification

> **Required gate before implementation:** This ADR requires **cross-repo review and sign-off from `../PHC/` maintainers** before any `xee-xslt` Rust code is added to `../PHC/crates/phc-ext/` or `PhcNativeXsltDriver` is implemented in `XAO-PHP/src/`.

Specifically, `../PHC/` maintainers must qualify:
1. Acceptance of the `xee-xslt` crate dependency under `phc-ext`'s `#![forbid(unsafe_code)]` and MSRV/licensing policies.
2. Preferred PHP-facing API naming (`phc_xslt_transform()` vs `Phc\Xslt\Processor` vs `XSLTProcessor` subset).
3. Sandbox integration for `xsl:include` / `xsl:import` / `doc()` against `phc.toml` `sandbox.allowed_roots`.
4. Worker-mode stylesheet cache lifecycle and memory bounds.
