# ADR 0015: Explicit trailing slash comparison

- Status: Accepted for implementation
- Date: 2026-12-10
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md)

## Context

Applications may deliberately treat trailing slash variants as equivalent for navigation and route-oriented comparisons. Existing raw equality and scoped equality must remain exact. A comparison condition is distinct from a transient representation option, retained construction policy and explicit normalization.

## Decision

Introduce the pure enum TrailingSlashComparison with Exact and Ignore. Add equalsWith(), equalsOnlyWith() and equalsExceptWith() to HttpUri, with the other URI followed by the required condition and, for scoped methods, the existing variadic component selectors. Existing equality signatures and behavior remain unchanged. Exact agrees with existing equality at the corresponding scope.

Ignore compares selected path values by a deterministic representative: remove the entire literal trailing slash run; retain '/' for any nonempty slash-only path and retain the empty string for the empty path. Compare all other selected raw components strictly. This path-local rule does not depend on authority, scheme or retained policies. Rooted and rootless paths remain distinct; percent triplets, interior slashes, case and dot segments are unchanged. An empty authority path and a root path remain distinct; HTTP normalization is separate.

Selection and condition are independent. Preserve existing mask validation, complement and empty-scope behavior. Do not construct a new URI, apply policies, store the condition or change serialized data. Use the current raw component tuple for comparison. See [the comparison contract](../http-uri-comparison.md).

## Alternatives

- Change equals() or store a comparison setting: rejected because existing raw equality and the meaning of a completed value must remain stable.
- Ignore only one trailing slash in pairwise comparison: rejected because it can violate transitivity for paths with repeated trailing slashes.
- Trim all slashes indiscriminately: rejected because it merges the empty reference and rooted path.
- Apply host-aware HTTP normalization or reuse value() representation: rejected because path comparison must be independent of unselected components and representation has a different responsibility.
- Introduce a generic comparison engine, builder or UriPath first: deferred until additional concrete requirements justify it.

## Consequences

The new comparison is an equivalence relation over the selected component representatives, with no new dependency or persistent state. It is not an assertion of HTTP origin, network safety, authorization or application routing identity. Leading-slash tolerance and normalized comparison remain separate future decisions. Implementation, verification and publication remain distinct stages.
