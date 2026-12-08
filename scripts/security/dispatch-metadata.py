#!/usr/bin/env python3
"""Inspect and dispatch one metadata-only publication request.

The shell supplies NUL-framed canonical arguments through stdin. Validate and
scan that same frame, then send the corresponding JSON through gh stdin to
the single allowed Git origin. Never log raw fields or CLI diagnostics.
This local helper is defense in depth, not the remote authorization boundary.
"""
import json
from pathlib import Path
import re
import subprocess
import sys

sys.dont_write_bytecode = True
from publication_path_policy import check_path, PublicationBlocked

DIRECTORY = Path(__file__).resolve().parent
MAX_FRAME = 16 * 1024 * 1024
MAX_REQUEST = 60000


# Keep this schema aligned with the trusted workflow's independent validation.
def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError
        result[key] = value
    return result

def parse_inline_comments(raw):
    comments = json.loads(raw, object_pairs_hook=unique_object)
    if not isinstance(comments, list) or len(comments) > 50:
        raise ValueError
    required = {"path", "body", "line", "side"}
    optional = {"start_line", "start_side"}
    for comment in comments:
        if not isinstance(comment, dict) or not required <= comment.keys() or comment.keys() - required - optional:
            raise ValueError
        path, body = comment["path"], comment["body"]
        if not isinstance(path, str) or any(part in ("", ".", "..") for part in path.split("/")) or any(ord(c) < 32 or ord(c) == 127 for c in path):
            raise ValueError
        if not isinstance(body, str) or not body.strip() or "\0" in body:
            raise ValueError
        check_path(path.encode("utf-8", errors="strict"))
        body.encode("utf-8", errors="strict")
        line, side = comment["line"], comment["side"]
        if type(line) is not int or not 1 <= line <= 2147483647 or side not in ("LEFT", "RIGHT"):
            raise ValueError
        if optional & comment.keys():
            if not optional <= comment.keys() or type(comment["start_line"]) is not int or not 1 <= comment["start_line"] < line or comment["start_side"] != side:
                raise ValueError
    return comments


def main():
    try:
        frame = sys.stdin.buffer.read(MAX_FRAME + 1)
        if len(frame) > MAX_FRAME or not frame.endswith(b"\0"):
            raise ValueError
        args = frame[:-1].decode("utf-8").split("\0")
        if (len(args) < 7 or args[:2] != ["workflow", "run"]
                or args[2] != "cdx-review.yml"
                or args[3:5] != ["--ref", "main"] or len(args[5:]) % 2):
            raise ValueError
        fields = {}
        for option, field in zip(args[5::2], args[6::2]):
            key, separator, value = field.partition("=")
            if (option != "-f" or not separator
                    or not re.fullmatch(r"[a-z][a-z0-9_]*", key)
                    or key in fields or key.startswith("patch_")):
                raise ValueError
            fields[key] = value
        # Check the complete serialized envelope before any remote mutation.
        payload = json.dumps(fields, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        envelope = json.dumps({"ref": "main", "inputs": fields},
                              ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        if len(envelope) > MAX_REQUEST:
            raise ValueError
        scan_frame = frame
        # Inspect decoded nested fields as well as the exact serialized frame.
        # Reject ambiguous JSON and unsupported fields before any dispatch.
        surface = fields.get("surface", "review")
        number = fields.get("pull_request_number", "")
        if not re.fullmatch(r"[1-9][0-9]*", number):
            raise ValueError
        common = {"surface", "pull_request_number"}
        if surface == "review":
            operation = fields.get("review_operation")
            required = common - {"surface"} | {"review_operation", "review_body"}
            if not required <= fields.keys() or not fields["review_body"].strip():
                raise ValueError
            if operation == "create":
                required |= {"reviewed_sha", "reviewed_base_ref", "reviewed_base_sha",
                             "reviewed_merge_base_sha"}
                allowed = required | {"surface", "review_event", "review_comments"}
                if not required <= fields.keys() or fields.keys() - allowed:
                    raise ValueError
                for key in ("reviewed_sha", "reviewed_base_sha", "reviewed_merge_base_sha"):
                    if not re.fullmatch(r"[0-9a-f]{40}", fields[key]):
                        raise ValueError
                if not fields["reviewed_base_ref"] or subprocess.run(
                        ["git", "check-ref-format", "refs/heads/" + fields["reviewed_base_ref"]],
                        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode:
                    raise ValueError
                if fields.get("review_event", "COMMENT") not in ("COMMENT", "APPROVE", "REQUEST_CHANGES"):
                    raise ValueError
                comments = parse_inline_comments(fields["review_comments"]) if fields.get("review_comments") else []
                for comment in comments:
                    for key in ("path", "body"):
                        scan_frame += comment[key].encode("utf-8") + b"\0"
            elif operation == "update":
                required.add("review_id")
                if not required <= fields.keys() or fields.keys() - (required | {"surface"}) or not re.fullmatch(r"[1-9][0-9]*", fields["review_id"]):
                    raise ValueError
            else:
                raise ValueError
        elif surface == "comment":
            operation = fields.get("comment_operation")
            required = common | {"comment_operation"}
            if operation in ("update", "delete"):
                required.add("comment_id")
                if not re.fullmatch(r"[1-9][0-9]*", fields.get("comment_id", "")):
                    raise ValueError
            if operation in ("create", "update"):
                required.add("comment_body")
                if not fields.get("comment_body", "").strip():
                    raise ValueError
            if operation not in ("create", "update", "delete") or fields.keys() != required:
                raise ValueError
        else:
            raise ValueError
        subprocess.run([sys.executable, str(DIRECTORY / "check-publication.py")],
                       input=scan_frame, stdout=subprocess.DEVNULL, check=True)
        resolved = subprocess.run(
            [sys.executable, str(DIRECTORY / "resolve-publication-repository.py")],
            stdout=subprocess.PIPE, check=True, timeout=20,
        )
        repository = resolved.stdout.decode("ascii").strip()
        if repository != "gachakra/php-uriex":
            raise ValueError
        dispatch = subprocess.run(
            ["gh", "workflow", "run", args[2], "--ref", "main",
             "--repo", "github.com/" + repository, "--json"],
            input=payload, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            timeout=120,
        )
        if dispatch.returncode:
            print("Workflow dispatch failed; inspect existing runs before retrying.", file=sys.stderr)
            return dispatch.returncode if dispatch.returncode > 0 else 65
        # Non-interactive gh prints a bare HTML run URL when returned by GitHub.
        # Never echo arbitrary CLI output or guess the most recent run.
        url = dispatch.stdout.strip()
        if re.fullmatch(rb"https://github\.com/gachakra/php-uriex/actions/runs/[1-9][0-9]*", url):
            print("Workflow run: " + url.decode("ascii"))
        else:
            print("Workflow dispatched; no verified run URL returned. Identify the actual run before retrying.")
        return 0
    except (OSError, ValueError, TypeError, RecursionError, subprocess.SubprocessError, PublicationBlocked):
        print("Publication blocked: metadata dispatch could not complete.", file=sys.stderr)
        return 65


if __name__ == "__main__":
    sys.exit(main())
