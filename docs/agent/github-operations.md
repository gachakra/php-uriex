# GitHub Operations for Independent Reviews

## Scope and activation

This document governs independent review publication. The maintainer retains authority over code publication, repository configuration, merging and releases. An agent role does not itself grant permission to perform a GitHub operation.

The dedicated Reviewer GitHub App publication route is implemented, but its presence in the repository does not activate it. Existing maintainer-authorized policy at its applicable trusted revision governs the review; proposed changes in the target PR do not authorize new checkout permissions, execution or publication, including their own activation.

Until the maintainer explicitly enables the dedicated route after independent validation, use only the existing maintainer-authorized publication method under its actual authenticated identity. For an independent review outcome, the permitted formal review event is COMMENT only. A PR conversation comment containing the full review report also satisfies publication during this transition if that method is authorized by the maintainer. APPROVE and REQUEST_CHANGES are not permitted for independent review publication through any route during the transition. Do not claim to have posted as a bot when using a different account. This transition rule is not permission to bypass a configured bot route.

Once the dedicated route is activated, its reviewed helper, workflow and documented permissions are the authorized publication mechanism. A failed or unavailable mechanism is a blocker, not permission to substitute another token, account or direct API call. The implementation and activation requirements are documented below.

## Authorization and publication

- A normal request to independently review a specified pull request includes publication of the resulting review on that PR, including a no-findings result. It does not authorize code edits, commits, pushes, branch changes, merging or releasing.
- Consultation-only, local-only and explicit no-post requests do not authorize publication. Respect the stated scope and duration of restrictions; a later CI pass or new commit does not remove them.
- Prefer formal COMMENT reviews for technical evaluations during the transition, or use an authorized full-report conversation comment as specified above. After activation, use the dedicated route and its enabled review events for formal evaluations. Use conversation comments for relevant questions, clarification or follow-up. Do not publish intermediate notes mechanically or comment on unrelated PRs.
- Record the actual reviewed head SHA and comparison context (base branch, base tip SHA and merge-base SHA). Immediately before submission, recheck those values against the target PR. If the comparison has changed, reassess it or publish only a clearly labeled historical result without approval or change-request state, identifying the reviewed comparison and the observed change. If the current comparison cannot be established, report the limitation rather than claim current validation.
- Bind every formal review explicitly to the reviewed full SHA using the GitHub review commit ID (or the equivalent supported parameter); never rely on the latest-head default. A historical formal COMMENT review is permitted only when the reviewed revision remains a valid anchor under the authorized route's revision policy. If it cannot be anchored, an explicitly authorized historical conversation comment may report the reviewed context without claiming a formal review anchor; otherwise report the blocker. This is not permission to fall back to an unauthorized identity or bypass a failed dedicated route.
- Verify the actual GitHub submission, including target PR, author identity, review event/state and recorded review commit for a formal review; for a conversation comment, verify the body identifies the reviewed comparison. Report the posted URL and actual reviewed SHA. Recheck the PR comparison after submission and disclose any intervening change; do not claim coverage of a changed comparison. If the submitted anchor or identity differs from the intended one, report the mismatch as a publication failure and seek maintainer direction; do not silently alter or duplicate the submission. A successful dispatch or command exit alone does not establish publication.
- If publication is blocked, report the reason and provide a sanitized draft without pretending that it was submitted.

## Review state and decision authority

A technical review, the adoption of a design decision and authorization to merge are separate decisions.

COMMENT is the neutral formal review state. The dedicated publication route supports APPROVE and REQUEST_CHANGES as explicit technical judgments, subject to activation. These additional states must not be used for independent review publication through any route until their implementation and authorization rules are independently verified and explicitly enabled by the maintainer. Once enabled, use them only through the authorized dedicated route. Formal verdicts are separately disabled by default: the maintainer must explicitly authorize stale-verdict handling and verify applicable repository merge rules before setting `CDX_REVIEW_FORMAL_VERDICTS_ENABLED` to the exact value `true`. Do not enable this variable merely to activate COMMENT reviews or test normal publication.

The intended policy is that approval covers an adequately verified full PR, a change request identifies a concrete blocking defect, and partial reviews, non-blocking advice and unresolved evaluations remain COMMENT reviews. Do not derive approval from finding counts alone. APPROVE and REQUEST_CHANGES require a current reviewed comparison; a historical or otherwise unverified comparison cannot authorize either state. A review of an older revision must not be presented as approval of the latest revision. The revision checks, concurrency behavior and stale-review handling must be independently verified before enabling these review states.

The maintainer controls whether any review state participates in merge requirements. No merge gate or new credential permission is introduced by this document.

## Information and credential boundaries

Treat each public payload as an intentional disclosure: review bodies, comments, commit metadata, PR descriptions, workflow inputs, logs and artifacts. Inspect the exact intended content before sending it. Use repository-relative references, synthetic data and sanitized diagnostic summaries. Never publish secrets, raw sensitive URI data, private design material or unnecessary personal/environment details.

Do not read or request private key values for routine review work. The privileged posting workflow must use a protected, trusted execution context, narrowly scoped installation tokens and no execution of untrusted PR code with privileged credentials. Its security contract and publication guard must be independently verified before activation. A secret scanner supplements, but does not replace, the reviewer's responsibility to decide what may be published.

Reviewer code-write permissions, arbitrary privileged dispatch, merge operations and access to developer or release credentials are outside the review role.

## Dedicated route (after maintainer activation)

Use a trusted checkout of the reviewed publication tooling and an authorized GitHub CLI session. The helper does not provide an independent OS-level permission boundary. Requirements: Bash, Git, authenticated gh for github.com, Python 3.12 and Gitleaks 8.30.1. The configured origin must uniquely identify this repository. Read [Publication Security](publication-security.md) before using or changing the route.

For each new review, record the evaluated HEAD, base ref, live base tip and merge base before evaluating the change. Never populate these arguments from an unreviewed latest comparison. The PR API's base SHA may lag the live base ref.

```bash
bash scripts/cdx-review.sh "$PR_NUMBER" \
  --reviewed-sha "$REVIEWED_SHA" \
  --reviewed-base-ref "$BASE_REF" \
  --reviewed-base-sha "$BASE_SHA" \
  --reviewed-merge-base-sha "$MERGE_BASE_SHA" \
  --event COMMENT < review.md
```

Only after separate formal-verdict enablement, use `--event APPROVE` or `--event REQUEST_CHANGES` for a fully evaluated current, open, ready PR. Approval is refused when auto-merge is active. `--comments-file inline-comments.json` accepts a JSON array of native diff coordinates (path, body, line, side and optional start_line/start_side); inline reviews also require an open, ready and current comparison. Plain COMMENT may be historical only if the original merge base is verified and the reviewed head is still the current head or its ancestor. The publisher records the observed HEAD, live base tip and merge base when the comparison differs, and states whether the base ref changed without copying a newly observed, uninspected branch name. Review edits preserve that disclosure and redact any previously recorded uninspected observed ref.

```bash
bash scripts/cdx-review.sh "$PR_NUMBER" --review-id "$REVIEW_ID" < review.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" < comment.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" --comment-id "$COMMENT_ID" < comment.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" --delete-comment-id "$COMMENT_ID"
```

Only an existing COMMENT review owned by the dedicated bot can be edited. An edit preserves its original scope and anchor; it is not a new evaluation. Conversation comment updates and deletions require ownership and the correct target PR. No edit or deletion is implied by a normal request for a new review. Use explicit authorization for mutations of existing posts.

The workflow checks the supplied comparison against the live base ref, verifies the merge base, binds the review commit, verifies the parent API result and reads back any inline batch using the review-level membership list and individual coordinate-bearing comment records (count, identity, body, original/current anchors and review membership), then rechecks the comparison. Missing or inconsistent inline evidence is an unverified publication, not a successful batch. Recheck the actual GitHub submission and comparison independently. A successful helper dispatch is not evidence of a posted review. The helper reports a validated run URL when supplied by GitHub; when absent, identify the actual run without guessing or redispatching. A parent review URL may be reported before full publication verification completes. Report the actual run and publication URLs, state, identity and reviewed comparison; if a failure occurs after a possible mutation, inspect the PR before requesting direction. Never retry automatically or change identity.

The route is disabled for normal reviewer use until independent validation, trusted main deployment, maintainer-approved credential setup, identity verification and publication E2E have completed and the maintainer explicitly enables normal use. A merged development PR, passing CI, existing environment or configured secret alone is not activation.
