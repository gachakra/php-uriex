# Development roadmap

UriEx builds on native URI support and develops component-oriented abstractions in focused increments. The initial stable release establishes an application-usable HTTP URI core; future extensions are not prerequisites for that release. See [ADR 0014](adr/0014-establish-http-uri-core-as-initial-stable-scope.md).

## Implemented foundation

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

Implementation is distinct from publication. The first stable release requires release documentation, verification and maintainer authorization.

## Planned: component value objects

Start with path and query use cases. Preserve scalar accessors and current raw contracts; richer accessors and accepted input types require separate design decisions.

- **UriPath:** segment-level inspection and changes, raw path versus segment data, slash boundaries, empty segments and structural path relationships. Do not equate segment ancestry with filesystem containment or RFC resolution.
- **UriQuery:** explicitly chosen pair interpretation and encoding, ordered fields, duplicates, valueless versus empty values, key presence and lookup (including duplicate occurrences), selection and deliberate transformations. Separate generation from interpretation. Do not impose an associative-map or HTML form interpretation on every raw query.
- **UriHost and UriUserInfo:** evaluate useful component-specific semantics separately. Host classification, public suffix data, internationalized names and credential conventions need explicit contracts and justification. No extra dependency or public API is committed by these candidates.

The sequence is a development direction, not a promise of signatures or release versions. Native PHP additions should be evaluated before duplicating their behavior.

## Proposed: presence-based component overlay

Explore a distinct operation for applying present donor components while retaining other receiver information, for partial configuration and reference composition use cases. Define absence, explicit emptiness, empty path, selection, precedence and atomic validation; retain the exact replacement contract. This proposal can be investigated independently of component value objects. See [ADR 0010](adr/0010-atomic-raw-component-replacement-and-transformation.md). The API and delivery order are not committed.

## Planned: advanced comparison and difference

Prioritize explicit trailing-slash-insensitive comparison for route-oriented use cases, without changing exact equality or conflating comparison conditions with component selection. Leading-slash tolerance is a separate, lower-priority question. Define empty/root path and repeated-slash semantics under a consistent equivalence relation. Explore explicit normalized comparison and structural differences. Keep exact raw equality, scoped comparison, behavioral settings, normalized equivalence, HTTP origin and application-defined route comparison distinct. Define direction, presence and sensitive-data handling before introducing a difference value. A difference is not automatically a patch.

## Further possibilities

Additional URI schemes, generation conventions and component abstractions may be considered when concrete application needs justify them. The HTTP URI core need not anticipate every future scheme. Prefer native language facilities where sufficient; add abstractions for their semantics and practical value.

See [ADR 0006](adr/0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](adr/0008-distinguish-raw-decoded-encoded-and-normalized-representations.md) and [ADR 0009](adr/0009-structural-path-relationships-and-query-transformation.md) for design context and unresolved questions.
