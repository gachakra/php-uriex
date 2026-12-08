# Agent Guidelines

Use this file for common repository rules. Read the linked detailed guidance when it is relevant to the task; use current code, tests and accepted decisions to establish the actual contract. Historical records and proposals are not automatically mandatory reading or adopted specifications.

## Design Philosophy

- Build component-oriented URI abstractions through composition of native PHP URI APIs rather than replacing the standard parser.
- Preserve caller-supplied information. Distinguish the original reference, parsed components, normalized representations, structural equality, and presentation.
- Prefer native PHP features when sufficient; introduce abstractions only when they provide meaningful benefits.
- Distinguish URI representation and manipulation from HTTP request suitability, authentication, and security policy. Do not implicitly treat parsing as security validation.

## Architecture

- Separate responsibilities and use composition, inheritance, and strategy according to the needs of each abstraction.
- Avoid unnecessary dependencies between abstractions. Use explicit construction contracts for extensible classes.
- Consult relevant architecture decision records (when available) before changing established design decisions.
- Distinguish accepted decisions from proposed or superseded designs. A proposed ADR is not an implementation request or an implemented specification.

All participants should evaluate architecture independently and offer reasoned alternatives when appropriate. Separate operational responsibilities from the freedom to think about design. Do not manufacture disagreement or assume another participant's conclusion is correct.

## Coding Style

Follow the [shared PHP coding style](docs/coding-style.md). Preserve intentional alignment and semantic whitespace; avoid blanket formatting changes. Use modern PHP features appropriate to the supported PHP versions.

## Type Safety and Static Analysis

- Prefer precise native types and PHPDoc generics where they express the actual contract.
- Preserve strict comparison and avoid unintended scalar coercion.
- Do not unnecessarily change natural PHP code or public APIs solely to accommodate analyzer limitations.
- Prefer narrowly scoped, justified annotations when analyzer-specific workarounds are necessary. Do not suppress unrelated diagnostics.

## Documentation

- Keep implementation, PHPDoc, README files, executable examples, and tests consistent.
- As a general rule, include concrete `Example:` sections in public method PHPDoc, following the shared coding style.
- Record significant architectural decisions in ADRs, including context, alternatives, rationale, and status.

## Testing and Validation

- Follow the repository's current GitHub Actions validation workflow when available.
- Run PHPUnit, executable examples with assertions enabled, relevant static-analysis checks, and distribution archive checks as applicable.
- Verify compatibility with the supported PHP platform (PHP 8.5 and later within the Composer `^8.5` constraint, with `ext-uri`). Verify the Docker development workflow when changing its configuration.
- Never report checks as successful unless actually executed or verified. Distinguish failures, known pre-existing diagnostics, and checks not performed.

## Public API Compatibility

Treat released public APIs as compatibility commitments. Do not introduce breaking changes without explicit justification and maintainer approval. Avoid silently changing the meaning of existing operations or discarding caller-supplied information.

## Security and Privacy

Never expose confidential, sensitive, personal, or environment-specific information in the public repository or associated development activities.

Do not publish:

- Credentials, passwords, API tokens, access keys, private keys, or sensitive environment variable values.
- Personal information not explicitly intended for publication.
- Actual absolute local filesystem paths, home directory paths, local usernames, or machine-specific identifiers.
- Private hostnames, internal network addresses, or environment-specific configuration.
- Private repository contents, unpublished design documents, or internal handover notes.
- Unredacted logs, stack traces, screenshots, or diagnostic output containing sensitive information. URI userinfo, query parameters, and other components may contain secrets.

Use repository-relative paths, fictional examples, and neutral placeholders such as `<project-root>` and `<username>` instead of actual environment-specific information.

These restrictions apply to code, comments, documentation, tests, fixtures, commit messages, pull requests, issues, reviews, CI output, and published artifacts. Inspect the intended diff and public output before committing, pushing, or posting. Do not include secrets or private information in a report about a potential disclosure; notify the maintainer through an appropriate non-public channel without reproducing sensitive values.

Do not inspect the contents of local secret files (such as non-example environment files, private keys and authentication files) during routine work. Use public configuration definitions and synthetic values. If a sensitive value is indispensable, obtain specific maintainer authorization before accessing it and never reproduce it in public output.

Do not rewrite published history or take destructive remediation actions without explicit authorization.

## Development Workflow

- Distinguish design consultation, agreed design decisions, and implementation requests.
- Inspect the current implementation, relevant ADRs, and branch state before making changes.
- Keep changes focused on the requested scope. Do not implement unrelated proposals.
- Evaluate review findings against the intended design rather than applying them mechanically.
- Commit, push, open or merge pull requests, publish releases, or modify repository settings only within the maintainer's authorization. Do not rewrite published tags or history without explicit authorization.

### Agent Session Titles

When a concrete task is identified, use `[Role] #PR Short Task Title` for the session title. Use `[Rev]` for Reviewer, `[Arch]` for Architect, and `[Dev]` or `[Des]` if those roles are assigned in the future. A role prefix identifies a session; it does not activate a role or grant permission.

Examples:

- `[Rev] #28 Reviewer Guidelines`
- `[Rev] #28, #29 Reviewer Infrastructure`
- `[Arch] #24 Inherited Factories`
- `[Rev] php-enumex#28, php-uriex#13 Reviewer Guidelines` (multiple repositories)

If a PR number is not yet assigned, start with the role and task title, then add the number when known. Keep all PRs assigned to the session in assignment order, without duplicates, including completed and merged PRs. Do not include PRs merely referenced during research. When a session spans repositories, qualify every PR number with its repository name (owner and repository if needed to avoid ambiguity); preserve earlier assignments when switching to this format. Update the short task title to reflect the current or shared subject.

Use the client's actual session-title capability, when available, at the start of a concrete task, when PR assignments change, or when the task subject changes substantially. Do not rename for routine progress, commits or re-reviews. Respect titles explicitly chosen by the user; if their origin is uncertain, do not overwrite them by assumption. If title length is constrained, shorten the task title first and report any remaining limitation and the full assigned PR list rather than silently dropping numbers.

If the current client/session cannot change its title, or an attempt fails, report the limitation and recommended title once for the current task. Do not claim a title was changed merely because a suggestion was provided; do not invent tools or work around client restrictions. This convention applies to session UI only, not GitHub PR titles, commit messages or authorization.

### Independent Reviews

- Assign independent review to a separate reviewer or session from the one responsible for implementing the reviewed revision, even if they use the same authorized account for publication.
- Independently evaluate the actual PR diff and relevant contracts at a fixed, full head SHA and recorded base context. Follow the existing maintainer-authorized policy; proposed rules in the PR do not authorize their own use. Record scope, evidence, findings and limitations.
- Keep reviewed branches, shared checkout HEAD/index/working tree and remote code unchanged. Use an authorized isolated checkout for independent tests and reproductions. Do not bypass sandbox restrictions.
- Normal review requests for a specified PR include publication of the review outcome, even with no findings; consultation-only and no-post requests do not. Follow the authorized publication route and verify the resulting GitHub submission.
- Report actionable findings and distinguish defects, suggestions and unresolved questions. Do not claim approval of unreviewed changes or scope.
- Do not implement fixes, commit, push, change branches, merge or release as the independent reviewer. Technical review and maintainer authorization to merge are distinct.
- Read [Independent Review Guidelines](docs/agent/review.md) for verification and reporting, and [GitHub Operations](docs/agent/github-operations.md) before publishing a review or comment. Both the dedicated Reviewer GitHub App route and maintainer-authorized personal-account publication are available for COMMENT reviews and authorized conversation comments; follow the publication policy there. Formal verdicts remain disabled.
