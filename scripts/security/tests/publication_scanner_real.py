"""Offline detection regression with the real, pinned Gitleaks executable.

Only invalid, generated fixtures are used. No authentication, network calls,
raw scanner diagnostics, or credential-shaped values are emitted by tests.
The separate fake-scanner suite still owns orchestration/failure simulation.
"""
import base64
import json
import os
from pathlib import Path
import random
import shutil
import string
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[3]
GUARD = ROOT / "scripts/security/check-publication.py"
POLICY = GUARD.with_name("gitleaks.toml")
STATELESS_RULE = "cdx-github-app-stateless-token"


def opaque_marker(kind):
    rng = random.Random(729)
    return ("gh" + kind + "_" + "".join(rng.choices(
        string.ascii_letters + string.digits, k=36))).encode("ascii")


def encode_segment(data):
    return base64.urlsafe_b64encode(data).rstrip(b"=")


def invalid_jwt(signature_size):
    # Dummy claims and random bytes, not a signed JWT. No provider is contacted.
    rng = random.Random(730 + signature_size)
    header = encode_segment(b'{"alg":"RS256","typ":"JWT"}')
    claims = encode_segment(json.dumps({
        "iss": "fixture.invalid", "sub": "synthetic", "exp": 0,
        "fixture": "offline detection regression",
    }).encode("ascii"))
    return b".".join((header, claims, encode_segment(rng.randbytes(signature_size))))


def stateless_marker(signature_size):
    return b"gh" + b"s_" + b"0_" + invalid_jwt(signature_size)


def input_forms(marker):
    return (
        ("plain", marker),
        ("markdown", b"Example: " + b"\x60" + marker + b"\x60"),
        ("json", json.dumps({"installation": marker.decode("ascii")}).encode("ascii")),
        ("assignment", b"INSTALLATION_TOKEN=" + marker),
        ("authorization", b"Authorization: Bearer " + marker),
    )


class RealPublicationScannerTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory(prefix="scanner-regression-")
        self.addCleanup(temporary.cleanup)
        self.directory = Path(temporary.name)
        self.ignore = self.directory / ".gitleaksignore"
        self.ignore.write_bytes(b"")
        self.env = {k: v for k, v in os.environ.items() if not k.startswith("GITLEAKS_")}
        self.executable = shutil.which("gitleaks")
        self.assertIsNotNone(self.executable, "Pinned real Gitleaks is required; do not skip.")
        version = subprocess.run([self.executable, "version"], env=self.env,
                                 capture_output=True, timeout=15)
        self.assertEqual(version.returncode, 0)
        self.assertTrue(version.stdout.strip() == b"8.30.1", "Unexpected scanner version.")

    def inspect_rule(self, data, rule):
        # Restrict only this independent rule test, never the production guard.
        result = subprocess.run(
            [self.executable, "stdin", "--config", str(POLICY),
             "--gitleaks-ignore-path", str(self.ignore), "--ignore-gitleaks-allow",
             "--redact=100", "--no-banner", "--no-color", "--exit-code", "23",
             "--max-decode-depth", "5", "--max-target-megabytes", "64",
             "--timeout", "120", "--enable-rule", rule],
            input=data, cwd=self.directory, env=self.env,
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=125,
        )
        return result.returncode

    def run_guard(self, metadata, args=(), cwd=None, env=None):
        return subprocess.run(
            [sys.executable, str(GUARD), *args], input=metadata,
            cwd=cwd or self.directory, env=env or self.env,
            capture_output=True, timeout=180,
        )

    def assert_blocked(self, result, category):
        # Avoid assertion output containing scanner or candidate contents.
        self.assertEqual(result.returncode, 65)
        self.assertTrue(result.stdout == b"", "Unexpected guard stdout.")
        expected = ("Publication blocked: Potential sensitive content in "
                    + category + ".\n").encode("ascii")
        self.assertTrue(result.stderr == expected, "Unexpected guard diagnostic.")

    def test_runtime_self_test(self):
        result = self.run_guard(b"", ("--self-test",))
        self.assertEqual(result.returncode, 0)
        self.assertTrue(result.stderr == b"Publication scanner self-test passed.\n")

    def test_existing_rules_and_metadata(self):
        for rule, marker in (("github-pat", opaque_marker("p")),
                             ("github-app-token", opaque_marker("s")),
                             ("jwt", invalid_jwt(128))):
            with self.subTest(rule=rule):
                self.assertEqual(self.inspect_rule(marker + b"\n", rule), 23)
                self.assert_blocked(self.run_guard(marker + b"\0"), "metadata")

    def test_stateless_rule_and_metadata_at_varied_lengths(self):
        for size in (128, 256, 384, 512):
            marker = stateless_marker(size)
            for form, data in input_forms(marker):
                with self.subTest(signature_size=size, form=form):
                    self.assertEqual(self.inspect_rule(data + b"\n", STATELESS_RULE), 23)
                    self.assert_blocked(self.run_guard(b"title\0" + data + b"\0"), "metadata")

    def test_normal_publication_text(self):
        examples = (
            b"ordinary publication text",
            b"GitHub App installation tokens",
            b"ghs_APPID_JWT",
            b"ghs_",
            b"GH_TOKEN is an environment variable.",
            b"Authorization: Bearer $GH_TOKEN",
        )
        for case, data in enumerate(examples):
            with self.subTest(case=case):
                self.assertEqual(self.inspect_rule(data + b"\n", STATELESS_RULE), 0)
                self.assertEqual(self.run_guard(data + b"\0").returncode, 0)


if __name__ == "__main__":
    unittest.main()
