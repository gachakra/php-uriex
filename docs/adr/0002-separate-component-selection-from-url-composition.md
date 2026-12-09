# ADR 0002: Separate component selection from URL composition

- Status: Accepted (initial closed composition contract)
- Date: 2026-12-03
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md)

## Context

UriEx aims to provide flexible operations on URI components while preserving the structural integrity and meaning of HTTP URL references.

A central design goal is to enable applications to manipulate information surrounding a resource reference while retaining the parts of that reference that matter to the application.

In many application-level operations, the path serves as the central element of a reference. The scheme, authority, query, and fragment can be manipulated according to the intended use case.

Typical use cases include:

- Comparing application routes independently of deployment environments.
- Changing the origin while preserving the path and other relevant components.
- Removing incidental query or fragment information.
- Extracting a relative reference from an absolute URL.
- Comparing references according to selected components.

However, the ability to select arbitrary URI components does not imply that every possible selection can constitute a valid HTTP URL reference.

Component selection and URL composition therefore require different abstraction boundaries.

## Design principles

### Path as a structural invariant

A path is structurally present in every URI reference under RFC 3986, even when its value is an empty string.

| URI reference | Path |
| --- | --- |
| `https://example.com` | `''` |
| `https://example.com/` | `/` |
| `https://example.com/items` | `/items` |
| `?page=2` | `''` |
| `#section` | `''` |
| `''` | `''` |

An empty path must not be confused with an absent path.

Every HttpUrl instance must maintain this structural invariant.

However, selecting components for inspection does not necessarily require retaining PATH, because the result of component selection is not itself a URI reference.

Path preservation is important for application-oriented transformations, but it does not establish resource equivalence by itself. Other URI components can also affect resource identity and reference semantics.

### Component dependencies

Within the HTTP URL model supported by UriEx, certain components depend on the existence of other components.

- SCHEME requires HOST.
- USER_INFO requires HOST.
- PORT requires HOST.
- PATH is always structurally present, even when empty.
- QUERY and FRAGMENT may exist independently of the authority.

These constraints describe the supported HTTP URL abstraction rather than the entire URI syntax defined by RFC 3986.

An arbitrary set of URI components is therefore not necessarily sufficient to construct a valid HttpUrl.

## Proposed design

### Component vocabulary

UrlComponent defines independently selectable syntactic components.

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

This enum represents the vocabulary of URI structure. It does not, by itself, define which combinations constitute meaningful URL operations.

### Component access and selection

Component access should allow callers to inspect individual components or arbitrary subsets of components without requiring the result to constitute a valid URL.

Candidate APIs include:

```php
$url->component(UrlComponent::HOST);

$url->components();

$url->componentsOnly(
    UrlComponent::HOST,
    UrlComponent::PORT,
);

$url->componentsExcept(
    UrlComponent::QUERY,
    UrlComponent::FRAGMENT,
);
```

An associative array is a candidate representation for component collections.

For example:

```php
[
    'host' => 'example.com',
    'port' => '00443',
]
```

The representation should distinguish:

- A selected component that is absent from the original reference.
- A selected component whose value is an empty string.
- A component that was not selected.

Component access should preserve the original textual representation where applicable.

Existing individual accessors, such as host() and query(), may serve as convenience APIs. Accessors that expose interpreted or derived values may have distinct contracts, as is the case with the numeric port() accessor.

The exact collection representation, accepted argument types, and selection signatures remain open.

### URL composition as a closed set of patterns

URL composition should be distinguished from arbitrary component selection.

Rather than allowing callers to supply unrestricted combinations of component flags when constructing another HttpUrl, define a closed set of meaningful composition patterns.

A separate native enum, provisionally named UrlComposition, may represent these patterns.

Each pattern identifies the components to retain from the original reference.

An illustrative definition is:

```php
enum UrlComposition: int {
    case FULL                    = 0b1111111;
    case ORIGIN                  = 0b0001101;
    case ORIGIN_AND_PATH         = 0b0011101;
    case AUTHORITY_AND_PATH      = 0b0011110;
    case HOST_PORT_AND_PATH      = 0b0011100;
    case PATH                    = 0b0010000;
    case PATH_AND_QUERY          = 0b0110000;
    case PATH_AND_FRAGMENT       = 0b1010000;
    case PATH_QUERY_AND_FRAGMENT = 0b1110000;
}
```

These cases are illustrative rather than an exhaustive or finalized public API.

Where practical, the backing values should be derived from UrlComponent definitions rather than independently maintaining duplicate bit assignments.

The underlying bitmask is an implementation mechanism. The public contract is the set of explicitly defined composition patterns.

A composition operation should accept the composition enum itself, rather than an unrestricted integer or an arbitrary combination of component cases.

For example:

```php
public function as(UrlComposition $composition): self;
```

This allows the type system to restrict the available operations to the patterns deliberately provided by the library.

### Composition patterns are not component presence requirements

A composition pattern describes which components may be retained from the source reference.

It does not require every selected component to have a value.

For example:

```php
$url = HttpUrl::parse('/items');

$url->as(UrlComposition::FULL);
```

Selecting FULL should not introduce an absent scheme, host, port, query, or fragment.

Likewise, selecting a pattern without PATH may result in an empty path, provided the resulting reference satisfies the structural invariants of HttpUrl.

Composition must not invent missing information merely to satisfy a pattern.

## Composition and representation

Consider the following reference:

```php
$url = HttpUrl::parse(
    'https://example.com:8443/items/?page=2#top',
);
```

A composition operation may produce an immutable HttpUrl:

```php
$url->as(UrlComposition::ORIGIN);
// HttpUrl representing 'https://example.com:8443'

$url->as(UrlComposition::ORIGIN_AND_PATH);
// HttpUrl representing 'https://example.com:8443/items/'

$url->as(UrlComposition::PATH_AND_QUERY);
// HttpUrl representing '/items/?page=2'

$url->as(UrlComposition::PATH);
// HttpUrl representing '/items/'
```

The textual representation can subsequently be obtained through the existing value() method:

```php
$url->as(UrlComposition::PATH_AND_QUERY)->value();
// '/items/?page=2'
```

This separates transformation from representation.

The original instance remains unchanged.

## Structural validity

Restricting composition to predefined patterns reduces the number of meaningless operations that can be expressed.

However, a valid composition pattern does not guarantee that its application to every source reference will produce a valid HttpUrl.

The actual component values must also be considered.

### Component reinterpretation

Consider:

```text
https://example.com//items/detail
```

Its components include:

```text
Host: example.com
Path: //items/detail
```

Removing the scheme and authority while retaining the path would produce:

```text
//items/detail
```

However, this textual reference would be interpreted as:

```text
Host: items
Path: /detail
```

Part of the original path would be reinterpreted as the host.

Although the resulting string can be parsed successfully, it does not preserve the intended component structure.

Composition must therefore verify more than syntactic parseability.

It must also ensure that retained components preserve their intended structural roles and original values.

When a composition cannot satisfy these requirements, rejecting the operation is preferable to silently:

- Removing or inserting slashes.
- Introducing a missing host.
- Reinterpreting a path as an authority.
- Discarding retained components.
- Normalizing unrelated component values.

The precise exception contract remains open.

## Alternatives considered

### A. Unrestricted component masks for URL composition

Allowing arbitrary component masks would provide maximum flexibility.

However, it would also allow callers to express combinations without meaningful HTTP URL semantics.

For example:

- SCHEME and FRAGMENT without HOST.
- PORT without HOST.
- USER_INFO without HOST.

Runtime validation could reject these combinations, but they would remain expressible through the public API.

A closed composition vocabulary is preferred as a means of communicating supported operations through the type system.

### B. Predefined exclusion patterns

An alternative to unrestricted component masks is to define a closed set of exclusion patterns using a dedicated native enum, such as UrlComponentIgnore.

Each case would represent a deliberately supported combination of components to exclude from a URL.

```php
$url->except(UrlComponentIgnore::SCHEME);

$url->except(UrlComponentIgnore::AFTER_PATH);
```

This approach provides several benefits:

- Arbitrary combinations of component flags are not exposed through the composition API.
- Supported exclusion patterns are expressed through the type system.
- Path-preserving operations can be emphasized.
- Common application-level operations can be expressed through named cases.
- Bitwise operations remain an implementation detail rather than a caller responsibility.

However, an exclusion pattern describes which components should be removed rather than which structure the caller intends to obtain.

As the number of supported patterns increases, exclusion-oriented naming can become indirect and difficult to interpret. Callers may need to reason about the complement of the specified components to understand the resulting structure.

A composition-oriented vocabulary expresses the intended result more directly:

```php
$url->as(UrlComposition::PATH_AND_QUERY);
```

Both approaches can provide the same closed-set guarantees through native enum types. The distinction is primarily semantic rather than technical.

The composition-oriented approach is currently preferred because it describes the desired resulting structure instead of the operation required to obtain it.

Predefined exclusion patterns remain a viable alternative, particularly for operations whose natural intent is to remove specific information while preserving the rest of the reference.

### C. Separate inclusion and exclusion operations

Candidate methods such as only() and except() could select components through inclusion or exclusion.

This provides a natural symmetry for component selection.

For URL composition, however, callers are often more interested in the resulting structure than the set of components being removed.

A named composition pattern can express the intended result more directly.

```php
$url->as(UrlComposition::PATH_AND_QUERY);
```

Whether additional inclusion or exclusion convenience operations are necessary remains open.

### D. Separate string selection methods

Another candidate is to provide:

```php
$url->valueOnly(...);

$url->valueExcept(...);
```

These methods raise questions about delimiter ownership, component boundaries, incomplete authorities, and the meaning of textual results that do not constitute valid URL references.

For example, selecting HOST and PORT could produce either:

```text
example.com:8443
```

or:

```text
//example.com:8443
```

These representations serve different purposes.

When retrieving a single component such as SCHEME or USER_INFO, callers may expect its value without structural delimiters. When retrieving multiple components, meaningful separators may be necessary to preserve their boundaries.

Rather than introducing formatting options or context-dependent concatenation rules, the preferred direction is to distinguish component access, URL composition, and textual representation.

The need for dedicated string projection methods should be reconsidered only when concrete use cases justify them.

### E. Exhaustive enumeration of component combinations

Seven independently selectable components yield 128 theoretical bitmask combinations.

Under the proposed component dependency rules, 72 masks satisfy the basic structural selection constraints when all source components are present.

Of those, 36 include PATH.

These counts do not establish that every corresponding transformation is valid for every possible source reference.

Nor do they establish that every pattern deserves a dedicated public enum case.

Composition patterns should be selected according to their semantic meaning and practical utility rather than mathematical completeness.

## Future comparison operations

The composition vocabulary may also be useful for defining comparison scopes.

For example:

```php
$a->equalsAs($b, UrlComposition::PATH);

$a->equalsAs($b, UrlComposition::ORIGIN);
```

However, comparison and composition have different requirements.

A comparison may operate directly on selected component values without constructing another HttpUrl.

In addition, raw component equality must remain distinct from normalized HTTP origin equivalence and application-specific comparison policies.

Sharing the composition vocabulary with comparison operations remains a design candidate rather than an accepted requirement.

## Consequences

- Arbitrary component inspection remains independent of URL validity.
- Every HttpUrl instance maintains its structural invariants.
- Meaningful composition patterns can be expressed through a closed native enum.
- Bitwise operations can remain an implementation detail.
- The caller's original component values and structural roles are preserved.
- Invalid transformations are not silently corrected.
- Textual representation remains distinct from structural transformation.
- Additional formatting and comparison abstractions can be introduced independently when justified by concrete requirements.

## Open questions

- The final name of the composition abstraction: UrlComposition, UrlStructure, UrlProjection, or another suitable name.
- The final name of the composition operation.
- The complete set of useful composition patterns.
- Whether path-preserving patterns should be emphasized in the public API.
- Whether a separate exclusion-pattern type or convenience operations are needed.
- Whether component collections should be represented as associative arrays or dedicated objects.
- The accepted argument types for arbitrary component selection.
- The exception contract for structurally invalid compositions.
- Whether composition patterns should also be used for comparison.
- Whether dedicated string projection methods provide sufficient additional value.

## References

- [RFC 3986, section 3: Syntax Components](https://www.rfc-editor.org/rfc/rfc3986.html#section-3)
- [RFC 3986, section 3.2: Authority](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2)
- [RFC 3986, section 3.3: Path](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.3)
- [RFC 3986, section 4.2: Relative Reference](https://www.rfc-editor.org/rfc/rfc3986.html#section-4.2)
- [ADR 0001: Separate URI components from path and comparison policies](0001-separate-uri-components-from-path-policies.md)

## Follow-up design, 2026-12-06

The separation between arbitrary selection and closed composition remains the preferred design. The current type is HttpUri (renamed from HttpUrl). The following candidates refine the earlier proposal; the complete case set and implementation remain open.

### Scheme-specific composition and reusable contract

A common interface and trait should be designed before the first scheme-specific implementation, without requiring all URI schemes to expose the same vocabulary. A candidate contract is:

~~~php
/**
 * @template TComponent of \BackedEnum
 */
interface UriComposition {

    public function mask(): int;

    /** @return list<TComponent> */
    public function components(): array;
}
~~~

A UriCompositionTrait can derive selected cases from the mask and the specific enum's case list. Its use is restricted to integer-backed composition and component enums with non-overlapping single-bit component cases. PHPDoc bounds, static-analysis guarantees, and the method supplying the component cases must be designed and checked before implementation. A BackedEnum bound alone does not establish integer backing. Future schemes with different semantics need not share an incompatible contract. Do not broaden HttpUri::as() to arbitrary implementations of the interface: its public parameter should be HttpUriComposition, retaining a closed vocabulary.

Illustrative cases (derive masks from component definitions in implementation):

~~~php
/** @implements UriComposition<HttpUriComponent> */
enum HttpUriComposition: int implements UriComposition {
    use UriCompositionTrait;

    case Full                  = 0b1111111;
    case Origin                = 0b0001101;
    case Origin_Path           = 0b0011101;
    case Origin_Path_Query     = 0b0111101;
    case Authority             = 0b0001110;
    case Authority_Path        = 0b0011110;
    case Authority_Path_Query  = 0b0111110;
    case Host_Port             = 0b0001100;
    case Host_Port_Path        = 0b0011100;
    case Host_Port_Path_Query  = 0b0111100;
    case Path                  = 0b0010000;
    case Path_Query            = 0b0110000;
    case Path_Fragment         = 0b1010000;
    case Path_Query_Fragment   = 0b1110000;
    case WithoutQuery          = 0b1011111;
    case WithoutFragment       = 0b0111111;
}
~~~

UpperCamelCase with underscores between component groups is a candidate, not a finalized convention. Do not enumerate all mathematically possible combinations by default. Consider named aliases as constants instead of duplicate enum backing values if needed. Inclusion-oriented patterns and convenient removal operations can coexist: as(HttpUriComposition::WithoutQuery) and withoutQuery() can express the same structural transformation. Convenience removal should not require a generic arbitrary-mask composition API.

### Selection and output

Candidate selection APIs are component(HttpUriComponent), components(), componentsOnly(...), and componentsExcept(...). Use raw textual values, camelCase associative keys, and distinguish absent (null), explicitly empty (empty string), and not selected (no key). PATH is a string even when empty; selecting PORT never infers a default. The variadic enum/mask shape and empty-argument semantics remain open.

Composition produces a new immutable valid HttpUri; value() produces text. A composition must retain selected present values and their structural roles, omit unselected optional values, and never invent absent components. Full need not mean every component is present. The earlier example of an authority-bearing path starting with two slashes remains a key regression case: reject a composition that would reinterpret the retained path as a host. Likewise, rootless path text with a colon in its first segment may be interpreted as a scheme. Syntactic parse success alone is insufficient. Path changes permitted by explicit construction or replacement policies are distinct from implicit repair during selection or composition.

Presentation controls are now justified for concrete uses such as rendering a host, port and path without the network-reference prefix, while keeping a valid underlying value:

~~~php
$uri->as(HttpUriComposition::Host_Port_Path)
    ->value(without: UriSlash::AuthorityPrefix);
// 'example.com:8443/items/'
~~~

The string need not be a valid equivalent URI reference; it is not a new HttpUri. See [ADR 0005](0005-separate-formatting-normalization-and-representation.md). Format and composition are operations, not policies stored on the completed value. Comparison and difference use component scope independently of composition (ADR 0006).

The exact composition vocabulary, error contract, selection signatures, and interface/trait implementation remain proposed. No PHP implementation changes are made by this record.

## Follow-up decision: closed structural composition (2026-12-09)

**Accepted for implementation.** Adopt the preceding follow-up's sixteen HttpUriComposition cases, case names and masks. Derive backing values from HttpUriComponent cases and masks rather than maintaining independent binary literals. These are initial named patterns, not all possible subsets. Retain the generic UriComposition interface with mask(): int and components(): array (list of its component enum type). Use a UriCompositionTrait with a scheme-specific component-case provider to expand a mask in component declaration order. Its integer backing, distinct positive single-bit components and absence of unknown bits must be enforced, not merely assumed from the BackedEnum PHPDoc bound. Invalid trait configuration is a programming error (LogicException). The generic interface is an inspection contract; it does not expand HttpUri's accepted composition vocabulary.

The componentCases() provider must return the relevant component enum vocabulary in declaration order. The trait preserves the supplied order; it neither sorts the cases nor independently verifies their declaration order. This is a provider contract, not an additional runtime guarantee for invalid implementations. mask() checks only integer backing and nonnegativity. components() additionally validates the supplied vocabulary (including its enum identity and distinct positive single-bit values) and rejects mask bits outside that vocabulary. The built-in HttpUriComposition provider returns HttpUriComponent::cases() in declaration order. No additional generic registry or order-validation mechanism is required.

~~~php
public function as(HttpUriComposition $composition): self;
~~~

Composition preserves the receiver's effective policies, but does not apply conversions. Retain selected raw values and presence exactly; unselected optional components become null and an unselected path becomes the empty string. Selected absent values remain absent. Do not infer a scheme, host, default port, root path or other data merely because a pattern includes that component. For example, selecting Origin from a standalone relative path may yield the empty reference, not an invented origin. Full preserves the complete current value, including all settings.

Validate the intended final tuple through the checked native parsing boundary established in ADR 0003. Require equality of each of the seven intended and reparsed raw components, including raw port spelling and presence, and enforce the retained case invariant without conversion. Reject structurally invalid or reinterpreted results with InvalidArgumentException. Do not use the policy-adjusted replacement path: composition is exact retention, not repair. In particular, selecting only the path '//Orders' from 'https://example.com//Orders' must fail rather than treating Orders as a host or inserting a dot segment. The same value remains available through selection.

~~~php
$uri = HttpUri::parse('HTTPS://user@example.com:00443/Orders/?page=2#top');

$uri->as(HttpUriComposition::Origin_Path)->value();
// 'HTTPS://example.com:00443/Orders/'

$uri->as(HttpUriComposition::Host_Port_Path)->value();
// '//example.com:00443/Orders/'

$uri->as(HttpUriComposition::Path_Query)->value();
// '/Orders/?page=2'
~~~

Do not expose arbitrary integer masks as composition inputs. The public enum/int mask contract belongs to selection and scoped equality (ADR 0001); valid selection is not proof of valid structural composition. Composition does not imply normalized HTTP origin semantics. Dedicated removals, generic replacement, builder, slash presentation, normalization, resolution and difference APIs remain staged.

The initial vocabulary and checked composition contract are adopted. The implementation and review are tracked separately from this decision and from any release approval.
