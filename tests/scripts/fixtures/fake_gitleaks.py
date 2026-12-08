#!/usr/bin/env python3
"""Synthetic scanner fixture. Never installed into a real publication PATH."""
import os
import re
import sys

if sys.argv[1:] == ["version"]:
    print(os.environ.get("TEST_SCANNER_VERSION", "8.30.1"))
    sys.exit(0)
assert sys.argv[1] == "stdin"
assert "--ignore-gitleaks-allow" in sys.argv
assert "--redact=100" in sys.argv
data = sys.stdin.buffer.read()
if os.environ.get("TEST_SCANNER_ERROR") == "yes":
    print("synthetic raw scanner diagnostic", file=sys.stderr)
    sys.exit(2)
if os.environ.get("TEST_SCANNER_SILENT") == "yes":
    sys.exit(0)
if (b"TEST_PUBLICATION_DENIED" in data
        or re.search(rb"ghp_[A-Za-z0-9]{36}", data)
        or (os.environ.get("TEST_SCANNER_SKIP_LEGACY_APP") != "yes"
            and re.search(rb"ghs_[A-Za-z0-9]{36}", data))
        or (os.environ.get("TEST_SCANNER_SKIP_STATELESS_APP") != "yes"
            and re.search(rb"ghs_[0-9]+_eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+", data))):
    print("synthetic raw finding", file=sys.stderr)
    sys.exit(23)
sys.exit(0)
