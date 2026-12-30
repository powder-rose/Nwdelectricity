#!/usr/bin/env python3
"""Run the reviewed, offline regression suite. Never activate a release or install a DB."""

from __future__ import annotations

import argparse
import base64
import binascii
import hashlib
from dataclasses import dataclass
import json
from pathlib import Path
import queue
import re
import shlex
import subprocess
import sys
import tempfile
import threading
import time
import uuid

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
PHP_CASE_TIMEOUT = 120
PHP_DOCKER_KILL_GRACE = 5
PHP_VERSIONS = ("7.3", "8.4")
PHP84_IMAGE = "nwd-php84-lab-web"


def php_probe(version: str) -> str:
    if version not in PHP_VERSIONS:
        raise ValueError(f"Unsupported PHP target: {version}")
    major, minor = version.split(".")
    return (
        f'if(PHP_MAJOR_VERSION!=={major}||PHP_MINOR_VERSION!=={minor}){{'
        f'fwrite(STDERR,"Expected PHP {version}, got ".PHP_VERSION.PHP_EOL);exit(2);}}'
        'foreach(array("dom","libxml","mbstring","json","pdo_sqlite") as $ext){'
        'if(!extension_loaded($ext)){fwrite(STDERR,"Missing PHP extension: ".$ext.PHP_EOL);exit(2);}}'
        'echo "QUALITY_PHP_RUNTIME=".PHP_VERSION.PHP_EOL;'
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
    covered = set()
    required_mobile_markers = {}
    for entry in raw:
        if not isinstance(entry, dict) or set(entry) not in (
            {"path", "args", "markers"}, {"path", "args", "markers", "covers"}
        ):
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
        if "covers" in entry:
            # Only a service public test can classify its embedded desktop shell
            # and renderer. Require all three actual success markers.
            match = re.fullmatch(r"scripts/test-([a-z0-9-]+)-public\.php", path)
            if not match or args:
                raise ValueError(f"Invalid embedded coverage: {path}")
            stem = match.group(1)
            prefix = stem.replace("-", "_").upper()
            render = f"scripts/test-{stem}-render.php"
            shell = f"scripts/test-{stem}-shell.php"
            if entry["covers"] != [render, shell] or markers != [
                f"{prefix}_RENDER_OK=", f"{prefix}_SHELL_OK=desktop", f"{prefix}_PUBLIC_BEHAVIOR_OK="
            ]:
                raise ValueError(f"Invalid embedded coverage or markers: {path}")
            for embedded in (render, shell):
                target = root / embedded
                if not target.is_file() or target.is_symlink() or root.resolve() not in target.resolve().parents:
                    raise ValueError(f"Missing or unsafe embedded test file: {embedded}")
                if embedded in covered:
                    raise ValueError(f"Duplicate embedded test: {embedded}")
                covered.add(embedded)
            required_mobile_markers[shell] = (f"{prefix}_RENDER_OK=", f"{prefix}_SHELL_OK=mobile")
        elif not path.endswith("-shell.php") and any(m.endswith(("=desktop", "=mobile")) for m in markers):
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
    if seen & covered:
        raise ValueError(f"Duplicate standalone and embedded tests: {sorted(seen & covered)}")
    classified = seen | covered
    if classified != expected_names:
        raise ValueError(
            f"Test manifest differs from the offline inventory. Missing: {sorted(expected_names - classified)}; "
            f"unexpected: {sorted(classified - expected_names)}. Review new tests before classifying them."
        )
    for case in cases:
        if case.path.endswith("-shell.php"):
            expected = "=mobile" if case.args else "=desktop"
            if case.path in required_mobile_markers:
                if case.args != ("--mobile",) or case.markers != required_mobile_markers[case.path]:
                    raise ValueError(f"Invalid embedded mobile shell markers: {case.path}")
            elif len(case.markers) != 1 or not case.markers[0].endswith("_SHELL_OK" + expected):
                raise ValueError(f"Invalid shell marker: {case.path}")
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
        print(f"QUALITY_FAILED={label}: {type(exc).__name__}: {exc}", file=sys.stderr, flush=True)
        return False
    return report_result(label, result.returncode, result.stdout, result.stderr, markers,
                         time.monotonic() - start)


def report_result(
    label: str, returncode: int, stdout: str, stderr: str,
    markers: tuple[str, ...], seconds: float,
) -> bool:
    if stdout:
        print(stdout.rstrip(), flush=True)
    if stderr:
        print(stderr.rstrip(), file=sys.stderr, flush=True)
    missing = [marker for marker in markers if not marker_present(marker, stdout)]
    if returncode != 0 or missing:
        print(
            f"QUALITY_FAILED={label}: exit={returncode}; missing={missing}",
            file=sys.stderr, flush=True,
        )
        return False
    print(f"QUALITY_OK={label} ({seconds:.2f}s)", flush=True)
    return True


def repository_htaccess_env() -> list[str]:
    # The PHP 7.3 Compose service may mount its own Apache configuration over
    # the checkout. Transfer only the tracked web access rules, never config.php
    # or other local/server configuration. Bound the Windows argument length.
    path = ROOT / ".htaccess"
    if not path.is_file() or path.is_symlink():
        raise ValueError("Missing or unsafe repository .htaccess.")
    source = path.read_bytes()
    if not 0 < len(source) <= 16384:
        raise ValueError("Invalid repository .htaccess size.")
    return [
        "-e", "NWD_QG_HTACCESS_B64=" + base64.b64encode(source).decode("ascii"),
        "-e", "NWD_QG_HTACCESS_SHA256=" + hashlib.sha256(source).hexdigest(),
    ]


def docker_prefix() -> list[str]:
    return [
        "docker", "compose", "--env-file", ".local/docker.env", "-f",
        "compose.local.yaml", "exec", "-T", "-e", "NWD_LOCAL=1",
        *repository_htaccess_env(), "-w", "/var/www/html", "web",
    ]


def docker84_command(name: str) -> list[str]:
    # The lab image supplies the runtime, NOT the lab's old source snapshot,
    # volumes, credentials, compose services or DB network. No image pulls.
    if "," in str(ROOT):
        raise ValueError("Docker bind path cannot contain a comma.")
    return [
        "docker", "run", "--rm", "--interactive", "--pull", "never",
        "--network", "none", "--name", name, "-e", "NWD_LOCAL=1",
        "--mount", f"type=bind,source={ROOT},target=/var/www/html,readonly",
        "-w", "/var/www/html", "--entrypoint", "bash", PHP84_IMAGE, "-s",
    ]


def cleanup_docker84(name: str) -> None:
    # Killing the client on a broken batch stream may leave a container alive.
    # This is our unique generated name, never an existing lab/local service.
    try:
        result = subprocess.run(
            ["docker", "rm", "-f", name], capture_output=True, timeout=20,
            encoding="utf-8", errors="replace", check=False,
        )
        if result.returncode == 0:
            print("QUALITY_PHP_DOCKER_CLEANUP_OK", flush=True)
        elif "No such container" not in result.stderr:
            print(f"QUALITY_PHP_DOCKER_CLEANUP_REVIEW={name}", file=sys.stderr, flush=True)
    except (OSError, subprocess.TimeoutExpired):
        print(f"QUALITY_PHP_DOCKER_CLEANUP_REVIEW={name}", file=sys.stderr, flush=True)


def php_command(mode: str) -> list[str]:
    if mode in ("docker", "docker-legacy"):
        return docker_prefix() + ["php"]
    return ["php"]


def docker_batch_script(cases: list[Case], php_version: str = "7.3") -> str:
    """Generate an offline, sequential worker for the Linux PHP container.

    Each PHP invocation is still independent and receives the old flags,
    working directory, arguments and /dev/null stdin. Only Docker transport
    is shared. The validated manifest is supplied by the host, not re-read
    in the worker. Base64 frames separate the test stdout and stderr, so a
    success marker on stderr or in a worker diagnostic cannot pass the test.
    """
    header = r"""set -eu
for tool in php timeout base64 mktemp rm grep; do
    command -v "$tool" >/dev/null 2>&1 || { printf 'Missing batch dependency: %s\n' "$tool" >&2; exit 2; }
done
# Verify the coreutils features before executing any tests.
timeout --kill-after=1s 2s true
[ "$(printf x | base64 -w0)" = eA== ]
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
# Linux /proc/uptime is monotonic, with centisecond resolution. No per-case
# date process and no dependence on when the Windows host reads a frame.
uptime_cs() {
    local whole fraction rest
    IFS='. ' read -r whole fraction rest </proc/uptime
    [[ "$whole" =~ ^[0-9]+$ && "$fraction" =~ ^[0-9]{2}$ ]] || { printf 'Invalid /proc/uptime\n' >&2; return 2; }
    printf '%s%s' "$whole" "$fraction"
}
uptime_cs >/dev/null
run_case() {
    local index=$1
    shift
    local rc=0 before after
    before=$(uptime_cs)
    printf 'START\t%s\n' "$index"
    timeout --kill-after=__GRACE__s __TIMEOUT__s "$@" </dev/null >"$tmp/stdout" 2>"$tmp/stderr" || rc=$?
    after=$(uptime_cs)
    printf 'RESULT\t%s\t%s\t%s\t' "$index" "$rc" "$((10#$after - 10#$before))"
    base64 -w0 "$tmp/stdout"
    printf '\t'
    base64 -w0 "$tmp/stderr"
    printf '\n'
    # Never begin the suite if the environment probe did not really pass.
    if [ "$index" = 0 ]; then
        [ "$rc" = 0 ] && grep -Fxq QUALITY_PHP_ENV_OK "$tmp/stdout" || exit 2
    fi
}
"""
    header = header.replace("__GRACE__", str(PHP_DOCKER_KILL_GRACE)).replace(
        "__TIMEOUT__", str(PHP_CASE_TIMEOUT)
    )
    commands = [shlex.join(["run_case", "0", "php", "-r", php_probe(php_version)])]
    for index, case in enumerate(cases, 1):
        commands.append(shlex.join(
            ["run_case", str(index), "php", *PHP_OFFLINE_FLAGS, case.path, *case.args]
        ))
    return header + "\n".join(commands) + "\n"


def read_batch_frames(pipe, events: queue.Queue) -> None:
    """Blocking pipe reads happen in a thread (also works on Windows)."""
    try:
        for line in pipe:
            events.put(line)
    except OSError as exc:
        events.put(exc)
    finally:
        events.put(None)


def next_batch_frame(events: queue.Queue, timeout: float):
    try:
        frame = events.get(timeout=timeout)
    except queue.Empty as exc:
        raise ValueError("Docker batch stopped responding (timeout)") from exc
    if isinstance(frame, OSError):
        raise ValueError(f"Docker batch output unreadable: {frame}") from frame
    if frame is None:
        return None
    if not frame.endswith(b"\n"):
        raise ValueError("Incomplete Docker batch frame")
    return frame.rstrip(b"\r\n").split(b"\t")


def decode_batch_result(frame, expected_index: int) -> tuple[int, float, str, str]:
    if (
        frame is None or len(frame) != 6 or frame[0] != b"RESULT"
        or frame[1] != str(expected_index).encode("ascii")
        or re.fullmatch(rb"[0-9]{1,3}", frame[2]) is None
        or int(frame[2]) > 255
        or re.fullmatch(rb"[0-9]{1,9}", frame[3]) is None
    ):
        raise ValueError(f"Missing, invalid or out-of-order result for PHP case {expected_index}")
    try:
        stdout = base64.b64decode(frame[4], validate=True).decode("utf-8", "replace")
        stderr = base64.b64decode(frame[5], validate=True).decode("utf-8", "replace")
    except (binascii.Error, ValueError) as exc:
        raise ValueError(f"Invalid output encoding for PHP case {expected_index}") from exc
    return int(frame[2]), int(frame[3]) / 100, stdout, stderr


def run_docker_batch(
    cases: list[Case], timings: list[tuple[str, float]],
    command: list[str] | None = None, php_version: str = "7.3",
) -> bool:
    """One Docker transport; fail closed on a broken or incomplete result stream."""
    command = command if command is not None else docker_prefix() + ["bash", "-s"]
    expected = [(f"PHP {php_version} + extensions", ("QUALITY_PHP_ENV_OK",))] + [
        (case.name, case.markers) for case in cases
    ]
    results = []
    healthy = True
    probe_ok = False
    label = "PHP docker batch startup"
    # The worker is fed via a temporary file, not a long Windows argument
    # or a pipe that could deadlock while the child starts emitting output.
    # Docker stderr is spooled separately from the framed stdout.
    with tempfile.TemporaryFile() as script, tempfile.TemporaryFile() as diagnostics:
        script.write(docker_batch_script(cases, php_version).encode("utf-8"))
        script.seek(0)
        try:
            process = subprocess.Popen(
                command, cwd=ROOT, stdin=script, stdout=subprocess.PIPE,
                stderr=diagnostics,
            )
        except OSError as exc:
            print(f"QUALITY_FAILED={label}: {exc}", file=sys.stderr, flush=True)
            print(f"QUALITY_PHP_CASES=0/{len(cases)}", flush=True)
            return False
        events: queue.Queue = queue.Queue()
        reader = threading.Thread(target=read_batch_frames, args=(process.stdout, events), daemon=True)
        reader.start()
        try:
            # One deadline per expected case, plus explicit startup/exit
            # deadlines. The in-container timeout enforces each PHP limit
            # even if the outer Docker client disconnects.
            for index, (label, markers) in enumerate(expected):
                started = next_batch_frame(events, PHP_CASE_TIMEOUT if index == 0 else 15)
                if started != [b"START", str(index).encode("ascii")]:
                    raise ValueError(f"Missing or out-of-order start for PHP case {index}")
                print(f"QUALITY_START={label}", flush=True)
                frame = next_batch_frame(events, PHP_CASE_TIMEOUT + PHP_DOCKER_KILL_GRACE + 15)
                rc, seconds, stdout, stderr = decode_batch_result(frame, index)
                passed = report_result(label, rc, stdout, stderr, markers, seconds)
                if index == 0:
                    probe_ok = passed
                    if not probe_ok:
                        break
                else:
                    results.append(passed)
                    timings.append((label, seconds))
            label = "PHP docker batch completion"
            if next_batch_frame(events, 15) is not None:
                raise ValueError("Unexpected extra Docker batch output")
            rc = process.wait(timeout=15)
            if rc != 0:
                raise ValueError(f"Docker batch exit={rc}")
        except (ValueError, OSError, subprocess.TimeoutExpired) as exc:
            healthy = False
            print(f"QUALITY_FAILED={label}: {exc}", file=sys.stderr, flush=True)
        finally:
            if process.poll() is None:
                process.kill()
                process.wait()
            # EOF after the Docker process exits unblocks the reader.
            reader.join(timeout=5)
            if reader.is_alive():
                healthy = False
                print("QUALITY_FAILED=PHP docker batch: output reader did not finish",
                      file=sys.stderr, flush=True)
            else:
                process.stdout.close()
            diagnostics.seek(0)
            stderr = diagnostics.read().decode("utf-8", "replace")
            if stderr:
                print(stderr.rstrip(), file=sys.stderr, flush=True)
    print(f"QUALITY_PHP_CASES={sum(results)}/{len(cases)}", flush=True)
    return healthy and probe_ok and len(results) == len(cases) and all(results)


def run_php(cases: list[Case], mode: str, php_version: str = "7.3") -> bool:
    start = time.monotonic()
    timings: list[tuple[str, float]] = []
    docker_execs = 0
    if php_version not in PHP_VERSIONS:
        raise ValueError(f"Unsupported PHP target: {php_version}")
    if mode == "docker-legacy" and php_version != "7.3":
        raise ValueError("docker-legacy is only supported with PHP 7.3; use docker for PHP 8.4.")
    isolated = mode == "docker" and php_version == "8.4"
    runner = "docker84-isolated" if isolated else ("docker-batch" if mode == "docker" else mode)
    print(f"QUALITY_PHP_TARGET={php_version}", flush=True)
    print(f"QUALITY_PHP_RUNNER={runner}", flush=True)
    try:
        if mode == "docker":
            docker_execs = 1
            if isolated:
                name = "nwd-quality-php84-" + uuid.uuid4().hex
                command = docker84_command(name)
                passed = False
                try:
                    passed = run_docker_batch(cases, timings, command, php_version)
                    return passed
                finally:
                    if not passed:
                        cleanup_docker84(name)
            return run_docker_batch(cases, timings, php_version=php_version)
        prefix = php_command(mode)
        if mode == "docker-legacy":
            docker_execs += 1
        if not run_command(f"PHP {php_version} + extensions", prefix + ["-r", php_probe(php_version)],
                           ("QUALITY_PHP_ENV_OK",), timeout=PHP_CASE_TIMEOUT):
            return False
        results = []
        for case in cases:
            case_start = time.monotonic()
            if mode == "docker-legacy":
                docker_execs += 1
            results.append(run_command(
                case.name, prefix + PHP_OFFLINE_FLAGS + [case.path, *case.args],
                case.markers, timeout=PHP_CASE_TIMEOUT,
            ))
            timings.append((case.name, time.monotonic() - case_start))
        print(f"QUALITY_PHP_CASES={sum(results)}/{len(cases)}", flush=True)
        return all(results)
    finally:
        if mode in ("docker", "docker-legacy"):
            print(f"QUALITY_PHP_DOCKER_EXECS={docker_execs}", flush=True)
        print(f"QUALITY_PHP_TOTAL_SECONDS={time.monotonic() - start:.2f}", flush=True)
        for label, seconds in sorted(timings, key=lambda row: row[1], reverse=True)[:10]:
            print(f"QUALITY_PHP_SLOW={seconds:.2f}s {label}", flush=True)


def run_frontend() -> bool:
    # CI installs the lockfile with npm ci. Do not fetch dependencies implicitly.
    if not run_command("Node 24", [
        "node", "-e",
        "if(process.versions.node.split('.')[0]!=='24'){"
        "console.error('Expected Node.js 24, got '+process.version);process.exit(2);}"
        "console.log(process.version);",
    ]):
        return False
    results = [
        run_command("Google conversions", ["node", "--test", "scripts/test-google-conversions.cjs"]),
        run_command("Service page JS behavior", ["node", "--test", "scripts/test-service-page-behavior.cjs",
                                                     "scripts/test-services-directory.cjs"]),
        run_command("Public counters client", ["node", "scripts/test-document-views-client.cjs"],
                    ("DOCUMENT_LIBRARY_CLICKS_OK", "DOCUMENT_VIEWS_CLIENT_OK=", "TRAFFIC_CLIENT_OK")),
        run_command("Editor photo bank", ["node", "--test", "tools/panel-editor/tests/photo-lab.test.mjs",
                                          "tools/panel-editor/tests/photo-generation.test.mjs"]),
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
    parser.add_argument("--php-mode", choices=("native", "docker", "docker-legacy"), default="native",
                        help="docker: one container exec; docker-legacy: previous per-case exec for benchmarking")
    parser.add_argument("--php-version", choices=PHP_VERSIONS, default="7.3",
                        help="Expected PHP branch. Docker 8.4 uses the local lab image in an isolated container.")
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
            results.append(run_php(cases, args.php_mode, args.php_version))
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
