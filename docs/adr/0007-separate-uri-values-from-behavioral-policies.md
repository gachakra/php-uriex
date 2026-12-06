# ADR 0007: Separate URI values from behavioral policies

- Status: Accepted (conceptual separation and initial policy direction); Proposed (shared API and lifecycle details)
- Date: 2026-12-06
- Related: [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md)

## Context

Applications may construct many immutable derivatives of the same URI and want to retain a deliberate behavioral choice without repeating it on each operation. Relative-path handling when adding a host is the first concrete example. Continuous scheme/host case spelling is another. Neither is part of the URI grammar or its reference identity. A global default override or per-operation override would obscure where the behavior comes from and which choice survives an immutable change.

## Decision

Distinguish the current URI component values from immutable, instance-scoped behavioral policies. A policy specifies how future operations behave and may establish a documented invariant for the current component values. It is not a display-only preference, a component mask, an arbitrary composition, or a callback stored for later execution.

Use Policy for retained behavior and Option for a choice confined to an operation. This is a UriEx vocabulary distinction, not a claim about universal English usage. Configuration may describe the aggregate of settings without requiring a Config class. The concrete need is policies; do not introduce a broader configuration abstraction merely for possible future features.

| Concept | Retained as instance state | Responsibility |
| --- | --- | --- |
| Component | yes | current URI value |
| Policy | yes | ongoing behavior or invariant |
| Operation option | no | operation-specific instruction |
| Composition | no | selected valid structural pattern |
| Representation | no | a transient textual projection |

Reject per-operation policy overrides: withHost(), withPath(), replaceFrom() and other value operations use the receiver's retained policies. Explicit immutable policy changes are separate from ordinary component changes. No global mutable policy registry or default override is needed.

## Initial policy vocabulary

~~~php
interface HttpUriPolicy {}

enum WhenRelativePathWithHost implements HttpUriPolicy {
    case Throw;
    case ToAbsolutePreservingDots;
    case ToAbsoluteRemovingDots;
}

enum SchemeAndHostCase implements HttpUriPolicy {
    case Preserve;
    case LowerCase;
}
~~~

The default cases are ToAbsolutePreservingDots and Preserve, respectively. See ADR 0004 and ADR 0005 for their individual contracts. Policy and composition types remain separate; no requirement to depend on another package or a generic policy framework is introduced.

Names should express the kind of rule. Use When... for conditional or event-driven behavior (WhenRelativePathWithHost; a possible WhenChangingScheme). Use a descriptive noun or noun phrase for a maintained state or convention (SchemeAndHostCase; possible QueryEncoding or TrailingSlash). Do not force all policy names to start with When or end with Policy for superficial symmetry. The shared type supplies the category; each name communicates its own applicability. In particular, the When in the relative-path policy makes it clear that parsing or ordinary path manipulation need not trigger conversion.

## Proposed shared API

Use the policy type as the identifier and its enum case as the setting. This avoids separate string keys and a redundant key enum, and does not require policy-specific getters that look like boolean predicates.

~~~php
$uri = HttpUri::parse(
    '../Orders',
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
);

$uri->policies();
$uri->policy(WhenRelativePathWithHost::class);

$newUri = $uri->withPolicies(
    WhenRelativePathWithHost::Throw,
    SchemeAndHostCase::Preserve,
);

$uri->equals($newUri);
$uri->equalsIncludingPolicies($newUri);
~~~

Candidate signatures:

~~~php
public static function parse(
    #[\SensitiveParameter] string $value,
    HttpUriPolicy ...$policies,
): self;

public function policies(): array;

public function policy(string $type): HttpUriPolicy;

public function withPolicies(HttpUriPolicy ...$policies): self;

public function equalsIncludingPolicies(self $other): bool;
~~~

The proposed API uses a variadic typed argument for initial and subsequent explicit policy choices. Keep the existing parse value parameter name and sensitive-argument contract. A builder can use the same conceptual policy model. Use a generic class-string<T> parameter and return T in PHPDoc for policy() where the runtime contract supports it. The exact signatures, namespaces and PHPStan contracts remain open.

Recommended contracts to confirm before implementation:

- The effective set contains exactly one supported setting for each supported policy type, including defaults. policies() returns a snapshot keyed by fully qualified policy class names; policy(Type::class) returns the corresponding concrete typed value.
- Reject duplicate types within one request (even identical cases) and unknown or unsupported policy types. A marker interface alone does not restrict implementations; validate supported types at runtime. Initially support only library-provided enum cases. A future immutable policy value object could be supported deliberately without assuming arbitrary user plugins are executable.
- withPolicies() changes only the supplied types; unspecified settings remain unchanged. A reset-to-default convenience API is optional and not decided. Policy ordering in inputs or retrieved arrays has no semantic effect.
- No individual policy getter or setter, and no per-operation temporary policy parameter is necessary. A derived value with explicitly changed policies retains those choices; the original instance is unchanged.

## Proposed lifecycle and equality contracts

The default rule for immutable derivatives is to retain the receiver's policies. This includes construction from an existing value, selection resulting in a URI, replacement, transformation, normalization and conversion to a builder. Atomic replacement takes component data, not policies, from its donor. A reference resolver must run RFC resolution independently of the host/path conflict policy. For resolve(reference) and resolveAgainst(base), receiver inheritance is the current recommendation; the resulting URI component values can be equal while retained policies differ. Confirm this contract and any case-policy effects before implementation.

A conditional policy change need not transform an already valid value. An invariant-maintaining policy may need to transform existing components when enabled. For SchemeAndHostCase::LowerCase the proposed contract updates the existing scheme and host immediately and applies to future components. Switching to Preserve does not reconstruct lost original spelling. Both types of policy remain immutable settings; separate implementation interfaces for these kinds are unnecessary at this stage.

URI equality does not include policies. Compare the current URI values under the equality contract being designed in ADR 0006, not their future behavior or PHP object identity. A candidate equalsIncludingPolicies() extends that same URI equality with equality of all effective policies, independent of input order. Two equal URIs can behave differently under later operations. PHP object comparison with == or === is a separate contract. Do not equate URI equality with resource equality, security suitability or network access.

Serialization should preserve the effective policies so the round trip does not silently change behavior. The existing raw-only payload must remain intelligible if compatibility is required; default missing policies under the legacy format, reject invalid or unknown serialized policy values and specify version handling. Stable serialized identifiers, enum validation, raw fidelity, treatment of future policy additions and schema evolution remain proposed. Do not serialize arbitrary callables or accept user-controlled arbitrary policy classes as executable behavior. Preserve existing sensitive-argument and serialization validation boundaries.

## Application and conflict rules

Policy selection must not become order-dependent. Validate the set and apply policies at defined stages of the operation. The default Preserve case is not a prohibition on explicit normalization or transformation. A maintained invariant is different from a conditional conversion; a result that cannot honor both an explicit operation and retained invariant requires a documented contract. Reject genuinely incompatible combinations or operations rather than silently ignoring a requested policy. The exact stage ordering, exception types and how explicit transforms/normalization interact with retained policies must be specified before introducing overlapping rules.

For example, a generic uppercase case policy could contradict standards-based normalization of scheme/host. A persistent dot-segment removal rule could conflict with a conditional preserving-dots rule. These examples illustrate why such policies are not introduced now; they are not supported configurations. With the initial policies, verify that host/path correction and scheme/host spelling remain independent and preserve unrelated components.

## Alternatives and deferred scope

A scalar flag or individual named arguments are simple with one setting but scale poorly as independently typed policies grow. An aggregate HttpUriConfig or HttpUriOptions object could be useful later but is not adopted now. A generic Format policy or permanent display-only formatting preference was considered and set aside (ADR 0005). Arbitrary plugin policies, policy precedence by argument order, global settings and silent policy inheritance from a replacement donor are not part of the adopted direction.

Potential future policy use cases, not commitments:

| Candidate area | Question |
| --- | --- |
| Trailing slash, empty path | maintain a routing or representation convention without conflating empty and root |
| Default port | retain, explicitly include or omit the scheme's default port |
| Scheme change | preserve explicit ports by default; possible handling of an old scheme's default port only |
| Normalization, percent triplet case | distinguish an explicit operation from a maintained convention; avoid conflicting rules |
| Query encoding and array format | likely UriQuery-specific policies, not automatically HttpUri policies |

The shared type and API should be no broader than actual supported behavior. Introduce another policy only for a distinct use case. Other schemes and component value objects may have their own policy vocabularies.

## Verification and consequences

Specify a deterministic validation/application pipeline, typed lookup, default retrieval, duplicate/unsupported rejection, immutable retention, policy-change behavior, equality and serialization tests before implementation. Verify preservation of URI structure, sensitivity boundaries, and native PHP 8.5 raw behavior. Test no-op and multi-policy operations and the behavior of two equal URI values with different policies. The conceptual decisions are adopted; API and lifecycle details remain proposed and no implementation or runtime verification is claimed.
