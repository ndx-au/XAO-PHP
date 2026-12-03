#!/usr/bin/env bash
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PORT="${XAO_XSLT_TEST_PORT:-18090}"
BASE="http://127.0.0.1:${PORT}"

"$DIR/run.sh" --host 127.0.0.1 --port "$PORT" --stylesheet-root "$DIR/fixtures" &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true; wait "$SERVER_PID" 2>/dev/null || true' EXIT

for _ in $(seq 1 40); do
    if curl -fsS "${BASE}/health" >/dev/null 2>&1; then
        break
    fi
    sleep 0.25
done

echo "==> 1. GET /health"
HEALTH="$(curl -fsS "${BASE}/health")"
echo "  $HEALTH"
echo "$HEALTH" | grep -q '"status": "ok"'

echo "==> 2. POST /transform (XSLT 3.0 + params, cache MISS then HIT)"
PAYLOAD='{"xml":"<page><title>Welcome</title><items><item id=\"1\">Alpha</item><item id=\"2\">Beta</item></items></page>","stylesheet":"page.xsl","params":{"siteTitle":"Xao Sidecar"}}'

HDR1="$(mktemp)"
OUT1="$(curl -sS -D "$HDR1" -o - -X POST -H 'Content-Type: application/json' -d "$PAYLOAD" "${BASE}/transform")"
grep -qi '^X-Xao-Cache: MISS' "$HDR1"
echo "$OUT1" | grep -q '<title>Xao Sidecar — Welcome</title>'
echo "$OUT1" | grep -q '<p class="item" data-id="1">Alpha</p>'
rm -f "$HDR1"

HDR2="$(mktemp)"
OUT2="$(curl -sS -D "$HDR2" -o - -X POST -H 'Content-Type: application/json' -d "$PAYLOAD" "${BASE}/transform")"
grep -qi '^X-Xao-Cache: HIT' "$HDR2"
[[ "$OUT1" == "$OUT2" ]]
rm -f "$HDR2"
echo "  PASS: XSLT 3.0 transform + cache MISS->HIT"

echo "==> 3. Known-bad: path traversal (../../etc/passwd)"
TRAV_STATUS="$(curl -sS -o /tmp/xao_trav.out -w '%{http_code}' -X POST -H 'Content-Type: application/json' \
    -d '{"xml":"<page/>","stylesheet":"../../etc/passwd","params":{}}' "${BASE}/transform")"
[[ "$TRAV_STATUS" == "403" ]]
! grep -q 'root:' /tmp/xao_trav.out
rm -f /tmp/xao_trav.out
echo "  PASS: path traversal rejected with HTTP $TRAV_STATUS"

echo "==> 4. Known-bad: XXE DOCTYPE payload"
XXE_STATUS="$(curl -sS -o /tmp/xao_xxe.out -w '%{http_code}' -X POST -H 'Content-Type: application/json' \
    -d '{"xml":"<!DOCTYPE foo [<!ENTITY xxe SYSTEM \"file:///etc/passwd\">]><page><title>&xxe;</title></page>","stylesheet":"page.xsl","params":{}}' "${BASE}/transform")"
[[ "$XXE_STATUS" == "400" ]]
! grep -q 'root:' /tmp/xao_xxe.out
rm -f /tmp/xao_xxe.out
echo "  PASS: XXE DOCTYPE rejected with HTTP $XXE_STATUS"

echo "==> 5. Known-bad: malformed XML"
BAD_STATUS="$(curl -sS -o /tmp/xao_bad.out -w '%{http_code}' -X POST -H 'Content-Type: application/json' \
    -d '{"xml":"<page><unclosed></page>","stylesheet":"page.xsl","params":{}}' "${BASE}/transform")"
[[ "$BAD_STATUS" == "400" ]]
! grep -qi 'Traceback' /tmp/xao_bad.out
rm -f /tmp/xao_bad.out
echo "  PASS: malformed XML rejected with HTTP $BAD_STATUS"

echo "ALL SIDECAR SMOKE TESTS PASSED"
