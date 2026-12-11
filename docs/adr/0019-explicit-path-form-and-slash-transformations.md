# ADR 0019: Explicit path form and slash transformations

- Status: Proposed (implementation candidate for review)
- Date: 2026-12-11
- Related: [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md), [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md), [ADR 0013](0013-explicit-http-uri-normalization-with-relative-path-preservation.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0018](0018-explicit-path-joining-and-segment-encoding.md)

## Context

HttpUri already performs conditional rooting, literal dot-segment removal and repeated-slash collapse during checked construction. UriPath now provides independent path inspection and joining. New explicit path transformations should reside on the path value, rather than adding path-specific convenience operations to HttpUri. The URI-level policy still determines when a conversion applies. A caller can deliberately transform a path before inserting it into a URI.

## Proposed contract

Add immutable toAbsolute(), toRelative(), withTrailingSlash(), withoutTrailingSlash(), collapseSlashes() and removeDotSegments(). The first two express leading-slash form directly; separate synonymous leading-slash methods are not needed now. All operations return valid standalone raw paths, leave the receiver unchanged, and are idempotent by raw value on their accepted domain. No operation decodes percent escapes. There is no maintained UriPath policy.

- toAbsolute() ensures one leading literal slash exists, preserving existing runs. Empty becomes root.
- toRelative() removes the entire leading literal slash run. Root and other slash-only paths become empty, which is neither absolute nor relative under ADR 0017. It does not compute a relative reference, escape a first-segment colon or preserve removed empty segments.
- withTrailingSlash() ensures a literal trailing slash exists, preserving existing runs. Empty becomes root.
- withoutTrailingSlash() removes trailing runs while retaining root for nonempty slash-only paths. Empty stays empty. This retains rooted form; use toRelative() to deliberately remove the root of a slash-only path.
- collapseSlashes() replaces every literal slash run of length at least two with one slash. Encoded slashes are data.
- removeDotSegments() applies existing RFC 3986 section 5.2.4 literal dot removal to rooted paths; empty stays empty and nonempty rootless paths are rejected. Rootless reference interpretation depends on a base; an explicit toAbsolute() followed by removeDotSegments() is a different, base-independent operation. Complete literal dots are special, encoded dots are not. Empty segments remain unless consumed by dot removal.

| Raw | toAbsolute | toRelative | withTrailingSlash | withoutTrailingSlash | collapseSlashes |
| --- | --- | --- | --- | --- | --- |
| empty | / | empty | / | empty | empty |
| / | / | empty | / | / | / |
| /// | /// | empty | /// | / | / |
| a | /a | a | a/ | a | a |
| //a///b// | //a///b// | a///b// | //a///b// | //a///b | /a/b/ |

Form conversion intentionally changes the raw path and is not generally invertible. In particular, toRelative() discards leading empty segments. Trailing slash removal is root-preserving, unlike the context-dependent transient representation of an optional authority path. Neither operation implicitly participates in append/prepend or changes ADR 0018.

## Transformation capability versus policy

The maintainer's design direction is to put further path-specific operations on UriPath and reuse its operations where existing URI-level behavior needs the same transformation. HttpUri retains responsibility for component roles, policies, validation order and final checked construction; UriPath knows neither host nor effective HttpUri policies.

Delegate the existing literal rooted dot-removal algorithm and repeated slash collapse to UriPath in HttpUri construction and normalization. Do not change the public policy enum cases, defaults, applicability, normalization order, resolution semantics, exception category or serialized state. Keep the temporary raw leading slash in fromComponents(): it exists to make an otherwise incompatible intended host/path tuple representable for full native validation before policy handling. It is not a new public transformation and must not be moved behind a lossy operation. Reuse the already rooted candidate for conditional rooting; no need to construct another UriPath solely to add the same slash. Validate the full intended roles before lossy policy application and the final roles afterwards as before. The delegation initially performed additional native component validation even when the path was unchanged. Independent review measured this cost (see the performance follow-up below).

For a newly supplied rootless a//../b with a host, the removing-dots policy must root and remove dots before maintained slash collapse, producing /a/b. Collapsing first would produce /b. Already rooted paths do not trigger conditional dot removal. Explicit normalization still normalizes unreserved percent spelling before rooted dot removal and preserves nonempty rootless dot segments. Native reference resolution remains independent. The temporary representation and scoped equality implementations are intentionally unchanged; their output/comparison contracts are not transformations of the stored value.

### Performance follow-up (2026-12-11)

The [independent review](https://github.com/gachakra/php-uriex/pull/44#pullrequestreview-6296906450) of the initial implementation found no compatibility defects but measured unnecessary parsing overhead. On PHP 8.5.13, clean-path normalization with Collapse increased from 2.45 to 3.93 microseconds for a 17-byte path and from 11.77 to 30.59 microseconds for a 2,320-byte path.

Avoid revalidating an unchanged UriPath result by returning the existing immutable instance in trailing removal, slash collapse and rooted dot removal. This is an implementation optimization, not a new public object-identity guarantee. At the HttpUri boundary, omit Collapse delegation when the already checked path contains no repeated literal slash. For rooted dot removal, absence of the literal '/.' prefix rules out all complete literal dot segments; this conservative guard can allow false positives, leaving the actual dot algorithm solely in UriPath. Apply that guard after percent normalization in normalize() and after full candidate validation in conditional rooting. Encoded dots may become literal dots only during normalization, not during the construction policy.

Changed UriPath values still use parse(), and enclosing URI validation, rejection of invalid candidate roles, policy order and final checks remain unchanged. No unchecked factory or second transformation algorithm is introduced. Repeat the base/head differential verification and benchmark before evaluating the optimization's effectiveness.

## Alternatives

- Add further path-specific methods to HttpUri: rejected; they duplicate component responsibilities and imply URI-level context where none is required.
- Store policy choices on UriPath: rejected for this increment; operations are explicit and independent.
- Convert rootless dot segments silently: rejected; base-sensitive meaning is not known.
- Preserve root in toRelative(): rejected because it would retain rooted form. Strip only one leading slash: rejected because repeated leading slash runs would still be rooted.
- Remove root with withoutTrailingSlash(): rejected because the trailing operation should not de-root a path; explicit form conversion is available.
- Refactor temporary role validation, representation, scoped comparison, or change withPath()/builder argument types now: deferred to separately justified decisions.

## Consequences

Standalone operations may produce path values incompatible with a particular URI role. The caller must use checked insertion, and no lexical transformation proves safe destinations, filesystem containment, authorization or reference equivalence. Hierarchy, base operations, empty segment insertion and direct component-object setter inputs remain separate decisions. No public HttpUri signatures, stored state, dependencies or serialization schema change. Detailed API contracts are proposed pending maintainer and independent review.
