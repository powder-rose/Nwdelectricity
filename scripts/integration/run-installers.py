#!/usr/bin/env python3
"""Run the installer integration fixture on fresh, isolated Docker containers."""

from __future__ import annotations

import argparse
import json
from pathlib import Path
import re
import secrets
import subprocess
import sys
import tempfile
import time

ROOT = Path(__file__).resolve().parents[2]
MANIFEST = "scripts/integration/installer-files.json"
TEST = "scripts/integration/installer-fixture.php"
MYSQL_IMAGE = "mysql:5.7.44"
DB = "nwd_installer_fixture"
MARKERS = {
    "INSTALLER_SCHEMA_INTEGRATION_OK",
    "INSTALLER_SERVICE_INTEGRATION_OK",
    "INSTALLER_LIBRARY_INTEGRATION_OK",
}


def run(args: list[str], label: str, *, timeout: int = 60) -> bytes:
    try:
        proc = subprocess.run(args, cwd=ROOT, stdin=subprocess.DEVNULL,
                              stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                              timeout=timeout, check=False)
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise RuntimeError(f"{label}: {type(exc).__name__}") from exc
    if proc.returncode:
        # Never echo command arguments or environment values.
        raise RuntimeError(f"{label}: exit={proc.returncode}")
    return proc.stdout


def snapshot(destination: Path) -> str:
    run(["git", "diff", "--quiet", "--"], "Unstaged tracked changes")
    run([sys.executable, "scripts/check-repository.py"], "Repository check", timeout=120)
    tree = run(["git", "write-tree"], "Git index snapshot").decode("ascii").strip()
    if not re.fullmatch(r"[a-f0-9]{40}", tree):
        raise RuntimeError("Unexpected Git tree")
    manifest = run(["git", "cat-file", "blob", f"{tree}:{MANIFEST}"], "Fixture manifest")
    paths = json.loads(manifest)
    if not isinstance(paths, list) or not paths or len(paths) != len(set(paths)):
        raise RuntimeError("Invalid fixture manifest")
    for path in paths:
        if not isinstance(path, str) or not re.fullmatch(
            r"(?:scripts|redaktsiya/lib|custom/energo/themes)/[a-zA-Z0-9_/-]+\.php", path
        ) or ".." in path:
            raise RuntimeError("Unsafe fixture manifest path")
    for path in [MANIFEST, TEST, *paths]:
        dest = destination / path
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_bytes(run(["git", "cat-file", "blob", f"{tree}:{path}"], "Read tracked fixture source"))
    return tree


def image_id(name: str) -> str:
    result = run(["docker", "image", "inspect", "--format", "{{.Id}}", name],
                 "Required local image missing: " + name).decode("ascii").strip()
    if not re.fullmatch(r"sha256:[a-f0-9]{64}", result):
        raise RuntimeError("Unexpected image ID")
    return result


def docker_id(args: list[str], label: str) -> str:
    value = run(["docker", *args], label).decode("ascii").strip()
    if not re.fullmatch(r"[a-f0-9]{64}", value):
        raise RuntimeError("Unexpected Docker resource ID: " + label)
    return value


def cleanup(containers: list[str], network: str | None) -> bool:
    ok = True
    for container in reversed(containers):
        try:
            run(["docker", "rm", "-f", "-v", container], "Remove fixture container")
        except RuntimeError:
            print("INSTALLER_INTEGRATION_CLEANUP_FAILED=container:" + container, file=sys.stderr)
            ok = False
    if network:
        try:
            run(["docker", "network", "rm", network], "Remove fixture network")
        except RuntimeError:
            print("INSTALLER_INTEGRATION_CLEANUP_FAILED=network:" + network, file=sys.stderr)
            ok = False
    return ok


def wait_db(container: str) -> None:
    deadline = time.monotonic() + 120
    command = [
        "docker", "exec", container, "sh", "-c",
        'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 '
        '-u "$MYSQL_USER" -D "$MYSQL_DATABASE" -N -e "SELECT 1"',
    ]
    while time.monotonic() < deadline:
        try:
            result = run(command, "Wait for fixture MySQL", timeout=5)
            if result.strip() == b"1":
                return
        except RuntimeError:
            pass
        time.sleep(2)
    raise RuntimeError("Disposable MySQL did not become ready")


def execute(source: Path, php: str, mysql: str) -> None:
    token = secrets.token_hex(12)
    name = "nwd-installer-it-" + token
    password = "fixture-" + secrets.token_hex(16)
    root_password = "fixture-" + secrets.token_hex(16)
    label = "nwd.installer.fixture=" + token
    containers: list[str] = []
    network = None
    finished = False
    try:
        # Dedicated internal bridge, no published ports, no existing volumes.
        network = docker_id(["network", "create", "--internal", "--label", label, name],
                            "Create fixture network")
        db = docker_id(["create", "--name", name + "-db", "--label", label,
                        "--network", network, "--network-alias", "installer-db",
                        "--tmpfs", "/var/lib/mysql:rw,size=512m",
                        "-e", "MYSQL_ROOT_PASSWORD=" + root_password,
                        "-e", "MYSQL_DATABASE=" + DB, "-e", "MYSQL_USER=" + DB,
                        "-e", "MYSQL_PASSWORD=" + password, mysql], "Create fixture MySQL")
        containers.append(db)
        run(["docker", "start", db], "Start fixture MySQL")
        wait_db(db)
        print("INSTALLER_INTEGRATION_DATABASE_READY", flush=True)

        # Only the reviewed Git-index subset is mounted, read-only. The PHP
        # service cannot see project config, existing local DB volumes or secrets.
        mount = f"type=bind,source={source},target=/fixture-source,readonly"
        web = docker_id(["create", "--name", name + "-php", "--label", label,
                         "--network", network, "--read-only",
                         "--tmpfs", "/tmp:rw,size=64m",
                         "--mount", mount, "-w", "/fixture-source",
                         "-e", "NWD_LOCAL=1", "-e", "NWD_INSTALLER_FIXTURE=1",
                         "-e", "NWD_INSTALLER_DB_HOST=installer-db",
                         "-e", "NWD_INSTALLER_DB_PORT=3306",
                         "-e", "NWD_INSTALLER_DB_PASSWORD=" + password,
                         "--entrypoint", "php", php,
                         "-d", "display_errors=stderr", "-d", "log_errors=0",
                         "-d", "sys_temp_dir=/tmp", "/fixture-source/" + TEST], "Create fixture PHP")
        containers.append(web)
        # Capture output even if PHP fails, without displaying the Docker command.
        proc = subprocess.run(["docker", "start", "-a", web], cwd=ROOT,
                              stdin=subprocess.DEVNULL, capture_output=True,
                              timeout=480, check=False)
        out = proc.stdout.decode("utf-8", errors="replace")
        err = proc.stderr.decode("utf-8", errors="replace")
        # These are disposable credentials; redact them nonetheless.
        for value in (password, root_password):
            out = out.replace(value, "[fixture]")
            err = err.replace(value, "[fixture]")
        if out:
            print(out.rstrip(), flush=True)
        if err:
            print(err.rstrip(), file=sys.stderr, flush=True)
        state = run(["docker", "inspect", "--format", "{{.State.Status}}:{{.State.ExitCode}}", web],
                    "Verify fixture PHP exit").decode("ascii").strip()
        lines = out.splitlines()
        if (proc.returncode or state != "exited:0" or err.strip() or not MARKERS.issubset(lines)
                or not any(re.fullmatch(r"INSTALLER_INTEGRATION_OK=[1-9][0-9]*", line) for line in lines)):
            raise RuntimeError("Installer integration tests failed")
        finished = True
    finally:
        cleaned = cleanup(containers, network)
    if not finished or not cleaned:
        raise RuntimeError("Installer integration did not finish and clean up")
    print("INSTALLER_INTEGRATION_CLEANUP_OK", flush=True)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php-image", default="nwd-php84-lab-web",
                        help="Existing local PHP CLI image with mysqli, json and mbstring")
    args = parser.parse_args()
    try:
        php = image_id(args.php_image)
        mysql = image_id(MYSQL_IMAGE)
        with tempfile.TemporaryDirectory(prefix="nwd-installer-it-") as directory:
            source = Path(directory).resolve()
            if "," in str(source):
                raise RuntimeError("Fixture temp path contains a Docker mount separator")
            tree = snapshot(source)
            print("INSTALLER_INTEGRATION_SNAPSHOT=" + tree, flush=True)
            execute(source, php, mysql)
        return 0
    except (OSError, RuntimeError, ValueError, TypeError, subprocess.TimeoutExpired) as exc:
        # Our RuntimeErrors contain labels only; other exceptions can contain
        # command arguments. Do not display those.
        detail = str(exc) if isinstance(exc, RuntimeError) else type(exc).__name__
        print("INSTALLER_INTEGRATION_RUN_FAILED=" + detail, file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
