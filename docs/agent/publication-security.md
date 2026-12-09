# Reviewer Publication Security

## Trust and authority

Only the dedicated Reviewer App publication route is in scope for this document. Authorized personal-account COMMENT publication is governed by the common review publication requirements in [GitHub Operations](github-operations.md); the App-specific security controls and validation evidence described here do not establish equivalent enforcement for personal-account publication. The shared GitHub App is an identity and authentication mechanism, not a general-purpose developer account. A review task permits the defined review publication, not arbitrary dispatch, repository changes, merge or code publication. The maintainer retains merge and activation authority.

The local helper resolves one canonical origin and accepts only this repository. It validates the outbound metadata and scans the exact frame, including decoded inline paths and text. Gitleaks 8.30.1 and the repository-owned publication policy must pass detection and clean-input self-tests. Scanner absence, mismatch, malformed inputs and inspection failure stop dispatch. Generated historical scope uses validated commit identities and a fixed base-ref change indicator rather than copying an uninspected live branch name; edits redact that value from older historical scope records as well. The local guard is defense in depth, not a sandbox; use trusted tooling, a trusted local executable and an authorized CLI session. Do not execute the helper or its dependencies from an untrusted review target.

The trusted main workflow independently scans the dispatch payload in a credential-free job before starting publication jobs. This protects publication, not initial upload: bypassing the local helper may already disclose workflow inputs to GitHub. Do not include secrets, private URI data, session identifiers or private local paths in dispatch inputs, including test requests. Use synthetic fixtures and fixed, non-sensitive failure diagnostics. Code patches and binary asset publication are not supported by this guard.

## Repository settings and shared credential

- Public repository with a protected main branch, direct update/deletion/force-push restrictions and maintainer-controlled merge. Verify actual enforcement, not just the protected flag. No reviewer App bypass or automatic merge on approval.
- Environment: `cdx-review-privileged`, selected branch main only, no tags. Required reviewers and wait timer disabled under the intended maintainer-authorized policy; administrator protection-rule bypass disabled.
- Repository variable: `CDX_REVIEW_CLIENT_ID`. Leave `CDX_REVIEW_FORMAL_VERDICTS_ENABLED` unset or disabled by default. Only the maintainer may set the exact value `true` after independent stale-verdict handling and applicable merge rules are verified. Both preflight and publication enforce this separate gate. Environment secret: `CDX_REVIEW_PRIVILEGED_PRIVATE_KEY_V1`. Do not use a repository-wide secret or obsolete key.
- App: `gachakra-cdx-review`. Registration permissions: metadata read, contents read, pull requests read/write; no unrelated write permissions. Verify actual installation, selected repositories and accepted permissions with the maintainer. Shared private keys are App credentials, not repository-specific credentials. Coordinate key lifecycle and registration changes with all affected maintainers.
- Workflow: `.github/workflows/cdx-review.yml`. Only a new owner-triggered workflow_dispatch on the public, protected, canonical main ref, matching repository and owner IDs, is eligible for privileged execution. Reruns and alternate refs are rejected.
- Only the identity check requests pull requests read. Publication requests pull requests write, limited to the current repository. The standard GitHub token has contents read only where necessary for trusted checkout and comparison. No PR checkout with App credentials. App tokens are not exported or cached; verify the pinned token action's revocation step.

## Validation and activation

The nonprivileged workflow checks the helper syntax, parsed workflow gates, scoped token configuration, metadata guard, routing and review operations with synthetic fixtures. A separate scanner workflow installs the pinned Linux x64 Gitleaks archive only after verifying its SHA-256, and exercises actual legacy and stateless token detection. No live credentials are needed. Run the local checks using:

```bash
python3 -B -m unittest discover -s tests/scripts -p 'test_cdx_*.py'
python3 -B scripts/security/tests/publication_scanner_real.py
```

The parsed workflow tests use Ruby's standard Psych YAML parser. Mock tests do not establish actual GitHub authorization or detection precision. Real scanner tests do not prove the absence of all sensitive content. Preserve the existing PHP validation and package distribution checks.

Before activation, independently review and validate the implementation, verify repository settings, deploy only the approved infrastructure on trusted main, and obtain explicit maintainer permission for live credential setup and E2E. Do not merge unrelated library work merely to deploy infrastructure. Use a new main dispatch for read-only identity verification (`surface=verify-identity` and an existing PR number). A skipped job is not successful verification.

Use a separate, unmerged synthetic PR for publication E2E. Verify COMMENT, batch inline comments and their readback, permitted review edits, conversation comment create/update/delete, including COMMENT on closed or merged PRs with a verifiable comparison, and refusal of stale inline comparison, unrelated SHA, invalid state for formal verdicts, disabled formal verdicts and other-owner mutations. Formal-verdict E2E requires separate explicit maintainer authorization and enablement after stale-verdict handling and merge rules are verified; routine COMMENT activation does not require enabling verdicts. Record actual run URLs, review/comment identity and IDs, anchor, state, before/after comparison and token cleanup. Never publish synthetic verdicts on a real development PR. If an operation might have posted despite a failed response, verify the actual PR and obtain maintainer direction before retrying. Only after successful required checks and explicit approval may the Reviewer use the route for routine tasks.

## Limits

The App registration sets the maximum permissions, whereas the issued installation token narrows the particular operation. App credentials and an owner-authenticated CLI remain sensitive even with narrow workflow operations. Local tools do not restrict every action available to the authenticated owner. Environment enforcement and protected main settings require verification. API comparison and publication are not atomic; a change during submission invalidates a current verdict for the changed comparison, but GitHub may retain the already recorded formal state. A failed workflow does not dismiss a review. Formal verdicts remain disabled until the maintainer separately approves the stale-verdict response procedure and verifies merge-rule behavior. Report the original result and change rather than silently resubmitting. No scanner, test suite or role instruction guarantees isolation or the absence of all sensitive information.
