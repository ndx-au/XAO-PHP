#!/usr/bin/env python3
"""Hardened loopback XSLT 3.0 transformation sidecar for XAO-PHP (saxonche)."""

from __future__ import annotations

import argparse
import json
import os
import re
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import Any

from saxonche import PySaxonProcessor, PyXdmValue

DOCTYPE_RE = re.compile(r"<!\s*(DOCTYPE|ENTITY)\b", re.IGNORECASE)
ALLOWED_LOOPBACK_HOSTS = {"127.0.0.1", "localhost", "::1"}


class StylesheetError(Exception):
    def __init__(self, status: int, code: str, message: str) -> None:
        super().__init__(message)
        self.status = status
        self.code = code
        self.message = message


class XsltEngine:
    def __init__(self, stylesheet_root: str) -> None:
        real_root = os.path.realpath(stylesheet_root)
        if not os.path.isdir(real_root):
            raise ValueError(f"Stylesheet root is not a directory: {stylesheet_root}")
        self.stylesheet_root = real_root
        self._lock = threading.Lock()
        self._proc = PySaxonProcessor(license=False)
        self._xslt = self._proc.new_xslt30_processor()
        self._cache: dict[str, tuple[int, Any]] = {}
        self.cache_hits = 0
        self.cache_misses = 0

    @property
    def version(self) -> str:
        return str(self._proc.version)

    def resolve_stylesheet(self, rel_path: str) -> str:
        if not isinstance(rel_path, str) or not rel_path or "\x00" in rel_path:
            raise StylesheetError(400, "XSLT_INVALID_PATH", "Invalid stylesheet path.")
        if "\\" in rel_path or rel_path.startswith("/"):
            raise StylesheetError(403, "XSLT_PATH_TRAVERSAL", "Path traversal is not allowed.")
        for seg in rel_path.split("/"):
            if seg == "..":
                raise StylesheetError(403, "XSLT_PATH_TRAVERSAL", "Path traversal is not allowed.")

        candidate = os.path.join(self.stylesheet_root, rel_path)
        resolved = os.path.realpath(candidate)
        root_prefix = self.stylesheet_root + os.sep
        if not resolved.startswith(root_prefix):
            raise StylesheetError(403, "XSLT_PATH_TRAVERSAL", "Stylesheet escapes configured root.")
        if not os.path.isfile(resolved):
            raise StylesheetError(404, "XSLT_STYLESHEET_NOT_FOUND", "Stylesheet not found.")
        return resolved

    def _get_executable(self, canonical_path: str) -> tuple[Any, bool]:
        mtime_ns = os.stat(canonical_path).st_mtime_ns
        cached = self._cache.get(canonical_path)
        if cached is not None and cached[0] == mtime_ns:
            self.cache_hits += 1
            return cached[1], True

        self.cache_misses += 1
        try:
            executable = self._xslt.compile_stylesheet(stylesheet_file=canonical_path)
        except Exception:
            raise StylesheetError(500, "XSLT_COMPILE_ERROR", "Failed to compile stylesheet.")

        if executable is None:
            raise StylesheetError(500, "XSLT_COMPILE_ERROR", "Failed to compile stylesheet.")

        self._cache[canonical_path] = (mtime_ns, executable)
        return executable, False

    def transform(self, xml_text: str, stylesheet: str, params: dict[str, Any]) -> tuple[str, bool]:
        if not isinstance(xml_text, str) or not xml_text.strip():
            raise StylesheetError(400, "XML_EMPTY", "XML payload must be a non-empty string.")
        if DOCTYPE_RE.search(xml_text):
            raise StylesheetError(
                400,
                "XML_DOCTYPE_FORBIDDEN",
                "DOCTYPE and ENTITY declarations are disabled.",
            )

        canonical_path = self.resolve_stylesheet(stylesheet)

        with self._lock:
            executable, cache_hit = self._get_executable(canonical_path)
            try:
                xdm_node = self._proc.parse_xml(xml_text=xml_text)
            except Exception:
                raise StylesheetError(400, "XML_PARSE_ERROR", "Malformed XML input.")

            if xdm_node is None:
                raise StylesheetError(400, "XML_PARSE_ERROR", "Malformed XML input.")

            executable.clear_parameters()
            for key, value in params.items():
                if not isinstance(key, str) or not key:
                    continue
                xdm_val: PyXdmValue = self._proc.make_string_value(str(value))
                executable.set_parameter(key, xdm_val)

            try:
                result = executable.transform_to_string(xdm_node=xdm_node)
            except Exception:
                raise StylesheetError(500, "XSLT_TRANSFORM_ERROR", "XSLT transformation failed.")

            if result is None:
                raise StylesheetError(500, "XSLT_TRANSFORM_ERROR", "XSLT transformation returned no output.")

            return str(result), cache_hit

    def stats(self) -> dict[str, Any]:
        with self._lock:
            return {
                "status": "ok",
                "engine": "saxonche",
                "version": self.version,
                "cache_entries": len(self._cache),
                "cache_hits": self.cache_hits,
                "cache_misses": self.cache_misses,
            }


def make_handler(engine: XsltEngine) -> type[BaseHTTPRequestHandler]:
    class XsltHandler(BaseHTTPRequestHandler):
        def log_message(self, format: str, *args: Any) -> None:
            # Keep stderr clean unless XAO_XSLT_DEBUG=1
            if os.environ.get("XAO_XSLT_DEBUG") == "1":
                super().log_message(format, *args)

        def _send_json(self, status: int, payload: dict[str, Any]) -> None:
            body = json.dumps(payload).encode("utf-8")
            self.send_response(status)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_GET(self) -> None:
            if self.path == "/health":
                self._send_json(200, engine.stats())
                return
            self._send_json(404, {"error": "Not found", "code": "NOT_FOUND"})

        def do_POST(self) -> None:
            if self.path != "/transform":
                self._send_json(404, {"error": "Not found", "code": "NOT_FOUND"})
                return

            try:
                content_length = int(self.headers.get("Content-Length", "0"))
            except ValueError:
                self._send_json(400, {"error": "Invalid Content-Length", "code": "BAD_REQUEST"})
                return

            if content_length <= 0 or content_length > 10 * 1024 * 1024:
                self._send_json(400, {"error": "Invalid payload size", "code": "BAD_REQUEST"})
                return

            raw = self.rfile.read(content_length)
            try:
                data = json.loads(raw.decode("utf-8"))
            except Exception:
                self._send_json(400, {"error": "Invalid JSON body", "code": "BAD_JSON"})
                return

            if not isinstance(data, dict):
                self._send_json(400, {"error": "JSON body must be an object", "code": "BAD_JSON"})
                return

            xml_text = data.get("xml", "")
            stylesheet = data.get("stylesheet", "")
            params = data.get("params", {})
            if not isinstance(params, dict):
                self._send_json(400, {"error": "params must be an object", "code": "BAD_PARAMS"})
                return

            try:
                output, cache_hit = engine.transform(xml_text, stylesheet, params)
            except StylesheetError as exc:
                self._send_json(exc.status, {"error": exc.message, "code": exc.code})
                return
            except Exception:
                self._send_json(500, {"error": "Internal transformation error", "code": "INTERNAL_ERROR"})
                return

            body = output.encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.send_header("X-XAO-Cache", "HIT" if cache_hit else "MISS")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

    return XsltHandler


def main() -> int:
    parser = argparse.ArgumentParser(description="XAO-PHP Loopback XSLT 3.0 Sidecar")
    parser.add_argument("--host", default=os.environ.get("XAO_XSLT_HOST", "127.0.0.1"))
    parser.add_argument("--port", type=int, default=int(os.environ.get("XAO_XSLT_PORT", "8090")))
    parser.add_argument(
        "--stylesheet-root",
        default=os.environ.get(
            "STYLESHEET_ROOT",
            os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures"),
        ),
    )
    args = parser.parse_args()

    if args.host not in ALLOWED_LOOPBACK_HOSTS:
        print(f"ERROR: Refusing to bind non-loopback host: {args.host}", file=sys.stderr)
        return 2

    engine = XsltEngine(args.stylesheet_root)
    server = ThreadingHTTPServer((args.host, args.port), make_handler(engine))
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
