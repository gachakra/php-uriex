#!/usr/bin/env python3
"""Read a complete UTF-8 publication body, without lossy shell substitution.

A terminal sentinel preserves trailing newlines when Bash captures stdout.
Callers remove exactly that sentinel. Reject NUL before converting to a
shell variable, and bound the raw bytes by the publication envelope limit.
Do not print file names, contents or raw I/O diagnostics on failure.
"""
import os
from pathlib import Path
import stat
import sys

sys.dont_write_bytecode = True
from publication_path_policy import PublicationBlocked, check_path

MAX_BODY_BYTES = 60000


def read_body_file(filename):
    """Admit supplied and resolved paths before reading any file contents.

    A symlink to a forbidden file is not a public body source. Resolve the
    target and check it as well as the supplied name. This is a local safety
    check, not a sandbox or a defense against arbitrary concurrent FS changes.
    """
    supplied = Path(filename)
    for path in (supplied, supplied.absolute()):
        # Preserve named components even if a later '..' would remove them.
        parts = [part for part in path.parts if part not in (path.anchor, ".", "..")]
        if parts:
            check_path(os.fsencode("/".join(parts)))
    target = supplied.resolve(strict=True)
    check_path(os.fsencode(str(target).lstrip("/")))
    if not stat.S_ISREG(target.stat().st_mode):
        raise PublicationBlocked("Body file must be regular.")
    # Refuse replacement of the resolved final component by a symlink.
    fd = os.open(target, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as body:
        if not stat.S_ISREG(os.fstat(body.fileno()).st_mode):
            raise PublicationBlocked("Body file must be regular.")
        return body.read(MAX_BODY_BYTES + 1)


def main():
    try:
        if len(sys.argv) == 1:
            data = sys.stdin.buffer.read(MAX_BODY_BYTES + 1)
        elif len(sys.argv) == 2:
            data = read_body_file(sys.argv[1])
        else:
            raise ValueError
        if len(data) > MAX_BODY_BYTES or b"\0" in data:
            raise ValueError
        data.decode("utf-8", errors="strict")
        sys.stdout.buffer.write(data + b".")
        return 0
    except (OSError, ValueError, RuntimeError, PublicationBlocked):
        print("Publication blocked: invalid or unreadable text input.", file=sys.stderr)
        return 65


if __name__ == "__main__":
    sys.exit(main())
