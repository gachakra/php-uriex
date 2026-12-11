# ADR 0017: Establish the UriPath value object

- Status: Accepted for implementation
- Date: 2026-12-11
- Related: [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md), [ADR 0009](0009-structural-path-relationships-and-query-transformation.md)

## Context

Applications need to inspect and manipulate paths as structural values rather than treat them as untyped strings or extend HttpUri indefinitely. Path transformations and hierarchy require an explicit raw segment model first. The PHP [path segment RFC](https://wiki.php.net/rfc/uri_path_segments) is still a draft at this decision date; the supported PHP 8.5 native parser and raw path getter are sufficient for the foundation.

## Decision

Introduce a final readonly Stringable UriPath with a single raw string as stored state. Validate raw component syntax using native RFC 3986 parsing in a temporary fixed-authority context. Prepend a temporary slash only for a nonempty rootless candidate; verify exact raw path fidelity and absence of query/fragment. Reject raw NUL before native parsing. Retain the original raw spelling and no temporary native object. The component does not enforce the structural role of a complete URI reference: leading double slashes and first-segment colons are allowed path data. HttpUri remains responsible for final URI validity and policies.

The initial API consists of parse(), value(), segments(), decodedSegments(), isEmpty(), isRoot(), isAbsolute(), isRelative(), hasLeadingSlash(), hasTrailingSlash(), equals() and string conversion. Empty is neither rooted nor nonempty rootless; root means exactly '/'. Split on literal slashes after removing exactly one leading slash when present. Empty path has zero segments; root has one empty segment. Preserve repeated and trailing separators and decode only after splitting, using rawurldecode() once per segment. Decoded strings are byte data, not new raw path syntax. Equality is exact raw spelling.

Expose HttpUri::uriPath() alongside unchanged path(): string. Extract the current completed raw value, independent of receiver policies. Pass value() to existing string setters and builder methods; direct object input types remain a separate decision. The new type has its own version-1 scalar serialization contract with validated restoration. HttpUri's state and serialization remain unchanged.

## Alternatives

- Treat the path as a complete reference: rejected because authority-shaped paths and first-segment colons can be valid in a path component.
- Store a native URI or separate path flags and segment lists: unnecessary duplicate state for this increment.
- Reimplement RFC path syntax with a general parser: unnecessary when native parsing with a controlled structural context suffices.
- Decode before splitting or discard empty segments: rejected because this destroys raw boundaries.
- Extend all existing string setters or introduce a common component interface now: deferred until their concrete contracts are agreed.

## Consequences

The foundation adds inspection and exact equality without normalization, transformations, hierarchy or base interpretation. No new dependency or maintained policy is introduced. Path form is distinct from absolute URI classification and lexical paths do not establish authorization. Future transformations must preserve this segment contract or explicitly document their changes. See [UriPath guide](../uri-path.md).

## Follow-up: path joining and segment data (2026-12-11)

[ADR 0018](0018-explicit-path-joining-and-segment-encoding.md) adopts the first UriPath transformation increment: raw path joining and explicit encoding of nonempty segment data. Slash and form transformations, hierarchy and base operations remain separate decisions.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.

## Follow-up: strict lexical hierarchy (2026-12-11)

[ADR 0021](0021-strict-lexical-path-hierarchy.md) proposes a concrete parent/child and ancestor/descendant contract for UriPath, preserving raw segment boundaries with an explicit root exception. Base operations and reference relativization remain separate proposals.
