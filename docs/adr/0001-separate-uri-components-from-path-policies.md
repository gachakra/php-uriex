# ADR 0001: Separate URI components from path and comparison policies

- Status: Accepted (component scope only; implementation pending)
- Date: 2026-12-03

## Context

HttpUrl is an immutable value object built by composing PHP's native RFC 3986 URI parser with the original reference string. It accepts HTTP(S) URLs and relative URI references, preserves the original spelling in value(), and exposes the parsed components. The public port() accessor intentionally returns an integer or null rather than the original spelling.

UriEx intends to support selecting, excluding, comparing, and eventually composing URI components. Earlier designs considered a TRAILING_SLASH bit alongside PATH because trailing slashes are frequently inconvenient in application-level URL comparison and manipulation. However, that creates an overlap between two selections: the trailing slash is part of the path.

## Decision

Model URI components according to the syntax defined in RFC 3986. Use its scheme, authority, path, query, and fragment structure, and recognize userinfo, host, and port as the constituents of authority. Do not introduce TRAILING_SLASH as an independent component flag. PATH denotes the complete path, including any trailing slash.

Keep selection (what parts are involved) separate from comparison (how their values are considered equivalent), transformation (what is changed), and normalization (which representation a rule produces). Do not silently remove or normalize a trailing slash during parsing, component selection, or an exact comparison.

This decision concerns the component model. It does not finalize bit assignments, public method signatures, comparison policies, or a Path value object.

## Candidate component representation (proposed)

Give independently selectable authority constituents their own bits. Represent AUTHORITY as their union rather than an additional overlapping bit. This supports operations such as excluding only userinfo while retaining the host and port.

A candidate native backed enum is:

```php
enum UrlComponent: int {
    case SCHEME    = 0b0000001;
    case USER_INFO = 0b0000010;
    case HOST      = 0b0000100;
    case PORT      = 0b0001000;
    case PATH      = 0b0010000;
    case QUERY     = 0b0100000;
    case FRAGMENT  = 0b1000000;

    public const int NONE      = 0b0000000;
    public const int AUTHORITY = 0b0001110;
    public const int ORIGIN    = 0b0001101;
    public const int ALL       = 0b1111111;
}
```

ORIGIN would be a convenience mask selecting scheme, host, and port, not another syntactic component. It must not be confused with a normalized HTTP origin or used as a security-policy check. An actual origin uses the scheme, host, and effective port under HTTP rules (RFC 9110 section 4.3.1).

The enum name, case naming, bit assignments, convenience constants, accepted mask input types, and whether EnumEx provides useful support remain subject to API design. Once exposed, bit assignments must be treated as compatibility commitments. Do not make overlapping parent and child bits or reinterpret existing bits after publication.

## Why trailing slashes matter

The two paths /orders and /orders/ may identify different resources. Relative resolution also differs: resolving detail against https://example.com/orders yields https://example.com/detail, while resolving it against https://example.com/orders/ yields https://example.com/orders/detail. Application-specific routing, navigation, redirects, and URL formatting often want a different notion of equivalence, but that equivalence is not universal.

Repeated trailing slashes can also be significant. The path /orders// must not be reduced to /orders merely because the caller asked to select PATH. Internal slashes, percent-encoded slashes, and dot segments are separate concerns.

## Alternatives considered

### A. Independent TRAILING_SLASH component (not adopted)

This enables convenient expressions such as valueExcept(UrlComponent::TRAILING_SLASH) and equalsExcept($other, UrlComponent::TRAILING_SLASH).

However, it makes selecting PATH ambiguous: does PATH include the slash, or must the caller select both flags? Selecting only TRAILING_SLASH and excluding PATH also lack a natural component-level interpretation. Splitting PATH into PATH_BODY and TRAILING_SLASH with a composite PATH mask could avoid overlapping bits, but would invent a nonstandard syntactic subdivision and complicate root and empty paths. Do not adopt either representation.

### B. Comparison policy (deferred)

A comparison policy can express how to treat path differences independently of the selected components.

Candidate modes (names are provisional):

- Exact: compare the complete path without normalization.
- IgnoreOptional: identify an otherwise identical nonempty path with zero or one trailing slash, leaving paths with two or more trailing slashes distinct.
- IgnoreAll: ignore a run of trailing slashes on a path with non-slash content.

Illustrative path comparisons, not an implemented contract:

| A | B | Exact | IgnoreOptional | IgnoreAll |
| --- | --- | --- | --- | --- |
| /orders | /orders/ | false | true | true |
| /orders | /orders// | false | false | true |
| /orders/ | /orders// | false | false | true |
| /orders// | /orders/// | false | false | true |
| /orders/detail | /orders//detail | false | false | false |

For these candidates, compare deterministic canonical representatives to preserve reflexivity, symmetry, and transitivity. A pairwise rule that tolerates a difference of one slash is not transitive: /orders may match /orders/, and /orders/ may match /orders//, without /orders matching /orders//.

An empty path and slash-only paths need an explicit rule. Do not treat the above candidate modes as resolving that question. A path-local policy may preserve these values unchanged. Context-aware HTTP normalization can instead handle the empty path of an authority-bearing HTTP(S) URL separately.

Future API candidates include TrailingSlashComparison, a broader comparison-options value object, and a convenience equalsIgnoringTrailingSlash() method. A comparison may use a normalized representation internally without changing either operand. Avoid building a comprehensive policy framework before it is needed.

### C. Path transformations (deferred)

Possible immutable operations include hasTrailingSlash(), trailingSlashCount(), withTrailingSlash(), and withoutTrailingSlash(). Inspection and transformation are distinct from equality. A transformation should preserve all unrelated raw components, including the spelling of explicit ports and empty query/fragment delimiters.

Specify whether adding a slash means ensuring at least one or exactly one, and whether removing means one or all. Establish idempotence where the method is intended to express a target state. Decide whether the root must be preserved, whether an empty path may become a root path, and how relative references are affected. A future withPath() could provide an explicit way to replace the whole path. No transformation contract is accepted in this ADR.

### D. Independent Path value object (deferred)

A possible UriPath abstraction could encapsulate leading and trailing slashes, segment structure, empty segments, percent encoding, dot segments, and path transformations. It could support path-local policies without expanding HttpUrl indefinitely.

Do not introduce this abstraction solely to implement one predicate. Retain the existing string-returning path() contract unless a separately approved API design says otherwise. A future additional accessor may expose a Path value object.

## Root and empty path

HttpUrl currently distinguishes https://example.com (empty path) from https://example.com/ (root path). HTTP normalization generally treats these representations as equivalent under RFC 9110 section 4.2.3, with its stated OPTIONS exception.

The empty relative reference and / are not generally equivalent: they resolve differently. A global rtrim($path, '/') would erase this distinction and could turn a root reference into an empty one. Slash-only paths and repeated slashes also require care. URI-level normalization may need authority and scheme context rather than operating on an isolated path.

## Next implementation boundary (proposed)

1. Finalize the component enum and mask contract, including authority constituents, composite masks, NONE, ALL, and unknown-bit handling.
2. Design lossless component selection. Distinguish selecting raw component values from producing a string projection or a new valid HttpUrl. Not every subset of components forms a valid URI reference; do not silently insert, discard, or normalize data to make one.
3. Design exact comparison over selected components. Decide the precise relationship between raw component comparison, value() string equality, and domain-specific equivalence.

Possible method families are componentsOnly()/componentsExcept(), valueOnly()/valueExcept(), and equals()/equalsOnly()/equalsExcept(). These names and return types are not accepted yet.

For lossless selection, the numeric port() accessor alone is insufficient: absent, explicitly empty, and leading-zero ports can have different original representations. Excluding userinfo from https://user@example.com:00443/ must not inadvertently rewrite :00443 to :443. Preserve absent vs empty userinfo, query, and fragment where relevant. Investigate the native URI API's raw rendering behavior, including IPv6, before choosing a reconstruction strategy. Determine whether and how original component spellings can be extracted reliably.

Do not implement trailing-slash transformations, comparison/normalization policies, or UriPath as part of the initial component model merely because they are recorded here. Future decisions should address them when a concrete API or use case requires them.

## Consequences

- Selection has a standards-based vocabulary without overlapping path flags.
- Selecting PATH retains the entire original path, not an application-specific normalized form.
- Common trailing-slash operations can still be first-class API features without being classified as URI components.
- Exact and application-specific comparisons can be designed independently.
- No current HttpUrl API or runtime behavior is changed by this record.

## References

- [RFC 3986, section 3: Syntax Components](https://www.rfc-editor.org/rfc/rfc3986.html#section-3)
- [RFC 3986, section 3.2: Authority](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2)
- [RFC 3986, section 3.3: Path](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.3)
- [RFC 3986, section 5: Reference Resolution](https://www.rfc-editor.org/rfc/rfc3986.html#section-5)
- [RFC 3986, section 6: Normalization and Comparison](https://www.rfc-editor.org/rfc/rfc3986.html#section-6)
- [RFC 9110, section 4.2.3: HTTP(S) Normalization and Comparison](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3)
- [RFC 9110, section 4.3.1: URI Origin](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.3.1)
