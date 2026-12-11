# UriPath

UriPath is an immutable raw RFC 3986 path component independent of its enclosing URI. Interpret input as raw path component text, not as a complete URI reference. The value preserves literal slashes, dot segments, percent spelling and empty/root distinctions. Validation uses PHP's native RFC 3986 parser in a temporary authority context and checks the exact raw path; the temporary URI is not retained or resolved.

~~~php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('/products/a%2Fb//');
$path->value();           // '/products/a%2Fb//'
$path->segments();        // ['products', 'a%2Fb', '', '']
$path->decodedSegments(); // ['products', 'a/b', '', '']
~~~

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

## Component versus completed URI

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

$uri = HttpUri::parse('https://example.com/products/a%2Fb');
$uri->path();              // '/products/a%2Fb' (string)
$uri->uriPath()->value();   // '/products/a%2Fb'

$uri->withPath(UriPath::parse('orders')->value())->value();
// 'https://example.com/orders'
~~~

HttpUri::uriPath() extracts the current completed path, not original pre-policy input. No URI policies are transferred. Existing string accessors, replacement and builder signatures remain unchanged; pass value() explicitly when inserting a UriPath. A valid standalone path may be invalid in a particular reference context: for example, '//orders' without authority or a rootless first segment containing a colon. HttpUri's existing checked construction and receiver policies govern insertion. Invalid raw paths or incompatible URI roles throw InvalidArgumentException.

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

HttpUri::parse('https://preview.example.com')->withPath($path->value())->value();
// 'https://preview.example.com/https://example.com/orders'
~~~

Inserting this standalone rootless path into a hostless HttpUri is rejected by checked construction; a host-bearing receiver with the default policies roots it as path data without changing the host.

## Serialization and security

UriPath serializes its version-1 raw scalar value and validates restoration without conversions. This is independent of the HttpUri serialization format. Use only trusted serialized input. Library-owned URI-bearing arguments are sensitive; returned raw/decoded data, dumps and serialization are not redacted. URI path syntax or lexical structure does not establish filesystem containment, safe destinations, route equivalence or authorization.

Path transformations, hierarchy and base operations are separate future increments.

See [ADR 0017](adr/0017-establish-uri-path-value-object.md) and [PathInspection.php](../examples/HttpUri/PathInspection.php).
