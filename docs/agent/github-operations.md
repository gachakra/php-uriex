# GitHub Operations for Independent Reviews

## Scope and activation

This document governs independent review publication. The maintainer retains authority over code publication, repository configuration, merging and releases. An agent role does not itself grant permission to perform a GitHub operation.

The dedicated Reviewer GitHub App publication route is planned but is not activated by this document. Existing maintainer-authorized policy at its applicable trusted revision governs the review; proposed changes in the target PR do not authorize new checkout permissions, execution or publication, including their own activation.

Until the maintainer explicitly enables the dedicated route after independent validation, use only the existing maintainer-authorized publication method under its actual authenticated identity. For an independent review outcome, the permitted formal review event is COMMENT only. A PR conversation comment containing the full review report also satisfies publication during this transition if that method is authorized by the maintainer. APPROVE and REQUEST_CHANGES are not permitted for independent review publication through any route during the transition. Do not claim to have posted as a bot when using a different account. This transition rule is not permission to bypass a configured bot route.

Once the dedicated route is activated, its reviewed helper, workflow and documented permissions are the authorized publication mechanism. A failed or unavailable mechanism is a blocker, not permission to substitute another token, account or direct API call. The activation change must document the actual commands, supported review events and applicable repository protection settings.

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

COMMENT is the neutral formal review state. The planned dedicated publication route is intended to support APPROVE and REQUEST_CHANGES as explicit technical judgments as well. These additional states must not be used for independent review publication through any route until their implementation and authorization rules are independently verified and explicitly enabled by the maintainer. Once enabled, use them only through the authorized dedicated route.

The intended policy is that approval covers an adequately verified full PR, a change request identifies a concrete blocking defect, and partial reviews, non-blocking advice and unresolved evaluations remain COMMENT reviews. Do not derive approval from finding counts alone. APPROVE and REQUEST_CHANGES require a current reviewed comparison; a historical or otherwise unverified comparison cannot authorize either state. A review of an older revision must not be presented as approval of the latest revision. The implementation must define and test the exact revision checks, concurrency behavior and stale-review handling before enabling state-changing reviews.

The maintainer controls whether any review state participates in merge requirements. No merge gate or new credential permission is introduced by this document.

## Information and credential boundaries

Treat each public payload as an intentional disclosure: review bodies, comments, commit metadata, PR descriptions, workflow inputs, logs and artifacts. Inspect the exact intended content before sending it. Use repository-relative references, synthetic data and sanitized diagnostic summaries. Never publish secrets, raw sensitive URI data, private design material or unnecessary personal/environment details.

Do not read or request private key values for routine review work. The planned privileged posting workflow must use a protected, trusted execution context, narrowly scoped installation tokens and no execution of untrusted PR code with privileged credentials. Its security contract and publication guard must be independently verified before activation. A secret scanner supplements, but does not replace, the reviewer's responsibility to decide what may be published.

Reviewer code-write permissions, arbitrary privileged dispatch, merge operations and access to developer or release credentials are outside the review role.
