# UriPath

UriPath is an immutable raw RFC 3986 path component independent of its enclosing URI. Interpret input as raw path component text, not as a complete URI reference. The value preserves literal slashes, dot segments, percent spelling and empty/root distinctions. Validation uses PHP's native RFC 3986 parser in a temporary authority context and checks the exact raw path; the temporary URI is not retained or resolved.

~~~php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('/products/a%2Fb//');
$path->value();           // '/products/a%2Fb//'
$path->segments();        // ['products', 'a%2Fb', '', '']
$path->decodedSegments(); // ['products', 'a/b', '', '']
~~~

## Construction-time slash collapse

By default parse() preserves every raw slash. An explicit RepeatedPathSlashes::Collapse choice collapses repeated literal slash runs before validating the resulting component. It does not remove dots, decode escapes or reinterpret the input as a complete URI reference.

~~~php
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\UriPath;

UriPath::parse('//a///b/')->value(); // '//a///b/'
$path = UriPath::parse('//a///b/', RepeatedPathSlashes::Collapse);
$path->value(); // '/a/b/'
$path->append('//c')->value(); // '/a/b//c'
~~~

The construction choice is not retained as a policy, and serialization still contains only the raw value and schema version. Invalid raw path syntax remains rejected; slash collapse cannot erase non-slash bytes or repair an interrupted percent triplet. URI role validation remains the responsibility of HttpUri. See [ADR 0020](adr/0020-collapse-path-slashes-before-component-validation.md).

## Path form and segments

| Raw path | segments() | Form |
| --- | --- | --- |
| empty string | [] | empty |
| / | [''] | rooted (root) |
| // | ['', ''] | rooted |
| orders | ['orders'] | rootless |
| /orders | ['orders'] | rooted |
| /orders/ | ['orders', ''] | rooted |
| /a//b | ['a', '', 'b'] | rooted |
| //a | ['', 'a'] | rooted |

isAbsolute() means a leading slash; isRelative() means a nonempty rootless path. Empty is neither in this path-form classification. isRoot() means exactly one slash. Leading and trailing slash predicates test literal slashes; both are true for root.

segments() omits only the first slash of a rooted path, and preserves all other empty segments. It returns a zero-based list of raw strings. Reconstruct the exact raw value by joining segments with '/' and prepending '/' only for rooted form. decodedSegments() decodes each segment separately using rawurldecode(), preserving literal plus and decoding percent escapes exactly once. Decoded data may contain slashes, delimiters, NUL or non-UTF-8 bytes; it is not necessarily valid raw URI syntax. Neither getter normalizes dots or percent spelling. equals() compares exact raw values, not decoded or normalized equivalents.

## Constructing from raw segments

`UriPath::fromSegments(array $segments, bool $absolute = false)` constructs an exact raw path from a zero-based list of already encoded segment strings. The flag controls the single leading slash, not URI resolution. Raw percent spelling, literal dots and trailing or repeated slashes represented by empty segments are retained. Literal slashes inside a supplied segment are rejected; use a percent-encoded slash if it is data. No encoding or slash collapse is performed.

~~~php
use Notonza\PhpUriEx\UriPath;

UriPath::fromSegments(['api', 'v2', 'users'])->value(); // 'api/v2/users'
UriPath::fromSegments(['api', 'a%2Fb', ''], absolute: true)->value(); // '/api/a%2Fb/'
UriPath::fromSegments([])->value(); // ''
UriPath::fromSegments([''], absolute: true)->value(); // '/'
UriPath::fromSegments(['', 'a'], absolute: true)->value(); // '//a'
~~~

A rooted zero-segment list is not representable: root has one empty segment. A non-rooted list starting with an empty segment is also not representable, because the result would instead be empty or rooted. Reject these cases, non-list arrays, non-string elements and invalid raw syntax rather than silently changing the requested structure. For every existing UriPath, `UriPath::fromSegments($path->segments(), $path->isAbsolute())` reconstructs its exact raw value. Data encoding and positional transformations remain separate decisions. See [ADR 0028](adr/0028-construct-components-from-raw-structures.md) and [PathTransformation.php](../examples/HttpUri/PathTransformation.php).

## Component versus completed URI

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

$uri = HttpUri::parse('https://example.com/products/a%2Fb');
$uri->path();              // '/products/a%2Fb' (string)
$uri->uriPath()->value();   // '/products/a%2Fb'

$uri->withPath(UriPath::parse('orders'))->value();
// 'https://example.com/orders'
~~~

HttpUri::uriPath() extracts the current completed path, not original pre-policy input. No URI policies are transferred. The scalar accessor remains unchanged. Pass a UriPath or a raw string to withPath() or HttpUriBuilder::path(); a UriPath contributes its current raw value. A valid standalone path may be invalid in a particular reference context: for example, '//orders' without authority or a rootless first segment containing a colon. HttpUri's existing checked construction and receiver policies govern insertion. Invalid raw paths or incompatible URI roles throw InvalidArgumentException.

URI-shaped text can itself be valid raw path data. UriPath::parse() does not extract a path from a URI or reject valid path characters merely because they resemble a scheme or authority. For extraction, use HttpUri::parse()->uriPath() instead.

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

$text = 'https://example.com/orders';

$path = UriPath::parse($text);
$path->value();      // 'https://example.com/orders'
$path->segments();   // ['https:', '', 'example.com', 'orders']
$path->isRelative(); // true

HttpUri::parse($text)->uriPath()->value();
// '/orders'

HttpUri::parse('https://preview.example.com')->withPath($path)->value();
// 'https://preview.example.com/https://example.com/orders'
~~~

Inserting this standalone rootless path into a hostless HttpUri is rejected by checked construction; a host-bearing receiver with the default policies roots it as path data without changing the host.

## Path joining and segment data

Use append() or prepend() to join raw path fragments (string or UriPath). Both operands are validated as raw paths; a rooted suffix does not replace the receiver. Empty raw paths are identities. For two nonempty operands, insert a slash if neither provides one at the junction, keep a single supplied junction slash, or share one slash if both supply one. All other characters are preserved. Append keeps the nonempty receiver's form; prepend preserves rooted form if either operand is rooted.

~~~php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('/shop/items');
$path->append('orders')->value(); // '/shop/items/orders'
$path->prepend('api')->value();   // '/api/shop/items'

UriPath::parse('/a//')->append('//b')->value(); // '/a///b'
UriPath::parse('/')->prepend('api')->value();  // '/api/'
~~~

Joining is a receiver-oriented transformation, not a symmetric binary operation. Appending a rooted suffix to a nonempty relative receiver does not introduce a root. Prepending a rootless prefix to a rooted receiver does not remove its rooted form; a rooted prefix can root a rootless receiver.

~~~php
use Notonza\PhpUriEx\UriPath;

UriPath::parse('a')->append('/b')->value(); // 'a/b'
UriPath::parse('/b')->prepend('a')->value(); // '/a/b'
~~~

These calls transform different receivers, even though the fragments occur in the same order. Joining can deliberately use a terminal slash as a junction delimiter. It is not exact concatenation of segment lists, slash normalization or RFC reference resolution. Dot segments and percent spelling are not normalized.

appendSegment() and prependSegment() accept one nonempty string of unencoded byte data and encode it once using rawurlencode(), then apply the same joining rules. An empty data string is rejected rather than treated as a missing raw path. Use raw path operands for already encoded text.

~~~php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('/products');
$path->append('a%2Fb')->value();        // '/products/a%2Fb'
$path->appendSegment('a/b')->value();   // '/products/a%2Fb'
$path->appendSegment('a%2Fb')->value(); // '/products/a%252Fb'
~~~

Literal dot and dot-dot data remain dot segments. Joining and encoding do not establish routing equivalence, containment or authorization. The existing HttpUri construction and maintained policies still govern insertion of the resulting value. See [ADR 0018](adr/0018-explicit-path-joining-and-segment-encoding.md) and [PathTransformation.php](../examples/HttpUri/PathTransformation.php).

## Explicit path form and slash transformations

The following methods return a new path value (or an unchanged immutable value) without applying any HttpUri policy.

| Method | Contract |
| --- | --- |
| toAbsolute() | Ensure a leading slash; empty becomes root |
| toRelative() | Remove all leading slashes; slash-only becomes empty |
| withTrailingSlash() | Ensure a trailing slash; empty becomes root |
| withoutTrailingSlash() | Remove trailing slashes, retaining root for slash-only paths |
| collapseSlashes() | Replace repeated literal slash runs with one slash |
| removeDotSegments() | Remove literal dot segments of a rooted path; empty is unchanged, nonempty rootless input is rejected |

~~~php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('../orders//');

$path->toAbsolute()->value(); // '/../orders//'
$path->toAbsolute()->removeDotSegments()->value(); // '/orders//'
$path->toAbsolute()->removeDotSegments()->withoutTrailingSlash()->value(); // '/orders'

UriPath::parse('//a///b/')->toRelative()->value(); // 'a///b/'
UriPath::parse('//a///b/')->collapseSlashes()->value(); // '/a/b/'
UriPath::parse('')->toAbsolute()->value(); // '/'
UriPath::parse('/')->toRelative()->value(); // ''
UriPath::parse('///')->withoutTrailingSlash()->value(); // '/'
~~~

Form conversion is not reference resolution and is not generally reversible. In particular, removing the leading run can discard empty segments and return a rootless first segment containing a colon. Trailing removal preserves rootedness, unlike transient optional-authority-path rendering. No method decodes percent escapes. Dot removal considers complete literal dot segments only and preserves other raw spelling and empty segments except where dot processing consumes them. Use an explicit form conversion or actual reference resolution for a rootless input rather than silently discarding leading parents.

### Explicit transformations and maintained policies

UriPath provides the transformation; HttpUri determines when a maintained policy applies. Existing conditional rooting and dot removal apply only to nonempty rootless paths supplied with a nonempty host. The policy's existing validation order is unchanged. Explicit transformations can be composed before checked insertion.

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('a//../b');
$path->toAbsolute()->removeDotSegments()->collapseSlashes()->value(); // '/a/b'
$path->toAbsolute()->collapseSlashes()->removeDotSegments()->value(); // '/b'

$uri = HttpUri::parse('https://example.com/old', WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    RepeatedPathSlashes::Collapse);

$uri->withPath($path)->value(); // 'https://example.com/a/b'
~~~

The order is deliberate; do not collapse empty segments before a dot operation that needs to interpret them. UriPath does not guarantee a valid enclosing URI or safe destination. See [ADR 0019](adr/0019-explicit-path-form-and-slash-transformations.md) and [PathForm.php](../examples/HttpUri/PathForm.php).

## Strict lexical path hierarchy

Use parent() to obtain the immediate parent as a UriPath, or null when no parent exists. isParentOf()/isChildOf() test direct edges; isAncestorOf()/isDescendantOf() test one or more edges. Predicates accept a UriPath or independently validated raw string, and no path is its own ancestor.

~~~php
use Notonza\PhpUriEx\UriPath;

$section = UriPath::parse('/products');
$path = UriPath::parse('/products/books/detail');

$section->isAncestorOf($path); // true
$section->isParentOf($path); // false
$path->isDescendantOf($section); // true
$path->parent()?->value(); // '/products/books'
$section->isAncestorOf('/products-old'); // false
~~~

Remove the last literal slash and following segment for the parent, retaining root if the boundary is the first slash. Empty, root and a single-segment relative path have no parent. Root is an ancestor of every other rooted path; the empty value has no relationships. Absolute and relative paths are separate hierarchies.

| Path | parent() raw value |
| --- | --- |
| empty | null |
| / | null |
| a | null |
| /a | / |
| /a/ | /a |
| /a//b | /a/ |
| //a | / |
| ///a | // |
| /a%2Fb | / |

Both '/a' and '//a' have root as their direct parent because '/' is the rooted boundary. Parent depth is not simply count(segments()). Trailing slashes are significant: '/a/' is a parent of '/a//b', not '/a/b'. Compare explicitly transformed values if a route requires trailing-slash tolerance. Raw case, percent spelling, encoded slashes and literal dots remain unchanged. '/a/../b' is lexically below '/a'; this does not establish containment, authorization, resolution or routing equivalence.

See [ADR 0021](adr/0021-strict-lexical-path-hierarchy.md) and [PathHierarchy.php](../examples/HttpUri/PathHierarchy.php).

## Serialization and security

UriPath serializes its version-1 raw scalar value and validates restoration without conversions. This is independent of the HttpUri serialization format. Use only trusted serialized input. Library-owned URI-bearing arguments are sensitive; returned raw/decoded data, dumps and serialization are not redacted. URI path syntax or lexical structure does not establish filesystem containment, safe destinations, route equivalence or authorization.

Empty-segment insertion and base operations are separate future increments.

See [ADR 0017](adr/0017-establish-uri-path-value-object.md) and [PathInspection.php](../examples/HttpUri/PathInspection.php).
