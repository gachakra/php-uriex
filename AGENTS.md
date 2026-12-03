# Agent Guidelines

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
- Preserve the historical class skeletons `src/Url.php`, `src/UrlEntity.php`, and `src/UrlObject.php` byte-for-byte. Exclude them from formatting and style validation; keep them outside the current API, Composer classmap, PHPUnit source scope, and distribution archives.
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

Do not rewrite published history or take destructive remediation actions without explicit authorization.

## Development Workflow

- Distinguish design consultation, agreed design decisions, and implementation requests.
- Inspect the current implementation, relevant ADRs, and branch state before making changes.
- Keep changes focused on the requested scope. Do not implement unrelated proposals.
- Evaluate review findings against the intended design rather than applying them mechanically.
- Commit, push, open or merge pull requests, publish releases, or modify repository settings only within the maintainer's authorization. Do not rewrite published tags or history without explicit authorization.

### Independent Reviews

When assigned to independently review a pull request:

- Review the actual diff and surrounding implementation at the current PR head. Assess correctness, design contracts, compatibility, type safety, tests, documentation, and security as relevant.
- Verify independently rather than assuming the author's claims or existing CI results establish correctness. Record the reviewed commit and checks performed, including limitations.
- Report actionable findings with severity, repository-relative file and line references, a concrete explanation, and a reproduction or test where practical. Distinguish defects from suggestions and unresolved design questions.
- Do not modify the implementation, push fixes, or merge the PR unless separately authorized.
- **Post the review outcome as a comment on the target GitHub pull request after completing the review, even when no actionable findings are identified.** A chat-only report does not complete the review. Use a PR review or PR conversation comment, and include the overall conclusion, findings or absence of findings, verification results, and remaining risks.
- Follow the Security and Privacy rules when posting. If posting is unavailable, report that limitation and provide a sanitized comment draft; do not claim that it was posted.
