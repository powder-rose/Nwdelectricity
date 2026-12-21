#!/usr/bin/env python3
"""Run the reviewed, offline regression suite. Never activate a release or install a DB."""

from __future__ import annotations

import argparse
from dataclasses import dataclass
import json
from pathlib import Path
import re
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[1]
MANIFEST = ROOT / "scripts/quality-gate-tests.json"
# The suite uses stubbed network and SQL adapters, except for in-memory SQLite.
# These flags add defense in depth; they are not a general-purpose sandbox.
PHP_OFFLINE_FLAGS = [
    "-d", "display_errors=stderr",
    "-d", "log_errors=0",
    "-d", "allow_url_fopen=0",
    "-d", "disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,mysqli_connect,mysqli_real_connect",
    "-d", "disable_classes=mysqli",
]
PHP_PROBE = (
    'if(PHP_MAJOR_VERSION!==7||PHP_MINOR_VERSION!==3){'
    'fwrite(STDERR,"Expected PHP 7.3, got ".PHP_VERSION.PHP_EOL);exit(2);}'
    'foreach(array("dom","libxml","mbstring","json","pdo_sqlite") as $ext){'
    'if(!extension_loaded($ext)){fwrite(STDERR,"Missing PHP extension: ".$ext.PHP_EOL);exit(2);}}'
    'echo "QUALITY_PHP_ENV_OK".PHP_EOL;'
)


@dataclass(frozen=True)
class Case:
    path: str
    args: tuple[str, ...]
    markers: tuple[str, ...]

    @property
    def name(self) -> str:
        return " ".join((self.path, *self.args))


def load_cases(root: Path = ROOT) -> list[Case]:
    raw = json.loads((root / "scripts/quality-gate-tests.json").read_text(encoding="utf-8"))
    if not isinstance(raw, list) or not raw:
        raise ValueError("The test manifest must be a non-empty array.")
    cases = []
    seen = set()
    for entry in raw:
        if not isinstance(entry, dict) or set(entry) != {"path", "args", "markers"}:
            raise ValueError("Invalid manifest entry.")
        path, args, markers = entry["path"], entry["args"], entry["markers"]
        if not isinstance(path, str) or not re.fullmatch(
            r"(?:scripts/test-[a-z0-9-]+\.php|tools/article-sort/test-list\.php)", path
        ):
            raise ValueError("The manifest accepts only reviewed offline test paths.")
        target = root / path
        if not target.is_file() or target.is_symlink() or root.resolve() not in target.resolve().parents:
            raise ValueError(f"Missing or unsafe test file: {path}")
        if args not in ([], ["--mobile"]) or (args and not path.endswith("-shell.php")):
            raise ValueError(f"Invalid offline arguments: {path}")
        if not isinstance(markers, list) or not markers or any(
            not isinstance(m, str) or not re.fullmatch(r"[A-Z][A-Z_0-9]*_OK(?:=|=desktop|=mobile)?", m)
            for m in markers
        ):
            raise ValueError(f"Invalid expected success markers: {path}")
        if path.endswith("-shell.php"):
            expected = "=mobile" if args else "=desktop"
            if len(markers) != 1 or not markers[0].endswith("_SHELL_OK" + expected):
                raise ValueError(f"Invalid shell marker: {path}")
        elif any(m.endswith(("=desktop", "=mobile")) for m in markers):
            raise ValueError(f"Unexpected shell marker: {path}")
        case = Case(path, tuple(args), tuple(markers))
        if case.name in seen:
            raise ValueError(f"Duplicate test: {case.name}")
        seen.add(case.name)
        cases.append(case)

    # A new regression file must be reviewed/classified; do not silently omit it.
    expected_paths = {p.relative_to(root).as_posix() for p in (root / "scripts").glob("test-*.php")}
    expected_paths.add("tools/article-sort/test-list.php")
    expected_names = expected_paths | {
        f"{p} --mobile" for p in expected_paths if p.endswith("-shell.php")
    }
    if seen != expected_names:
        raise ValueError(
            f"Test manifest differs from the offline inventory. Missing: {sorted(expected_names - seen)}; "
            f"unexpected: {sorted(seen - expected_names)}. Review new tests before classifying them."
        )
    return cases


def marker_present(marker: str, output: str) -> bool:
    lines = output.splitlines()
    if marker.endswith("="):
        return any(re.fullmatch(re.escape(marker) + r"[1-9][0-9]*", line) for line in lines)
    return marker in lines


def run_command(
    label: str, command: list[str], markers: tuple[str, ...] = (), timeout: int = 120
) -> bool:
    start = time.monotonic()
    print(f"QUALITY_START={label}", flush=True)
    try:
        result = subprocess.run(
            command, cwd=ROOT, stdin=subprocess.DEVNULL, capture_output=True,
            encoding="utf-8", errors="replace", timeout=timeout, check=False,
        )
    except (OSError, subprocess.TimeoutExpired) as exc:
        print(f"QUALITY_FAILED={label}: {type(exc).__name__}", file=sys.stderr, flush=True)
        return False
    if result.stdout:
        print(result.stdout.rstrip(), flush=True)
    if result.stderr:
        print(result.stderr.rstrip(), file=sys.stderr, flush=True)
    missing = [marker for marker in markers if not marker_present(marker, result.stdout)]
    if result.returncode != 0 or missing:
        print(
            f"QUALITY_FAILED={label}: exit={result.returncode}; missing={missing}",
            file=sys.stderr, flush=True,
        )
        return False
    print(f"QUALITY_OK={label} ({time.monotonic() - start:.2f}s)", flush=True)
    return True


def php_command(mode: str) -> list[str]:
    if mode == "docker":
        return [
            "docker", "compose", "--env-file", ".local/docker.env", "-f",
            "compose.local.yaml", "exec", "-T", "-e", "NWD_LOCAL=1", "-w",
            "/var/www/html", "web", "php",
        ]
    return ["php"]


def run_php(cases: list[Case], mode: str) -> bool:
    prefix = php_command(mode)
    if not run_command("PHP 7.3 + extensions", prefix + ["-r", PHP_PROBE], ("QUALITY_PHP_ENV_OK",)):
        return False
    results = [
        run_command(case.name, prefix + PHP_OFFLINE_FLAGS + [case.path, *case.args], case.markers)
        for case in cases
    ]
    passed = sum(results)
    print(f"QUALITY_PHP_CASES={passed}/{len(results)}", flush=True)
    return all(results)


def run_frontend() -> bool:
    # CI installs the lockfile with npm ci. Do not fetch dependencies implicitly.
    if not run_command("Node 24", [
        "node", "-e",
        "if(process.versions.node.split('.')[0]!=='24')process.exit(2);console.log(process.version);",
    ]):
        return False
    results = [
        run_command("Google conversions", ["node", "--test", "scripts/test-google-conversions.cjs"]),
        run_command("Service page JS behavior", ["node", "--test", "scripts/test-service-page-behavior.cjs"]),
        run_command("Document views client", ["node", "scripts/test-document-views-client.cjs"],
                    ("DOCUMENT_LIBRARY_CLICKS_OK", "DOCUMENT_VIEWS_CLIENT_OK=")),
        run_command("Editor photo bank", ["node", "--test", "tools/panel-editor/tests/photo-lab.test.mjs"]),
        run_command("Article recovery", ["node", "--test", "tools/panel-editor/tests/article-recovery.test.mjs"]),
        run_command("Editor build (no writes)", ["node", "tools/panel-editor/build.mjs", "--check"],
                    ("EDITOR_BUILD_CHECK_OK",), timeout=180),
    ]
    print(f"QUALITY_FRONTEND_CASES={sum(results)}/{len(results)}", flush=True)
    return all(results)


def run_shell() -> bool:
    files = sorted((ROOT / "tools").glob("*/deploy-beget.sh"))
    if not files:
        raise ValueError("No deployment scripts found.")
    results = [
        run_command(p.relative_to(ROOT).as_posix(), ["bash", "-n", p.relative_to(ROOT).as_posix()])
        for p in files
    ]
    print(f"QUALITY_SHELL_CASES={sum(results)}/{len(results)}", flush=True)
    return all(results)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--suite", choices=("all", "php", "frontend", "shell"), default="all")
    parser.add_argument("--php-mode", choices=("native", "docker"), default="native")
    parser.add_argument("--list", action="store_true", help="List approved offline PHP cases without running them.")
    args = parser.parse_args()
    try:
        cases = load_cases()
        if args.list:
            print("\n".join(case.name for case in cases))
            print(f"QUALITY_PHP_MANIFEST_CASES={len(cases)}")
            return 0
        results = []
        if args.suite in ("all", "php"):
            results.append(run_php(cases, args.php_mode))
        if args.suite in ("all", "frontend"):
            results.append(run_frontend())
        if args.suite in ("all", "shell"):
            results.append(run_shell())
        if all(results):
            print(f"QUALITY_GATE_OK={args.suite}")
            return 0
        print(f"QUALITY_GATE_FAILED={args.suite}", file=sys.stderr)
        return 1
    except (OSError, ValueError, TypeError) as exc:
        print(f"QUALITY_GATE_ERROR={exc}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
