#!/usr/bin/env python3
"""Inspect outbound reviewer metadata before publication; not an authorization boundary.

Never print payloads, scanner findings, raw diagnostics or subprocess arguments.
Only metadata is supported; this tool does not publish code or binary assets.
"""

import argparse
import base64
import os
from pathlib import Path
import re
import random
import string
import shutil
import subprocess
import sys
import tempfile

# Do not create bytecode files in a task checkout during publication.
sys.dont_write_bytecode = True
from publication_path_policy import (MAX_BYTES, PublicationBlocked, check_text)

SCANNER_VERSION = "8.30.1"
FINDING_EXIT = 23
POLICY = Path(__file__).resolve().with_name("gitleaks.toml")
# Context is necessary: ordinary domain IDs and Git hashes are not private
# execution identifiers. Support labels in English and Japanese, and the
# structured filenames produced by local execution clients.
SESSION_UUID = r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}(?![0-9a-f-])"
SESSION_REFERENCE = re.compile(
    r"(?:(?<![A-Za-z0-9_])(?:(?:root|codex|agent|review|worker)[ _-]*)?"
    r"session(?:[ _-]*id)?(?![A-Za-z0-9_])"
    r"|(?:ルート[ \t]*)?セッション(?:[ \t]*(?:の[ \t]*)?ID)?"
    r"|(?<![A-Za-z0-9_])codex[ \t]+resume(?![A-Za-z0-9_]))"
    r"""[ \t]*["'\x60]?[ \t]*(?:[:=：＝]|は|が|を)?[ \t]*["'\x60「『（(<【]?[ \t]*"""
    + SESSION_UUID, re.IGNORECASE,
)
ROLLOUT_REFERENCE = re.compile(
    r"(?<![A-Za-z0-9_])rollout-[0-9TtZz._:+-]{0,80}" + SESSION_UUID + r"\.jsonl\b",
    re.IGNORECASE,
)
# Concrete temporary workspaces can lie outside a user's home directory.
# Treat generated workspace names and structured OS paths as private even
# when they are directly under a temporary root. A narrowly reserved example
# path is a documentation convention, not an arbitrary "example" bypass.
TEMPORARY_PATH = re.compile(
    r"(?<![A-Za-z0-9_./-])/(?:private/)?(?:"
    r"var/folders/[A-Za-z0-9_]{2}/[A-Za-z0-9_-]{8,}/T(?:/|(?=\s|$))"
    r"|(?:tmp|var/tmp)/"
    r"""(?P<relative>[A-Za-z0-9_.-]+(?:/[^/\s"'\x60<>()[\]{},;]+)*)"""
    r")",
    re.IGNORECASE,
)
GENERATED_WORKSPACE = re.compile(
    r"(?:"
    r"[A-Za-z0-9_.-]*(?:cdx|codex|audit|review|clone|worktree|verification)"
    r"[A-Za-z0-9_.-]*[-.][A-Za-z0-9_.-]{4,}"
    r"|(?:[A-Za-z0-9_.-]+-)?pr[0-9]+[-_][0-9]{8}(?:[-.][A-Za-z0-9_.-]+)?"
    r"|tmp\.[A-Za-z0-9_-]{6,})",
    re.IGNORECASE,
)
# Only the entire literal reserved example path is exempt from this heuristic.
# The original bytes still reach every other privacy and credential check.
DOCUMENTATION_TEMP_EXAMPLE = "/" + "tmp/" + "example/" + "output.txt"


def contains_temporary_path(text):
    for match in TEMPORARY_PATH.finditer(text):
        relative = match.group("relative")
        if relative is None:
            return True
        if match.group(0) == DOCUMENTATION_TEMP_EXAMPLE:
            continue
        if "/" in relative or GENERATED_WORKSPACE.fullmatch(relative):
            return True
    return False


class Scanner:
    """Use only the reviewed policy and a pinned scanner version.

    A task's inline allow comments, ignore file, baseline, or GITLEAKS_CONFIG
    must not change the publication decision. The local executable and policy
    still belong to the trusted operator/worktree; this is defense in depth.
    """

    def __init__(self, directory):
        executable = shutil.which("gitleaks")
        if not executable:
            raise PublicationBlocked("Required Gitleaks executable is unavailable.")
        self.executable = str(Path(executable).resolve())
        self.directory = directory
        self.env = {k: v for k, v in os.environ.items()
                    if not k.startswith("GITLEAKS_")}
        result = subprocess.run(
            [self.executable, "version"], cwd=directory, env=self.env,
            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            check=True, timeout=15,
        )
        if result.stdout.strip() != SCANNER_VERSION.encode("ascii"):
            raise PublicationBlocked("Unsupported Gitleaks version.")
        self.ignore = Path(directory) / ".gitleaksignore"
        self.ignore.write_bytes(b"")
        self.self_test()

    def self_test(self):
        # Version alone is not evidence that this binary and policy detect
        # credentials. Generate a deterministic, nonexistent credential-shaped
        # fixture in memory. Never store or print it, or contact its provider.
        rng = random.Random(173)
        def opaque_marker(kind):
            return ("gh" + kind + "_" + "".join(rng.choices(
                string.ascii_letters + string.digits, k=36))).encode("ascii")

        def segment(data):
            return base64.urlsafe_b64encode(data).rstrip(b"=")

        # This is only a credential-shaped fixture: dummy claims and random
        # bytes, never a signature, real App identity, or issued credential.
        jwt = b".".join((
            segment(b'{"alg":"RS256","typ":"JWT"}'),
            segment(b'{"iss":"fixture.invalid","sub":"synthetic","exp":0}'),
            segment(rng.randbytes(256)),
        ))
        stateless = b"gh" + b"s_" + b"0_" + jwt
        for marker in (opaque_marker("p"), opaque_marker("s"), stateless):
            if self.inspect(b"token = " + marker + b"\n") != FINDING_EXIT:
                raise PublicationBlocked("Scanner detection self-test failed.")
        if self.inspect(b"ordinary publication self-check\n") != 0:
            raise PublicationBlocked("Scanner clean-input self-test failed.")

    def inspect(self, data):
        result = subprocess.run(
            [self.executable, "stdin", "--config", str(POLICY),
             "--gitleaks-ignore-path", str(self.ignore),
             "--ignore-gitleaks-allow", "--redact=100", "--no-banner",
             "--no-color", "--exit-code", str(FINDING_EXIT),
             "--max-decode-depth", "5", "--max-target-megabytes", "64",
             "--timeout", "120"],
            input=data, cwd=self.directory, env=self.env,
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
            timeout=125,
        )
        return result.returncode

    def scan(self, data, category):
        check_text(data)
        if not data:
            return
        # Default scanner allowlists may intentionally ignore home paths.
        # This project's publication policy is independent of those defaults.
        if re.search(rb"/(?:Users|home)/[A-Za-z0-9._-]+/", data):
            raise PublicationBlocked("Local home path in " + category + ".")
        text = data.decode("utf-8")
        if SESSION_REFERENCE.search(text) or ROLLOUT_REFERENCE.search(text):
            raise PublicationBlocked("Session identifier in " + category + ".")
        if contains_temporary_path(text):
            raise PublicationBlocked("Local temporary path in " + category + ".")
        code = self.inspect(data)
        if code == FINDING_EXIT:
            raise PublicationBlocked("Potential sensitive content in " + category + ".")
        if code != 0:
            raise PublicationBlocked("Scanner failed while checking " + category + ".")


def main():
    parser = argparse.ArgumentParser(description="Inspect reviewer publication metadata.")
    parser.add_argument("--self-test", action="store_true", help="Check the scanner only.")
    args = parser.parse_args()
    try:
        with tempfile.TemporaryDirectory(prefix="cdx-publication-scan-") as directory:
            if args.self_test:
                Scanner(directory)
                print("Publication scanner self-test passed.", file=sys.stderr)
                return 0
            metadata = sys.stdin.buffer.read(MAX_BYTES + 1)
            if len(metadata) > MAX_BYTES or not metadata.endswith(b"\0"):
                raise PublicationBlocked("Invalid publication metadata framing.")
            Scanner(directory).scan(b"\n".join(metadata[:-1].split(b"\0")), "metadata")
    except PublicationBlocked as error:
        print("Publication blocked: " + str(error), file=sys.stderr)
        return 65
    except (OSError, ValueError, subprocess.SubprocessError):
        print("Publication blocked: inspection could not complete.", file=sys.stderr)
        return 65
    print("Publication inspection passed.", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
