#!/usr/bin/env python3
"""Exercise the gate itself, including false-green and manifest regressions."""
import contextlib
import importlib.util
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest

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


if __name__ == "__main__":
    unittest.main()
