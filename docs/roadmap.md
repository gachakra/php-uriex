# Development roadmap

UriEx builds on native URI support and develops component-oriented abstractions in focused increments. The initial stable release established an application-usable HTTP URI core under [ADR 0014](adr/0014-establish-http-uri-core-as-initial-stable-scope.md). Later increments extend its expressive power without requiring every component abstraction to be complete.

Implementation, design acceptance and publication are distinct. Each release requires verification, release documentation and maintainer authorization. The following direction is not a commitment to particular signatures, version numbers or publication dates.

## Released: HTTP URI core

| Area | Contract |
| --- | --- |
| Native-backed representation | Raw component fidelity, explicit port representations and checked construction |
| Behavioral policies | Retained case, host/path and repeated-slash behavior; versioned serialization |
| Selection and composition | Arbitrary raw inspection and checked named compositions |
| Representation | Explicit transient slash options |
| Replacement and transformation | Immutable atomic raw component changes and callbacks |
| Builder | Mutable candidate state, validated completed values and independent branches |
| Normalization and resolution | Distinct explicit operations with retained policies |
| Consumer conveniences | Presence, path boundaries, classification and runnable examples |

## Released: comparison and overlay

- **Comparison:** explicit trailing-slash-insensitive comparison for route-oriented use cases under [ADR 0015](adr/0015-explicit-trailing-slash-comparison.md), independently of component selection and exact equality.
- **Overlay:** applies selected present donor components while retaining other receiver information in the candidate tuple, subject to the receiver's construction and maintained policies. Exact replacement remains distinct. See [ADR 0016](adr/0016-presence-based-component-overlay.md).

## Released: component value object foundations (v1.2.0)

The path and query foundations establish independent component values. They retain the scalar accessors and raw contracts, enabling each component to develop independently.

### UriPath

- Immutable raw path foundation, segment inspection and HttpUri accessor: [ADR 0017](adr/0017-establish-uri-path-value-object.md).
- Raw path joining and encoded segment insertion: [ADR 0018](adr/0018-explicit-path-joining-and-segment-encoding.md).
- Explicit form, slash and rooted literal dot transformations: [ADR 0019](adr/0019-explicit-path-form-and-slash-transformations.md).
- Construction-time slash collapse with one component validation: [ADR 0020](adr/0020-collapse-path-slashes-before-component-validation.md).
- Strict lexical hierarchy: [ADR 0021](adr/0021-strict-lexical-path-hierarchy.md). Do not equate segment ancestry with filesystem containment or RFC resolution.

Further positional and matching-based operations are not prerequisites for introducing UriQuery.

### UriQuery

- Immutable exact raw query value, ordered named-array field inspection, explicit percent decoding, exact equality and versioned serialization: [ADR 0023](adr/0023-establish-uri-query-value-object.md).
- Nullable HttpUri component accessor distinguishes an absent query from a present empty query without changing scalar APIs.
- Exact raw and explicitly decoded key presence and ordered all-occurrence value lookup: [ADR 0024](adr/0024-explicit-query-key-lookup.md).
- Raw-preserving key selection (raw or decoded matching), raw field append and explicit byte-data append: [ADR 0025](adr/0025-query-field-selection-and-append.md).

See the [UriQuery guide](uri-query.md) for the foundation contracts. The view preserves duplicates, raw spelling, empty fields and valueless versus empty values without imposing an associative-map or HTML form interpretation. Selection and single-field append reject the unrepresentable singleton empty valueless result. Structured raw generation becomes available in v2.0.0; typed data generation, replacement and conflict-handling operations remain separate design decisions.

## v2.0.0: component construction and input

Dedicated HttpUri and builder path/query setters accept their corresponding component values as well as scalar input under [ADR 0027](adr/0027-accept-component-value-objects-in-http-uri-construction.md). The generic scalar replacement and transformation contracts are unchanged.

Raw structural factories construct path and query values from ordered raw segments with explicit rootedness and ordered named-array pairs respectively, rejecting unrepresentable structures under [ADR 0028](adr/0028-construct-components-from-raw-structures.md). Byte-data generation and typed conventions remain separate.

Supporting types are organized by responsibility under [ADR 0026](adr/0026-organize-uri-types-by-responsibility.md). See the [namespace migration guide](namespace-migration.md) for the breaking changes in fully qualified names.

## Further component operations — proposed or deferred

- **UriPath:** investigate segment-oriented positional operations and reconstruction contracts. Base, prefix and leading replacement operations are deferred under [ADR 0022](adr/0022-defer-base-operations-in-favor-of-segment-oriented-path-operations.md). Reassess matching conveniences against concrete use cases; reference relativization remains distinct.
- **UriQuery:** evaluate richer selection, replacement, merging and transformation, and generation conventions for arrays, booleans, nulls and encoding. Preserve raw data and define conflicts and order explicitly. Apply the representability boundary from ADR 0025 to future reconstruction contracts.
- **UriHost and UriUserInfo:** evaluate useful component-specific semantics separately. Host classification, public suffix data, internationalized names and credential conventions need explicit contracts and justification.

No extra dependency or public API is committed by these candidates.

## Advanced comparison and structural difference — proposed

Leading-slash tolerance is a separate, lower-priority question. Explore explicit normalized comparison and structural differences. Keep exact raw equality, scoped comparison, behavioral settings, normalized equivalence, HTTP origin and application-defined route comparison distinct. Define direction, presence and sensitive-data handling before introducing a difference value. A difference is not automatically a patch. Completion of every component operation is not a prerequisite for exploring component-level differences.

## Further possibilities

Additional URI schemes, generation conventions and component abstractions may be considered when concrete application needs justify them. The HTTP URI core need not anticipate every future scheme. Prefer native language facilities where sufficient; add abstractions for their semantics and practical value.

See [ADR 0006](adr/0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](adr/0008-distinguish-raw-decoded-encoded-and-normalized-representations.md) and [ADR 0009](adr/0009-structural-path-relationships-and-query-transformation.md) for design context and unresolved questions.
