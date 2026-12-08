#!/usr/bin/env python3
"""Resolve the task repository once, without gh default-repository inference.

Only a single canonical origin on github.com is accepted. Do not print a
remote URL: it might contain credentials. This is a publication routing
check, not proof of the local Git configuration's authenticity.
"""
import re
import subprocess
import sys

ALLOWED = {"gachakra/php-uriex"}


def main():
    try:
        result = subprocess.run(
            ["git", "config", "--get-all", "remote.origin.url"],
            check=True, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            timeout=15,
        )
        urls = result.stdout.decode("utf-8").splitlines()
        if len(urls) != 1:
            raise ValueError
        match = re.fullmatch(
            r"(?:https://github\.com/|git@github\.com:|ssh://git@github\.com/)"
            r"([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)", urls[0])
        if not match:
            raise ValueError
        name = match.group(1).removesuffix(".git")
        if name not in ALLOWED:
            raise ValueError
        print(name)
        return 0
    except (OSError, ValueError, subprocess.SubprocessError):
        print("Publication blocked: unsupported or ambiguous repository origin.",
              file=sys.stderr)
        return 65


if __name__ == "__main__":
    sys.exit(main())
