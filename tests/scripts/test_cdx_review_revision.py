"""Exercise the trusted publication implementation using synthetic API facts."""
import copy
import importlib.util
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

DIRECTORY = Path(__file__).resolve().parents[2] / "scripts/security"
sys.path.insert(0, str(DIRECTORY))
spec = importlib.util.spec_from_file_location("reviewer_publication", DIRECTORY / "reviewer-publication.py")
reviewer = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reviewer)

HEAD, BASE, MERGE, NEWER = ("a" * 40, "b" * 40, "c" * 40, "d" * 40)
CURRENT = (HEAD, "develop", BASE, MERGE)
BOT = {"login": reviewer.BOT}
REVIEW_URL = "https://github.com/" + reviewer.REPOSITORY + "/pull/42#pullrequestreview-123"


def request(event="COMMENT", **extra):
    return {"surface": "review", "pull_request_number": "42", "review_operation": "create",
            "review_event": event, "reviewed_sha": HEAD, "reviewed_base_ref": "develop",
            "reviewed_base_sha": BASE, "reviewed_merge_base_sha": MERGE, "review_body": "Synthetic review.",
            "comments": [], **extra}


class ReviewRevisionTests(unittest.TestCase):
    def setUp(self):
        # Only synthetic tests opt in. The actual trusted workflow defaults to disabled.
        environment = patch.dict(os.environ, {"CDX_REVIEW_FORMAL_VERDICTS_ENABLED": "true"})
        environment.start()
        self.addCleanup(environment.stop)

    def test_formal_verdicts_default_to_disabled_in_both_execution_paths(self):
        for event in ("APPROVE", "REQUEST_CHANGES"):
            for value in (None, "", "false", "TRUE", "1", " true"):
                with self.subTest(event=event, value=value), patch.dict(os.environ):
                    if value is None:
                        os.environ.pop("CDX_REVIEW_FORMAL_VERDICTS_ENABLED", None)
                    else:
                        os.environ["CDX_REVIEW_FORMAL_VERDICTS_ENABLED"] = value
                    with patch.object(reviewer, "api") as api, \
                         patch.object(reviewer.subprocess, "run") as scanner:
                        with self.assertRaises(reviewer.PublicationBlocked):
                            reviewer.publish_review(request(event))
                        with self.assertRaises(reviewer.PublicationBlocked):
                            reviewer.preflight({}, request(event))
                        api.assert_not_called()
                        scanner.assert_not_called()
                    reviewer.require_verdict_enabled(request("COMMENT"))
        reviewer.require_verdict_enabled(request("APPROVE"))
        reviewer.require_verdict_enabled(request("REQUEST_CHANGES"))

    def test_all_verdicts_are_bound_and_verified(self):
        for event in reviewer.STATES:
            with self.subTest(event=event):
                facts = {"state": "open", "draft": False, "auto_merge": None}

                def fake_api(endpoint, method="GET", payload=None, **kwargs):
                    self.assertEqual(method, "POST")
                    self.assertEqual(endpoint, reviewer.API + "/pulls/42/reviews")
                    self.assertEqual(payload["commit_id"], HEAD)
                    self.assertEqual(payload["event"], event)
                    self.assertIn(MERGE, payload["body"])
                    return {"id": 123, "user": BOT, "state": reviewer.STATES[event],
                            "commit_id": HEAD, "body": payload["body"], "html_url": REVIEW_URL}

                with patch.object(reviewer, "comparison", return_value=(CURRENT, facts)), \
                     patch.object(reviewer, "merge_base", return_value=MERGE), \
                     patch.object(reviewer, "api", side_effect=fake_api) as api, \
                     patch.object(reviewer, "report_url") as report:
                    reviewer.publish_review(request(event))
                    api.assert_called_once()
                    report.assert_called_once_with(REVIEW_URL)

    def test_formal_and_inline_reject_stale_base_head_merge_or_draft(self):
        for actual, facts in (
            ((NEWER, "develop", BASE, MERGE), {"state": "open", "draft": False, "auto_merge": None}),
            ((HEAD, "main", BASE, MERGE), {"state": "open", "draft": False, "auto_merge": None}),
            ((HEAD, "develop", NEWER, MERGE), {"state": "open", "draft": False, "auto_merge": None}),
            ((HEAD, "develop", BASE, NEWER), {"state": "open", "draft": False, "auto_merge": None}),
            (CURRENT, {"state": "open", "draft": True, "auto_merge": None}),
            (CURRENT, {"state": "open", "draft": False, "auto_merge": {"enabled": True}}),
        ):
            with self.subTest(actual=actual), \
                 patch.object(reviewer, "comparison", return_value=(actual, facts)), \
                 patch.object(reviewer, "merge_base", return_value=MERGE), \
                 patch.object(reviewer, "api") as api:
                with self.assertRaises(reviewer.PublicationBlocked):
                    reviewer.publish_review(request("APPROVE"))
                api.assert_not_called()
        with patch.object(reviewer, "comparison", return_value=(CURRENT, {"state": "open", "draft": True, "auto_merge": None})), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api") as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request(comments=[{"path": "src/HttpUri.php", "body": "Finding",
                                                           "line": 7, "side": "RIGHT"}]))
            api.assert_not_called()

    def test_historical_comment_requires_ancestry_and_original_merge_base(self):
        with patch.object(reviewer, "merge_base", side_effect=[MERGE, HEAD]):
            reviewed, note = reviewer.review_scope(request(), (NEWER, "develop", BASE, MERGE))
            self.assertEqual(reviewed, CURRENT)
            self.assertIn("Historical review:", note)
        for values in ([MERGE, NEWER], [NEWER]):
            with patch.object(reviewer, "merge_base", side_effect=values):
                with self.assertRaises(reviewer.PublicationBlocked):
                    reviewer.review_scope(request(), (NEWER, "develop", BASE, MERGE))

    def test_historical_disclosure_preserves_base_only_movement_and_retarget(self):
        # The live ref is not part of the inspected dispatch frame. Do not
        # copy it into the generated scope, even when it was already public.
        uninspected_ref = "fixture/" + "TEST_PUBLICATION_DENIED"
        for current in ((HEAD, "develop", NEWER, MERGE),
                        (HEAD, "main", NEWER, BASE),
                        (HEAD, uninspected_ref, NEWER, BASE)):
            with self.subTest(current=current), patch.object(reviewer, "merge_base", return_value=MERGE):
                _, note = reviewer.review_scope(request(), current)
                self.assertIn("Historical review:", note)
                for label, value in (("HEAD", current[0]), ("base commit", current[2]),
                                     ("merge base", current[3])):
                    self.assertIn("**Observed " + label + ":** " + chr(96) + value + chr(96), note)
                status = "unchanged" if current[1] == "develop" else "changed (name omitted)"
                self.assertIn("**Observed base ref:** " + status, note)
                self.assertNotIn(uninspected_ref, note)
                self.assertEqual(reviewer.preserve_scope({"commit_id": HEAD,
                                 "body": note + "\n\nOriginal report"}), note)
                # A review from the older format may contain the uninspected
                # live branch name. Edits preserve the comparison but redact it.
                old_note = note.replace("**Observed base ref:** " + status,
                                        "**Observed base ref:** " + chr(96) + current[1] + chr(96))
                self.assertEqual(reviewer.preserve_scope({"commit_id": HEAD,
                                 "body": old_note + "\n\nOriginal report"}), note)

    def test_inline_batch_is_read_back_before_success(self):
        comments = [
            {"path": "src/Example.php", "body": "First", "line": 7, "side": "RIGHT"},
            {"path": "src/Example.php", "body": "Second", "line": 11, "side": "LEFT",
             "start_line": 9, "start_side": "LEFT"},
        ]
        facts = {"state": "open", "draft": False, "auto_merge": None}
        endpoint = reviewer.API + "/pulls/42/reviews"
        listing_endpoint = endpoint + "/123/comments?per_page=100"
        detail_endpoint = reviewer.API + "/pulls/comments/"

        def returned_comment(c, cid):
            return {**c, "id": cid, "pull_request_review_id": 123, "user": BOT,
                    "pull_request_url": "https://api.github.com/" + reviewer.API + "/pulls/42",
                    "commit_id": HEAD, "original_commit_id": HEAD, "original_line": c["line"],
                    "start_line": c.get("start_line"), "original_start_line": c.get("start_line"),
                    "start_side": c.get("start_side"), "position": cid, "original_position": cid}

        correct = [returned_comment(c, i + 1) for i, c in enumerate(comments)]
        # The review-level endpoint may omit all modern line coordinates.
        # Model the observed REST shape with only position/original_position.
        coordinate_keys = {"line", "original_line", "side", "start_line",
                           "original_start_line", "start_side"}
        listed = [{k: v for k, v in c.items() if k not in coordinate_keys} for c in correct]
        details = {str(c["id"]): c for c in correct}
        cases = [(list(reversed(listed)), details, True),
                 (listed[:1], details, False),
                 (listed + [listed[0]], details, False),
                 ([listed[0], listed[0]], details, False)]
        for key, value in (("user", {"login": "fixture"}), ("body", "wrong"),
                           ("path", "src/Other.php"), ("original_line", 8),
                           ("line", 8), ("side", "LEFT"), ("original_commit_id", NEWER),
                           ("commit_id", NEWER), ("pull_request_review_id", 124),
                           ("pull_request_url", "https://api.github.com/example/other/pulls/42"),
                           ("id", 2)):
            cases.append((listed, {**details, "1": dict(correct[0], **{key: value})}, False))
        cases.append((listed, {**details, "2": dict(correct[1], original_start_line=10)}, False))
        cases.append((listed, {**details, "2": dict(correct[1], start_side="RIGHT")}, False))
        cases.append((listed, {"1": listed[0], "2": correct[1]}, False))
        cases.append((listed, {"1": correct[0]}, False))
        cases.append(([dict(listed[0], pull_request_review_id=124), listed[1]], details, False))
        cases.append(([dict(listed[0], body="different listing"), listed[1]], details, False))
        for batch, records, succeeds in cases:
            with self.subTest(succeeds=succeeds):
                def fake_api(path, method="GET", payload=None, **kwargs):
                    if method == "POST":
                        self.assertEqual(path, endpoint)
                        self.assertEqual(payload["comments"], comments)
                        return {"id": 123, "user": BOT, "state": "COMMENTED",
                                "commit_id": HEAD, "body": payload["body"], "html_url": REVIEW_URL}
                    if path == listing_endpoint:
                        return batch
                    self.assertTrue(path.startswith(detail_endpoint))
                    return records[path[len(detail_endpoint):]]
                with patch.object(reviewer, "comparison", return_value=(CURRENT, facts)), \
                     patch.object(reviewer, "merge_base", return_value=MERGE), \
                     patch.object(reviewer, "verify_inline_comparison"), \
                     patch.object(reviewer, "api", side_effect=fake_api) as api, \
                     patch.object(reviewer, "record_posted_review", return_value=REVIEW_URL) as posted, \
                     patch.object(reviewer, "report_url") as report:
                    if succeeds:
                        reviewer.publish_review(request(comments=comments))
                        report.assert_called_once_with(REVIEW_URL)
                        self.assertEqual(api.call_count, 4)
                    else:
                        with self.assertRaisesRegex(reviewer.PublicationBlocked, "inline comments could not be verified"):
                            reviewer.publish_review(request(comments=comments))
                        report.assert_not_called()
                    self.assertEqual(sum(c.args[1:2] == ("POST",) for c in api.call_args_list), 1)
                    posted.assert_called_once()

    def test_comment_allows_closed_and_merged_prs_and_state_only_transition(self):
        open_facts = {"state": "open", "draft": False, "auto_merge": None, "merged": False}
        for merged in (False, True):
            closed_facts = dict(open_facts, state="closed", merged=merged)
            for states in ((closed_facts, closed_facts, closed_facts),
                           (open_facts, closed_facts, closed_facts),
                           (open_facts, open_facts, closed_facts)):
                for inline in (False, True):
                    comments = ([{"path": "src/Example.php", "body": "Finding",
                                  "line": 7, "side": "RIGHT"}] if inline else [])

                    def fake_api(endpoint, method, payload):
                        self.assertEqual(method, "POST")
                        self.assertEqual(payload["event"], "COMMENT")
                        self.assertEqual(payload["commit_id"], HEAD)
                        return {"id": 123, "user": BOT, "state": "COMMENTED",
                                "commit_id": HEAD, "body": payload["body"], "html_url": REVIEW_URL}

                    with self.subTest(merged=merged, states=states, inline=inline), \
                         patch.object(reviewer, "comparison", side_effect=[(CURRENT, f) for f in states]), \
                         patch.object(reviewer, "merge_base", return_value=MERGE), \
                     patch.object(reviewer, "verify_inline_comparison"), \
                         patch.object(reviewer, "api", side_effect=fake_api) as api, \
                         patch.object(reviewer, "verify_inline_comments") as verify_inline, \
                         patch.object(reviewer, "report_url") as report:
                        reviewer.publish_review(request(comments=comments))
                        api.assert_called_once()
                        report.assert_called_once_with(REVIEW_URL)
                        if inline:
                            verify_inline.assert_called_once_with("42", 123, HEAD, comments)
                        else:
                            verify_inline.assert_not_called()

    def test_inline_comparison_reconciles_pinned_and_pr_patch_and_ranges(self):
        path = "src/Example.php"
        file = {"filename": path, "sha": HEAD, "status": "modified",
                "additions": 2, "deletions": 2,
                "patch": "@@ -5,4 +5,4 @@\n context\n-old1\n-old2\n+new1\n+new2\n context"}
        valid = [{"path": path, "body": "Finding", "line": 7, "side": "LEFT",
                  "start_line": 6, "start_side": "LEFT"},
                 {"path": path, "body": "Finding", "line": 8, "side": "RIGHT",
                  "start_line": 6, "start_side": "RIGHT"}]
        cases = [(file, file, valid, True),
                 (file, dict(file, patch=file["patch"].replace("new1", "other")), valid, False),
                 (file, dict(file, sha=NEWER), valid, False),
                 (file, dict(file, status="renamed", previous_filename="src/Old.php"), valid, False),
                 (file, {k: v for k, v in file.items() if k != "patch"}, valid, False),
                 (file, file, [dict(valid[0], line=8)], False),
                 (file, file, [dict(valid[0], start_line=5)], False),
                 (file, file, [dict(valid[1], line=9)], False),
                 (file, file, [dict(valid[1], path="src/Absent.php")], False)]
        truncated = dict(file, patch=file["patch"].rsplit("\n", 1)[0])
        cases.append((truncated, truncated, valid, False))
        for pinned, retained, comments, allowed in cases:
            with self.subTest(allowed=allowed, comments=comments), \
                 patch.object(reviewer, "api", side_effect=[
                     {"merge_base_commit": {"sha": MERGE}, "files": [pinned]}, [retained]]) as api:
                if allowed:
                    reviewer.verify_inline_comparison("42", CURRENT, comments)
                    self.assertEqual(api.call_count, 2)
                    api.assert_any_call(reviewer.API + "/compare/" + BASE + "..." + HEAD, compare=True)
                    api.assert_any_call(reviewer.API + "/pulls/42/files?per_page=100&page=1")
                else:
                    with self.assertRaises(reviewer.PublicationBlocked):
                        reviewer.verify_inline_comparison("42", CURRENT, comments)

    def test_merged_graph_with_retained_pr_diff_blocks_inline_before_post(self):
        # The PR retains its original patch, but its head is already an ancestor
        # of the live base. The current three-dot diff is therefore empty.
        current = (HEAD, "develop", NEWER, HEAD)
        facts = {"state": "closed", "draft": False, "auto_merge": None, "merged": True}
        path = "src/Example.php"
        retained = {"filename": path, "sha": HEAD, "status": "modified",
                    "additions": 1, "deletions": 1,
                    "patch": "@@ -1 +1 @@\n-old\n+new"}
        comments = [{"path": path, "body": "Finding", "line": 1, "side": "RIGHT"}]
        compare_path = reviewer.API + "/compare/" + NEWER + "..." + HEAD
        files_path = reviewer.API + "/pulls/42/files?per_page=100&page=1"

        def fake_api(endpoint, method="GET", payload=None, **kwargs):
            self.assertEqual(method, "GET", "An empty comparison must never reach POST")
            if endpoint == compare_path:
                return {"merge_base_commit": {"sha": HEAD}, "files": []}
            if endpoint == files_path:
                return [retained]
            self.fail("Unexpected API request")

        with patch.object(reviewer, "comparison", return_value=(current, facts)), \
             patch.object(reviewer, "merge_base", return_value=HEAD), \
             patch.object(reviewer, "api", side_effect=fake_api) as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request(reviewed_base_sha=NEWER,
                                                reviewed_merge_base_sha=HEAD, comments=comments))
            api.assert_not_called()

    def test_inline_patch_mismatch_blocks_before_post(self):
        facts = {"state": "closed", "draft": False, "auto_merge": None, "merged": True}
        file = {"filename": "src/Example.php", "sha": HEAD, "status": "modified",
                "additions": 1, "deletions": 1,
                "patch": "@@ -1 +1 @@\n-old\n+new"}
        comments = [{"path": file["filename"], "body": "Finding", "line": 1, "side": "RIGHT"}]
        with patch.object(reviewer, "comparison", return_value=(CURRENT, facts)), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api", side_effect=[
                 {"merge_base_commit": {"sha": MERGE}, "files": [file]},
                 [dict(file, patch="@@ -2 +2 @@\n-old\n+new")]]) as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request(comments=comments))
            self.assertEqual(api.call_count, 2)
            self.assertTrue(all(call.args[1:2] != ("POST",) for call in api.call_args_list))

    def test_inline_rejects_omitted_whole_hunks_and_unavailable_change_counts(self):
        path = "src/Example.php"
        first = "@@ -1 +1 @@\n-old\n+new"
        second = "@@ -20 +20 @@\n-other-old\n+other-new"
        file = {"filename": path, "sha": HEAD, "status": "modified",
                "additions": 2, "deletions": 2, "patch": first + "\n" + second}
        comments = [{"path": path, "body": "Finding", "line": 1, "side": "RIGHT"}]
        omitted = dict(file, patch=first)
        cases = [(file, file, True), (omitted, omitted, False),
                 (file, dict(file, additions=1), False),
                 (dict(file, deletions=1), file, False)]
        for key in ("additions", "deletions"):
            for value in (None, True, "2", 2.0, -1):
                invalid = dict(file, **{key: value})
                cases.extend(((invalid, file, False), (file, invalid, False)))
            missing = {k: v for k, v in file.items() if k != key}
            cases.extend(((missing, file, False), (file, missing, False)))
        for pinned, retained, allowed in cases:
            with self.subTest(allowed=allowed, pinned=pinned, retained=retained), \
                 patch.object(reviewer, "api", side_effect=[
                     {"merge_base_commit": {"sha": MERGE}, "files": [pinned]}, [retained]]):
                if allowed:
                    reviewer.verify_inline_comparison("42", CURRENT, comments)
                else:
                    with self.assertRaises(reviewer.PublicationBlocked):
                        reviewer.verify_inline_comparison("42", CURRENT, comments)

    def test_base_moves_during_inline_file_validation_before_post(self):
        facts = {"state": "open", "draft": False, "auto_merge": None}
        path = "src/Example.php"
        file = {"filename": path, "sha": HEAD, "status": "modified",
                "additions": 1, "deletions": 1, "patch": "@@ -1 +1 @@\n-old\n+new"}
        comments = [{"path": path, "body": "Finding", "line": 1, "side": "RIGHT"}]
        live = CURRENT
        events = []

        def comparison(pr):
            self.assertEqual(pr, "42")
            events.append("comparison")
            return live, facts

        def fake_api(endpoint, method="GET", payload=None, **kwargs):
            nonlocal live
            self.assertEqual(method, "GET", "A stale comparison must never reach POST")
            if endpoint == reviewer.API + "/compare/" + BASE + "..." + HEAD:
                events.append("pinned")
                return {"merge_base_commit": {"sha": MERGE}, "files": [file]}
            if endpoint == reviewer.API + "/pulls/42/files?per_page=100&page=1":
                events.append("files")
                live = (HEAD, "develop", NEWER, MERGE)
                return [file]
            self.fail("Unexpected API request")

        with patch.object(reviewer, "comparison", side_effect=comparison), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api", side_effect=fake_api) as api, \
             patch.object(reviewer, "record_posted_review") as posted, \
             patch.object(reviewer, "report_url") as report:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request(comments=comments))
            self.assertEqual(events, ["comparison", "pinned", "files", "comparison"])
            self.assertEqual(api.call_count, 2)
            posted.assert_not_called()
            report.assert_not_called()

    def test_closed_historical_comment_keeps_original_comparison(self):
        facts = {"state": "closed", "draft": False, "auto_merge": None, "merged": True}
        current = (HEAD, "develop", NEWER, HEAD)

        def fake_api(endpoint, method, payload):
            self.assertEqual(method, "POST")
            self.assertEqual(payload["commit_id"], HEAD)
            self.assertIn("Historical review:", payload["body"])
            self.assertIn("**Observed base commit:** " + chr(96) + NEWER + chr(96), payload["body"])
            return {"id": 123, "user": BOT, "state": "COMMENTED",
                    "commit_id": HEAD, "body": payload["body"], "html_url": REVIEW_URL}

        with patch.object(reviewer, "comparison", return_value=(current, facts)), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api", side_effect=fake_api) as api, \
             patch.object(reviewer, "report_url") as report:
            reviewer.publish_review(request())
            api.assert_called_once()
            report.assert_called_once_with(REVIEW_URL)

    def test_formal_verdict_rejects_closed_pr_before_and_after_post(self):
        open_facts = {"state": "open", "draft": False, "auto_merge": None}
        closed_facts = dict(open_facts, state="closed")
        for event in ("APPROVE", "REQUEST_CHANGES"):
            for states, posted_count in (((closed_facts,), 0),
                                         ((open_facts, closed_facts), 0),
                                         ((open_facts, open_facts, closed_facts), 1)):
                def fake_api(endpoint, method, payload):
                    self.assertEqual(method, "POST")
                    return {"id": 123, "user": BOT, "state": reviewer.STATES[event],
                            "commit_id": HEAD, "body": payload["body"], "html_url": REVIEW_URL}
                with self.subTest(event=event, states=states), \
                     patch.object(reviewer, "comparison", side_effect=[(CURRENT, f) for f in states]), \
                     patch.object(reviewer, "merge_base", return_value=MERGE), \
                     patch.object(reviewer, "api", side_effect=fake_api) as api, \
                     patch.object(reviewer, "report_url") as report:
                    with self.assertRaises(reviewer.PublicationBlocked):
                        reviewer.publish_review(request(event))
                    self.assertEqual(api.call_count, posted_count)
                    report.assert_not_called()

    def test_closed_inline_still_requires_current_comparison(self):
        facts = {"state": "closed", "draft": False, "auto_merge": None}
        comments = [{"path": "src/Example.php", "body": "Finding", "line": 7, "side": "RIGHT"}]
        with patch.object(reviewer, "comparison", return_value=((HEAD, "develop", NEWER, HEAD), facts)), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api") as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request(comments=comments))
            api.assert_not_called()

    def test_pr_api_base_sha_is_not_used_as_live_tip(self):
        pr = {"number": 42, "state": "open", "draft": False, "auto_merge": None,
              "head": {"sha": HEAD}, "base": {"sha": NEWER, "ref": "develop",
              "repo": {"full_name": reviewer.REPOSITORY}}}
        branch = {"ref": "refs/heads/develop", "object": {"type": "commit", "sha": BASE}}
        for state in ("open", "closed"):
            with self.subTest(state=state), patch.object(reviewer, "api", side_effect=[
                    dict(pr, state=state), branch, {"merge_base_commit": {"sha": MERGE}}]) as api:
                actual, facts = reviewer.comparison("42")
                self.assertEqual(actual, CURRENT)
                self.assertEqual(facts["state"], state)
                self.assertTrue(api.call_args_list[1].kwargs["compare"])
                self.assertTrue(api.call_args_list[2].kwargs["compare"])
        with patch.object(reviewer, "api", return_value=dict(pr, state="unknown")) as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.comparison("42")
            api.assert_called_once()

    def test_changed_comparison_immediately_before_post_blocks_mutation(self):
        facts = {"state": "open", "draft": False, "auto_merge": None}
        with patch.object(reviewer, "comparison", side_effect=[
            (CURRENT, facts), ((HEAD, "develop", NEWER, MERGE), facts)]), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api") as api:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request("REQUEST_CHANGES"))
            api.assert_not_called()

    def test_posted_but_changed_comparison_is_not_current_success(self):
        facts = {"state": "open", "draft": False, "auto_merge": None}
        def fake_api(endpoint, method, payload):
            return {"id": 123, "user": BOT, "state": "APPROVED", "commit_id": HEAD,
                    "body": payload["body"], "html_url": REVIEW_URL}
        with patch.object(reviewer, "comparison", side_effect=[
            (CURRENT, facts), (CURRENT, facts), ((NEWER, "develop", BASE, MERGE), facts)]), \
             patch.object(reviewer, "merge_base", return_value=MERGE), \
             patch.object(reviewer, "api", side_effect=fake_api) as api, \
             patch.object(reviewer, "record_posted_review", return_value=REVIEW_URL) as posted, \
             patch.object(reviewer, "report_url") as report:
            with self.assertRaises(reviewer.PublicationBlocked):
                reviewer.publish_review(request("APPROVE"))
            api.assert_called_once()
            posted.assert_called_once()
            report.assert_not_called()

    def test_response_identity_state_anchor_body_and_target_must_match(self):
        original = {"id": 123, "user": BOT, "state": "APPROVED", "commit_id": HEAD,
                    "body": "synthetic", "html_url": REVIEW_URL}
        for field, value in (("user", {"login": "fixture"}), ("state", "COMMENTED"),
                             ("commit_id", NEWER), ("body", "other"),
                             ("html_url", REVIEW_URL.replace("/42#", "/43#"))):
            changed = dict(original, **{field: value})
            with self.subTest(field=field), self.assertRaises(reviewer.PublicationBlocked):
                reviewer.verified_review(changed, "42", "APPROVE", HEAD, "synthetic")

    def test_review_update_ownership_and_verdict(self):
        for owner, state in (({"login": "fixture"}, "COMMENTED"), (BOT, "APPROVED"),
                             (BOT, "CHANGES_REQUESTED")):
            with patch.object(reviewer, "api", return_value={"id": 123, "user": owner,
                              "state": state}) as api:
                with self.assertRaises(reviewer.PublicationBlocked):
                    reviewer.publish_review(request(review_operation="update", review_id="123"))
                api.assert_called_once()

    def test_preserve_original_scope_without_inventing_base(self):
        with patch.object(reviewer, "merge_base", return_value=MERGE):
            _, scope = reviewer.review_scope(request(), CURRENT)
        self.assertEqual(reviewer.preserve_scope({"commit_id": HEAD, "body": scope + "\n\nOld body"}), scope)
        self.assertIn("Original scope details unavailable:",
                      reviewer.preserve_scope({"commit_id": HEAD, "body": "Legacy review"}))

    def test_comment_update_and_delete_reject_other_owner_or_target(self):
        target = {"number": 42, "base": {"repo": {"full_name": reviewer.REPOSITORY}}}
        original = {"id": 123, "user": BOT, "issue_url": "https://api.github.com/" + reviewer.API + "/issues/42",
                    "html_url": "https://github.com/" + reviewer.REPOSITORY + "/pull/42#issuecomment-123"}
        for field, value in (("user", {"login": "fixture"}), ("issue_url", original["issue_url"][:-2] + "43")):
            for op in ("update", "delete"):
                with patch.object(reviewer, "api", side_effect=[target, dict(original, **{field: value})]) as api:
                    with self.assertRaises(reviewer.PublicationBlocked):
                        reviewer.publish_comment({"pull_request_number": "42", "comment_operation": op,
                                                  "comment_id": "123", "comment_body": "Replacement"})
                    self.assertEqual(api.call_count, 2)

    def test_event_input_preserves_text_and_rejects_incomplete_or_malformed_fields(self):
        raw = request()
        raw.pop("comments")
        raw["review_body"] = "literal\n\n"
        with tempfile.TemporaryDirectory() as directory:
            event = Path(directory) / "event.json"
            with patch.dict(os.environ, {"GITHUB_EVENT_PATH": str(event)}):
                event.write_text(json.dumps({"inputs": raw}), encoding="utf-8")
                _, parsed = reviewer.read_request()
                self.assertEqual(parsed["review_body"], "literal\n\n")
                for key in ("reviewed_sha", "reviewed_base_ref", "reviewed_base_sha", "reviewed_merge_base_sha"):
                    changed = dict(raw)
                    changed.pop(key)
                    event.write_text(json.dumps({"inputs": changed}), encoding="utf-8")
                    with self.assertRaises(reviewer.PublicationBlocked):
                        reviewer.read_request()
                event.write_bytes(b'{"inputs":{"review_body":"a","review_body":"b"}}')
                with self.assertRaises(ValueError):
                    reviewer.read_request()


if __name__ == "__main__":
    unittest.main()
