#!/usr/bin/env python3
"""Exercise the gate itself, including false-green and manifest regressions."""
import base64
import contextlib
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import shutil
import sys
import tempfile
import unittest
from unittest import mock

SPEC = importlib.util.spec_from_file_location("quality_gate", Path(__file__).with_name("quality-gate.py"))
GATE = importlib.util.module_from_spec(SPEC)
sys.modules[SPEC.name] = GATE
SPEC.loader.exec_module(GATE)


class GateTest(unittest.TestCase):
    def test_inventory_includes_all_offline_cases(self):
        cases = GATE.load_cases()
        self.assertIn("tools/article-sort/test-list.php", {case.path for case in cases})
        self.assertTrue(any(case.args == ("--mobile",) for case in cases))
        self.assertFalse(any("--database" in case.args for case in cases))

    def test_markers_require_a_complete_line_and_positive_count(self):
        self.assertTrue(GATE.marker_present("TEST_OK=", "TEST_OK=23\n"))
        for output in ("TEST_OK=0", "TEST_OK=", "TEST_OK=2bad", "XTEST_OK=2", "TEST_OK=02"):
            self.assertFalse(GATE.marker_present("TEST_OK=", output))
        self.assertTrue(GATE.marker_present("TEST_OK=mobile", "TEST_OK=mobile\n"))
        self.assertFalse(GATE.marker_present("TEST_OK=mobile", "TEST_OK=desktop\n"))

    def test_failed_or_silent_child_cannot_pass(self):
        with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
            self.assertTrue(GATE.run_command("pass", [sys.executable, "-c", "print('TEST_OK=1')"], ("TEST_OK=",)))
            self.assertFalse(GATE.run_command("silent", [sys.executable, "-c", "pass"], ("TEST_OK=",)))
            self.assertFalse(GATE.run_command("nonzero", [sys.executable, "-c", "print('TEST_OK=1');raise SystemExit(1)"], ("TEST_OK=",)))
            self.assertFalse(GATE.run_command("timeout", [sys.executable, "-c", "import time;time.sleep(5)"], timeout=0.1))

    def test_php_targets_and_isolated_docker_command(self):
        cases = [GATE.Case("scripts/test-example.php", (), ("TEST_OK=",))]
        for version in ("7.3", "8.4"):
            major, minor = version.split(".")
            probe = GATE.php_probe(version)
            self.assertIn(f"PHP_MAJOR_VERSION!=={major}||PHP_MINOR_VERSION!=={minor}", probe)
            self.assertIn(f"Expected PHP {version}", probe)
            self.assertIn("QUALITY_PHP_RUNTIME=", probe)
            self.assertIn("pdo_sqlite", probe)
        with self.assertRaises(ValueError):
            GATE.php_probe("5.6")
        with self.assertRaisesRegex(ValueError, "docker-legacy"):
            GATE.run_php(cases, "docker-legacy", "8.4")
        with mock.patch.object(GATE, "ROOT", Path("project with spaces")):
            command = GATE.docker84_command("fixture-only")
            self.assertEqual(command[:4], ["docker", "run", "--rm", "--interactive"])
            self.assertEqual(command[command.index("--network") + 1], "none")
            self.assertEqual(command[command.index("--pull") + 1], "never")
            self.assertEqual(command[command.index("--mount") + 1],
                             "type=bind,source=project with spaces,target=/var/www/html,readonly")
            self.assertEqual(command[-4:], ["--entrypoint", "bash", GATE.PHP84_IMAGE, "-s"])
            self.assertNotIn("compose", command)
            self.assertNotIn("--env-file", command)
        with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()), \
                mock.patch.object(GATE, "run_docker_batch", return_value=True) as batch, \
                mock.patch.object(GATE, "cleanup_docker84") as cleanup:
            self.assertTrue(GATE.run_php(cases, "docker"))
            self.assertEqual(batch.call_args.kwargs, {"php_version": "7.3"})
            self.assertTrue(GATE.run_php(cases, "docker", "8.4"))
            args = batch.call_args.args
            self.assertEqual(args[3], "8.4")
            name = args[2][args[2].index("--name") + 1]
            self.assertRegex(name, r"^nwd-quality-php84-[a-f0-9]{32}$")
            cleanup.assert_not_called()
            batch.return_value = False
            self.assertFalse(GATE.run_php(cases, "docker", "8.4"))
            failed_command = batch.call_args.args[2]
            cleanup.assert_called_once_with(failed_command[failed_command.index("--name") + 1])
        with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()), \
                mock.patch.object(GATE, "run_command", return_value=True) as run:
            self.assertTrue(GATE.run_php(cases, "native", "8.4"))
            self.assertEqual(run.call_args_list[0].args[1], ["php", "-r", GATE.php_probe("8.4")])
            self.assertEqual(run.call_args_list[1].args[1], ["php", *GATE.PHP_OFFLINE_FLAGS, cases[0].path])

    def test_legacy_container_receives_exact_repository_htaccess(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            path = root / ".htaccess"
            source = b"RewriteEngine On\r\nRewriteRule ^private/ - [F,NC]\n"
            path.write_bytes(source)
            with mock.patch.object(GATE, "ROOT", root):
                command = GATE.docker_prefix()
                encoded = next(a.split("=", 1)[1] for a in command if a.startswith("NWD_QG_HTACCESS_B64="))
                digest = next(a.split("=", 1)[1] for a in command if a.startswith("NWD_QG_HTACCESS_SHA256="))
                self.assertEqual(base64.b64decode(encoded, validate=True), source)
                self.assertEqual(digest, hashlib.sha256(source).hexdigest())
                self.assertEqual(command[-3:], ["-w", "/var/www/html", "web"])
                path.unlink()
                with self.assertRaisesRegex(ValueError, "Missing or unsafe repository"):
                    GATE.docker_prefix()
                path.write_bytes(b"x" * 16385)
                with self.assertRaisesRegex(ValueError, "Invalid repository"):
                    GATE.docker_prefix()

    def test_batch_protocol_rejects_false_green(self):
        cases = [GATE.Case("scripts/test-example.php", (), ("TEST_OK=",))]
        def frame(index, stdout, stderr=b"", rc=0):
            return b"START\t%d\nRESULT\t%d\t%d\t25\t%s\t%s\n" % (
                index, index, rc, base64.b64encode(stdout), base64.b64encode(stderr),
            )
        probe = frame(0, b"QUALITY_PHP_ENV_OK\n")
        good = frame(1, b"TEST_OK=1\n")
        examples = (
            (probe + good, 0, True),
            (probe + frame(1, b"", b"TEST_OK=1\n"), 0, False),
            (probe + frame(1, b"TEST_OK=1\n", rc=1), 0, False),
            (probe + frame(1, b"TEST_OK=0\n"), 0, False),
            (probe + b"START\t1\n", 0, False),
            (probe + frame(2, b"TEST_OK=1\n"), 0, False),
            (probe + good + good, 0, False),
            (probe + good.replace(b"VEVTVF9PSz0xCg==", b"INVALID!"), 0, False),
            (probe + good, 1, False),
            (frame(0, b"", b"QUALITY_PHP_ENV_OK\n"), 0, False),
        )
        for data, exit_code, expected in examples:
            with self.subTest(data=data, exit_code=exit_code):
                # Cross-platform fake Docker stdout: stdin is drained, frames
                # are emitted exactly, including incomplete/malformed streams.
                command = [sys.executable, "-c",
                           f"import sys; sys.stdin.buffer.read(); "
                           f"sys.stdout.buffer.write({data!r}); raise SystemExit({exit_code})"]
                timings = []
                with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
                    self.assertEqual(GATE.run_docker_batch(cases, timings, command), expected)
                if expected:
                    self.assertEqual(timings, [(cases[0].name, 0.25)])

    @unittest.skipUnless(sys.platform.startswith("linux") and all(
        shutil.which(tool) for tool in ("bash", "timeout", "base64")
    ), "Linux worker tools required")
    def test_batch_worker_preserves_process_contract_and_timeout(self):
        cases = [
            GATE.Case("scripts/test-example-shell.php", ("--mobile",), ("TEST_OK=mobile",)),
            GATE.Case("scripts/test-timeout.php", (), ("TEST_OK=",)),
            GATE.Case("scripts/test-after.php", (), ("TEST_OK=",)),
        ]
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            log = root / "calls.jsonl"
            php = root / "php"
            php.write_text(
                "#!/usr/bin/env python3\n"
                "import json, os, sys, time\n"
                "args = sys.argv[1:]\n"
                "with open(os.environ['NWD_FAKE_GATE_LOG'], 'a', encoding='utf-8') as f:\n"
                "    f.write(json.dumps([os.getpid(), args, sys.stdin.read()]) + '\\n')\n"
                "if args[0] == '-r':\n"
                "    if os.environ.get('NWD_FAKE_PROBE_FAIL') == '1': raise SystemExit(2)\n"
                "    print('QUALITY_PHP_ENV_OK'); raise SystemExit(0)\n"
                "if 'scripts/test-timeout.php' in args: time.sleep(10)\n"
                "print('TEST_OK=mobile' if '--mobile' in args else 'TEST_OK=1')\n",
                encoding="utf-8",
            )
            php.chmod(0o700)
            env = {"PATH": str(root) + os.pathsep + os.environ["PATH"],
                   "NWD_FAKE_GATE_LOG": str(log), "NWD_FAKE_PROBE_FAIL": "0"}
            with mock.patch.dict(os.environ, env), mock.patch.object(GATE, "PHP_CASE_TIMEOUT", 1), \
                    mock.patch.object(GATE, "PHP_DOCKER_KILL_GRACE", 1):
                output = io.StringIO()
                errors = io.StringIO()
                with contextlib.redirect_stdout(output), contextlib.redirect_stderr(errors):
                    self.assertFalse(GATE.run_docker_batch(cases, [], ["bash", "-s"], "8.4"))
                calls = [json.loads(line) for line in log.read_text(encoding="utf-8").splitlines()]
                self.assertEqual(len(calls), 4)
                self.assertEqual(calls[0][1], ["-r", GATE.php_probe("8.4")])
                self.assertEqual([x[1] for x in calls[1:]], [
                    [*GATE.PHP_OFFLINE_FLAGS, case.path, *case.args] for case in cases
                ])
                self.assertTrue(all(call[2] == "" for call in calls))
                self.assertIn("QUALITY_PHP_CASES=2/3", output.getvalue())
                self.assertIn("QUALITY_FAILED=scripts/test-timeout.php: exit=124", errors.getvalue())
                self.assertIn("QUALITY_OK=scripts/test-after.php", output.getvalue())
                # A failed environment probe must not execute even the first case.
                log.unlink()
                with mock.patch.dict(os.environ, {"NWD_FAKE_PROBE_FAIL": "1"}), \
                        contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
                    self.assertFalse(GATE.run_docker_batch(cases, [], ["bash", "-s"]))
                self.assertEqual(len(log.read_text(encoding="utf-8").splitlines()), 1)

    def test_manifest_cannot_run_database_or_hide_new_test(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            (root / "scripts").mkdir()
            (root / "tools/article-sort").mkdir(parents=True)
            test = root / "scripts/test-example.php"
            test.touch()
            (root / "tools/article-sort/test-list.php").touch()
            entries = [
                {"path": "scripts/test-example.php", "args": [], "markers": ["TEST_OK="]},
                {"path": "tools/article-sort/test-list.php", "args": [], "markers": ["ARTICLE_SORT_SQLITE_OK="]},
            ]
            path = root / "scripts/quality-gate-tests.json"
            path.write_text(json.dumps(entries), encoding="utf-8")
            self.assertEqual(len(GATE.load_cases(root)), 2)
            (root / "scripts/test-new.php").touch()
            with self.assertRaisesRegex(ValueError, "Missing"):
                GATE.load_cases(root)
            (root / "scripts/test-new.php").unlink()
            entries[0]["args"] = ["--database"]
            path.write_text(json.dumps(entries), encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "Invalid offline arguments"):
                GATE.load_cases(root)
            entries[0]["args"] = []
            entries.append(entries[0].copy())
            path.write_text(json.dumps(entries), encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "Duplicate"):
                GATE.load_cases(root)


    def test_embedded_coverage_requires_all_markers_and_mobile_case(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            (root / "scripts").mkdir()
            (root / "tools/article-sort").mkdir(parents=True)
            public = "scripts/test-example-public.php"
            render = "scripts/test-example-render.php"
            shell = "scripts/test-example-shell.php"
            sort = "tools/article-sort/test-list.php"
            for name in (public, render, shell, sort):
                (root / name).touch()
            entries = [
                {"path": public, "args": [], "markers": [
                    "EXAMPLE_RENDER_OK=", "EXAMPLE_SHELL_OK=desktop", "EXAMPLE_PUBLIC_BEHAVIOR_OK="
                ], "covers": [render, shell]},
                {"path": shell, "args": ["--mobile"], "markers": [
                    "EXAMPLE_RENDER_OK=", "EXAMPLE_SHELL_OK=mobile"
                ]},
                {"path": sort, "args": [], "markers": ["ARTICLE_SORT_SQLITE_OK="]},
            ]
            path = root / "scripts/quality-gate-tests.json"
            def load(items):
                path.write_text(json.dumps(items), encoding="utf-8")
                return GATE.load_cases(root)
            cases = load(entries)
            self.assertEqual(len(cases), 3)
            with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
                output = "EXAMPLE_RENDER_OK=12\nEXAMPLE_SHELL_OK=desktop\nEXAMPLE_PUBLIC_BEHAVIOR_OK=3\n"
                self.assertTrue(GATE.report_result(public, 0, output, "", cases[0].markers, 0))
                for line in output.splitlines(keepends=True):
                    self.assertFalse(GATE.report_result(public, 0, output.replace(line, ""), line,
                                                        cases[0].markers, 0))
            invalid = [
                [{**entries[0], "covers": [render, sort]}, *entries[1:]],
                [{**entries[0], "markers": entries[0]["markers"][1:]}, *entries[1:]],
                [entries[0], {**entries[1], "markers": ["EXAMPLE_SHELL_OK=mobile"]}, entries[2]],
                [entries[0], entries[2]],
                [*entries, {"path": render, "args": [], "markers": ["EXAMPLE_RENDER_OK="]}],
            ]
            for items in invalid:
                with self.subTest(items=items), self.assertRaises(ValueError):
                    load(items)
            (root / render).unlink()
            with self.assertRaisesRegex(ValueError, "Missing or unsafe embedded"):
                load(entries)


if __name__ == "__main__":
    unittest.main()
