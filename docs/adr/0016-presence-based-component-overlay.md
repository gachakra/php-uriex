# ADR 0016: Presence-based component overlay

- Status: Accepted for implementation
- Date: 2026-12-11
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0010](0010-atomic-raw-component-replacement-and-transformation.md)

## Context

Applications combine independently completed references, such as a base configuration and a partial reference containing a query or endpoint. Exact replacement copies selected absence and therefore cannot express this use case without caller-side presence filtering.

## Decision

Introduce overlay(), overlayOnly() and overlayExcept() on HttpUri. The donor is required; scoped variants accept the existing variadic HttpUriComponent|int selectors. The full operation selects ALL, Only selects the union, and Except selects its complement. Preserve all mask validation, empty-scope and named argument behavior.

Only selected present donor fields replace receiver fields. Optional fields are present when non-null, including explicit empty strings; Path is present when nonempty. Root and '0' are present. No field is implicitly removed, and empty path does not clear an existing path. Use existing exact replacement or with-methods for removal.

Collect the intended raw tuple atomically, then reuse the checked construction boundary of ADR 0010. Retain the receiver's policies, including conditional rooting and maintained conversions; use the donor's completed raw values, not its policy settings or historical input. Invalid final structures are rejected. Retained candidate fields may be changed by applicable receiver policies. No multi-donor atomic API is adopted.

## Alternatives

- Change replaceFrom() to skip absence: rejected because its released exact replacement contract deliberately copies absence.
- Treat all empty strings as absent: rejected because explicit empty optional fields carry information, and zero-like values are present.
- Treat every path string as present: rejected because a query-only donor would erase a receiver path, contrary to presence-based composition.
- Automatically clear userinfo or port when host or scheme changes: rejected because implicit dependent-field removal changes the overlay contract. Callers must deliberately select or remove fields and evaluate network and credential suitability.
- Reuse RFC resolution or merge query pairs: rejected because these operations interpret different structures and have different precedence rules.
- Add a generic merge engine or patch value: deferred until concrete requirements justify it.

## Consequences

Overlay is a distinct immutable component operation, with no new runtime dependency, policy or serialization state. Receiver and donor remain unchanged. Repeated calls validate intermediate values; no associativity or atomic multi-donor guarantee is implied. This operation does not establish routing equivalence, HTTP request suitability, safe destinations or authorization. See [the detailed contract](../http-uri-overlay.md).
