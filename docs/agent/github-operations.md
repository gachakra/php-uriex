# GitHub Operations for Independent Reviews

## Scope and activation

This document governs independent review publication. The maintainer retains authority over code publication, repository configuration, merging and releases. An agent role does not itself grant permission to perform a GitHub operation.

The dedicated Reviewer GitHub App publication route is planned but is not activated by this document. Until the maintainer explicitly enables that route after independent validation, use only the existing maintainer-authorized review publication method, under its actual authenticated identity. Do not claim to have posted as a bot when using a different account. This transition rule is not permission to bypass a configured bot route.

Once the dedicated route is activated, its reviewed helper, workflow and documented permissions are the authorized publication mechanism. A failed or unavailable mechanism is a blocker, not permission to substitute another token, account or direct API call. The activation change must document the actual commands, supported review events and applicable repository protection settings.

## Authorization and publication

- A normal request to independently review a specified pull request includes publication of the resulting review on that PR, including a no-findings result. It does not authorize code edits, commits, pushes, branch changes, merging or releasing.
- Consultation-only, local-only and explicit no-post requests do not authorize publication. Respect the stated scope and duration of restrictions; a later CI pass or new commit does not remove them.
- Use conversation comments for relevant questions, clarification or follow-up, and formal reviews for technical evaluations. Do not publish intermediate notes mechanically or comment on unrelated PRs.
- Record the actual reviewed revision. Report the posted URL, author identity and reviewed SHA after verifying the submission on GitHub. A successful dispatch or command exit alone does not establish publication.
- If publication is blocked, report the reason and provide a sanitized draft without pretending that it was submitted.

## Review state and decision authority

A technical review, the adoption of a design decision and authorization to merge are separate decisions.

COMMENT is the neutral formal review state. The planned dedicated publication route is intended to support APPROVE and REQUEST_CHANGES as explicit technical judgments as well. These additional states must not be used through the new route until their implementation and authorization rules are independently verified and enabled by the maintainer.

The intended policy is that approval covers an adequately verified full PR, a change request identifies a concrete blocking defect, and partial reviews, non-blocking advice and unresolved evaluations remain COMMENT reviews. Do not derive approval from finding counts alone. A review of an older revision must not be presented as approval of the latest revision. The implementation must define and test the exact revision checks, concurrency behavior and stale-review handling before enabling state-changing reviews.

The maintainer controls whether any review state participates in merge requirements. No merge gate or new credential permission is introduced by this document.

## Information and credential boundaries

Treat each public payload as an intentional disclosure: review bodies, comments, commit metadata, PR descriptions, workflow inputs, logs and artifacts. Inspect the exact intended content before sending it. Use repository-relative references, synthetic data and sanitized diagnostic summaries. Never publish secrets, raw sensitive URI data, private design material or unnecessary personal/environment details.

Do not read or request private key values for routine review work. The planned privileged posting workflow must use a protected, trusted execution context, narrowly scoped installation tokens and no execution of untrusted PR code with privileged credentials. Its security contract and publication guard must be independently verified before activation. A secret scanner supplements, but does not replace, the reviewer's responsibility to decide what may be published.

Reviewer code-write permissions, arbitrary privileged dispatch, merge operations and access to developer or release credentials are outside the review role.
