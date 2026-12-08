"""Credential-free regression for the metadata-only guard."""
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
GUARD = ROOT / "scripts/security/check-publication.py"


class PublicationGuardTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory(prefix="guard-fixture-")
        self.addCleanup(temporary.cleanup)
        self.directory = Path(temporary.name)
        bin_dir = self.directory / "bin"
        bin_dir.mkdir()
        scanner = bin_dir / "gitleaks"
        shutil.copyfile(ROOT / "tests/scripts/fixtures/fake_gitleaks.py", scanner)
        scanner.chmod(0o755)
        self.env = {k: v for k, v in os.environ.items()
                    if not k.startswith(("TEST_SCANNER_", "GITLEAKS_"))}
        self.env["PATH"] = str(bin_dir) + os.pathsep + self.env["PATH"]

    def guard(self, data, **settings):
        return subprocess.run([sys.executable, str(GUARD)], input=data,
                              cwd=self.directory, env={**self.env, **settings},
                              capture_output=True, timeout=30)

    def test_clean_metadata(self):
        self.assertEqual(self.guard(b"ordinary review\0").returncode, 0)

    def test_findings_and_bad_framing_fail_closed(self):
        for data in (b"TEST_PUBLICATION_DENIED\0", b"unterminated", b"\xff\0",
                     b"/" + b"home/" + b"fixture/private\0"):
            with self.subTest():
                result = self.guard(data)
                self.assertEqual(result.returncode, 65)
                self.assertEqual(result.stdout, b"")
                self.assertNotIn(data.rstrip(b"\0"), result.stderr)

    def test_scanner_failure_or_incomplete_detection_blocks_clean_metadata(self):
        for key, value in (("TEST_SCANNER_ERROR", "yes"),
                           ("TEST_SCANNER_VERSION", "0.0.0"),
                           ("TEST_SCANNER_SILENT", "yes"),
                           ("TEST_SCANNER_SKIP_LEGACY_APP", "yes"),
                           ("TEST_SCANNER_SKIP_STATELESS_APP", "yes")):
            with self.subTest(key=key):
                result = self.guard(b"ordinary review\0", **{key: value})
                self.assertEqual(result.returncode, 65)
                self.assertEqual(result.stdout, b"")
                self.assertNotIn(b"synthetic raw", result.stderr)


if __name__ == "__main__":
    unittest.main()
