# Xao Documentation (Served by XaoDocs)

Rather than maintaining static documentation files inside this framework repository, **Xao dogfoods itself for its own documentation.**

The complete, freshly authored **Xao `v1.0` documentation** lives as 100% Markdown inside **[`ndx-au/xao-example-apps/XaoDocs`](https://github.com/ndx-au/xao-example-apps/tree/main/XaoDocs)** (`../xao-example-apps/XaoDocs/content/*.md`) and is served live by **XaoDocs** — a flat-file Markdown + XSLT 3.0 CMS built directly on Xao and **[PHC](https://github.com/ndx-au/PHC)** (`xsl3` + `markdown-xml`).

---

## Why This Approach

1. **XML Content Aggregation in Practice:** Every request reads plain Markdown files (`content/*.md`), parses YAML frontmatter, converts Markdown + GFM into **CommonMark XML 1.0** (`http://commonmark.org/xml/1.0`) in-process via PHC's built-in `phc_markdown_to_dom()`, grafts it into a unified `<xao-docs>` `Xao\DomDoc` alongside site navigation and metadata, and transforms it in-process via `Xao\Xslt\PhcNativeXsltDriver` (`allow_network = false`, zero external sidecar, zero Composer dependencies).
2. **XSLT Themes Are Structural — Not CSS Skins:** Modern web frameworks typically treat theming as swapping CSS stylesheets over a fixed HTML DOM. In an XSLT-driven CMS, one XML document tree can be reshaped into **fundamentally different DOM structures, reading orders, and audience-specific accessibility presentations**:
   - **Atlas** (`?theme=atlas`) — 3-column reference desk (persistent sidebar, main article, sticky "On this page" outline).
   - **Folio** (`?theme=folio`) — editorial cover spread, collapsible library drawer, and XPath 3.1 sibling-grouped numbered chapters.
   - **Console** (`?theme=console`) — dark operations dashboard with telemetry strip and collapsible `<details>` H2 modules.
   - **Reader** (`?theme=reader`) — WCAG AAA linear accessibility edition featuring multi-landmark skip links, an upfront Document Summary, an inline numbered Table of Contents, `<figure><figcaption>` code wrappers, site directory placed *after* the article, and **zero JavaScript**.
   - **Handbook** (`?theme=handbook`) — single-column print-ready technical specification sheet with a `<dl>` metadata ledger and `@media print` rules.
3. **Live XML Inspection:** Every page in XaoDocs exposes `/xml/{slug}` so developers can inspect the exact `<xao-docs>` XML conglomeration feeding all five XSLT themes.

---

## Running XaoDocs Locally

Assuming `PHC`, `Xao`, and `xao-example-apps` are checked out as sibling directories (or set `XAO_ROOT` if `Xao` is elsewhere):

```bash
cd ../xao-example-apps/XaoDocs
../../PHC/target/release/phc serve phc.toml
```

Then browse:
- **Home (Atlas default):** `http://127.0.0.1:8080/`
- **Theme switch:** `http://127.0.0.1:8080/doc/xslt-themes?theme=reader` (or `atlas`, `folio`, `console`, `handbook`)
- **Raw XML tree:** `http://127.0.0.1:8080/xml/index`
- **Public homepage:** [https://xao.ndx.au](https://xao.ndx.au)
