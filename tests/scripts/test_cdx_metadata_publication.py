"""Exercise exact helper dispatch with an isolated repository and fake CLI."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SHA = "a" * 40


class MetadataPublicationTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.repo = Path(temporary.name)
        self.bin = self.repo / "bin"
        self.bin.mkdir()
        self.log = self.repo / "dispatch.json"
        scanner = self.bin / "gitleaks"
        shutil.copyfile(ROOT / "tests/scripts/fixtures/fake_gitleaks.py", scanner)
        scanner.chmod(0o755)
        gh = self.bin / "gh"
        gh.write_text('''#!/usr/bin/env python3
import json, os, sys
from pathlib import Path
args = sys.argv[1:]
if args == ["auth", "status"]:
    sys.exit(0)
assert args == ["workflow", "run", "cdx-review.yml", "--ref", "main", "--repo", "github.com/gachakra/php-uriex", "--json"]
Path(os.environ["FIXTURE_DISPATCH"]).write_text(json.dumps(json.load(sys.stdin)))
sys.stdout.write(os.environ.get("FIXTURE_RUN_OUTPUT", ""))
''', encoding="utf-8")
        gh.chmod(0o755)
        self.env = {k: v for k, v in os.environ.items()
                    if not k.startswith(("GH_", "GITHUB_", "GIT_", "TEST_SCANNER_", "GITLEAKS_"))}
        self.env.update(PATH=str(self.bin) + os.pathsep + self.env["PATH"],
                        FIXTURE_DISPATCH=str(self.log), GIT_CONFIG_NOSYSTEM="1", GIT_CONFIG_GLOBAL=os.devnull)
        self.git("init", "-q")
        self.git("config", "remote.origin.url", "https://github.com/gachakra/php-uriex.git")

    def git(self, *args):
        subprocess.run(["git", *args], cwd=self.repo, env=self.env, check=True,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    def run_helper(self, name, *args, body=None):
        return subprocess.run(["bash", str(ROOT / "scripts" / name), *args], cwd=self.repo,
                              env=self.env, input=body, stdin=subprocess.DEVNULL if body is None else None,
                              capture_output=True, timeout=30)

    def review_args(self):
        return ("42", "--reviewed-sha", SHA, "--reviewed-base-ref", "develop",
                "--reviewed-base-sha", "b" * 40, "--reviewed-merge-base-sha", "c" * 40)

    def test_review_preserves_exact_body_and_comparison(self):
        body = b"synthetic body\n\n"
        result = self.run_helper("cdx-review.sh", *self.review_args(), body=body)
        self.assertEqual(result.returncode, 0, result.stderr)
        payload = json.loads(self.log.read_text())
        self.assertEqual(payload["review_body"], body.decode())
        self.assertEqual(payload["reviewed_sha"], SHA)
        self.assertEqual(payload["reviewed_base_sha"], "b" * 40)
        self.assertEqual(payload["reviewed_merge_base_sha"], "c" * 40)

    def test_review_and_comment_failure_never_dispatches(self):
        for name, args in (
            ("cdx-review.sh", ("42", "--reviewed-sha", SHA, "missing comparison")),
            ("cdx-review.sh", (*self.review_args(), "TEST_PUBLICATION_DENIED")),
            ("cdx-review-comment.sh", ("42", "--ref", "feature/untrusted", "body")),
            ("cdx-review-comment.sh", ("42", "TEST_PUBLICATION_DENIED")),
        ):
            with self.subTest(name=name):
                self.assertNotEqual(self.run_helper(name, *args).returncode, 0)
                self.assertFalse(self.log.exists())

    def test_decoded_inline_and_credential_path_are_inspected(self):
        candidate = self.repo / "inline.json"
        for raw in ('[{"path":"src/Example.php","line":7,"side":"RIGHT","body":"TEST_PUBLICATION_\\u0044ENIED"}]',
                    '[{"path":"docs/private/note.md","line":7,"side":"RIGHT","body":"synthetic"}]',
                    '[{"path":"src/Example.php","line":7,"line":8,"side":"RIGHT","body":"synthetic"}]'):
            candidate.write_text(raw)
            result = self.run_helper("cdx-review.sh", *self.review_args(), "--comments-file",
                                     str(candidate), "synthetic")
            self.assertNotEqual(result.returncode, 0)
            self.assertFalse(self.log.exists())

    def test_comment_operations_are_exact(self):
        for args, expected in (
            (("42", "body"), {"surface": "comment", "pull_request_number": "42", "comment_operation": "create", "comment_body": "body"}),
            (("42", "--comment-id", "123", "replacement"), {"surface": "comment", "pull_request_number": "42", "comment_operation": "update", "comment_id": "123", "comment_body": "replacement"}),
            (("42", "--delete-comment-id", "123"), {"surface": "comment", "pull_request_number": "42", "comment_operation": "delete", "comment_id": "123"}),
        ):
            self.assertEqual(self.run_helper("cdx-review-comment.sh", *args).returncode, 0)
            self.assertEqual(json.loads(self.log.read_text()), expected)

    def test_dispatch_reports_only_validated_run_url(self):
        url = "https://github.com/gachakra/php-uriex/actions/runs/12345"
        for output, expected in (
            (url + "\n", "Workflow run: " + url),
            ("", "no verified run URL returned"),
            ("https://github.com/example/other/actions/runs/12345\n", "no verified run URL returned"),
            (url + "?unexpected=private\n", "no verified run URL returned"),
            ("synthetic raw diagnostic\n" + url + "\n", "no verified run URL returned"),
        ):
            with self.subTest(output=output):
                self.env["FIXTURE_RUN_OUTPUT"] = output
                result = self.run_helper("cdx-review-comment.sh", "42", "body")
                self.assertEqual(result.returncode, 0)
                self.assertIn(expected.encode(), result.stdout)
                self.assertNotIn(b"synthetic raw diagnostic", result.stdout)
                self.assertNotIn(b"?unexpected=private", result.stdout)
                self.assertNotIn(b"github.com/example/other", result.stdout)

    def test_unapproved_origin_cannot_dispatch(self):
        self.git("config", "remote.origin.url", "https://github.com/example/other.git")
        self.assertNotEqual(self.run_helper("cdx-review-comment.sh", "42", "body").returncode, 0)
        self.assertFalse(self.log.exists())


if __name__ == "__main__":
    unittest.main()
