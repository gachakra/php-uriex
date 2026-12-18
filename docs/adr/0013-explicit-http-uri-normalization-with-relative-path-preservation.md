# ADR 0013: Explicit HTTP URI normalization with relative-path preservation

- Status: Accepted
- Date: 2026-12-10
- Related: ADR 0003, ADR 0005, ADR 0007, ADR 0008, ADR 0012

## Context

Native RFC 3986 normalization supplies useful normalized getters, but normalizing an entire native reference can erase relative dot segments or change IP-literal spelling. HTTP-specific default ports and empty paths also require a separate contract. The existing maintained policies and transient representation controls express different responsibilities.

## Decision

Provide normalize() without options as an explicit immutable-value operation. Lowercase scheme and host; normalize percent encoding by decoding ASCII unreserved bytes and uppercasing remaining triplets. Use the native normalized getters for scheme, userinfo, query and fragment. Use a small selective percent transformation for raw host and path, retaining IP-literal spelling apart from case and reusing the existing rooted dot-removal algorithm. Do not adopt a native full-string normalization as the authoritative tuple.

Normalize numeric port spelling, remove empty ports and omit explicitly present HTTP/HTTPS default ports. Do not infer a scheme for a scheme-less reference. Root an empty path only for an explicit HTTP(S) URI; the RFC 9110 OPTIONS request-target exception is outside ordinary URI-value normalization.

Remove rooted dot segments after percent normalization. Preserve rootless dot segments, including a/.., because reducing a rootless path to an empty path or another structural form without a base may change interpretation. Percent normalization can still expose literal dots in a rootless path; normalization is explicit and is not interchangeable with reference resolution. Do not independently collapse slash runs, strip trailing slashes, reorder query data, erase present empty query/fragment delimiters or change case-sensitive component text.

Validate the intended normalized tuple exactly before applying retained maintained policies. Reject unexpected component reinterpretation, including a hostless path that becomes authority-shaped. Do not invoke conditional host/rootless-path conversion as a normalization algorithm. The receiver remains immutable and retains its effective policies. Successful normalization is idempotent under those policies; no original pre-policy history is recovered.

## Alternatives

- Full native normalized rendering: does not provide the chosen raw host and rootless path contract and omits HTTP-specific decisions.
- Persistent normalization policy: conflates an explicit operation with maintained state and adds an unnecessary lifecycle.
- Scoped normalization or configurable modes: useful only with additional context and a precise partial-normalization contract; defer until concrete needs arise.
- Normalize all dot segments without a base: can change relative reference semantics, including path/query inheritance.
- Repair authority-shaped normalized paths with a prefix: introduces a structural change outside the requested contract; reject instead.

## Consequences

Normalization remains separate from resolution, representation, replacement and structural equality. The operation does not promise routing equivalence, security validation or suitability as an HTTP request target. No new policy type, normalization engine or serialization schema is introduced. Runtime integration and independent verification are separate from design adoption.

## Follow-up: initial stable scope and implementation status (2026-12-10)

Implemented and merged in [PR #29](https://github.com/gachakra/php-uriex/pull/29). The [independent review](https://github.com/gachakra/php-uriex/pull/29#pullrequestreview-6266512081) reported all 256 percent-encoded byte values across five components and 19,680 generated normalization inputs, including 474 expected role-conflict rejections. It independently verified idempotence, policy interactions, serialized restoration and normalization/resolution non-commutativity on PHP 8.5.0, 8.5.13 and 8.6.0. The [matching CI](https://github.com/gachakra/php-uriex/actions/runs/48369795890) passed. These are reported verification results at that reviewed revision, not blanket claims for future revisions.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.
