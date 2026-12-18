# ADR 0006: Compose URI component value objects and operation families

- Status: Partially adopted (implemented HTTP URI operation families); Proposed (component value objects and advanced comparison/difference)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md)

> Historical proposal below; see the dated follow-up for superseding decisions.

## Context

UriEx should support small uses as well as richer application-domain operations without making HttpUri an unbounded collection of unrelated utilities. URI components have their own structural semantics. Scheme-specific models may share common contracts where those contracts express genuinely common behavior. Do not replace native parser facilities or introduce abstractions solely for uniformity.

## Proposed architecture

Core vocabulary: UriComponent, UriComposition (interface), UriCompositionTrait and UriSlash. HttpUri provides HTTP-specific component, composition, formatting and construction contracts. Native PHP URI support is the parsing, validation, normalization and resolution substrate. Component value objects may grow independently. Future FileUri, MailtoUri or TelUri models are possibilities, not implementation commitments. Their shared and scheme-specific semantics must be evaluated individually.

| Operation | Candidate API | Result / responsibility |
| --- | --- | --- |
| Construction | parse(), builder(), build() | create a valid value |
| Selection | component(), componentsOnly(), componentsExcept() | inspect arbitrary component subsets |
| Composition | as(HttpUriComposition) | retain a defined structural subset |
| Replacement | withHost(), withPath(), replaceFrom() | replace chosen component values |
| Transformation | UriPath::append(), prepend() | manipulate component structure |
| Formatting | format(), toLowerCase(), toUpperCase() | intentional change to component spelling |
| Normalization | normalize() | standards-based canonicalization |
| Representation | value() | text of current value or explicit output projection |
| Resolution | resolve() | interpret reference using a base |
| Comparison | equals(), equalsOnly(), equalsExcept(), equalsNormalized() | compare under defined scope and policy |
| Difference | diff() | observe structural changes |

These method names illustrate the intended responsibilities. They are not a promise of all future APIs, nor should they all be implemented at once.

### Component value objects

Preserve scalar accessors, and expose richer immutable values through additional accessors when justified.

~~~php
$uri->path();      // string
$uri->uriPath();   // UriPath
$uri->query();     // ?string
$uri->uriQuery();  // ?UriQuery
$uri->uriHost();   // ?UriHost
$uri->uriUserInfo(); // ?UriUserInfo

$uri = $uri->withPath(
    $uri->uriPath()->prepend('api')->append('detail'),
);
~~~

- UriPath: segment inspection, append/prepend/parent, absolute and relative path forms, leading and trailing slash inspection and deliberate transformations. Preserve empty segments, raw encoded data, root and empty distinctions. See ADR 0004 for open contracts.
- UriQuery: preserve raw query and ordered pairs, duplicate names, valueless fields versus empty values, and encoding. Query syntax is not necessarily an HTML form; choose explicit parsing/encoding conventions rather than universally interpreting + as space or using an associative array that loses duplicates. Candidates include pairs(), append(), set(), only(), except(). Define set() behavior for duplicate keys, order, and absent/empty query at URI boundaries.
- UriHost: full host, host kind, optional registrable-domain, subdomain, public-suffix and top-level-domain accessors. A PSL-backed implementation requires a policy for ICANN/private sections, updates and exceptions; handle IP literals and non-DNS names. Do not infer security or DNS reachability.
- UriUserInfo: raw userinfo, with username/password access only under a documented convention; RFC userinfo is not universally a username/password pair. Sensitive values and errors must retain the library's redaction boundaries.
- UriPort: deferred unless a distinct useful abstraction emerges. Raw, numeric and effective access are already distinguished; the scheme-dependent effective port does not belong in an isolated port or host value.

### Construction and replacement

A builder may have an incomplete state; only build() creates a validated HttpUri. An existing value may be converted to a builder to permit simultaneous replacement without intermediate invalid completed values.

~~~php
$uri = HttpUri::builder()
    ->scheme('https')
    ->host('example.com')
    ->port(8443)
    ->path('orders/')
    ->query('page=2')
    ->fragment('top')
    ->build();

$productionUri = $uri->toBuilder()
    ->host('production.example.com')
    ->port(443)
    ->build();
~~~

The builder's path construction policy must be deliberate; it does not decide parse() defaults. Candidate replacement methods include withScheme(), withUserInfo(), withHost(), withPort(), withPath(), withQuery(), withFragment(), withoutQuery(), and withoutFragment(). Choose nullable contracts and whether explicit removal of dependent components is expressible without invalid intermediate values. Accept component objects where useful without losing raw values. Validate the resulting structure, reject silent reinterpretation or incidental normalization, and preserve unaffected components.

~~~php
$uri->replaceFrom($production, HttpUriComponent::ORIGIN);
$uri->withOriginFrom($production);
~~~

These may copy selected raw components from a source. A mask selecting origin fields is not itself an HTTP origin-equivalence computation. Define whether replacement copies absence, how dependency conflicts are handled, and how a group replacement is atomic. The source may identify a different resource; the application decides which fields to retain.

### Comparison and difference

A strict equals() candidate compares the current raw component values and structural presence. equalsOnly() and equalsExcept() select comparison scope independently of the set of valid compositions. equalsNormalized() compares values under the same explicit normalization contract. None asserts that the server returns the same resource or that access is safe. Raw string equality, structural equality, normalized URI equivalence, HTTP origin equivalence and application-specific route equivalence are distinct.

~~~php
$a->equals($b);
$a->equalsOnly($b, HttpUriComponent::Path);
$a->equalsExcept($b, HttpUriComponent::Query, HttpUriComponent::Fragment);
$a->equalsNormalized($b);

$diff = $before->diff($after);
$diff->hasChanged(HttpUriComponent::Host);
$diff->changedComponents();
$diff->queryDiff()->changedNames();
~~~

A difference is an observation, not a patch. Decide direction, absent/empty handling, component key types, raw versus normalized comparison, and nested query difference semantics. Do not include sensitive values in diagnostics by default. Earlier optional/ignore-all trailing-slash comparison alternatives remain deferred (ADR 0001); any equivalence policy must be reflexive, symmetric and transitive rather than pairwise slash tolerance.

### Illustrative directory layout

~~~text
src/
  HttpUri.php
  UriComponent.php
  UriComposition.php
  UriSlash.php
  HttpUriComponent.php
  HttpUriComposition.php
  HttpUriFormat.php
  HttpUriBuilder.php
  Component/
    UriPath.php
    UriQuery.php
    UriHost.php
    UriUserInfo.php
  Traits/
    UriCompositionTrait.php
  Difference/
    HttpUriDiff.php
    UriQueryDiff.php
  Internal/
    RawComponents.php
    HttpUriComposer.php
    HttpUriNormalizer.php
~~~

This is a candidate organization, not an obligation to create all files or a namespace commitment. Extract an internal composer or normalizer only when the responsibilities warrant it. Design the common composition contract before the first concrete implementation, without adding unused abstract layers.

## Proposed delivery sequence

1. Component model: vocabulary, masks, composition interface and trait, with detailed contracts.
2. Structural storage and parsing: native runtime experiments, raw fidelity, raw/effective port, path construction and serialization contracts.
3. Selection and composition: closed patterns, arbitrary inspection, convenience removals, structural-role validation.
4. Formatting and slash representation: explicit transformations and output controls.
5. Normalization: verify and document RFC 3986 and HTTP-specific rules.
6. Construction and replacement: builder, atomic component changes and transfers.
7. Component value objects: path, query, host, userinfo according to concrete use cases.
8. Comparison and difference: scopes, equivalence policies, observation models.

The ordering is a proposal; technical verification may precede or inform the component contract, and useful small component objects may be introduced earlier. Each implementation requires its own decision, tests, review and documentation; this roadmap is not blanket approval. Record native observations before committing to storage or normalization APIs. Keep existing accepted component decisions intact, and distinguish proposals, accepted contracts, implementation and releases.

## Consequences and open questions

The operation families can evolve independently while sharing a coherent vocabulary and immutable structural model. The exact public signatures, namespaces, enum cases, error types, equality semantics, builders, component contracts and dependencies remain to be decided. The design is not a replacement for native URI facilities and does not imply network security validation. No implementation or runtime verification is introduced by this record.

## Follow-up: policy and callable transformation (2026-12-06)

The earlier generic Formatting operation family and HttpUriFormat.php layout entry are superseded by ADR 0005's follow-up. Add persistent Policy as a distinct concern (ADR 0007), not an alternative name for component data, composition or per-operation options. Keep the other operation families and component value object direction.

| Operation | Candidate API | Contract |
| --- | --- | --- |
| Policy | policies(), policy(Type::class), withPolicies(...) | inspect or change retained behavior |
| Replacement | replace(), withPath(), replaceFrom() | replace chosen values, possibly from another URI |
| Transformation | transform(component, callable) | compute a new component value from its current value |
| Normalization | normalize() | explicit standards-based transformation |
| Representation | value(with: ..., without: ...) | transient textual projection |

A callback-based operation offers useful behavior beyond case conversion and uses PHP's existing first-class callable support rather than creating a new format vocabulary.

~~~php
$uri->transform(HttpUriComponent::Path, strtolower(...));

$uri->transform(
    HttpUriComponent::Path,
    fn(string $path) => str_replace('/v1/', '/v2/', $path),
);
~~~

These are candidate APIs, not implemented or fully typed contracts. A transform should produce a new valid immutable value. The callback receives the selected component under a documented raw or typed contract, rather than a decoded value by accident. Validate its result and the intended final structural roles, applying retained policies only within their specified scope. Do not retain callbacks in the returned object. Define missing optional components, null versus empty, raw versus numeric port, callable types, exceptions and sensitive argument handling. For multiple transformations, an atomic operation should collect results against the original state before validating the final structure; the API shape and invocation order remain open. PHP enum cases cannot be direct array keys. Do not require a new collection abstraction merely for this proposal.

The alternative of accepting a callable in replace() is viable but mixes replacement of a value with computation from the existing value. Prefer the separate transformation concept provisionally; determine exact method names and signatures when implementing the replacement family. Native functions and component-specific operations may suffice in small cases.

The delivery roadmap above remains illustrative. Replace the generic formatting step with explicit output controls and the relevant policy/transform work; prioritize policy contracts and native raw-fidelity experiments before implementing dependent operations. Query encoding, path segment data and IDNA require separate design work (ADR 0008). No implementation, tests or dependencies are added here.

## Follow-up: initial stable scope and implementation status (2026-12-10)

The operation families for HTTP URI inspection, construction, selection, composition, replacement, transformation, policy, representation, normalization, resolution and exact/scoped comparison are implemented. Their concrete contracts are recorded in ADRs 0001–0005, 0007 and 0010–0013. The candidate generic formatting family remains superseded. No component value object or difference API is implemented or adopted by this update.

The first stable release will establish this core plus the inspection conveniences and executable examples; it will not wait for every proposed component abstraction or advanced comparison. See [ADR 0014](0014-establish-http-uri-core-as-initial-stable-scope.md) for the release-scope decision and [the roadmap](../roadmap.md) for planned increments. The historical API examples, directory layout and delivery sequence above remain illustrative, not commitments. Preserve the scalar access contracts when considering richer component interfaces; evaluate paths and queries before adopting further abstractions.

## Follow-up: presence-based overlay and comparison priorities (2026-12-10)

The following are post-initial-release proposals, not adopted API contracts.

| Operation | Candidate API | Responsibility |
| --- | --- | --- |
| Overlay | overlay() | combine completed values by applying selected, present donor components while retaining the receiver's other components |
| Comparison | explicit comparison conditions (API undecided) | compare under a chosen equivalence relation independently of component scope |

Overlay is a candidate operation distinct from exact replacement, composition, construction and RFC reference resolution. Its name, presence rules and selection interface remain open; see the proposed follow-up in [ADR 0010](0010-atomic-raw-component-replacement-and-transformation.md). It may be investigated independently of component value objects.

Prioritize explicit trailing-slash-insensitive comparison within advanced comparison for application route matching and navigation state. Preserve exact raw equality as the default. Leading-slash tolerance is a separate, lower-priority question because a leading slash can distinguish root-relative and relative paths. Component selection and comparison conditions should remain independently expressible; neither a transient representation option nor a retained construction policy should silently change equality. Define treatment of repeated trailing slashes, empty and root paths, encoded slashes and equivalence laws (reflexivity, symmetry and transitivity) before adopting an API. Do not infer resource identity, authorization or HTTP origin equivalence from a route-specific relation.

These proposals do not alter the initial stable scope in ADR 0014.

## Follow-up: explicit trailing slash comparison (2026-12-10)

[ADR 0015](0015-explicit-trailing-slash-comparison.md) adopts the first explicit comparison condition and its independent selection scope. The remaining advanced comparison, overlay and difference proposals are not adopted by that decision.

## Follow-up: presence-based component overlay (2026-12-11)

[ADR 0016](0016-presence-based-component-overlay.md) adopts presence-based overlay and its scoped variants. The earlier proposal is resolved for single-donor operations; exact replacement and the other unadopted proposals remain unchanged.

## Follow-up: UriPath foundation (2026-12-11)

[ADR 0017](0017-establish-uri-path-value-object.md) adopts the standalone raw path value, path-form predicates, raw and decoded segment inspection and HttpUri::uriPath(). Path transformations, hierarchy, base operations and component-object input types remain separate proposals.

## Follow-up: path joining and segment data (2026-12-11)

[ADR 0018](0018-explicit-path-joining-and-segment-encoding.md) adopts the first UriPath transformation increment: raw path joining and explicit encoding of nonempty segment data. Slash and form transformations, hierarchy and base operations remain separate decisions.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.
