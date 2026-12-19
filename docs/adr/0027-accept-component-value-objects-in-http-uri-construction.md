# ADR 0027 — Accept component value objects in HTTP URI construction

- Status: Accepted
- Date: 2026-12-20
- Related: ADR 0010, ADR 0011, ADR 0017, ADR 0023

## Context

UriPath and UriQuery are independent component values. Extracting, transforming and then reinserting a component currently requires manually retrieving its raw value. This intermediate conversion adds no meaning to the common use case.

## Decision

Widen the dedicated inputs to `withPath(string|UriPath $path)` and `withQuery(string|UriQuery|null $query)` on HttpUri, and to the same types on the corresponding builder setters. Preserve existing parameter names and string/null inputs.

Project component values into the existing raw candidate tuple using value(), without normalization, encoding, implicit conversion or transfer of policies. Immutable replacement still finalizes the completed URI and applies receiver policies. Mutable builder setters retain raw candidates and defer URI syntax and cross-component role validation and conversions to build(). A valid standalone component does not guarantee a valid enclosing URI. A null query removes it; an empty UriQuery is present with an empty value. An empty UriPath represents the empty path.

Keep scalar accessors, generic replace() and callable transform() scalar. Their selector-dependent input contract should not be widened to permit unrelated object types. No component interface, change to raw storage, or serialization change is required.

## Alternatives

- Require explicit value(): preserves a narrow API but adds friction to composition of first-class component values.
- Introduce separate withUriPath()/withUriQuery() methods: duplicates the same replacement operation.
- Accept arbitrary Stringable values: does not express the component's type, and permits unintended inputs.

## Consequences

The dedicated setters accept either the matching component value or the existing scalar input. The methods transfer current raw data only; a component previously transformed cannot recover discarded information. Existing replacement and builder behavior, validity checks, argument redaction and scalar APIs remain in place. Generic replacement and transformation retain their current contracts.
