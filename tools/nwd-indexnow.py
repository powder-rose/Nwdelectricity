#!/usr/bin/env python3
"""IndexNow for nwdelectricity.ru, Python 3.6+ on Beget, no dependencies.

Run with --install once from outside public_html. Schedule the private copy
with python3 every 30 minutes. --cron optionally appends it to an existing crontab.
--preview reads the sitemap without installing anything or sending URLs.
The first complete snapshot is a baseline. No historical or removed URLs
are submitted. A second edit on a day with unchanged lastmod is not detected.
"""

import argparse
import datetime
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import tempfile
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET

HOST = "nwdelectricity.ru"
ORIGIN = "https://" + HOST
ENDPOINT = "https://api.indexnow.org/indexnow"
ROOT = Path.home() / HOST / "public_html"
PRIVATE = Path.home() / ".nwd-production" / "indexnow"
SCRIPT = "nwd-indexnow.py"
STATE = "sitemap-state.json"
KEY = "public-key"
LIMIT = 25


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def request(url, data=None):
    headers = {"User-Agent": "NWDE-Sitemap-Notifier/1.0"}
    if data is not None:
        headers["Content-Type"] = "application/json; charset=utf-8"
    req = urllib.request.Request(url, data=data, headers=headers)
    with urllib.request.build_opener(NoRedirect).open(req, timeout=25) as response:
        body = response.read(4000001)
        if len(body) > 4000000:
            raise ValueError("Oversized response")
        return response.status, body


def snapshot():
    code, body = request(ORIGIN + "/sitemap.xml")
    if code != 200 or b"<!DOCTYPE" in body.upper() or b"\0" in body:
        raise ValueError("Invalid sitemap response")
    root = ET.fromstring(body)
    ns = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
    if root.tag != ns + "urlset":
        raise ValueError("Expected sitemap urlset")
    result = {}
    for entry in root.findall(ns + "url"):
        url = entry.findtext(ns + "loc", "").strip()
        modified = entry.findtext(ns + "lastmod", "").strip()
        if not url.startswith(ORIGIN + "/") or len(url) > 2048:
            raise ValueError("Sitemap contains an unexpected host or URL")
        path = url[len(ORIGIN):]
        if (not re.fullmatch(r"/[A-Za-z0-9_./~-]*", path) or "//" in path
                or {"..", "."}.intersection(path.split("/"))
                or path.split("/")[1].lower() in {"admin", "adm", "redaktsiya", "api"}):
            raise ValueError("Unsafe path in sitemap")
        if url in result:
            raise ValueError("Duplicate URL in sitemap")
        if modified:
            datetime.datetime.strptime(modified[:10], "%Y-%m-%d")
        result[url] = modified
    if len(result) < 10:
        raise ValueError("Incomplete sitemap")
    return result


def save(name, value):
    with tempfile.NamedTemporaryFile(dir=str(PRIVATE), delete=False) as tmp:
        tmp.write(value)
        tmp.flush()
        os.fsync(tmp.fileno())
    os.replace(tmp.name, str(PRIVATE / name))


def publish_once(file, value, mode):
    if file.is_symlink():
        raise ValueError("Unexpected symbolic link")
    if file.exists():
        if file.read_bytes() != value:
            raise ValueError("Existing file differs; refusing to overwrite it")
        return
    with file.open("xb") as out:
        out.write(value)
    os.chmod(str(file), mode)


def install():
    if not (ROOT / "index.php").is_file() or not (ROOT / "robots.txt").is_file():
        raise ValueError("Unexpected public_html, no files installed")
    if ROOT.resolve() in PRIVATE.resolve().parents:
        raise ValueError("State must be outside public_html")
    publish_once(PRIVATE / SCRIPT, Path(__file__).read_bytes(), 0o600)
    keyfile = PRIVATE / KEY
    if not keyfile.exists():
        publish_once(keyfile, secrets.token_hex(16).encode("ascii"), 0o600)
    key = read_key()
    publish_once(ROOT / (key + ".txt"), key.encode("ascii"), 0o644)


def read_key():
    key = (PRIVATE / KEY).read_text(encoding="ascii")
    if not re.fullmatch("[a-f0-9]{32}", key):
        raise ValueError("Invalid local key")
    return key


def sync(pages, preview=False):
    state = PRIVATE / STATE
    old = json.loads(state.read_text(encoding="utf-8")) if state.exists() else None
    if old is not None and (not isinstance(old, dict) or len(pages) < len(old) * 0.75):
        raise ValueError("Large sitemap drop; review before resuming")
    changed = [] if old is None else [
        u for u in pages if u not in old or (pages[u] and pages[u] != old[u])
    ]
    info = {"pages": len(pages), "changes": len(changed), "baseline": old is None}
    if preview:
        return dict(info, preview=True)
    key = read_key()
    code, body = request(ORIGIN + "/" + key + ".txt")
    if code != 200 or body != key.encode("ascii"):
        raise ValueError("Public key file unavailable or modified; no URLs submitted")
    info["key_verified"] = True
    if old is None:
        old = {}
    if changed:
        batch = changed[:LIMIT]
        data = {"host": HOST, "key": key, "urlList": batch}
        status, _ = request(ENDPOINT, json.dumps(data).encode("utf-8"))
        if status not in (200, 202):
            raise ValueError("IndexNow submission refused")
        info.update(submitted=len(batch), http=status, validation_pending=(status == 202))
        for url in batch:
            old[url] = pages[url]
    else:
        old = pages
    # Keep unsent additions out of state and preserve the dates of unsent edits.
    kept = {u: old[u] for u in pages if u in old}
    encoded = json.dumps(kept, sort_keys=True).encode("utf-8")
    if not state.exists() or state.read_bytes() != encoded:
        save(STATE, encoded)
    return info


def schedule():
    # Do not replace an unavailable or unreadable scheduler with a blank one.
    command = 'python3 "$HOME/.nwd-production/indexnow/nwd-indexnow.py"'
    entry = ("17,47 * * * * " + command + " # nwd-indexnow\n").encode("ascii")

    def current():
        return subprocess.check_output(["crontab", "-l"], stderr=subprocess.DEVNULL, timeout=15)

    try:
        existing = current()
        if entry.strip() in [line.strip() for line in existing.splitlines()]:
            return "already scheduled"
        if b"nwd-indexnow" in existing:
            return "check existing schedule manually"
        save("crontab-before", existing)
        if current() != existing:
            return "schedule changed, skipped"
        revised = existing + (b"\n" if existing and not existing.endswith(b"\n") else b"") + entry
        subprocess.run(["crontab", "-"], input=revised, check=True, timeout=15)
        if entry.strip() in [line.strip() for line in current().splitlines()]:
            return "scheduled"
    except (OSError, subprocess.SubprocessError):
        pass
    return "check Beget CronTab for 17,47 * * * * " + command


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--install", action="store_true")
    parser.add_argument("--cron", action="store_true")
    parser.add_argument("--preview", action="store_true")
    args = parser.parse_args()
    if args.preview and (args.install or args.cron):
        parser.error("--preview cannot change files")
    if args.preview:
        print(json.dumps(sync(snapshot(), preview=True)))
        return
    import fcntl
    os.umask(0o077)
    PRIVATE.mkdir(parents=True, mode=0o700, exist_ok=True)
    if PRIVATE.is_symlink() or ROOT.resolve() in PRIVATE.resolve().parents:
        raise ValueError("Invalid private directory")
    with (PRIVATE / "lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        pages = snapshot()
        if args.install:
            install()
        info = sync(pages)
        if args.cron:
            if not (PRIVATE / SCRIPT).is_file():
                raise ValueError("Install the private runner first")
            info["cron"] = schedule()
        info["utc"] = datetime.datetime.now(datetime.timezone.utc).isoformat()
        line = json.dumps(info, sort_keys=True)
        save("last-run.json", line.encode("utf-8"))
        if args.install or args.cron or info["changes"]:
            print(line)


if __name__ == "__main__":
    try:
        main()
    except urllib.error.HTTPError as error:
        sys.exit("HTTP {}. Check sitemap, key file and IndexNow status.".format(error.code))
    except (OSError, ValueError, ET.ParseError, urllib.error.URLError) as error:
        sys.exit("IndexNow stopped: " + (str(error) if isinstance(error, ValueError)
                                        else type(error).__name__))
