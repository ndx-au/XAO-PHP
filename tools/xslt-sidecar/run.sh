#!/usr/bin/env bash
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VENV="$DIR/.venv"

if [[ ! -x "$VENV/bin/python" ]]; then
    if command -v uv >/dev/null 2>&1; then
        uv venv "$VENV"
        uv pip install --python "$VENV/bin/python" saxonche
    else
        python3 -m venv "$VENV"
        "$VENV/bin/pip" install --quiet saxonche
    fi
fi

exec "$VENV/bin/python" "$DIR/server.py" "$@"
