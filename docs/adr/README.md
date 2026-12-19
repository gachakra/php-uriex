# Architecture Decision Records

Records describe architectural decisions and their rationale. Accepted decisions are distinguished from proposed alternatives and superseded decisions. An accepted design decision does not imply that its implementation has been completed.

| ADR | Title | Status |
| --- | --- | --- |
| [0001](0001-separate-uri-components-from-path-policies.md) | Separate URI components from path and comparison policies | Accepted (component vocabulary, selection and scoped equality) |
| [0002](0002-separate-component-selection-from-url-composition.md) | Separate component selection from URL composition | Accepted (initial closed composition contract) |
| [0003](0003-structural-representation-of-uri-values.md) | Structural representation of URI values | Accepted (native-backed representation and checked construction implemented) |
| [0004](0004-path-structure-and-relative-references.md) | Path structure and relative references | Accepted (host/path policy and resolution); Proposed (component path operations) |
| [0005](0005-separate-formatting-normalization-and-representation.md) | Separate formatting, normalization and representation | Accepted (separation, slash representation and explicit normalization) |
| [0006](0006-compose-uri-component-value-objects-and-operation-families.md) | Compose URI component value objects and operation families | Partially adopted (HTTP URI operation families); Proposed (component objects and advanced comparison/difference) |
| [0007](0007-separate-uri-values-from-behavioral-policies.md) | Separate URI values from behavioral policies | Accepted (policy API, lifecycle, repeated path slashes and versioned serialization) |
| [0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md) | Distinguish raw, decoded, encoded and normalized representations | Proposed |
| [0009](0009-structural-path-relationships-and-query-transformation.md) | Structural path relationships and query transformation | Proposed |
| [0010](0010-atomic-raw-component-replacement-and-transformation.md) | Atomic raw component replacement and callable transformation | Accepted |
| [0011](0011-separate-mutable-construction-from-immutable-values.md) | Separate mutable URI construction from immutable completed values | Accepted |
| [0012](0012-resolve-references-before-maintained-uri-policies.md) | Resolve references before maintained URI policies | Accepted |
| [0013](0013-explicit-http-uri-normalization-with-relative-path-preservation.md) | Explicit HTTP URI normalization with relative-path preservation | Accepted |
| [0014](0014-establish-http-uri-core-as-initial-stable-scope.md) | Establish the HTTP URI core as the initial stable scope | Accepted (initial stable scope; released) |
| [0015](0015-explicit-trailing-slash-comparison.md) | Explicit trailing slash comparison | Accepted |
| [0016](0016-presence-based-component-overlay.md) | Presence-based component overlay | Accepted |
| [0017](0017-establish-uri-path-value-object.md) | Establish the UriPath value object | Accepted |
| [0018](0018-explicit-path-joining-and-segment-encoding.md) | Explicit path joining and segment encoding | Accepted |
| [0019](0019-explicit-path-form-and-slash-transformations.md) | Explicit path form and slash transformations | Accepted |
| [0020](0020-collapse-path-slashes-before-component-validation.md) | Collapse path slashes before component validation | Accepted |
| [0021](0021-strict-lexical-path-hierarchy.md) | Strict lexical path hierarchy | Accepted |
| [0022](0022-defer-base-operations-in-favor-of-segment-oriented-path-operations.md) | Defer base operations in favor of segment-oriented path operations | Accepted (deferral and relative UriPath design priority) |
| [0023](0023-establish-uri-query-value-object.md) | Establish the UriQuery value object | Accepted |
| [0024](0024-explicit-query-key-lookup.md) | Explicit query key lookup | Accepted (initial lookup contract) |
| [0025](0025-query-field-selection-and-append.md) | Query field selection and append | Accepted (initial transformation contract) |
| [0026](0026-organize-uri-types-by-responsibility.md) | Organize URI types by responsibility | Accepted for the next major version |
| [0027](0027-accept-component-value-objects-in-http-uri-construction.md) | Accept component value objects in HTTP URI construction | Accepted |
| [0028](0028-construct-components-from-raw-structures.md) | Construct components from raw structures | Accepted (initial raw structure contract) |

ADRs 0001 and 0002 retain their original decisions and proposals, with follow-up sections dated 2026-12-06 and 2026-12-09 recording the adopted component, selection, scoped equality and closed composition contracts. ADR 0003 retains its original proposal and records the accepted native-backed representation and runtime evidence in a follow-up dated 2026-12-09. ADRs 0004–0006 retain their earlier proposals and have dated follow-ups identifying superseded decisions. ADR 0007 records the policy direction and the accepted initial v1 contract in a follow-up dated 2026-12-09. ADR 0008 records the encoding direction. ADR 0009 records prospective path and query operations grounded in application use cases. The later records refine the design direction; unresolved alternatives and illustrative APIs are not implemented specifications.

The 2026-12-10 follow-ups align earlier status labels with the implemented core and link to later adopted contracts. ADR 0014 records the initial stable release scope; the [roadmap](../roadmap.md) describes future work without committing APIs or publication dates.
