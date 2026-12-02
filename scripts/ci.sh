#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

PHP="${PHP_BIN:-php}"
if ! command -v "$PHP" >/dev/null 2>&1; then
    echo "ERROR: php binary not found (set PHP_BIN)" >&2
    exit 1
fi

echo "==> [1/3] PHP syntax check (php -l)"
LINT_COUNT=0
while IFS= read -r -d '' php_file; do
    "$PHP" -l "$php_file" >/dev/null
    LINT_COUNT=$((LINT_COUNT + 1))
done < <(find src public tests scripts -type f -name '*.php' -print0 | sort -z)
echo "  PASS: $LINT_COUNT PHP file(s) passed php -l"

echo "==> [2/3] PHP unit tests (tests/*_test.php)"
shopt -s nullglob
TESTS=(tests/*_test.php)
if [[ ${#TESTS[@]} -eq 0 ]]; then
    echo "ERROR: No test files found matching tests/*_test.php" >&2
    exit 1
fi

TEST_COUNT=0
for test_file in "${TESTS[@]}"; do
    "$PHP" "$test_file"
    TEST_COUNT=$((TEST_COUNT + 1))
done
echo "  PASS: $TEST_COUNT unit test file(s) passed"

echo "==> [3/3] Markdown relative-link check"
"$PHP" scripts/check-docs-links.php

echo "ALL CI CHECKS PASS ($LINT_COUNT linted, $TEST_COUNT test suites, docs links clean)"
