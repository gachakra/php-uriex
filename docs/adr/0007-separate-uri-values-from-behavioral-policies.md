# ADR 0007: Separate URI values from behavioral policies

- Status: Accepted (policy API, lifecycle, maintained invariants and serialization implemented)
- Date: 2026-12-06
- Related: [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md)

> The dated follow-up resolves the principal initial policy contracts; earlier proposals are retained for context.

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

## Follow-up decision: v1 policy contract (2026-12-09)

**Accepted design direction and initial policy lifecycle; implementation pending.** The two initial policies are core v1 features, not optional post-v1 enhancements. The native-backed structural foundation and policies may be implemented in separate, consecutive commits or development PRs for focused verification. Do not treat completion of the foundation alone as completion of v1. Other proposed operation families are not assigned a release scope by this decision.

This follow-up adopts the shared API and lifecycle direction above and resolves the principal policy implementation gates identified in the independent architecture review and re-review of [PR #7](https://github.com/gachakra/php-uriex/pull/7). Detailed contracts for subsequent operation families remain staged.

### Effective policies and public API

Retain HttpUriPolicy as a marker interface and the two concrete enums defined above. The initially supported types form a closed set; implementing the marker does not make an arbitrary policy implementation supported.

- parse(value, ...policies) selects effective settings from the supplied enum cases and defaults. Preserve the existing value parameter and sensitive-argument contract.
- policies() returns an associative snapshot keyed by the fully qualified concrete policy class names, including both effective defaults.
- policy(string $type): HttpUriPolicy returns the matching concrete enum. Express the relationship with PHPDoc template T of HttpUriPolicy, class-string<T> and return T. Runtime lookup must verify supported types and return the corresponding case, not rely solely on annotations.
- withPolicies(...policies) replaces only the supplied types on a new immutable value; unspecified settings remain unchanged. Explicitly selecting the default case is sufficient to reset that setting.
- Reject duplicate types within a single request, even if the cases match, and unsupported types or lookup keys. There is no first-wins or last-wins handling of duplicate policy types in the initial API.
- Neither argument order nor the order of retrieved settings affects behavior or equality. No per-operation override or global mutable policy setting is introduced.

The defaults are WhenRelativePathWithHost::ToAbsolutePreservingDots and SchemeAndHostCase::Preserve. No policy-specific getter, general configuration object, or public policy-set constructor is required. The exact namespace layout and exception classes are implementation details to verify against the existing public contracts.

### Internal policy state

Use an internal final readonly value object, HttpUriPolicies, to hold the effective policy set, with one enum-typed property per supported policy. Illustrative shape:

~~~php
/** @internal */
final readonly class HttpUriPolicies {

    public function __construct(
        public WhenRelativePathWithHost $whenRelativePathWithHost
            = WhenRelativePathWithHost::ToAbsolutePreservingDots,

        public SchemeAndHostCase $schemeAndHostCase
            = SchemeAndHostCase::Preserve,
    ) {}
}
~~~

HttpUri retains this aggregate alongside its native URI and raw port (ADR 0003). Centralize default selection, supported-type and duplicate validation, immutable partial changes, typed lookup, comparison and scalar serialization mapping in the policy-management boundary. This need not introduce executable policy objects; application of policies to URI components remains part of the URI construction contract.

Direct enum-typed properties on HttpUri would also provide type guarantees, but couple its internal constructor and state to every new policy. A generic class-string-to-policy map permits easier extension but does not enforce the precise key/value correspondence through PHP native property types. The typed aggregate offers a cohesive responsibility without exposing a new public value type. Its constructor visibility, helpers and namespace are implementation details. Keep policies() as an array snapshot rather than exposing the internal aggregate.

### Application and lifecycle

Explicit component operations specify the intended change; the effective policy set determines how that change is realized. A caller who has chosen LowerCase may pass uppercase host spelling to withHost() without repeating a conversion or overriding the policy. The result is lowercase. Replacement and callable transformation are subject to the same policy, even when the supplied value explicitly uses another case. If exact uppercase spelling is wanted, change the policy explicitly to Preserve first. Preserve means no additional case conversion, not a ban on an intentional transformation.

~~~php
$uri = HttpUri::parse(
    '../Orders',
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
);

// Candidate component-operation API; policy behavior is the decision.
$uri->withHost('EXAMPLE.COM')->value();
// '//example.com/Orders'
~~~

The default policies retain the existing parse/value behavior. A conditional policy change does not modify an already valid path. Enabling LowerCase immediately converts existing scheme and host values as well as future inputs. Switching back to Preserve does not restore previous spelling. Only scheme and host are within the case policy's scope; it does not decode data, rewrite other components, or perform general normalization. For implementation, preserve percent-triplet spelling while lowercasing applicable ASCII letters in scheme and host, including hexadecimal letters in IP literals without expanding or recompressing the address. Verify this detailed case rule against native behavior and ADRs 0005 and 0008.

Retain the receiver's effective settings on immutable derivatives, including a builder derived from an existing URI. A replacement donor provides component data, not its policies. Reference resolution uses RFC resolution independently of the host/rootless-path policy; validate the resolved structure and apply the receiver's applicable invariant policies. Thus resolve(reference) and resolveAgainst(base) can yield different raw spellings when their receivers have different case settings. Do not promise unconditional raw equality across receivers.

Exact selection observes the current raw values without transformation. A composition must retain its selected values and roles; it is not a general construction-repair operation. If an exact composition cannot preserve the structural or maintained invariants, reject it instead of silently modifying selected data. For ordinary replacement and transformation, raw input or donor values are candidates subject to the receiver's policies. The donor-absence contract and detailed composition/replacement APIs remain open.

### Deterministic application stages

For component-driven construction and mutation, use the shared checked boundary in ADR 0003:

1. Resolve and validate the effective policy set, and collect requested component inputs. Reject malformed component data before a policy could hide it (including a literal NUL, malformed percent encoding or prohibited unencoded delimiters). Distinguish lexical validity of individual inputs from validity of the final combined tuple. Do not reject the specific host/rootless-path combination before its applicable conditional policy can act.
2. Assemble the intended raw tuple atomically, without intermediate completed URI values.
3. Apply WhenRelativePathWithHost to the nonempty rootless-path/nonempty-host combination only, as specified in ADR 0004. Reject under Throw; otherwise prepend a slash, removing only literal dot segments when requested. Empty and already rooted paths and standalone relative references are unchanged.
4. Apply SchemeAndHostCase to the resulting scheme and host.
5. Validate final HTTP(S) structural dependencies and lexical roles, render and parse through the native RFC 3986 API, compare against the intended post-policy tuple, and create the immutable result. Preserve raw-port consistency and the sensitive-input boundary in ADR 0003.

Initial parsing validates the supplied text with native parsing and existing security guards before extracting the original tuple; it does not repair malformed references. Restoration of serialized state is a separate validation path, not ordinary policy-driven construction. The concrete component input validation implementation is to be reviewed; do not introduce a general replacement URI parser or treat policy conversion as validation.

The order is defined by the library, not the order of policy arguments. The initial two policies have distinct scopes; no priority registry, generic policy engine, or combination enumeration is needed. Future overlapping policies may use a deliberately specified later-applied-wins rule or specialized combination behavior. Such a rule would be a library-defined order, not a user-argument-order convention. It is not a current conflict resolution guarantee, cannot override final structural validity, and must not leave a claimed maintained invariant silently violated. Consider combination abstractions only if actual use cases justify them; no external enum-library dependency is introduced by this decision.

### Versioned serialization and restoration

Preserve the current raw URI and every effective setting, including default cases, as scalar data. Use a schema version independent of the package version and stable wire identifiers independent of PHP namespaces. The adopted initial policy-bearing schema is:

~~~php
[
    'version'  => 1,
    'raw'      => 'https://example.com:00443/orders',
    'policies' => [
        'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
        'SchemeAndHostCase'        => 'LowerCase',
    ],
]
~~~

The displayed policy keys and case names are stable wire identifiers for version 1. Map them explicitly to supported enum cases; do not resolve arbitrary class names or derive compatibility from future namespace/case renames. The keys are independent of ordering. No native URI object, internal policy object, callback, or executable policy is part of this payload.

For version 1, require the integer version, a string raw reference and an associative policies array with exactly the two supported keys and valid string identifiers. Reject unknown versions, unsupported/missing settings and malformed payloads. A serialized associative array represents one value per key; duplicate keys already collapsed by PHP decoding cannot be detected by the resulting array validation. Do not claim duplicate detection of the original encoded byte stream. Future schema evolution must preserve the meaning of existing versions explicitly rather than substitute then-current defaults.

Continue to accept the legacy unversioned raw-only payload produced by the existing implementation. Restore its exact raw spelling and the fixed legacy effective settings ToAbsolutePreservingDots and Preserve, regardless of future defaults. A versioned payload with an invalid version must not fall back to legacy handling. Preserve the existing raw-only wire form during a separately reviewed structural-only refactor if policies have not yet been exposed. Once selectable policies are supported, write the policy-bearing form, including defaults.

Restoration validates a completed state. Unlike parse() or withPolicies(), it must not transform the serialized raw value to make it fit its policy settings. Reject inconsistent state (for example, an uppercase host under LowerCase), malformed or unsupported URI structure, or lost raw fidelity. The conditional relative-path policy is retained for future operations, not a license to repair an invalid saved structure. Reconstruct the native object and supplemental raw port through the checked representation boundary, verify that the current raw value is exactly the saved string, verify all maintained invariants, and initialize the immutable value only after all checks pass. Serialization can contain sensitive URI data and does not redact it; retain the established sanitized exception and sensitive-argument contracts.

### Equality and verification

URI equality is independent of retained policy settings. The raw structural relation compares current component values and presence, including raw port. The proposed equalsIncludingPolicies() extends that relation with equality of the effective policy set, independent of argument order. Different policies can produce different future values without changing current URI equality. Normalized comparison and selected-component comparison remain separate operation contracts; their exact public signatures and edge cases are not settled here.

Before the v1 policy-bearing implementation is accepted, assert defaults, typed lookup, duplicate and unsupported rejection, order independence, partial updates, immediate invariant application and preservation of unrelated raw components. Cover both host/path change directions, all conditional cases, encoded versus literal dots, case conversion without percent-triplet rewriting, malformed input before policy application, independent raw-port/numeric-port consistency, legacy and versioned round trips, unknown/missing settings, invalid versions, invariant-inconsistent payloads, sensitive exception paths and immutable policy retention. Test the supported PHP minimum and a selected current patch. Feature-specific tests should cover receiver inheritance and raw-versus-policy-inclusive equality as those operations are introduced.

The native-backed foundation and initial policies are committed to v1 scope. The two may be reviewed in separate PRs, but neither selectable policies without round-trip support nor a structural-only release is the intended v1 milestone. This decision is not an implementation or release approval, and no production runtime verification is claimed.

### Final-review clarification: v1 acceptance and restoration boundaries (2026-12-09)

The [final independent design review](https://github.com/gachakra/php-uriex/pull/7#pullrequestreview-6246936109) identified a missing v1 acceptance condition. Merely exposing, retrieving and serializing the initial policy settings is insufficient: valid parse() inputs already satisfy the host/path structural dependency, withPolicies() does not change a valid path under the conditional policy, and reference resolution has a separate contract.

**v1 must include at least one public component construction or replacement operation that allows a nonempty host and a nonempty rootless path to be supplied together as an intended tuple.** It must exercise all three WhenRelativePathWithHost cases through the public API, not only through an internal finalizer test. This is a release acceptance condition, not a prerequisite for starting the structural-only increment. Settle the specific method signature in the relevant implementation PR; ordinary component replacement, rather than a policy-specific convenience API, is the intended direction. Other proposed operation families retain their individual status.

With no scheme, userinfo, port, query or fragment, the intended host 'example.com', path '../Orders' and default case policy (Preserve) must yield the following public behavior:

| WhenRelativePathWithHost | Expected result |
| --- | --- |
| Throw | Reject the operation |
| ToAbsolutePreservingDots | '//example.com/../Orders' |
| ToAbsoluteRemovingDots | '//example.com/Orders' |

Test these outcomes at the public entry point, including retention of effective policies on successful results and immutability of the receiver where applicable. Retain the wider regression requirements above, including both host/path change directions, literal versus encoded dots and rejection of malformed data before a conversion could discard it.

Clarify the serialized reader contract above:

- Version 1 requires exactly the top-level keys 'version', 'raw' and 'policies', independently of key order. Reject additional or missing keys, non-integer or unknown versions, malformed values and unsupported/missing policy settings. The presence of the version key, even with a null value, selects the versioned reader; it must never fall back to legacy handling.
- When the version key is absent, retain the existing legacy reader contract: require a string 'raw', ignore unrelated extra keys as the existing reader does, validate the URI, restore the exact spelling and use the fixed legacy settings ToAbsolutePreservingDots and Preserve. Legacy writers produced only 'raw'; preserving the reader's existing tolerance does not make extra fields part of a supported legacy policy format. No legacy extra field may alter effective policies.
- Restoration does not broaden native parser acceptance. A raw value accepted on a newer PHP patch may be rejected on an older supported patch; reject it rather than silently repairing it. Check unknown top-level fields, missing keys, null version, key-order independence, legacy extra-key tolerance and inconsistent retained invariants in regression tests.

The [final independent probe review](https://github.com/gachakra/php-uriex/pull/14#pullrequestreview-6246937386) also reports an independent isolated PHP/ext-uri 8.6.0 run of all 151 probe observations, exact component rendering for 49/49 accepted parse cases, and 11/11 explicit resolution expectations. An additional 4,807-reference synthetic matrix found no raw reconstruction or numeric-port mismatch among 3,787 inputs accepted by the current HttpUri; the existing PHPUnit suite passed 42 tests and 581 assertions on that runtime. These are reviewer-reported observations on the existing baseline and probe, not verification of the pending implementation. The production tests must independently assert expected raw port spelling/presence, native numeric consistency and extraction from native-derived results; a replay check that supplies its own raw-port input is not sufficient evidence by itself. Retain the PHP 8.5 minimum-version and selected-current-patch regression requirement.

No storage or policy redesign is introduced here. The structural foundation can proceed once authorized; the v1 acceptance conditions must be satisfied before the v1 release. No production changes or runtime tests are performed by this documentation clarification.

## Follow-up decision: maintained repeated path slash policy (2026-12-09)

**Accepted.** Add the closed native enum RepeatedPathSlashes implementing HttpUriPolicy, with Preserve (default) and Collapse. Collapse reduces each run of two or more adjacent literal path slashes to one. It does not alter authority delimiters, percent triplets, query or fragment, and is not RFC normalization. Preserve is necessary because empty path segments can participate in resource identification. Selecting Preserve after Collapse cannot recover discarded segments.

The policy is a maintained completed-state invariant, not a transient representation option. Apply it at parsing, ordinary replacement and withPolicies() after validating the original intended component roles. Exact composition and restoration validate but do not repair the completed state. All effective policies participate in equalsIncludingPolicies(), not raw equality. Duplicate policy types remain invalid.

Within one operation, conditional rooting and any requested literal dot-segment removal occur before Collapse. For a newly supplied rootless path a//../b combined with a host, dot removal interprets the empty segment first and yields /a/b; collapsing before dot removal would instead yield /b. Structural processing must precede conversions that discard information required by that processing. Scheme/host case conversion acts on separate components. Argument order is irrelevant. This order cannot restore information discarded by earlier operations on an already-completed value. The relative-path policy's existing applicability is unchanged.

Serialization writes version 2 with exactly three effective policy identifiers. The version 1 reader retains its exact two-key contract and explicitly supplies RepeatedPathSlashes::Preserve. The legacy unversioned reader also uses fixed historical Preserve. Version 2 rejects unknown or missing identifiers and raw states inconsistent with Collapse; restoration never applies conversion. This preserves the meaning of the older schema independently of future defaults.

See [behavioral policies](../http-uri-policies.md) and [ADR 0005](0005-separate-formatting-normalization-and-representation.md) for the distinction from transient slash representations.

## Follow-up: initial stable scope and implementation status (2026-12-10)

The initial policy aggregate, lookup, checked lifecycle, equality and serialization are implemented. RepeatedPathSlashes is included in the version 2 writer, while the version 1 and unversioned readers retain their fixed historical interpretation. The maintained policies survive replacement, builder construction, normalization and resolution under the respective adopted contracts. Exact composition and restoration remain validation-only. See the [current policy guide](../http-uri-policies.md) for the implemented behavior. The older pending implementation and probe language above records historical context, not an open release gate.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.
