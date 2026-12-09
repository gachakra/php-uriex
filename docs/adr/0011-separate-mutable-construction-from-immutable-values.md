# ADR 0011: Separate mutable URI construction from immutable completed values

- Status: Accepted
- Date: 2026-12-10
- Related: ADR 0003, ADR 0004, ADR 0006, ADR 0007, ADR 0010

## Context

Atomic donor replacement addresses copying selected raw components from an existing URI. Application construction also needs arbitrary component changes, conditional logic and reusable branches. Producing a completed value after each setter can reject an intermediate structure or apply a lossy policy too early.

## Decision

Introduce final HttpUriBuilder as mutable construction state. HttpUri remains immutable. HttpUri::builder(...$policies) starts with absent optional components, an empty path and the default effective policy set with supplied overrides. toBuilder() copies the existing raw tuple and retains all effective policies, without round-tripping through a normalized representation.

Component setters are fluent and mutate the same builder. Accept the same component input types as individual replacement, including numeric port and raw port. Defer URI syntax, role validation and all URI conversions to build(); policy setting types and duplicate policy arguments are checked immediately. withPolicies updates only the supplied policy types.

build() shares the checked component construction boundary with replacement. Neither successful nor failed builds change or consume the builder. A successful build returns a completed immutable value. Invalid final candidates are rejected without automatic dependency removal. Intermediate candidates may be incomplete or invalid. Because the original candidates are retained, changing a policy after a build operates on that construction state, not on the previously converted result.

Provide clone() as a fluent, explicit branching contract as well as supporting PHP's clone operator. The API communicates that branching from construction state is supported, not merely possible as an incidental language operation. Each branch retains the exact candidate values and effective policies and can be modified independently. The internal raw tuple and effective policy set are immutable; builder changes replace their references, so a shallow clone is sufficient. If internal state becomes mutable in the future, the independent-copy contract must still hold for both cloning forms.

Keep the shared checked constructor in HttpUri; mark its cross-class entry point and the builder's internal constructor as internal. PHP has no package-private visibility. This avoids exposing a second unchecked construction mechanism or retaining an injected construction callback. The public supported entry points are builder(), toBuilder(), fluent setters, withPolicies(), clone() and build().

## Alternatives

- Immutable builder: useful for persistent branching, but conditional construction would require reassignment at every step. Mutable construction state better expresses the adopted workflow.
- Validate each setter: duplicates completed-value validation and prevents some legitimate atomic transitions.
- Native clone only: technically sufficient, but omits an explicit fluent branching contract.
- Separate builder framework: unnecessary for this HTTP-specific construction contract.

## Consequences

Construction state is not a URI value and has no completed-value equivalence or serialization contract. The completed value's serialization format is unchanged. The builder does not require a new policy engine. Future component objects and operation families may reuse the checked boundary without making the builder mandatory for small uses.
