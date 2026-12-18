# ADR 0004: Path structure and relative references

- Status: Accepted (host/path construction policy and resolution implemented); Proposed (component-level path operations)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md)

> Historical proposal below; see the dated follow-up for superseding decisions.

## Context

The main application use cases are route manipulation, endpoint construction, environment changes and comparison. An application often means the root-based path /orders when supplying orders. This initially motivated a model that treats all nonempty paths as rooted and does not preserve current-position relative references. However, relative references are useful for crawlers, HTML processing, external API pagination, redirect handling and rewriting document links. A reference such as ../orders cannot identify a complete target without an appropriate base. A path append is not reference resolution.

A path remains one RFC 3986 component, including all of its slashes. Empty segments are syntactically meaningful; they do not imply empty filesystem directories. HTTP services may distinguish repeated slashes and trailing slashes even when some servers or filesystems do not.

## Proposed direction

Preserve the ability to represent absolute (rooted) paths and rootless relative paths. Their distinction may be represented by a flag or derived from the stored path string; do not duplicate state merely to expose an isAbsolute() predicate. A candidate UriPath stores its path string and derives its kind. Alternatively, body plus an absolute flag can reconstruct the leading slash. Empty is a distinct case, not an absolute path; decide the predicates for an empty path explicitly. UriPath::isAbsolute() concerns the leading slash, whereas the existing HttpUri::isAbsolute() concerns scheme presence. Neither guarantees a complete dereferenceable target.

| Input | Preserved path | Kind |
| --- | --- | --- |
| /orders | /orders | rooted |
| orders | orders | rootless |
| ./orders | ./orders | rootless |
| ../orders | ../orders | rootless |
| /a/../orders/ | /a/../orders/ | rooted |
| /a//b | /a//b | rooted |
| /orders/// | /orders/// | rooted |
| / | / | root |
| empty string | empty string | empty |

These are path representations, not final parse() defaults. If an authority is present, a nonempty path must start with a slash. Without authority, a path that begins with // cannot simply be rendered as a reference without changing its role. A rootless first segment containing a colon likewise requires attention. A completed HttpUri must preserve component interpretation, including after conversion between path forms.

### Parsing versus construction

Two use cases should be expressible: application-oriented construction with a rooted path shorthand, and faithful parsing of an RFC 3986 reference. The existing parse() preserves the supplied rootless path. A proposed convenience default would root it; this is not decided and would change the existing contract.

~~~php
HttpUri::parse('orders');          // candidate: '/orders'
HttpUri::parseReference('orders'); // candidate: 'orders'
~~~

Alternatives are retaining faithful parse() and adding a separate construction factory, or an explicit parse option (e.g. relative: true). Decide names and defaults after evaluating compatibility, discoverability and context. In particular, empty, query-only and fragment-only references must not accidentally become root paths; an authority-bearing reference must not be reinterpreted as a path. Do not blindly prepend a slash to the entire input. A builder may deliberately root a path when adding an authority; this is an explicit construction contract rather than repair during selection.

### Dot segments and slashes

Preserve . and .. as path data on parsing. Both can appear in valid HTTP URI paths; normalization and resolution are separate operations. Removing a leading ./ is often equivalent for ordinary references, but not universally safe: ./foo:bar avoids interpreting foo as a scheme, and ./ alone is not equivalent to the empty reference. Preserve it unless an explicit, context-aware operation can remove it without changing meaning. A leading .. in a relative reference must not be discarded before a base is known.

Root-based construction and normalization are independent. For example, if a factory explicitly roots ../orders, the result is /../orders, not automatically /orders. RFC dot-segment normalization of rooted /a/../orders/ yields /orders/. Native relative-path normalization must be verified before delegation. Browser fetch and other clients may normalize before issuing a request; not all clients are required to send the same request-target spelling. Do not infer network routing equivalence from parseability or lexical normalization.

Preserve all internal and trailing slashes, including repeated slashes and empty segments. Preserve the distinction between empty path and root /; HTTP-specific normalization can handle authority-bearing HTTP(S) empty paths separately (RFC 9110 section 4.2.3, including its OPTIONS exception). Do not collapse slashes or erase root/empty distinctions as a parsing side effect. A future explicit collapseSlashes() or trailing-slash policy may be useful but is not required for initial implementation.

### Path transformation versus resolution

Illustrative UriPath operations:

~~~php
$path = UriPath::parse('/shop/items');
$path->append('orders')->value();  // '/shop/items/orders'
$path->prepend('api')->value();    // '/api/shop/items'
$path->parent()->value();          // '/shop'
$path->toRelative()->value();      // 'shop/items'
~~~

The inverse toAbsolute() / toRelative() changes path form; it does not identify a target relative to a base. Define preconditions and delimiter handling, empty segments, root/empty, dot segments, raw percent-encoding, segment arguments versus multi-segment strings, and parent behavior at root before implementation. Avoid silently decoding reserved characters.

~~~php
$base = HttpUri::parse('https://example.com/shop/items/');
$base->resolve('../orders')->value();
// 'https://example.com/shop/orders'
~~~

Resolution is a distinct operation with a base, preferably delegated to native URI support. A possible resolve(string $reference): self accepts reference text independently of parse()'s eventual convenience policy. It requires a suitable base and validates the result within the HttpUri model. It is not an HTTP client, redirect follower, or security authorization. A reference resolving outside the supported HTTP(S) model must not silently be coerced. No separate HttpUriReference type is necessary at this stage, but may be reconsidered if contracts cannot be expressed coherently in one type.

## Alternatives and trade-offs

- Root-only application model: simple and useful for URL building, but loses the distinction needed by crawlers and relative links.
- Full RFC reference semantics everywhere: faithful, but a rootless shorthand may surprise application users; do not build abstractions for every URI scheme or resolution scenario merely because RFC syntax permits it.
- Separate leading/trailing slash component flags: rejected in ADR 0001 because they overlap PATH; expose path structure or output policy instead.
- Strip ./, resolve .., or collapse multiple slashes during parsing: not adopted; these can erase meaningful information or modify interpretation.

## Open questions and verification

Determine default factory semantics and whether an explicit flag or separate factory is clearer. Define the empty-path predicates and storage strategy, leading/trailing slash controls (ADR 0005), conversion failure conditions, reference resolution API and scope, and segment contract. Exercise raw/normalized path behavior and native resolve on PHP 8.5 using synthetic cases including empty/query-only/fragment-only references, ./foo:bar, ../orders, /../orders, authority and repeated-slash examples. Verify composition and serialization preserve path roles. No runtime verification or implementation is claimed.

## References

- [RFC 3986, sections 3.3, 4.2, 5 and 6.2.2.3](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.3)
- [RFC 9110, section 4.2.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3)
- [WHATWG URL Standard](https://url.spec.whatwg.org/)

## Follow-up decision: preserve references and handle relative paths with a host (2026-12-06)

**Accepted design direction; implementation pending.** This section supersedes the unresolved parse-default and construction-policy alternatives above. The path storage and detailed UriPath contracts remain proposed.

Retain faithful parsing of relative references. Do not root a path merely because it is supplied to parse(), and do not strip leading dot segments. No separate parseReference() or root-shorthand parse option is required for this purpose. An explicitly selected persistent policy can transform components within its documented scope (ADR 0007), but the following policy is not a parsing transformation.

~~~php
enum WhenRelativePathWithHost implements HttpUriPolicy {
    case Throw;
    case ToAbsolutePreservingDots;
    case ToAbsoluteRemovingDots;
}
~~~

The default is ToAbsolutePreservingDots. Apply the policy only when constructing or changing a supported HttpUri whose intended components contain both a nonempty host and a nonempty rootless path. In the HTTP-specific model, a valid authority requires a nonempty host. This is why the name refers to Host rather than the more general Authority. It is not a contract for all URI schemes; a future FileUri may have an authority with an empty host.

| Intended path with host | Throw | ToAbsolutePreservingDots | ToAbsoluteRemovingDots |
| --- | --- | --- | --- |
| empty string | unchanged | unchanged | unchanged |
| / | unchanged | unchanged | unchanged |
| /a/../orders | unchanged | unchanged | unchanged |
| orders | reject | /orders | /orders |
| ./orders | reject | /./orders | /orders |
| ../orders | reject | /../orders | /orders |
| a/../orders | reject | /a/../orders | /orders |
| . | reject | /. | / |
| .. | reject | /.. | / |
| orders/. | reject | /orders/. | /orders/ |
| orders/.. | reject | /orders/.. | / |
| %2E%2E/orders | reject | /%2E%2E/orders | /%2E%2E/orders |
| a//b | reject | /a//b | /a//b |

The first conversion prepends exactly one slash to the rootless path. The second performs that conversion first, then applies RFC 3986 section 5.2.4 dot-segment removal to the resulting rooted path. Dots means complete literal dot segments ('.' and '..'), not dots within ordinary names or encoded octets. Do not percent-decode, collapse repeated slashes, or perform unrelated normalization. Already rooted and empty paths do not trigger either conversion. Without a host, all three choices permit valid relative paths, including path append/prepend and query or fragment changes.

~~~php
$reference = HttpUri::parse('../orders', WhenRelativePathWithHost::Throw);
$reference->value(); // '../orders'
$reference->withHost('example.com'); // rejects

$reference->withPolicies(WhenRelativePathWithHost::ToAbsolutePreservingDots)
    ->withHost('example.com')->value();
// '//example.com/../orders'

$reference->withPolicies(WhenRelativePathWithHost::ToAbsoluteRemovingDots)
    ->withHost('example.com')->value();
// '//example.com/orders'
~~~

The policy is retained as immutable behavioral state, not an argument to individual withHost(), withPath() or replacement operations. Changing it explicitly does not alter an already valid path. The same check applies to a builder or atomic replacement that introduces the combination, including assigning a rootless path to an existing host-bearing URI. See [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md) for the shared policy API and proposed lifecycle contracts.

The names describe the desired path form instead of a particular string operation; the two conversion cases deliberately retain symmetric names. Earlier alternatives using RelativePathPolicy, Prepending, WithAuthority, ThrowAlways and root-only parse defaults were considered. Rejecting every relative path or triggering on ordinary path prepend operations would be too broad. A conversion policy that silently runs on parse would destroy relative-reference information. Absolute here means a root-based path, not an absolute URI or a resolved reference.

### Boundaries and reverse operations

Removing a host does not automatically remove scheme, userinfo or port, nor convert a rooted path back to rootless. Reject invalid resulting structures; allow intentional atomic changes. In particular, removing authority from a URI whose path starts with // must not reinterpret the path as a host. Reject a scheme-less rootless first segment containing an unencoded colon if it would change structural interpretation. This specific host/path policy is not a general repair mechanism and does not override structural-role preservation in composition.

Resolution remains independent of this policy. A base is a valid absolute HTTP(S) URI; reference resolution uses the base under RFC 3986, not a root assumption. A candidate resolveAgainst() complements resolve().

~~~php
$reference = HttpUri::parse('../orders', WhenRelativePathWithHost::Throw);
$base = HttpUri::parse('https://example.com/shop/items/');
$base->resolve($reference)->value(); // 'https://example.com/shop/orders'
$reference->resolveAgainst($base)->value(); // same URI value
~~~

A base ending in /shop/items instead of /shop/items/ produces /orders for this reference. Preserve the original relative reference if it will be resolved later; rooting it does not preserve its original resolution semantics. Prefer native resolution once its behavior and raw fidelity are verified. Policy inheritance for the returned value and interactions with other policies are discussed in ADR 0007.

### Remaining verification

Verify the native PHP 8.5 APIs before choosing storage, component conversion or resolution implementations. Test both directions of host/path changes, all three policies, empty/root paths, repeated slashes, encoded dots, first-segment colons, structural-role preservation, reference resolution and policy changes. No runtime or implementation result is claimed here.

## Follow-up: initial stable scope and implementation status (2026-12-10)

The conditional host/path policy is implemented under ADR 0007 and the checked replacement/builder contracts in ADRs 0010 and 0011. Both resolve() and resolveAgainst() are implemented under ADR 0012; they retain receiver policies and use native reference resolution before maintained conversions. Path boundaries can be inspected on the current raw path. Component-level append/prepend, segment relationships and relative-path operations remain proposals under ADRs 0006 and 0009, not implied by the initial stable scope.

## Follow-up: UriPath foundation (2026-12-11)

[ADR 0017](0017-establish-uri-path-value-object.md) adopts the standalone raw path value, path-form predicates, raw and decoded segment inspection and HttpUri::uriPath(). Path transformations, hierarchy, base operations and component-object input types remain separate proposals.

## Follow-up: path joining and segment data (2026-12-11)

[ADR 0018](0018-explicit-path-joining-and-segment-encoding.md) adopts the first UriPath transformation increment: raw path joining and explicit encoding of nonempty segment data. Slash and form transformations, hierarchy and base operations remain separate decisions.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.
