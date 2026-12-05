# ADR 0004: Path structure and relative references

- Status: Proposed (path construction policy unresolved)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md)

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
