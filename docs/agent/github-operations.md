# GitHub Operations for Independent Reviews

## Scope and activation

This document governs independent review publication. The maintainer retains authority over code publication, repository configuration, merging and releases. An agent role does not itself grant permission to perform a GitHub operation.

The maintainer activated the dedicated Reviewer GitHub App publication route for routine COMMENT reviews and authorized conversation comments on 2026-12-09, following independent validation, trusted main deployment, credential setup, identity verification and publication E2E. Its implementation alone does not grant activation authority. Existing maintainer-authorized policy at its applicable trusted revision governs the review; proposed changes in the target PR do not authorize new checkout permissions, execution or publication, including their own activation.

Independent review outcomes may be published through the dedicated Reviewer App as `gachakra-cdx-review[bot]` or through the maintainer-authorized personal account `gachakra`, using COMMENT only. The dedicated App is an available route, not a mandatory posting identity. Use an existing authorized route supported by the reviewing client, respecting any route or identity explicitly selected by the maintainer. A normal request to review a specified PR authorizes publication through an available authorized route without separate identity approval. Report the actual posting identity; never claim App publication when using a personal account. APPROVE and REQUEST_CHANGES remain unauthorized through any route.

The dedicated route must use its reviewed helper, workflow and documented permissions. For the personal-account route, use the existing authorized authenticated client or integration; do not use App credentials or privileged dispatch to imitate that identity. Apply the common authorization, disclosure, revision-binding, ownership and submission-verification requirements below to either route. The App route's automated publication controls and token scoping are specific to that route; do not claim equivalent enforcement for personal-account publication.

A failed publication attempt is not permission to bypass a guard, retry automatically or switch identities. Inspect the actual PR state, report the blocker and obtain maintainer direction before attempting publication through another route. Choosing an available authorized route before attempting publication is not a fallback.

## Authorization and publication

- A normal request to independently review a specified pull request includes publication of the resulting review on that PR, including a no-findings result. It does not authorize code edits, commits, pushes, branch changes, merging or releasing.
- Consultation-only, local-only and explicit no-post requests do not authorize publication. Respect the stated scope and duration of restrictions; a later CI pass or new commit does not remove them.
- Use a formal COMMENT review through an authorized route for technical evaluations. Use conversation comments for relevant questions, clarification or follow-up. Do not publish intermediate notes mechanically or comment on unrelated PRs.
- Record the actual reviewed head SHA and comparison context (base branch, base tip SHA and merge-base SHA). Immediately before submission, recheck those values against the target PR. If the comparison has changed, reassess it or publish only a clearly labeled historical result without approval or change-request state, identifying the reviewed comparison and the observed change. If the current comparison cannot be established, report the limitation rather than claim current validation.
- Bind every formal review explicitly to the reviewed full SHA using the GitHub review commit ID (or the equivalent supported parameter); never rely on the latest-head default. A historical formal COMMENT review is permitted only when the reviewed revision remains a valid anchor under the authorized route's revision policy. If it cannot be anchored, an explicitly authorized historical conversation comment may report the reviewed context without claiming a formal review anchor; otherwise report the blocker. This is not permission to bypass a failed publication guard or use an unauthorized identity.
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

## Personal-account route

Use the maintainer-authorized `gachakra` identity through an existing authenticated client or integration when selected for independent review publication. Before sending a review, verify the actual authenticated identity, repository, PR number and reviewed comparison, inspect the exact intended payload for sensitive content, and explicitly bind the COMMENT review to the reviewed commit. Verify the posted result and comparison afterwards. If the client cannot establish the requested anchor or verify the actual submission, report the limitation rather than claim successful publication. For edits or deletions, verify the existing post's identity, target and explicit authorization; preserve the original review scope and anchor. Do not use the personal-account route to circumvent an App publication refusal or to submit formal verdicts.

## Dedicated route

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

Only after separate formal-verdict enablement, use `--event APPROVE` or `--event REQUEST_CHANGES` for a fully evaluated current, open, ready PR. Approval is refused when auto-merge is active. `--comments-file inline-comments.json` accepts a JSON array of native diff coordinates (path, body, line, side and optional start_line/start_side); COMMENT reviews may target open, closed or merged PRs. Inline COMMENT reviews require a non-draft PR, an exact current comparison and verifiable GitHub diff anchors, regardless of PR state. The dedicated publisher reconciles requested files with the SHA-pinned comparison and the PR's retained file patches, and verifies each side and complete range within a diff hunk before mutation and again during readback. Parsed additions and deletions must match the totals in both file records; a complete individual hunk is not evidence of a complete file patch. Missing, divergent, incomplete or empty diffs are refused rather than guessed. After all inline preflight reads, recheck the live comparison and eligibility immediately before POST; API checks and mutation are still not atomic. For merged PRs, a retained PR diff may differ even when the recorded live comparison is current. When inline anchors cannot be reconciled, report the refusal; use an authorized plain COMMENT only with the appropriate current or historical scope and maintainer direction, not an automatic fallback. A state-only close or merge does not invalidate a COMMENT review; comparison and anchor verification still apply. Plain COMMENT may be historical only if the original merge base is verified and the reviewed head is still the current head or its ancestor. The publisher records the observed HEAD, live base tip and merge base when the comparison differs, and states whether the base ref changed without copying a newly observed, uninspected branch name. Review edits preserve that disclosure and redact any previously recorded uninspected observed ref.

```bash
bash scripts/cdx-review.sh "$PR_NUMBER" --review-id "$REVIEW_ID" < review.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" < comment.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" --comment-id "$COMMENT_ID" < comment.md
bash scripts/cdx-review-comment.sh "$PR_NUMBER" --delete-comment-id "$COMMENT_ID"
```

Only an existing COMMENT review owned by the dedicated bot can be edited. An edit preserves its original scope and anchor; it is not a new evaluation. Conversation comment updates and deletions require ownership and the correct target PR. No edit or deletion is implied by a normal request for a new review. Use explicit authorization for mutations of existing posts.

The workflow checks the supplied comparison against the live base ref, verifies the merge base, binds the review commit, verifies the parent API result and reads back any inline batch using the review-level membership list and individual coordinate-bearing comment records (count, identity, body, original/current anchors and review membership), then rechecks the comparison. Missing or inconsistent inline evidence is an unverified publication, not a successful batch. Recheck the actual GitHub submission and comparison independently. A successful helper dispatch is not evidence of a posted review. The helper reports a validated run URL when supplied by GitHub; when absent, identify the actual run without guessing or redispatching. A parent review URL may be reported before full publication verification completes. Report the actual run and publication URLs, state, identity and reviewed comparison; if a failure occurs after a possible mutation, inspect the PR before requesting direction. Never retry automatically or change identity.

Routine COMMENT publication through the dedicated App has been explicitly activated by the maintainer; authorized personal-account COMMENT publication remains available. For future activation or changes to publication authority, retain the independent validation and explicit approval requirements in [Publication Security](publication-security.md). A merged development PR, passing CI, existing environment or configured secret alone is not activation. Formal verdicts remain separately disabled.
