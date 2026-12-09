# ADR 0001: Separate URI components from path and comparison policies

- Status: Accepted (component vocabulary, selection and scoped equality)
- Date: 2026-12-03

## Context

HttpUrl is an immutable value object built by composing PHP's native RFC 3986 URI parser with the original reference string. It accepts HTTP(S) URLs and relative URI references, preserves the original spelling in value(), and exposes the parsed components. The public port() accessor intentionally returns an integer or null rather than the original spelling.

UriEx intends to support selecting, excluding, comparing, and eventually composing URI components. One candidate component model considered a TRAILING_SLASH bit alongside PATH because trailing slashes are frequently inconvenient in application-level URL comparison and manipulation. However, that creates an overlap between two selections: the trailing slash is part of the path.

## Application-oriented design motivation

An original design goal of UriEx is to let applications manipulate information surrounding a resource reference while retaining the parts of the reference that matter to the application. The path is often the central element of an application route. Common use cases include moving a route between deployment environments, comparing navigation targets, removing incidental query or fragment information, and accommodating application-specific trailing-slash conventions.

For example, an application may change the origin of a reference from https://example.org/reports/42 to https://example.net/reports/42 while intentionally preserving /reports/42. This is an application-level operation, not a claim that both URIs identify the same resource. Scheme, authority, query, and fragment can also affect the meaning of a reference; path equality alone does not establish URI or resource equivalence.

A path is structurally present in every URI reference under RFC 3986, even when it is the empty string. Preserve this distinction: an empty path is not an absent path, and neither is a root path. Path is central to many application operations, but it should not be an implicitly retained selection when the caller explicitly requests a different subset of components.

Separate three concerns:

- Component selection can represent arbitrary subsets of the URI's syntactic components, including selections without PATH.
- Immutable URI transformations must preserve the structural invariants of the resulting HttpUrl. Omitting PATH can produce an empty path when the other selected components admit that result. Do not silently reinterpret retained data as a different component or insert a slash to make an otherwise invalid result valid.
- Application-oriented convenience operations may intentionally retain the path while changing surrounding information, such as replacing the origin or removing a query or fragment. Their contracts should describe exactly what they preserve and change.

This motivation complements the standards-based component model. It does not prescribe a particular default comparison policy, require a separate application-specific URL type, or make path preservation mandatory for every operation.

## Decision

Model URI components according to the syntax defined in RFC 3986. Use its scheme, authority, path, query, and fragment structure, and recognize userinfo, host, and port as the constituents of authority. Do not introduce TRAILING_SLASH as an independent component flag. PATH denotes the complete path, including any trailing slash.

Keep selection (what parts are involved) separate from comparison (how their values are considered equivalent), transformation (what is changed), and normalization (which representation a rule produces). Do not silently remove or normalize a trailing slash during parsing, component selection, or an exact comparison.

The HOST component denotes the complete URI host, not just its registrable domain or any individual label. Domain-related subdivisions and inferred port values are not independent component flags.

This decision concerns the component model. It does not finalize bit assignments, public method signatures, comparison policies, or independent Host and Path value objects.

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

## Host structure and future UriHost abstraction

RFC 3986 section 3.2.2 distinguishes a registered name, an IPv4 address, and an IP literal as forms of host. A host is therefore not necessarily a DNS domain name, and a registered name is not by itself proof of a valid or resolvable DNS name.

Keep HOST as a single selectable component. Do not introduce DOMAIN, SUBDOMAIN, PUBLIC_SUFFIX, or TOP_LEVEL_DOMAIN bits. As with trailing slashes within PATH, useful operations on the internal structure of HOST do not need independent component flags.

For example:

| Concept | Illustrative value |
| --- | --- |
| Host | api.shop.example.co.jp |
| Subdomain relative to the registrable domain | api.shop |
| Registrable domain | example.co.jp |
| Public suffix | co.jp |
| Top-level domain | jp |

The intended extension direction is to delegate host-specific structure and operations to a possible immutable UriHost value object, rather than continually adding specialized domain operations to HttpUrl. Candidate operations include registrableDomain(), subdomain(), publicSuffix(), topLevelDomain(), and host-kind inspection. These names and their exact contracts are provisional.

Preserve the existing host(): ?string contract. An additional accessor returning a UriHost (provisionally uriHost(): ?UriHost) could expose the richer abstraction without changing the scalar accessor. Do not move scheme, userinfo, or port into UriHost merely because they occur near the host in a URI. The host object concerns the host itself, not the full authority or origin.

Public suffix and registrable-domain boundaries cannot reliably be determined by taking the last two labels. A future domain-aware implementation should evaluate the Public Suffix List (PSL), including its ICANN and PRIVATE section policy, wildcard and exception rules, versioning/update strategy, and reproducibility. A PSL-derived boundary is not proof that a domain is registered, resolvable, trusted, or safe. Handle IP literals, single-label registered names, non-DNS registered names, internationalized names, terminal dots, and missing registrable domains explicitly. Do not silently rewrite the original host. DNS validation, network lookups, and security policy remain separate concerns.

No UriHost class, PSL dependency, or automatic lookup is introduced by this decision. The component boundary is accepted; the additional abstraction and its detailed API are deferred.

## Explicit, raw, and effective ports

The current port(): ?int accessor expresses the numeric port written in the URI, returning null for both an omitted port and a colon without digits. Keep this contract; do not infer a default in port().

Three distinct representations should be considered:

- **Raw port:** the original textual port component, excluding the colon. A possible rawPort(): ?string would distinguish null (absent), '' (explicitly empty), and digit strings such as '00443'. The extraction strategy and public exposure remain open.
- **Explicit numeric port:** the existing port(): ?int. Leading zeros are not part of the numeric value.
- **Effective port:** a possible effectivePort(): ?int that returns the explicit numeric port when present, otherwise the default for a known HTTP(S) scheme (80 for HTTP and 443 for HTTPS).

Illustrative proposed contract:

| Reference | Raw port (proposed) | port() (existing) | effectivePort() (proposed) |
| --- | --- | --- | --- |
| http://example.com/ | null | null | 80 |
| HTTPS://example.com/ | null | null | 443 |
| https://example.com:/ | '' | null | 443 |
| https://example.com:00443/ | '00443' | 443 | 443 |
| https://example.com:8443/ | '8443' | 8443 | 8443 |
| https://example.com:0/ | '0' | 0 | 0 |
| //example.com:8443/ | '8443' | 8443 | 8443 |
| //example.com/ | null | null | null |
| /orders | null | null | null |

When the scheme is absent and no port number is specified, do not guess HTTP or HTTPS. A base reference can supply a scheme through an explicit resolution operation in the future. Use the normalized scheme for default lookup while retaining its original spelling. Check null rather than truthiness so an explicit zero is not replaced by a default. An effective numeric port does not certify that a network connection to that port is possible or permitted.

PORT remains the sole port component bit. Raw selection must preserve the original port representation; an effective port is derived information, not an additional component. Selecting PORT must not introduce a default absent from the original reference. Exact comparison can distinguish the original spellings; a later origin or normalization policy may compare effective ports instead. The ORIGIN convenience mask alone does not implement HTTP origin equivalence.

Since the default port depends on the scheme, effectivePort() belongs at the HTTP URL or scheme-aware authority/origin layer, not in UriHost. No effectivePort(), rawPort(), or origin value object is implemented or finalized by this ADR.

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

Possible method families are components()/componentsOnly()/componentsExcept(), valueOnly()/valueExcept(), equals()/equalsOnly()/equalsExcept(), and immutable only()/except() transformations. A generic component accessor may complement individual convenience accessors. An associative array of raw component values is one candidate for structural selection; a string projection and an immutable HttpUrl are distinct possible results. These names, return types, delimiter rules, and invalid-transformation behavior are not accepted yet.

For string projection, consider whether to return a single component without structural delimiters, connect multiple selected components using meaningful separators, or render a URI-style reference. Avoid naive concatenation that loses component boundaries, and avoid changing interpretation merely to construct a valid HttpUrl. URI reconstruction may require a different contract from string projection. The need for a formatting option must be justified by concrete use cases rather than assumed.

Future tests should distinguish a missing optional component, an explicitly empty optional component, an empty path, and a component omitted by selection. They should also cover retaining the path during origin changes, preserving leading and trailing slashes, and preventing a retained component from being reinterpreted as another component. No particular output format or transformation signature is finalized here.

For lossless selection, the numeric port() accessor alone is insufficient: absent, explicitly empty, and leading-zero ports can have different original representations. Excluding userinfo from https://user@example.com:00443/ must not inadvertently rewrite :00443 to :443. Preserve absent vs empty userinfo, query, and fragment where relevant. Investigate the native URI API's raw rendering behavior, including IPv6, before choosing a reconstruction strategy. Determine whether and how original component spellings can be extracted reliably.

Do not implement trailing-slash transformations, comparison/normalization policies, UriPath, UriHost, PSL integration, or derived-port accessors as part of the initial component model merely because they are recorded here. Future decisions should address them when a concrete API or use case requires them.

## Consequences

- Selection has a standards-based vocabulary without overlapping path flags.
- Selecting PATH retains the entire original path, not an application-specific normalized form.
- Selecting HOST retains the complete original host; domain-specific operations may be delegated to a future UriHost.
- Port spelling, numeric port values, and scheme-dependent defaults remain distinct. Selecting PORT does not infer a default.
- Common trailing-slash operations can still be first-class API features without being classified as URI components.
- Exact and application-specific comparisons can be designed independently.
- No current HttpUrl API or runtime behavior is changed by this record.

## References

- [RFC 3986, section 3: Syntax Components](https://www.rfc-editor.org/rfc/rfc3986.html#section-3)
- [RFC 3986, section 3.2: Authority](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2)
- [RFC 3986, section 3.2.2: Host](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2.2)
- [RFC 3986, section 3.2.3: Port](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2.3)
- [Public Suffix List: Learn more](https://publicsuffix.org/learn/)
- [RFC 9110, sections 4.2.1 and 4.2.2: HTTP and HTTPS URI schemes](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.1)
- [RFC 3986, section 3.3: Path](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.3)
- [RFC 3986, section 5: Reference Resolution](https://www.rfc-editor.org/rfc/rfc3986.html#section-5)
- [RFC 3986, section 6: Normalization and Comparison](https://www.rfc-editor.org/rfc/rfc3986.html#section-6)
- [RFC 9110, section 4.2.3: HTTP(S) Normalization and Comparison](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3)
- [RFC 9110, section 4.3.1: URI Origin](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.3.1)

## Follow-up design, 2026-12-06

The accepted component boundary above remains unchanged. The examples in the original record use the former name HttpUrl; the current type is HttpUri. The following extends the proposal without implying implementation or changing the historical decision.

### Common vocabulary and scheme-specific enum identity

Use a common RFC 3986 component vocabulary and separate native enum types for scheme-specific models. Reuse backing values, not case identity. A candidate (case names and exact public mask contract remain proposed):

~~~php
enum UriComponent: int {
    case Scheme   = 0b0000001;
    case UserInfo = 0b0000010;
    case Host     = 0b0000100;
    case Port     = 0b0001000;
    case Path     = 0b0010000;
    case Query    = 0b0100000;
    case Fragment = 0b1000000;

    public const int NONE      = 0b0000000;
    public const int AUTHORITY = 0b0001110;
    public const int ALL       = 0b1111111;
}

enum HttpUriComponent: int {
    case Scheme   = UriComponent::Scheme->value;
    case UserInfo = UriComponent::UserInfo->value;
    case Host     = UriComponent::Host->value;
    case Port     = UriComponent::Port->value;
    case Path     = UriComponent::Path->value;
    case Query    = UriComponent::Query->value;
    case Fragment = UriComponent::Fragment->value;

    public const int NONE      = UriComponent::NONE;
    public const int AUTHORITY = UriComponent::AUTHORITY;
    public const int ORIGIN    = 0b0001101;
    public const int ALL       = UriComponent::ALL;
}
~~~

These are actual cases, not constants aliasing another enum's cases. Consequently, HttpUriComponent::Scheme and UriComponent::Scheme have distinct identities even when their backing values match. Constants are useful for composite masks and, where appropriate, aliases to cases of the same enum. ORIGIN is HTTP-specific selection vocabulary, not an origin comparison or security check.

A common vocabulary does not require every future URI abstraction to expose every component. For example, mailto recipients and headers, tel numbers and parameters, and data media types and payloads may have scheme-specific semantics. Their mapping, additional bit allocations and common interface boundaries remain open. Do not force different concepts into the same enum to achieve superficial uniformity. Do not introduce an EnumEx dependency merely for bitwise operations.

Mask operations must define handling of zero, negative values, unknown bits, duplicates, empty argument lists and the distinction between no selection and all components. Exact names, supported int/enum argument shapes and future extension policy remain proposed. Published backing values become compatibility commitments.

### Port access and slash vocabulary

Adopt the distinction between rawPort(), port() and effectivePort() described above as the design direction. The numeric accessor retains its existing contract; an explicit zero is not a missing value. Raw selection returns raw port spelling rather than a derived default. No numeric zero-padding feature is required; normalization is addressed separately in [ADR 0005](0005-separate-formatting-normalization-and-representation.md). Raw extraction and implementation remain subject to the verification described in [ADR 0003](0003-structural-representation-of-uri-values.md).

Use a distinct UriSlash vocabulary for slash-related representation controls (see ADR 0005), not additional component bits. Authority prefix, path-leading slash and path-trailing slash have different structural meanings. Independent path operations and relative-reference policy are addressed in [ADR 0004](0004-path-structure-and-relative-references.md). Neither this follow-up nor the accepted component scope finalizes those API signatures.

The previously deferred design directions are now being explored in ADRs 0003–0006. Their proposals do not authorize implementation or supersede the accepted component boundary.

## Follow-up decision: component vocabulary and selection contract (2026-12-09)

**Accepted for implementation.** The maintainer has authorized the Phase 3 design and implementation. Adopt the two integer-backed enums from the preceding follow-up, including their seven case names, backing values and integer constants. The bit positions are public compatibility commitments. The common and HTTP-specific cases have distinct native enum identities. AUTHORITY and ORIGIN remain masks, not independent components or semantic equivalence predicates.

Use the following public contracts on HttpUri:

~~~php
public function component(HttpUriComponent $component): ?string;
public function components(): array;
public function componentsOnly(HttpUriComponent|int ...$components): array;
public function componentsExcept(HttpUriComponent|int ...$components): array;
public function equalsOnly(HttpUri $other, HttpUriComponent|int ...$components): bool;
public function equalsExcept(HttpUri $other, HttpUriComponent|int ...$components): bool;
~~~

The single accessor accepts only the HTTP-specific enum. The variadic APIs accept those cases and integer masks, and combine all arguments by bitwise OR. Every integer argument must be nonnegative and contain only defined bits; reject invalid masks with InvalidArgumentException even when another argument already selects ALL. Duplicates, overlapping masks and argument order have no effect. No enum-library dependency or generic component-selection engine is introduced.

The variadic union uses PHP's native parameter typing. For direct calls from a strict-typing file, non-integer scalars are rejected with TypeError. In coercive callers, PHP may convert scalar arguments to int before entering the method, and validation applies to the resulting integer mask. For example, false can become NONE, making equalsOnly() a vacuous comparison. This does not relax strict raw-component equality or mask-bit validation. Retain the native enum/int union; use strict typing at the call site and validate untyped external input before using it as a selection mask.

| Selection argument | Only | Except |
| --- | --- | --- |
| no arguments or NONE | no components | all components |
| ALL | all components | no components |
| ORIGIN, Path | scheme, host, port, path | userInfo, query, fragment |

Return associative raw values in canonical component declaration order (scheme, userInfo, host, port, path, query, fragment), with camelCase keys. A selected absent optional component has value null; a selected explicitly empty component has value ''; an unselected component has no key. The selected path is always a string, and the selected port is its raw spelling, never the explicit numeric or effective port. The array is a snapshot, not another URI value. Selection does not apply policies or validate the selected subset as a complete URI.

Scoped equality compares selected raw values and presence with strict equality, independent of policy settings. equalsOnly() and equalsExcept() use precisely the same mask contract and canonical ordering as selection. An empty comparison scope is vacuously true; the all-component scope agrees with equals(). Neither scope asserts normalized resource identity or requires a valid composition.

The selection and scoped equality contracts are distinct from the closed composition API adopted in ADR 0002. Keep normalization, derived component values, slash representation, and difference observations separate. The code, tests and review establish implementation status; this decision is not release approval.
