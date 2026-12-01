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

PHP="${PHP_BIN:-php}"
if ! command -v "$PHP" >/dev/null 2>&1; then
    echo "ERROR: php binary not found (set PHP_BIN)" >&2
    exit 1
fi

echo "==> [1/2] phc check (--exclude docs .)"
"$PHC" check --exclude docs .

echo "==> [2/2] Running unit tests with PHC vs PHP parity"
shopt -s nullglob
TESTS=(tests/*_test.php)
if [[ ${#TESTS[@]} -eq 0 ]]; then
    echo "ERROR: No test files found matching tests/*_test.php" >&2
    exit 1
fi

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

PASS_COUNT=0
for test_file in "${TESTS[@]}"; do
    phc_out="$TMP_DIR/phc.out"
    phc_err="$TMP_DIR/phc.err"
    php_out="$TMP_DIR/php.out"
    php_err="$TMP_DIR/php.err"

    set +e
    "$PHC" run "$test_file" >"$phc_out" 2>"$phc_err"
    phc_rc=$?
    "$PHP" "$test_file" >"$php_out" 2>"$php_err"
    php_rc=$?
    set -e

    if [[ $phc_rc -ne 0 ]]; then
        echo "FAIL: $test_file (phc run exited $phc_rc)" >&2
        cat "$phc_out" "$phc_err" >&2
        exit 1
    fi
    if [[ $php_rc -ne 0 ]]; then
        echo "FAIL: $test_file (php exited $php_rc)" >&2
        cat "$php_out" "$php_err" >&2
        exit 1
    fi
    if ! diff -u "$php_out" "$phc_out"; then
        echo "FAIL: $test_file stdout parity mismatch between php and phc" >&2
        exit 1
    fi
    if ! diff -u "$php_err" "$phc_err"; then
        echo "FAIL: $test_file stderr parity mismatch between php and phc" >&2
        exit 1
    fi

    echo "  PASS: $test_file (phc == php)"
    PASS_COUNT=$((PASS_COUNT + 1))
done

echo "ALL PASS: phc check + $PASS_COUNT parity test(s)"
