#!/usr/bin/env python3
"""Trusted-main Reviewer publication operations.

The preflight scans the dispatch payload before any privileged job. It does
not prevent disclosure to GitHub when an operator bypasses the local helper.
API checks and mutations are not atomic; never retry an uncertain mutation.
"""
from collections import Counter
import importlib.util
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from urllib.parse import quote

sys.dont_write_bytecode = True
from publication_path_policy import PublicationBlocked

DIRECTORY = Path(__file__).resolve().parent
REPOSITORY = "gachakra/php-uriex"
BOT = "gachakra-cdx-review[bot]"
SLUG = "gachakra-cdx-review"
API = "repos/" + REPOSITORY
MAX_INPUT = 60000
STATES = {"COMMENT": "COMMENTED", "APPROVE": "APPROVED",
          "REQUEST_CHANGES": "CHANGES_REQUESTED"}
spec = importlib.util.spec_from_file_location("dispatch_metadata", DIRECTORY / "dispatch-metadata.py")
metadata = importlib.util.module_from_spec(spec)
spec.loader.exec_module(metadata)


def require(condition):
    if not condition:
        raise PublicationBlocked("Input, identity, ownership or revision could not be verified.")


def sha(value):
    require(isinstance(value, str) and re.fullmatch(r"[0-9a-fA-F]{40}", value))
    return value.lower()


def positive(value):
    require(isinstance(value, str) and re.fullmatch(r"[1-9][0-9]*", value))
    return value


def parse_json(data):
    def reject_constant(_):
        raise ValueError
    return json.loads(data.decode("utf-8", errors="strict"),
                      object_pairs_hook=metadata.unique_object, parse_constant=reject_constant)


def read_request():
    with open(os.environ["GITHUB_EVENT_PATH"], "rb") as event:
        payload = parse_json(event.read(16 * 1024 * 1024))
    fields = payload["inputs"]
    allowed = {"surface", "pull_request_number", "review_operation", "review_id",
               "reviewed_sha", "reviewed_base_ref", "reviewed_base_sha",
               "reviewed_merge_base_sha", "review_body", "review_event", "review_comments",
               "comment_operation", "comment_id", "comment_body"}
    require(isinstance(fields, dict) and fields.keys() <= allowed)
    require(all(isinstance(v, str) and "\0" not in v for v in fields.values()))
    encoded = json.dumps(fields, ensure_ascii=False).encode("utf-8")
    require(len(encoded) <= MAX_INPUT)
    positive(fields.get("pull_request_number"))
    surface = fields.get("surface", "review")
    require(surface in ("review", "comment"))
    req = dict(fields)
    req["surface"] = surface
    if surface == "review":
        require(not any(fields.get(k) for k in ("comment_id", "comment_body")))
        require(fields.get("comment_operation", "create") in ("", "create"))
        op = fields.get("review_operation", "create")
        event = fields.get("review_event") or "COMMENT"
        require(op in ("create", "update") and event in STATES)
        require(bool(fields.get("review_body", "").strip()))
        req["review_operation"] = op
        req["review_event"] = event
        comments = metadata.parse_inline_comments(fields["review_comments"]) if fields.get("review_comments") else []
        req["comments"] = comments
        if op == "create":
            require(not fields.get("review_id"))
            for key in ("reviewed_sha", "reviewed_base_sha", "reviewed_merge_base_sha"):
                req[key] = sha(fields.get(key))
            base_ref = fields.get("reviewed_base_ref")
            require(isinstance(base_ref, str) and bool(base_ref))
            require(subprocess.run(["git", "check-ref-format", "refs/heads/" + base_ref],
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0)
        else:
            positive(fields.get("review_id"))
            require(event == "COMMENT" and not comments and not fields.get("review_comments"))
            require(not any(fields.get(k) for k in ("reviewed_sha", "reviewed_base_ref",
                        "reviewed_base_sha", "reviewed_merge_base_sha")))
    else:
        require(fields.get("review_operation", "create") in ("", "create"))
        require(fields.get("review_event", "COMMENT") in ("", "COMMENT"))
        require(not any(fields.get(k) for k in ("review_id", "reviewed_sha", "reviewed_base_ref",
                    "reviewed_base_sha", "reviewed_merge_base_sha", "review_body", "review_comments")))
        op = fields.get("comment_operation", "create")
        require(op in ("create", "update", "delete"))
        req["comment_operation"] = op
        if op == "create":
            require(not fields.get("comment_id"))
        else:
            positive(fields.get("comment_id"))
        require(bool(fields.get("comment_body", "").strip()) if op != "delete"
                else not fields.get("comment_body"))
    return fields, req


def require_verdict_enabled(req):
    if req.get("review_event", "COMMENT") != "COMMENT":
        if os.environ.get("CDX_REVIEW_FORMAL_VERDICTS_ENABLED") != "true":
            raise PublicationBlocked("Formal verdicts are disabled; use COMMENT.")


def preflight(fields, req):
    require_verdict_enabled(req)
    # Inspect all transmitted fields, including values of unused/default inputs.
    frame = b"".join((key + "=" + value).encode("utf-8") + b"\0"
                     for key, value in fields.items())
    for comment in req.get("comments", []):
        frame += comment["path"].encode("utf-8") + b"\0" + comment["body"].encode("utf-8") + b"\0"
    require(subprocess.run([sys.executable, str(DIRECTORY / "check-publication.py")],
                           input=frame, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL, timeout=180).returncode == 0)
    print("Publication preflight passed.")


def api(endpoint, method="GET", payload=None, *, compare=False, missing=False):
    token = os.environ["COMPARE_TOKEN" if compare else "GH_TOKEN"]
    require(bool(token))
    command = ["gh", "api", "--hostname", "github.com", "--method", method, endpoint]
    body = None
    if payload is not None:
        command += ["--input", "-"]
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
    response = subprocess.run(command, input=body, capture_output=True,
                              env={**os.environ, "GH_TOKEN": token}, timeout=30)
    if response.returncode:
        if missing and b"HTTP 404" in response.stderr:
            return None
        raise PublicationBlocked("GitHub operation failed; inspect the actual PR before retrying.")
    if method == "DELETE":
        require(not response.stdout.strip())
        return None
    return parse_json(response.stdout)


def comparison(pr_number):
    pr = api(API + "/pulls/" + pr_number)
    require(str(pr["number"]) == pr_number and pr["base"]["repo"]["full_name"] == REPOSITORY)
    require(pr["state"] in ("open", "closed"))
    require(type(pr["draft"]) is bool)
    require(pr["auto_merge"] is None or isinstance(pr["auto_merge"], dict))
    head = sha(pr["head"]["sha"])
    base_ref = pr["base"]["ref"]
    require(isinstance(base_ref, str) and bool(base_ref))
    # PR API base.sha can lag the live branch; resolve the actual ref separately.
    branch = api(API + "/git/ref/heads/" + quote(base_ref, safe="/"), compare=True)
    require(branch["ref"] == "refs/heads/" + base_ref and branch["object"]["type"] == "commit")
    base = sha(branch["object"]["sha"])
    merge = merge_base(base, head)
    return (head, base_ref, base, merge), pr


def merge_base(base, head):
    result = api(API + "/compare/" + base + "..." + head, compare=True)
    return sha(result["merge_base_commit"]["sha"])



def inline_hunks(patch):
    # Parse complete unified hunks, without trusting header counts alone.
    # Context is a RIGHT anchor; LEFT denotes a deletion.
    require(isinstance(patch, str) and bool(patch))
    lines = patch.split("\n")
    if lines[-1] == "":
        lines.pop()
    hunks = []
    additions = deletions = 0
    index = 0
    while index < len(lines):
        match = re.fullmatch(r"@@ -([0-9]+)(?:,([0-9]+))? \+([0-9]+)(?:,([0-9]+))? @@(?: .*)?", lines[index])
        require(match is not None)
        old, new = int(match[1]), int(match[3])
        old_count, new_count = int(match[2] or "1"), int(match[4] or "1")
        require((old_count == 0 or old > 0) and (new_count == 0 or new > 0))
        old_end, new_end = old + old_count, new + new_count
        anchors = {"LEFT": set(), "RIGHT": set()}
        index += 1
        while index < len(lines) and not lines[index].startswith("@@ "):
            line = lines[index]
            index += 1
            if line == r"\ No newline at end of file":
                continue
            require(bool(line) and line[0] in (" ", "-", "+"))
            if line[0] in (" ", "-"):
                require(old < old_end)
                if line[0] == "-":
                    anchors["LEFT"].add(old)
                    deletions += 1
                old += 1
            if line[0] in (" ", "+"):
                require(new < new_end)
                anchors["RIGHT"].add(new)
                if line[0] == "+":
                    additions += 1
                new += 1
        require(old == old_end and new == new_end)
        hunks.append(anchors)
    require(bool(hunks))
    return hunks, additions, deletions


def verify_inline_comparison(pr, reviewed, requested):
    """Reconcile each requested anchor with the pinned and GitHub PR diffs."""
    head, _, base, merge = reviewed
    require(head != merge)
    paths = {comment["path"] for comment in requested}

    def collect(files, found):
        require(isinstance(files, list))
        for file in files:
            require(isinstance(file, dict) and isinstance(file.get("filename"), str))
            name = file["filename"]
            if name in paths:
                require(name not in found)
                found[name] = file

    pinned = api(API + "/compare/" + base + "..." + head, compare=True)
    require(sha(pinned["merge_base_commit"]["sha"]) == merge)
    pinned_files = {}
    collect(pinned["files"], pinned_files)
    require(pinned_files.keys() == paths)
    # Compare API exposes at most 300 changed files. A missing requested file
    # is a refusal, not evidence that its anchor is valid.
    pr_files = {}
    for page in range(1, 31):
        files = api(API + "/pulls/" + pr + "/files?per_page=100&page=" + str(page))
        collect(files, pr_files)
        require(len(files) <= 100)
        if len(files) < 100 or pr_files.keys() == paths:
            break
    require(pr_files.keys() == paths)
    for path in paths:
        pinned_file, pr_file = pinned_files[path], pr_files[path]
        # Exact equality is deliberately conservative: if GitHub's retained PR
        # diff differs or omits its patch, the current coordinates are unproven.
        require(sha(pinned_file["sha"]) == sha(pr_file["sha"]))
        require(isinstance(pinned_file.get("status"), str))
        require(all(pinned_file.get(key) == pr_file.get(key)
                    for key in ("status", "previous_filename", "patch")))
        hunks, additions, deletions = inline_hunks(pinned_file.get("patch"))
        # A complete hunk may still belong to a truncated file patch. Verify
        # the total number of actual changes against both file records.
        for file in (pinned_file, pr_file):
            require(type(file.get("additions")) is int and file["additions"] == additions)
            require(type(file.get("deletions")) is int and file["deletions"] == deletions)
        for comment in requested:
            if comment["path"] != path:
                continue
            side, end = comment["side"], comment["line"]
            start = comment.get("start_line", end)
            require(comment.get("start_side", side) == side)
            # The entire range must exist on one side of one complete hunk.
            require(any(sum(start <= line <= end for line in hunk[side])
                        == end - start + 1 for hunk in hunks))


def review_scope(req, current):
    reviewed = (req["reviewed_sha"], req["reviewed_base_ref"],
                req["reviewed_base_sha"], req["reviewed_merge_base_sha"])
    require(merge_base(reviewed[2], reviewed[0]) == reviewed[3])
    bound = req["review_event"] != "COMMENT" or bool(req["comments"])
    if bound:
        require(reviewed == current)
    elif reviewed[0] != current[0]:
        require(merge_base(reviewed[0], current[0]) == reviewed[0])
    note = ("**Reviewed commit:** " + chr(96) + reviewed[0] + chr(96) + "\n"
            "**Reviewed base ref:** " + chr(96) + quote(reviewed[1], safe="/._-") + chr(96) + "\n"
            "**Reviewed base commit:** " + chr(96) + reviewed[2] + chr(96) + "\n"
            "**Reviewed merge base:** " + chr(96) + reviewed[3] + chr(96))
    if reviewed != current:
        note += ("\n**Historical review:** the current PR comparison differs; later changes are not covered."
                 "\n**Observed HEAD:** " + chr(96) + current[0] + chr(96) +
                 "\n**Observed base ref:** " + ("unchanged" if current[1] == reviewed[1]
                                               else "changed (name omitted)") +
                 "\n**Observed base commit:** " + chr(96) + current[2] + chr(96) +
                 "\n**Observed merge base:** " + chr(96) + current[3] + chr(96))
    return reviewed, note


def report_url(url):
    require(isinstance(url, str) and re.fullmatch(
        r"https://github\.com/gachakra/php-uriex/pull/[1-9][0-9]*#(?:pullrequestreview|issuecomment)-[1-9][0-9]*", url))
    print("Verified publication: " + url)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as summary:
            summary.write("- Verified publication: " + url + "\n")


def verified_review(review, pr, event, commit, body, expected_id=None):
    require(type(review["id"]) is int and review["id"] > 0)
    if expected_id is not None:
        require(str(review["id"]) == expected_id)
    require(review["user"]["login"] == BOT and review["state"] == STATES[event])
    require(review["commit_id"] == commit and review["body"] == body)
    url = "https://github.com/" + REPOSITORY + "/pull/" + pr + "#pullrequestreview-" + str(review["id"])
    require(review["html_url"] == url)
    return url


def record_posted_review(review, pr):
    # Preserve the verified target URL even if later checks fail. This is
    # evidence of a possible mutation, not a successful comparison or batch.
    require(type(review["id"]) is int and review["id"] > 0)
    url = "https://github.com/" + REPOSITORY + "/pull/" + pr + "#pullrequestreview-" + str(review["id"])
    require(review["html_url"] == url)
    message = "Review returned; verification pending: " + url
    print(message, flush=True)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as summary:
            summary.write("- " + message + "\n")
    return url


def inline_identity(comment, pr, review_id, commit):
    require(type(comment["id"]) is int and comment["id"] > 0)
    require(type(comment["pull_request_review_id"]) is int
            and comment["pull_request_review_id"] == review_id)
    require(comment["user"]["login"] == BOT and comment.get("in_reply_to_id") is None)
    require(comment["pull_request_url"] == "https://api.github.com/" + API + "/pulls/" + pr)
    require(comment["original_commit_id"] == commit and comment["commit_id"] == commit)
    require(isinstance(comment["path"], str) and isinstance(comment["body"], str))
    return comment["id"], comment["path"], comment["body"]


def verify_inline_comments(pr, review_id, commit, requested):
    # At most 50 requested comments; a 100-item page covers a complete
    # matching batch. Missing, additional or ambiguous anchors fail closed.
    endpoint = API + "/pulls/" + pr + "/reviews/" + str(review_id) + "/comments?per_page=100"
    actual = api(endpoint)
    require(isinstance(actual, list) and len(actual) == len(requested))
    expected = Counter((c["path"], c["body"], c["line"], c["side"],
                        c.get("start_line"), c.get("start_side")) for c in requested)
    observed = Counter()
    ids = set()
    for listed in actual:
        identity = inline_identity(listed, pr, review_id, commit)
        cid = identity[0]
        require(cid not in ids)
        ids.add(cid)
        # Review-level listings may expose only position/original_position.
        # Fetch the actual coordinate-bearing record by its validated ID.
        comment = api(API + "/pulls/comments/" + str(cid))
        require(inline_identity(comment, pr, review_id, commit) == identity)
        line = comment["original_line"]
        start = comment.get("original_start_line")
        current_start = comment.get("start_line")
        require(type(line) is int and type(comment["line"]) is int and comment["line"] == line)
        require(start is None or type(start) is int)
        require(current_start is None or type(current_start) is int)
        require(current_start == start)
        side = comment["side"]
        start_side = comment["start_side"] if start is not None else None
        require(side in ("LEFT", "RIGHT") and (start is None or start_side in ("LEFT", "RIGHT")))
        observed[(identity[1], identity[2], line, side, start, start_side)] += 1
    require(observed == expected)


def preserve_scope(review):
    commit = sha(review["commit_id"])
    first = "**Reviewed commit:** " + chr(96) + commit + chr(96)
    prefix, separator, _ = review["body"].partition("\n\n")
    lines = prefix.splitlines()
    patterns = (
        r"\*\*Reviewed base ref:\*\* \x60(?:[A-Za-z0-9._/-]|%[0-9A-F]{2})+\x60",
        r"\*\*Reviewed base commit:\*\* \x60[0-9a-f]{40}\x60",
        r"\*\*Reviewed merge base:\*\* \x60[0-9a-f]{40}\x60",
    )
    historical = "**Historical review:** the current PR comparison differs; later changes are not covered."
    observed_patterns = (
        r"\*\*Observed HEAD:\*\* \x60[0-9a-f]{40}\x60",
        r"\*\*Observed base ref:\*\* (?:unchanged|changed \(name omitted\)|\x60(?:[A-Za-z0-9._/-]|%[0-9A-F]{2})+\x60)",
        r"\*\*Observed base commit:\*\* \x60[0-9a-f]{40}\x60",
        r"\*\*Observed merge base:\*\* \x60[0-9a-f]{40}\x60",
    )
    historical_scope = (len(lines) == 9 and lines[4] == historical
                        and all(re.fullmatch(pattern, line)
                                for pattern, line in zip(observed_patterns, lines[5:9])))
    legacy_historical = len(lines) == 5 and lines[4] == historical
    if (separator and len(lines) >= 4 and lines[0] == first
            and all(re.fullmatch(pattern, line) for pattern, line in zip(patterns, lines[1:4]))
            and (len(lines) == 4 or historical_scope or legacy_historical)):
        if historical_scope:
            # Older reviews may have copied a newly observed branch name.
            # Do not republish that uninspected value when editing the review.
            ref_prefix = "**Observed base ref:** "
            old_ref = lines[6][len(ref_prefix):]
            if old_ref.startswith(chr(96)):
                reviewed_ref = lines[1][len("**Reviewed base ref:** "):]
                lines[6] = ref_prefix + ("unchanged" if old_ref == reviewed_ref
                                         else "changed (name omitted)")
            return "\n".join(lines)
        return prefix
    return first + "\n**Original scope details unavailable:** this edit does not extend the reviewed revision."


def publish_review(req):
    require_verdict_enabled(req)
    pr = req["pull_request_number"]
    endpoint = API + "/pulls/" + pr + "/reviews"
    if req["review_operation"] == "update":
        rid = req["review_id"]
        review = api(endpoint + "/" + rid)
        require(str(review["id"]) == rid and review["user"]["login"] == BOT
                and review["state"] == "COMMENTED")
        commit = sha(review["commit_id"])
        body = preserve_scope(review) + "\n\n" + req["review_body"]
        result = api(endpoint + "/" + rid, "PUT", {"body": body})
        report_url(verified_review(result, pr, "COMMENT", commit, body, rid))
        return
    current, facts = comparison(pr)
    reviewed, note = review_scope(req, current)
    event = req["review_event"]
    if event != "COMMENT":
        require(facts["state"] == "open")
    if event != "COMMENT" or req["comments"]:
        require(not facts["draft"])
    if event == "APPROVE":
        require(facts["auto_merge"] is None)
    body = note + "\n\n" + req["review_body"]
    payload = {"event": event, "commit_id": reviewed[0], "body": body}
    if req["comments"]:
        verify_inline_comparison(pr, reviewed, req["comments"])
        payload["comments"] = req["comments"]
    # Complete all inline diff reads before the last live comparison and
    # eligibility check. No further API reads intervene before the POST.
    before, latest = comparison(pr)
    require(before == current)
    if event != "COMMENT":
        require(latest["state"] == "open")
    if event != "COMMENT" or req["comments"]:
        require(not latest["draft"])
    if event == "APPROVE":
        require(latest["auto_merge"] is None)
    result = api(endpoint, "POST", payload)
    record_posted_review(result, pr)
    url = verified_review(result, pr, event, reviewed[0], body)
    if req["comments"]:
        try:
            verify_inline_comments(pr, result["id"], reviewed[0], req["comments"])
            verify_inline_comparison(pr, reviewed, req["comments"])
        except (PublicationBlocked, OSError, ValueError, KeyError, TypeError, AttributeError,
                RecursionError, subprocess.SubprocessError):
            raise PublicationBlocked("Review was posted, but inline comments could not be verified. Inspect the original review; do not retry automatically.") from None
    after, facts_after = comparison(pr)
    if (after != before
            or (event != "COMMENT" and facts_after["state"] != "open")
            or ((event != "COMMENT" or req["comments"]) and facts_after["draft"])
            or (event == "APPROVE" and facts_after["auto_merge"] is not None)):
        raise PublicationBlocked("Review was posted, but the target changed. Do not treat it as current or retry automatically.")
    report_url(url)


def comment_facts(comment, pr, expected_id=None, body=None):
    require(type(comment["id"]) is int and comment["id"] > 0)
    cid = str(comment["id"])
    if expected_id is not None:
        require(cid == expected_id)
    require(comment["user"]["login"] == BOT)
    require(comment["issue_url"] == "https://api.github.com/" + API + "/issues/" + pr)
    if body is not None:
        require(comment["body"] == body)
    url = "https://github.com/" + REPOSITORY + "/pull/" + pr + "#issuecomment-" + cid
    require(comment["html_url"] == url)
    return url


def publish_comment(req):
    pr = req["pull_request_number"]
    target = api(API + "/pulls/" + pr)
    require(str(target["number"]) == pr and target["base"]["repo"]["full_name"] == REPOSITORY)
    op = req["comment_operation"]
    if op == "create":
        result = api(API + "/issues/" + pr + "/comments", "POST", {"body": req["comment_body"]})
        report_url(comment_facts(result, pr, body=req["comment_body"]))
        return
    cid = req["comment_id"]
    endpoint = API + "/issues/comments/" + cid
    comment = api(endpoint)
    url = comment_facts(comment, pr, cid)
    if op == "update":
        result = api(endpoint, "PATCH", {"body": req["comment_body"]})
        report_url(comment_facts(result, pr, cid, req["comment_body"]))
    else:
        api(endpoint, "DELETE")
        require(api(endpoint, missing=True) is None)
        print("Verified deletion: " + url)


def main():
    try:
        require(os.environ.get("GITHUB_REPOSITORY") == REPOSITORY)
        require(len(sys.argv) == 2)
        fields, req = read_request()
        mode = sys.argv[1]
        if mode == "preflight":
            preflight(fields, req)
        else:
            require(os.environ.get("APP_SLUG") == SLUG and req["surface"] == mode)
            if mode == "review":
                publish_review(req)
            elif mode == "comment":
                publish_comment(req)
            else:
                raise PublicationBlocked("Unsupported operation.")
        return 0
    except PublicationBlocked as error:
        print("Publication stopped: " + str(error), file=sys.stderr)
        return 65
    except (OSError, ValueError, KeyError, TypeError, AttributeError, RecursionError, subprocess.SubprocessError):
        print("Publication stopped: validation or execution failed; inspect actual state before retrying.", file=sys.stderr)
        return 65


if __name__ == "__main__":
    sys.exit(main())
