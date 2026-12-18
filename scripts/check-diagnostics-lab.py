#!/usr/bin/env python3
"""Read-only site checks plus disposable synthetic files in the local PHP 8.4 lab.

Never run a real worker, load config.php, submit a form or read an existing log.
No requests to external URLs, no redirects and no production deployment.
"""
from __future__ import annotations

import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import uuid

ROOT = Path(__file__).resolve().parents[1]
LAB = ROOT / ".local/php84-lab"
SITE = LAB / "site"
PROJECT = "nwd-php84-lab"
PORT = 8081
PRIVATE = "NWD_SYNTHETIC_WEB_PRIVATE_84"
GENERIC = "Панель временно недоступна. Проверьте подключение к базе и установку панели."


def require(ok: bool, label: str) -> None:
    if not ok:
        raise RuntimeError(label)


def run(args: list[str], data: str | None = None, expected: int = 0) -> bytes:
    result = subprocess.run(args, cwd=ROOT, input=None if data is None else data.encode("utf-8"),
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=35)
    require(result.returncode == expected, "DOCKER_COMMAND_FAILED")
    return result.stdout.strip()


def no_link(path: Path) -> None:
    info = path.lstat()
    require(not stat.S_ISLNK(info.st_mode) and not getattr(info, "st_file_attributes", 0) & 0x400,
            "UNSAFE_LAB_PATH")


def docker_json(container: str, template: str):
    return json.loads(run(["docker", "inspect", "--format", template, container]))


def verify_lab() -> str:
    # Docker must be local; don't direct file writes at a remote context.
    host = os.environ.get("DOCKER_HOST")
    if not host:
        host = json.loads(run(["docker", "context", "inspect", "--format", "{{json .Endpoints.docker.Host}}"]))
    require(isinstance(host, str) and host.startswith(("npipe://", "unix://")), "NONLOCAL_DOCKER")
    for path in (ROOT / ".local", LAB, SITE, LAB / "compose.json", LAB / "ready.json",
                 SITE / "redaktsiya", SITE / "redaktsiya/lib", SITE / "scripts"):
        no_link(path)
    config = json.loads((LAB / "compose.json").read_text(encoding="utf-8"))
    ready = json.loads((LAB / "ready.json").read_text(encoding="utf-8"))
    require(ready.get("project") == PROJECT, "WRONG_LAB_PROJECT")
    services = config.get("services", {})
    require(set(services) == {"web", "db", "proxy"} and
            set(services["web"].get("volumes", [])) == {"./site:/var/www/html", "cache:/var/www/html/cache", "temporary:/var/www/html/tmp"} and
            services["proxy"].get("ports") == [f"127.0.0.1:{PORT}:80"] and
            config.get("networks", {}).get("backend", {}).get("internal") is True,
            "UNRECOGNIZED_LAB_COMPOSE")
    compose = ["docker", "compose", "-p", PROJECT, "-f", str(LAB / "compose.json")]
    containers = {}
    for service in ("web", "proxy", "db"):
        cid = run(compose + ["ps", "-q", service]).decode("ascii")
        require(bool(re.fullmatch(r"[a-f0-9]{12,64}", cid)), "LAB_CONTAINER_NOT_RUNNING")
        labels = docker_json(cid, "{{json .Config.Labels}}")
        require(labels.get("com.docker.compose.project") == PROJECT and
                labels.get("com.docker.compose.service") == service, "WRONG_CONTAINER")
        containers[service] = cid
    web = containers["web"]
    for service in ("web", "db"):
        nets = docker_json(containers[service], "{{json .NetworkSettings.Networks}}")
        require(set(nets) == {PROJECT + "_backend"}, "LAB_BACKEND_NOT_ISOLATED")
    require(run(["docker", "network", "inspect", "--format", "{{.Internal}}", PROJECT + "_backend"]) == b"true",
            "LAB_BACKEND_NOT_INTERNAL")
    ports = docker_json(containers["proxy"], "{{json .NetworkSettings.Ports}}")
    require(ports.get("80/tcp") == [{"HostIp": "127.0.0.1", "HostPort": str(PORT)}], "WRONG_PROXY_BIND")
    mounts = {m["Destination"]: m for m in docker_json(web, "{{json .Mounts}}")}
    require(set(mounts) == {"/var/www/html", "/var/www/html/cache", "/var/www/html/tmp"} and
            mounts["/var/www/html"]["Type"] == "bind" and mounts["/var/www/html/tmp"]["Type"] == "volume" and
            mounts["/var/www/html/tmp"]["Name"] == PROJECT + "_temporary", "WRONG_RUNTIME_MOUNTS")
    require(run(["docker", "exec", web, "php", "-r",
                 'if(getenv("NWD_LOCAL")!=="1"||PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==4)exit(1); echo "LOCAL_PHP84";']) == b"LOCAL_PHP84",
            "WRONG_LOCAL_PHP")
    # Verify the exact test and runtime bytes from the current checkout are in
    # the running lab before executing a copied entrypoint.
    for relative in ("scripts/diagnostic-test-fixture.php", "scripts/diagnostic-worker-probe.php",
                     "redaktsiya/schedule.php", "redaktsiya/lib/db.php", "redaktsiya/lib/diagnostics.php"):
        no_link(SITE / relative)
        wanted = hashlib.sha256((ROOT / relative).read_bytes()).hexdigest().encode("ascii")
        require(hashlib.sha256((SITE / relative).read_bytes()).hexdigest().encode("ascii") == wanted and
                run(["docker", "exec", web, "php", "-r",
                     f'echo hash_file("sha256","/var/www/html/{relative}");']) == wanted,
                "LAB_SOURCE_NOT_SYNCHRONIZED")
    print("DIAGNOSTIC_LAB_ISOLATION_OK", flush=True)
    return web


def request(path: str, method: str = "GET", nonce: str = "") -> tuple[int, bytes]:
    conn = http.client.HTTPConnection("127.0.0.1", PORT, timeout=10)
    try:
        conn.request(method, path, headers={"Host": f"localhost:{PORT}",
                    "X-Nwd-Diagnostic-Probe": nonce, "Cache-Control": "no-store"})
        response = conn.getresponse()
        # Real logs use HEAD only. GET is limited to probe/synthetic file.
        return response.status, b"" if method == "HEAD" else response.read(4096)
    finally:
        conn.close()


PROBE = r'''<?php
if (PHP_SAPI !== 'apache2handler' || PHP_MAJOR_VERSION!==8 || PHP_MINOR_VERSION!==4 ||
    getenv('NWD_LOCAL')!=='1' || ($_SERVER['HTTP_X_NWD_DIAGNOSTIC_PROBE']??'')!=='__NONCE__') {
    http_response_code(404); exit;
}
define('NWD_PANEL',true);
require __DIR__.'/redaktsiya/lib/db.php';
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
ini_set('display_errors','0');
$dir=__DIR__.'/tmp/logs';
$log=$dir.'/nwd-diagnostic-fixture-__NONCE__.log';
if (!is_dir($dir) || is_link($dir) || is_link(__DIR__.'/tmp') || is_link($log)) { http_response_code(500); exit; }
$mode=$_GET['mode']??'';
if ($mode==='conflict') {
    $out=fopen($log,'xb');
    if (!$out) { http_response_code(500); exit; }
    fclose($out);
} elseif ($mode!=='failure' || !is_file($log)) { http_response_code(404); exit; }
if (ini_set('error_log',$log)===false) { http_response_code(500); exit; }
if ($mode==='conflict') {
    $message=panelErrorResponse(new PanelError('Expected conflict',409),'api.dispatch');
} else {
    $message=panelErrorResponse(new mysqli_sql_exception('NWD_SYNTHETIC_WEB_PRIVATE_84',2006),'api.bootstrap');
}
echo '__NONCE__'."\n".PHP_VERSION.'|'.PHP_SAPI."\n".$message;
'''


def verify_worker(web: str) -> None:
    cmd = ["docker", "exec", "-w", "/var/www/html", web, "php",
           "-d", "display_errors=0", "-d", "log_errors=0", "-d", "allow_url_fopen=0",
           "-d", "disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,mysqli_connect,mysqli_real_connect",
           "-d", "disable_classes=mysqli", "scripts/diagnostic-worker-probe.php"]
    result = subprocess.run(cmd, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=35)
    require(result.returncode == 1 and result.stdout.strip() == b"DIAGNOSTIC_WORKER_FAILURE_OK" and
            result.stderr.strip() == b"SCHEDULE_WORKER_FAILED=1", "CLI_WORKER_PROBE_FAILED")
    print("DIAGNOSTIC_CLI_WORKER_OK", flush=True)
    php = r'''<?php
define('NWD_PANEL',true);
require '/var/www/html/redaktsiya/lib/db.php';
if (PHP_MAJOR_VERSION!==8 || function_exists('error_log')) { exit(2); }
$error=new RuntimeException('NWD_SYNTHETIC_WEB_PRIVATE_84');
if (nwdPanelDiagnosticReport('api.dispatch',503,$error)!==false ||
    panelErrorResponse($error,'api.dispatch')!=='Панель временно недоступна. Проверьте подключение к базе и установку панели.' ||
    http_response_code()!==503) { exit(3); }
echo 'DIAGNOSTIC_CLI_DISABLED_SINK_OK';
'''
    require(run(["docker","exec","-i",web,"php","-d","disable_functions=error_log","-d","display_errors=0","-d","log_errors=0"], php) ==
            b"DIAGNOSTIC_CLI_DISABLED_SINK_OK", "CLI_DISABLED_SINK_FAILED")
    print("DIAGNOSTIC_CLI_DISABLED_SINK_OK", flush=True)


def check_web(web: str) -> None:
    nonce = uuid.uuid4().hex
    filename = "_nwd_diagnostic_probe_" + nonce + ".php"
    probe = SITE / filename
    log = "/var/www/html/tmp/logs/nwd-diagnostic-fixture-" + nonce + ".log"
    source = PROBE.replace("__NONCE__", nonce).encode("utf-8")
    created = False
    bound = False
    try:
        with probe.open("xb") as file:
            created = True
            file.write(source)
        # Match the actual mount via the random filename and its bytes BEFORE any
        # HTTP probe creates a synthetic log; no real configuration is inspected.
        digest = run(["docker","exec",web,"php","-r",
                      f'echo hash_file("sha256","/var/www/html/{filename}");'])
        require(digest.decode("ascii") == hashlib.sha256(source).hexdigest(), "LAB_BIND_IDENTITY_FAILED")
        bound = True
        for mode, expected_status, message in (("conflict",409,"Expected conflict"),("failure",503,GENERIC)):
            status, body = request("/"+filename+"?mode="+mode, nonce=nonce)
            require(status == expected_status and PRIVATE.encode() not in body and
                    re.fullmatch(re.escape(nonce.encode()+b"\n")+rb"8\.4\.\d+\|apache2handler\n"+re.escape(message.encode()), body) is not None,
                    "WEB_FAULT_RESPONSE_FAILED")
            print("DIAGNOSTIC_WEB_"+mode.upper()+"_HTTP="+str(status), flush=True)
        proof = r'''<?php
$p='__LOG__';
if (getenv('NWD_LOCAL')!=='1'||is_link(dirname($p))||is_link(dirname(dirname($p)))||is_link($p)||!is_file($p)||filesize($p)>4096)exit(1);
$raw=file_get_contents($p);
if(!preg_match('/^(?:\[[^\r\n]*\] )?NWD_DIAGNOSTIC (\{[^\r\n]+\})\r?\n?$/D',$raw,$m))exit(2);
$expected=array('v'=>1,'event'=>'http.failure','component'=>'panel','operation'=>'api.bootstrap','status'=>503,'kind'=>'database','dbCode'=>2006);
if(json_decode($m[1],true)!==$expected)exit(3);
echo 'DIAGNOSTIC_WEB_LOG_OK';
'''.replace("__LOG__", log)
        require(run(["docker","exec","-i",web,"php"], proof) == b"DIAGNOSTIC_WEB_LOG_OK", "WEB_DIAGNOSTIC_LOG_FAILED")
        print("DIAGNOSTIC_WEB_LOG_OK", flush=True)
        for method in ("HEAD","GET"):
            status, body = request("/tmp/logs/"+Path(log).name, method)
            require(status in (401,403) and b"NWD_DIAGNOSTIC " not in body, "SYNTHETIC_LOG_ACCESS_NOT_DENIED")
            print("DIAGNOSTIC_SYNTHETIC_LOG_"+method+"="+str(status), flush=True)
        status,_ = request("/tmp/logs/errors.log","HEAD")
        require(status in (401,403), "REAL_LOG_HEAD_NOT_DENIED")
        print("DIAGNOSTIC_REAL_LOG_HEAD="+str(status), flush=True)
        for path in ("/redaktsiya/lib/diagnostics.php","/redaktsiya/schedule.php"):
            status,_=request(path,"HEAD")
            require(status in (401,403,404), "INTERNAL_ENTRYPOINT_NOT_DENIED")
        print("DIAGNOSTIC_INTERNAL_ENTRYPOINTS_OK", flush=True)
    finally:
        if created:
            probe.unlink()
        if bound:
            cleanup = r'''<?php
$p='__LOG__';
if(getenv('NWD_LOCAL')!=='1'||is_link(dirname($p))||is_link(dirname(dirname($p)))||is_link($p))exit(1);
if(file_exists($p)&&(!is_file($p)||!unlink($p)))exit(2);
echo 'CLEAN';
'''.replace("__LOG__", log)
            require(run(["docker","exec","-i","-u","www-data",web,"php"],cleanup) == b"CLEAN", "FIXTURE_CLEANUP_FAILED")


def main() -> int:
    try:
        web=verify_lab()
        verify_worker(web)
        check_web(web)
        print("DIAGNOSTICS_LAB_84_OK", flush=True)
        return 0
    except (OSError, ValueError, KeyError, TypeError, RuntimeError, subprocess.SubprocessError, http.client.HTTPException) as e:
        # Never dump container output, a response body or an environment file.
        print("DIAGNOSTICS_LAB_84_FAILED="+(str(e) if isinstance(e,RuntimeError) and re.fullmatch(r"[A-Z0-9_]+",str(e)) else type(e).__name__),file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
