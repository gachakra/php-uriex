# HttpUri component selection and composition

Selection inspects arbitrary component subsets. Composition constructs a new valid HttpUri from a named subset, preserving the selected values and structural roles. These operations are independent of URI normalization and reference resolution.

## Component vocabulary

The common UriComponent and scheme-specific HttpUriComponent are separate integer-backed native enums. Their single-bit cases share the following values.

| Case | Bit value | Raw key |
| --- | ---: | --- |
| Scheme | 1 | scheme |
| UserInfo | 2 | userInfo |
| Host | 4 | host |
| Port | 8 | port |
| Path | 16 | path |
| Query | 32 | query |
| Fragment | 64 | fragment |

Both enums expose NONE (0), AUTHORITY (14), and ALL (127) integer masks. HttpUriComponent additionally exposes ORIGIN (13), selecting scheme, host and raw port. ORIGIN does not implement HTTP origin equivalence or infer a default port.

## Presence and classification

```php
$uri = HttpUri::parse('HTTPS://@example.com:?#');

$uri->hasScheme();       // true
$uri->hasUserInfo();     // true: present but empty
$uri->hasHost();         // true
$uri->hasPort();         // true: present but empty
$uri->port();            // null
$uri->hasPath();         // false
$uri->hasQuery();        // true: present but empty
$uri->hasFragment();     // true: present but empty
$uri->isHttps();         // true
$uri->isHttp();          // false
$uri->isAbsolute();      // true
```

Presence of an optional component means its raw value is not null, even if that value is empty. A port field can be present without a numeric port. The path always has a string value; hasPath() tests whether that value is nonempty, so '/' counts as a path. hasLeadingSlash() and hasTrailingSlash() inspect literal boundaries of the current raw path, not encoded slashes or URI delimiters. Both are true for '/'.

isEmpty() identifies the empty reference only: '?', '#' and '/' are not empty references. Scheme classification is ASCII case-insensitive and requires an explicit scheme; a network-path reference is not classified as HTTP or HTTPS. These predicates inspect the current completed value, independently of the history or policy settings, and do not establish request suitability or destination safety.

## Selection and scoped equality

~~~php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://Example.COM:00443/Orders/?#top');

$uri->component(HttpUriComponent::Port); // '00443'

$uri->componentsOnly(HttpUriComponent::ORIGIN, HttpUriComponent::Path);
// [
//     'scheme' => 'HTTPS',
//     'host'   => 'Example.COM',
//     'port'   => '00443',
//     'path'   => '/Orders/',
// ]

$uri->componentsExcept(HttpUriComponent::ORIGIN, HttpUriComponent::Path);
// ['userInfo' => null, 'query' => '', 'fragment' => 'top']
~~~

components() returns all seven raw values in declaration order. The single component() accessor accepts HttpUriComponent only. The variadic selection and scoped equality operations accept cases of that enum and integer masks; other enum identities are not accepted. Combine arguments by bitwise OR. Duplicate and overlapping selections are harmless; every negative mask or mask containing undefined bits is rejected with InvalidArgumentException.

**Caller-side scalar coercion:** The native `HttpUriComponent|int` parameter type used by `componentsOnly()`, `componentsExcept()`, `equalsOnly()` and `equalsExcept()` follows [PHP's caller-side strict typing rules](https://www.php.net/manual/en/language.types.declarations.php#language.types.declarations.strict). Direct calls from a file with `declare(strict_types=1);` reject non-integer scalar arguments with `TypeError`. In a coercive caller, PHP may convert such arguments to integers before the library validates their bits. For example, `componentsOnly('1e2')` can select mask 100 (Host, Query and Fragment), and `equalsOnly($other, false)` can return true for different URIs because false becomes the empty mask (0). This affects the selection scope, not the strict comparison of raw component values. Prefer strict typing, and validate untyped external input before passing it as a mask.

With no arguments or NONE, componentsOnly() returns an empty array and componentsExcept() returns all seven keys. ALL has the reverse effect. Unselected keys are absent from the array. Selected optional components retain null for absence and '' for explicit emptiness. Path is always a string when selected, even when empty. All results are snapshots in declaration order, regardless of input order.

~~~php
$a = HttpUri::parse('/Orders?lang=en#top');
$b = HttpUri::parse('/Orders?lang=ja#bottom');

$a->equalsOnly($b, HttpUriComponent::Path); // true
$a->equalsExcept($b, HttpUriComponent::Query, HttpUriComponent::Fragment); // true
$a->equals($b); // false
~~~

Scoped equality uses the same selections and strict raw value comparisons, excluding policy settings. An empty comparison scope is true; the all-component scope agrees with equals(). None of these comparisons asserts normalized resource identity.

Explicit comparison conditions use the same selection contract; see [comparison conditions](http-uri-comparison.md). Existing scoped equality remains exact.

## Named structural composition

~~~php
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://user@example.com:00443/Orders/?page=2#top');

$uri->as(HttpUriComposition::Origin_Path)->value();
// 'HTTPS://example.com:00443/Orders/'

$uri->as(HttpUriComposition::Host_Port_Path)->value();
// '//example.com:00443/Orders/'

$uri->as(HttpUriComposition::Path_Query)->value();
// '/Orders/?page=2'
~~~

| Pattern | Selected components |
| --- | --- |
| Full | all |
| Origin | scheme, host, port |
| Origin_Path | origin and path |
| Origin_Path_Query | origin, path and query |
| Authority | userInfo, host, port |
| Authority_Path | authority and path |
| Authority_Path_Query | authority, path and query |
| Host_Port | host, port |
| Host_Port_Path | host, port, path |
| Host_Port_Path_Query | host, port, path, query |
| Path | path |
| Path_Query | path, query |
| Path_Fragment | path, fragment |
| Path_Query_Fragment | path, query, fragment |
| WithoutQuery | all except query |
| WithoutFragment | all except fragment |

HttpUriComposition implements UriComposition, whose mask() and components() expose the integer mask and selected component enum cases in declaration order. HttpUri::as() accepts only the concrete HttpUriComposition enum, not an arbitrary mask or another implementation.

For custom composition enums using UriCompositionTrait, componentCases() must provide the relevant component vocabulary in declaration order. The trait preserves that order without sorting or checking it independently. mask() checks integer backing and nonnegativity; components() also validates the supplied vocabulary and mask membership.

A pattern does not require all selected components to be present. Missing values stay missing, and an unselected path becomes the empty string. For example, applying Origin to a relative path can produce the empty reference. No default port or root path is invented. The receiver remains unchanged and the result retains its effective policies.

The exact composition must itself be valid. Unlike ordinary replacement, composition does not apply rooting, dot removal or case conversion to repair selected components.

~~~php
$uri = HttpUri::parse('https://example.com//Orders');

$uri->componentsOnly(HttpUriComponent::Path);
// ['path' => '//Orders']

$uri->as(HttpUriComposition::Path);
// throws InvalidArgumentException
~~~

The selected path would be interpreted as an authority if parsed independently. The intended raw tuple and reparsed tuple must agree, so composition rejects this reinterpretation. No component is silently rewritten or discarded. Returned raw values may contain sensitive data; do not log them without an appropriate redaction policy.

See [ADR 0001](adr/0001-separate-uri-components-from-path-policies.md) and [ADR 0002](adr/0002-separate-component-selection-from-url-composition.md).
