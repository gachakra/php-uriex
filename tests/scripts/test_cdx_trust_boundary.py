"""Inspect parsed workflow gates and token boundaries without credentials."""
import json
from pathlib import Path
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = ROOT / ".github/workflows/cdx-review.yml"


class TrustBoundaryTests(unittest.TestCase):
    def setUp(self):
        result = subprocess.run(["ruby", "-ryaml", "-rjson", "-e",
                                 "puts JSON.generate(YAML.safe_load(STDIN.read, aliases: false))"],
                                input=WORKFLOW.read_text(), text=True, capture_output=True,
                                check=True, timeout=30)
        self.document = json.loads(result.stdout)

    def test_exact_privileged_gate_and_token_scope(self):
        self.assertEqual(self.document["permissions"], {})
        jobs = self.document["jobs"]
        self.assertEqual(set(jobs), {"verify-review-bot", "verify-dispatch-helper",
                                     "verify-publication-input", "post-review", "manage-pr-comment"})
        shared = [
            "github.event_name == 'workflow_dispatch'",
            "github.repository_id == '453718940'",
            "github.repository == 'gachakra/php-uriex'",
            "github.repository_owner_id == '12749677'",
            "github.event.repository.visibility == 'public'",
            "github.ref == 'refs/heads/main'",
            "github.ref_protected == true",
        ]
        tail = [
            "github.actor_id == '12749677'",
            "github.actor == 'gachakra'",
            "github.triggering_actor == 'gachakra'",
            "github.run_attempt == '1'",
        ]
        for name, surface in (("verify-review-bot", "verify-identity"),
                              ("post-review", "review"), ("manage-pr-comment", "comment"),
                              ("verify-publication-input", None)):
            with self.subTest(job=name):
                job = jobs[name]
                workflow_ref = ("github.workflow_ref == format('{0}/.github/workflows/cdx-review.yml@refs/heads/main', github.repository)"
                                if name == "verify-review-bot" else
                                "github.workflow_ref == 'gachakra/php-uriex/.github/workflows/cdx-review.yml@refs/heads/main'")
                operation = ("inputs.surface == '" + surface + "'" if surface else
                             "(inputs.surface == 'review' || inputs.surface == 'comment')")
                self.assertEqual(" ".join(job["if"].split()),
                                 " && ".join(shared + [workflow_ref] + tail + [operation]))
                token_steps = [s for s in job["steps"]
                               if s.get("uses", "").startswith("actions/create-github-app-token@")]
                if surface:
                    self.assertEqual(job["environment"], "cdx-review-privileged")
                    self.assertEqual(len(token_steps), 1)
                    inputs = token_steps[0]["with"]
                    self.assertEqual(inputs, {
                        "client-id": "$" + "{{ vars.CDX_REVIEW_CLIENT_ID }}",
                        "private-key": "$" + "{{ secrets.CDX_REVIEW_PRIVILEGED_PRIVATE_KEY_V1 }}",
                        "owner": "$" + "{{ github.repository_owner }}",
                        "repositories": "$" + "{{ github.event.repository.name }}",
                        "permission-pull-requests": "read" if surface == "verify-identity" else "write",
                    })
                    if surface != "verify-identity":
                        self.assertEqual(job["needs"], "verify-publication-input")
                        self.assertEqual(job["permissions"], {"contents": "read"})
                else:
                    self.assertEqual(token_steps, [])
                    self.assertNotIn("environment", job)

    def test_formal_verdict_gate_is_supplied_to_both_preflight_and_publication(self):
        variable = "CDX_REVIEW_FORMAL_VERDICTS_ENABLED"
        expression = "$" + "{{ vars." + variable + " }}"
        for job, name in (("verify-publication-input", "Inspect dispatch payload before privileged execution"),
                          ("post-review", "Publish reviewer review")):
            step = next(step for step in self.document["jobs"][job]["steps"] if step.get("name") == name)
            self.assertEqual(step["env"][variable], expression)

    def test_nonprivileged_jobs_and_pinned_checkouts(self):
        for name, job in self.document["jobs"].items():
            if name in ("verify-dispatch-helper", "verify-publication-input"):
                self.assertEqual(job["permissions"], {"contents": "read"})
                self.assertNotIn("environment", job)
                self.assertNotIn("secrets.", json.dumps(job))
                self.assertNotIn("create-github-app-token@", json.dumps(job))
            for step in job["steps"]:
                if "uses" in step:
                    self.assertRegex(step["uses"], r"@[0-9a-f]{40}$")
                if step.get("uses", "").startswith("actions/checkout@"):
                    self.assertIs(step["with"]["persist-credentials"], False)
                    self.assertEqual(step["with"]["ref"], "$" + "{{ github.sha }}")
        self.assertEqual(self.document["jobs"]["verify-dispatch-helper"]["if"],
                         "github.event_name == 'pull_request'")


if __name__ == "__main__":
    unittest.main()
