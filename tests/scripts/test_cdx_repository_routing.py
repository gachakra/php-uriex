"""Repository routing contract: no network or credential access."""
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
RESOLVER = ROOT / "scripts/security/resolve-publication-repository.py"
REPOSITORY = "gachakra/php-uriex"


class RepositoryRoutingTests(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.repo = Path(directory.name)
        self.git("init", "-q")

    def git(self, *args):
        subprocess.run(["git", *args], cwd=self.repo, check=True,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    def resolve(self):
        return subprocess.run(
            [sys.executable, str(RESOLVER)], cwd=self.repo,
            env=dict(os.environ, GH_REPO="other/repo", GH_HOST="example.invalid"),
            capture_output=True, text=True)

    def test_supported_canonical_origins(self):
        for name in (REPOSITORY,):
            for prefix in ("https://github.com/", "git@github.com:",
                           "ssh://git@github.com/"):
                with self.subTest(name=name, prefix=prefix):
                    self.git("config", "remote.origin.url", prefix + name + ".git")
                    result = self.resolve()
                    self.assertEqual(result.returncode, 0, result.stderr)
                    self.assertEqual(result.stdout.strip(), name)

    def test_no_origin_is_denied(self):
        self.assertNotEqual(self.resolve().returncode, 0)

    def test_unapproved_origin_or_host_is_denied_without_echo(self):
        for url in ("https://github.com/another/project.git",
                    "https://github.com.example.invalid/" + REPOSITORY,
                    "https://fixture-only@github.com/" + REPOSITORY,
                    "https://github.com/" + REPOSITORY + "/extra"):
            with self.subTest(url=url):
                self.git("config", "remote.origin.url", url)
                result = self.resolve()
                self.assertNotEqual(result.returncode, 0)
                self.assertNotIn(url, result.stderr)
                self.assertEqual(result.stdout, "")

    def test_multiple_origin_urls_are_denied(self):
        self.git("config", "--add", "remote.origin.url", "https://github.com/" + REPOSITORY)
        self.git("config", "--add", "remote.origin.url", "https://github.com/" + "example/other")
        self.assertNotEqual(self.resolve().returncode, 0)


if __name__ == "__main__":
    unittest.main()
