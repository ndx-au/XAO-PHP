#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ -n "${PHC_BIN:-}" ]]; then
    PHC="$PHC_BIN"
elif [[ -x "$ROOT_DIR/../PHC/target/release/phc" ]]; then
    PHC="$ROOT_DIR/../PHC/target/release/phc"
elif command -v phc >/dev/null 2>&1; then
    PHC="$(command -v phc)"
else
    echo "ERROR: phc binary not found (set PHC_BIN or build ../PHC/target/release/phc)" >&2
    exit 1
fi

HTTP_PORT="${XAO_SMOKE_PORT:-18088}"
SIDECAR_PORT="${XAO_SIDECAR_PORT:-8090}"
BASE_URL="http://127.0.0.1:${HTTP_PORT}"

TMP_DIR="$(mktemp -d)"
SIDECAR_PID=""
PHC_PID=""
TMP_TOML=""

cleanup() {
    if [[ -n "${PHC_PID:-}" ]]; then
        kill "$PHC_PID" 2>/dev/null || true
        wait "$PHC_PID" 2>/dev/null || true
    fi
    if [[ -n "${SIDECAR_PID:-}" ]]; then
        kill "$SIDECAR_PID" 2>/dev/null || true
        wait "$SIDECAR_PID" 2>/dev/null || true
    fi
    if [[ -n "${TMP_TOML:-}" ]]; then
        rm -f "$TMP_TOML"
    fi
    rm -rf "$TMP_DIR"
}
trap cleanup EXIT

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

assert_no_php_warnings() {
    local body_file="$1"
    local label="$2"
    if grep -Eqi '(PHP Warning|PHP Notice|PHP Deprecated|Fatal error|Uncaught )' "$body_file"; then
        echo "--- body ($label) ---" >&2
        cat "$body_file" >&2
        fail "PHP warning/error leaked in response for $label"
    fi
}

USE_SIDECAR="${XAO_SMOKE_USE_SIDECAR:-0}"
if [[ "$USE_SIDECAR" != "1" ]]; then
    if "$PHC" run -r 'exit(extension_loaded("xsl") ? 0 : 1);' >/dev/null 2>&1; then
        echo "==> Native PHC XSLTProcessor (xsl3, default build) detected: running in ZERO-SIDECAR mode"
    else
        echo "==> Native PHC XSLTProcessor not enabled: falling back to loopback XSLT 3.0 sidecar"
        USE_SIDECAR="1"
    fi
fi

if [[ "$USE_SIDECAR" == "1" ]]; then
    echo "==> Starting loopback XSLT 3.0 sidecar on 127.0.0.1:${SIDECAR_PORT}"
    ./tools/xslt-sidecar/run.sh --port "$SIDECAR_PORT" --stylesheet-root stylesheets >"$TMP_DIR/sidecar.log" 2>&1 &
    SIDECAR_PID=$!

    sidecar_ready=0
    for _ in $(seq 1 40); do
        if curl -sf "http://127.0.0.1:${SIDECAR_PORT}/health" >/dev/null 2>&1; then
            sidecar_ready=1
            break
        fi
        sleep 0.2
    done
    [[ $sidecar_ready -eq 1 ]] || { cat "$TMP_DIR/sidecar.log" >&2; fail "XSLT sidecar failed to start"; }
fi

run_mode_suite() {
    local mode="$1"
    echo "==> Testing phc serve in mode=${mode}"

    TMP_TOML="$ROOT_DIR/.phc.smoke.${mode}.$$.toml"
    # Use workers = 1 in worker mode so consecutive requests deterministically reuse the same worker thread
    local worker_count=2
    if [[ "$mode" == "worker" ]]; then
        worker_count=1
    fi

    if [[ "$USE_SIDECAR" == "1" ]]; then
        sed -e "s/127\.0\.0\.1:8080/127.0.0.1:${HTTP_PORT}/" \
            -e "s/mode = \"isolate\"/mode = \"${mode}\"/" \
            -e "s/workers = [0-9]\+/workers = ${worker_count}/" \
            -e "s/allow_network = false/allow_network = true/" \
            "$ROOT_DIR/phc.toml" > "$TMP_TOML"
    else
        sed -e "s/127\.0\.0\.1:8080/127.0.0.1:${HTTP_PORT}/" \
            -e "s/mode = \"isolate\"/mode = \"${mode}\"/" \
            -e "s/workers = [0-9]\+/workers = ${worker_count}/" \
            "$ROOT_DIR/phc.toml" > "$TMP_TOML"
    fi

    "$PHC" serve "$TMP_TOML" >"$TMP_DIR/phc-${mode}.log" 2>&1 &
    PHC_PID=$!

    local phc_ready=0
    for _ in $(seq 1 40); do
        if curl -sf "${BASE_URL}/_phc/health" >/dev/null 2>&1; then
            phc_ready=1
            break
        fi
        sleep 0.2
    done
    [[ $phc_ready -eq 1 ]] || { cat "$TMP_DIR/phc-${mode}.log" >&2; fail "phc serve (${mode}) failed to start"; }

    local code body headers cookies

    # 1. /_phc/health and /health
    code="$(curl -sS -o "$TMP_DIR/phc_health.out" -w '%{http_code}' "${BASE_URL}/_phc/health")"
    [[ "$code" == "200" ]] || fail "[${mode}] /_phc/health expected 200, got $code"

    code="$(curl -sS -o "$TMP_DIR/app_health.out" -w '%{http_code}' "${BASE_URL}/health")"
    [[ "$code" == "200" ]] || fail "[${mode}] /health expected 200, got $code"
    grep -q '"framework":"Xao"' "$TMP_DIR/app_health.out" || fail "[${mode}] /health missing framework marker"

    # 2. HTML catalog index (XSLT 3.0)
    body="$TMP_DIR/index-${mode}.html"
    code="$(curl -sS -o "$body" -w '%{http_code}' "${BASE_URL}/")"
    [[ "$code" == "200" ]] || fail "[${mode}] / expected 200, got $code"
    assert_no_php_warnings "$body" "${mode} /"
    grep -q '<html' "$body" || fail "[${mode}] / missing <html"
    grep -q 'Xao Reference Catalog' "$body" || fail "[${mode}] / missing title"
    grep -q 'xao-domdoc' "$body" || fail "[${mode}] / missing DB-backed xao-domdoc item"

    # 3. Filtered catalog index
    body="$TMP_DIR/cat-core-${mode}.html"
    code="$(curl -sS -o "$body" -w '%{http_code}' "${BASE_URL}/catalog?category=core")"
    [[ "$code" == "200" ]] || fail "[${mode}] /catalog?category=core expected 200, got $code"
    assert_no_php_warnings "$body" "${mode} /catalog?category=core"
    grep -q 'xao-domdoc' "$body" || fail "[${mode}] filtered catalog missing xao-domdoc"
    if grep -q 'phc-worker-mode' "$body"; then
        fail "[${mode}] filtered catalog leaked non-core item"
    fi

    # 4. XML catalog endpoint
    body="$TMP_DIR/catalog-${mode}.xml"
    headers="$TMP_DIR/catalog-${mode}.hdr"
    code="$(curl -sS -D "$headers" -o "$body" -w '%{http_code}' "${BASE_URL}/catalog.xml")"
    [[ "$code" == "200" ]] || fail "[${mode}] /catalog.xml expected 200, got $code"
    assert_no_php_warnings "$body" "${mode} /catalog.xml"
    grep -qi '^content-type:.*application/xml' "$headers" || fail "[${mode}] /catalog.xml missing application/xml Content-Type"
    grep -q '<slug>xao-domdoc</slug>' "$body" || fail "[${mode}] /catalog.xml missing xao-domdoc"

    # 5. Item detail + Session + CSRF POST (missing -> 403, invalid -> 403, valid -> 201)
    cookies="$TMP_DIR/cookies-${mode}.txt"
    body="$TMP_DIR/detail-${mode}.html"
    code="$(curl -sS -c "$cookies" -o "$body" -w '%{http_code}' "${BASE_URL}/catalog/xao-domdoc")"
    [[ "$code" == "200" ]] || fail "[${mode}] /catalog/xao-domdoc expected 200, got $code"
    assert_no_php_warnings "$body" "${mode} /catalog/xao-domdoc"

    local csrf_token
    csrf_token="$(sed -n 's/.*name="csrf_token" value="\([a-f0-9]\{64\}\)".*/\1/p' "$body" | head -n 1)"
    [[ -n "$csrf_token" ]] || fail "[${mode}] could not extract 64-char CSRF token from detail page"

    # Missing CSRF -> 403
    code="$(curl -sS -b "$cookies" -o "$TMP_DIR/post-nocsrf.out" -w '%{http_code}' \
        -X POST -d "author=Smoke&note=NoCsrf" "${BASE_URL}/catalog/xao-domdoc/notes")"
    [[ "$code" == "403" ]] || fail "[${mode}] POST without CSRF expected 403, got $code"

    # Invalid CSRF -> 403
    code="$(curl -sS -b "$cookies" -o "$TMP_DIR/post-badcsrf.out" -w '%{http_code}' \
        -X POST -d "csrf_token=deadbeef&author=Smoke&note=BadCsrf" "${BASE_URL}/catalog/xao-domdoc/notes")"
    [[ "$code" == "403" ]] || fail "[${mode}] POST with invalid CSRF expected 403, got $code"

    # Valid CSRF -> 201
    local note_marker="SmokeNote-${mode}-$$"
    body="$TMP_DIR/post-ok-${mode}.html"
    code="$(curl -sS -b "$cookies" -o "$body" -w '%{http_code}' \
        -X POST -d "csrf_token=${csrf_token}&author=SmokeTester&note=${note_marker}" \
        "${BASE_URL}/catalog/xao-domdoc/notes")"
    [[ "$code" == "201" ]] || fail "[${mode}] POST with valid CSRF expected 201, got $code"
    assert_no_php_warnings "$body" "${mode} POST valid CSRF"
    grep -q "$note_marker" "$body" || fail "[${mode}] POST response missing saved note marker"

    # 6. Error pages & security controls
    code="$(curl -sS -o "$TMP_DIR/err-404.html" -w '%{http_code}' "${BASE_URL}/does-not-exist")"
    [[ "$code" == "404" ]] || fail "[${mode}] /does-not-exist expected 404, got $code"

    code="$(curl -sS --path-as-is -o "$TMP_DIR/err-trav.html" -w '%{http_code}' "${BASE_URL}/catalog/..%2Fetc%2Fpasswd")"
    [[ "$code" == "403" ]] || fail "[${mode}] traversal slug expected 403, got $code"

    code="$(curl -sS -o "$TMP_DIR/err-badslug.html" -w '%{http_code}' "${BASE_URL}/catalog/BAD_SLUG!")"
    [[ "$code" == "400" ]] || fail "[${mode}] invalid slug expected 400, got $code"

    code="$(curl -sS -o "$TMP_DIR/err-debug.html" -w '%{http_code}' "${BASE_URL}/catalog?xao:XML=1")"
    [[ "$code" == "403" ]] || fail "[${mode}] ?xao:XML=1 with debug disabled expected 403, got $code"

    # 7. Worker-isolation check (sequential requests must not leak request-scoped state)
    local iso1="$TMP_DIR/iso1-${mode}.html"
    local iso2="$TMP_DIR/iso2-${mode}.html"
    local iso3="$TMP_DIR/iso3-${mode}.html"

    code="$(curl -sS -o "$iso1" -w '%{http_code}' "${BASE_URL}/catalog?tag=worker-iso-alpha")"
    [[ "$code" == "200" ]] || fail "[${mode}] iso1 expected 200, got $code"
    grep -q 'data-request-tag="worker-iso-alpha"' "$iso1" || fail "[${mode}] iso1 missing worker-iso-alpha"

    code="$(curl -sS -o "$iso2" -w '%{http_code}' "${BASE_URL}/catalog?tag=worker-iso-beta")"
    [[ "$code" == "200" ]] || fail "[${mode}] iso2 expected 200, got $code"
    grep -q 'data-request-tag="worker-iso-beta"' "$iso2" || fail "[${mode}] iso2 missing worker-iso-beta"
    if grep -q 'worker-iso-alpha' "$iso2"; then
        fail "[${mode}] worker state leaked from iso1 into iso2"
    fi

    code="$(curl -sS -o "$iso3" -w '%{http_code}' "${BASE_URL}/catalog")"
    [[ "$code" == "200" ]] || fail "[${mode}] iso3 expected 200, got $code"
    grep -q 'data-request-tag=""' "$iso3" || fail "[${mode}] iso3 leaked previous request tag"

    echo "  PASS: phc serve (${mode}) — all HTTP, XSLT 3.0, DB, CSRF, security, and isolation checks passed"

    kill "$PHC_PID" 2>/dev/null || true
    wait "$PHC_PID" 2>/dev/null || true
    PHC_PID=""
    rm -f "$TMP_TOML"
    TMP_TOML=""
}

run_mode_suite isolate
run_mode_suite worker

echo "ALL PASS: scripts/smoke-serve.sh (isolate + worker)"
