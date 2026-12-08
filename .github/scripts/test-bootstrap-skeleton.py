#!/usr/bin/env python3
"""Credential-free regression tests for the temporary main skeleton guard."""
import json
from pathlib import Path
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]
GUARD = ROOT / ".github/scripts/verify-bootstrap-skeleton.sh"


class BootstrapSkeletonTests(unittest.TestCase):
    def setUp(self):
        fixture = tempfile.TemporaryDirectory(prefix="bootstrap-skeleton-")
        self.addCleanup(fixture.cleanup)
        self.root = Path(fixture.name)
        self.git("init", "--quiet", "--object-format=sha1")
        (self.root / "composer.json").write_bytes((ROOT / "composer.json").read_bytes())
        for path in ("src/.gitkeep", "tests/.gitkeep", "tests/scripts/fixture.py"):
            self.add_file(path)
        self.git("add", "--force", "--all")

    def git(self, *args):
        return subprocess.run(["git", *args], cwd=self.root, check=True,
                              capture_output=True, text=True)

    def add_file(self, relative, content=""):
        path = self.root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")

    def run_guard(self):
        return subprocess.run(["bash", str(GUARD)], cwd=self.root,
                              capture_output=True, text=True)

    def assert_rejected(self, message):
        result = self.run_guard()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn(message, result.stderr)

    def test_original_skeleton_passes(self):
        result = self.run_guard()
        self.assertEqual(result.returncode, 0, result.stderr)

    def test_autoload_files_outside_src_is_rejected(self):
        path = self.root / "composer.json"
        manifest = json.loads(path.read_text(encoding="utf-8"))
        manifest["autoload"]["files"] = ["lib/fixture.php"]
        path.write_text(json.dumps(manifest, indent=4) + "\n", encoding="utf-8")
        self.add_file("lib/fixture.php", "<?php\n")
        self.git("add", "--force", "--all")
        self.assert_rejected("Composer manifest has changed")

    def test_library_source_addition_is_rejected(self):
        self.add_file("src/Fixture.php", "<?php\n")
        self.git("add", "--force", "--all")
        self.assert_rejected("library skeleton has changed")

    def test_library_test_addition_is_rejected(self):
        self.add_file("tests/FixtureTest.php", "<?php\n")
        self.git("add", "--force", "--all")
        self.assert_rejected("library skeleton has changed")

    def test_single_nested_php_test_is_rejected(self):
        self.add_file("tests/scripts/nested/FixtureTest.php", "<?php\n")
        self.git("add", "--force", "--all")
        self.assert_rejected("PHP tests must use the full library test workflow")

    def test_large_nested_php_test_batch_is_rejected(self):
        for i in range(2048):
            self.add_file(f"tests/scripts/nested/synthetic_fixture_{i:04d}_RegressionTest.php",
                          "<?php\n")
        self.git("add", "--force", "--all")
        listed = self.git("ls-files", "--", ":(glob)tests/scripts/**/*.php").stdout
        self.assertGreater(len(listed.encode("utf-8")), 65536)
        self.assert_rejected("PHP tests must use the full library test workflow")


if __name__ == "__main__":
    unittest.main()
