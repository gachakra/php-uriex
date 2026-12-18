# UriQuery

UriQuery is an immutable raw RFC 3986 query component independent of its enclosing URI. It stores the exact raw string, without the URI-level query delimiter. Validation uses PHP's native RFC 3986 parser in a temporary query context and checks that the raw query is preserved and no fragment is introduced. The temporary URI is not retained.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('tag=php&tag=uri&flag&empty=&q=a%2Fb+c');
$query->value(); // 'tag=php&tag=uri&flag&empty=&q=a%2Fb+c'
$query->pairs();
// [
//     ['key' => 'tag',   'value' => 'php'],
//     ['key' => 'tag',   'value' => 'uri'],
//     ['key' => 'flag',  'value' => null],
//     ['key' => 'empty', 'value' => ''],
//     ['key' => 'q',     'value' => 'a%2Fb+c'],
// ]
~~~

## Raw syntax and field inspection

RFC 3986 does not require queries to contain key/value pairs. UriQuery provides an explicit inspection convention: split at literal ampersands, then split each field at its first literal equals sign. The result is a zero-based list of named arrays of shape `array{key: string, value: ?string}`. Preserve spelling, order, duplicate keys (including numeric-looking keys), and empty fields.

| Raw query | pairs() |
| --- | --- |
| empty string | `[]` |
| `flag` | `[['key' => 'flag', 'value' => null]]` |
| `flag=` | `[['key' => 'flag', 'value' => '']]` |
| `flag=0` | `[['key' => 'flag', 'value' => '0']]` |
| `=value` | `[['key' => '', 'value' => 'value']]` |
| `&` | `[['key' => '', 'value' => null], ['key' => '', 'value' => null]]` |
| `a&` | `[['key' => 'a', 'value' => null], ['key' => '', 'value' => null]]` |
| `a=b=c` | `[['key' => 'a', 'value' => 'b=c']]` |

Null indicates the absence of a literal equals sign, not a typed null value; the string `null` is ordinary text. The empty raw query has no pairs. A literal question mark is valid query data: UriQuery::parse('?key')->value() returns '?key', not 'key'. URI-shaped text is interpreted as raw query data, not as a complete URI. For extraction from a URI, use HttpUri::parse()->uriQuery().

Invalid raw input such as a literal fragment delimiter, a space, an incomplete percent escape or an unescaped bracket throws InvalidArgumentException. Use already encoded raw component text.

## Decoded inspection

decodedPairs() percent-decodes each key and each present value independently using rawurldecode(). Literal plus remains plus, decoded delimiters remain field data, and decoding occurs exactly once. Results may contain arbitrary bytes, including NUL or non-UTF-8 data. This is not HTML form decoding, PHP array notation or scalar type inference.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('ids%5B%5D=10&q=a%2Fb+c&flag');

$query->decodedPairs();
// [
//     ['key' => 'ids[]', 'value' => '10'],
//     ['key' => 'q',     'value' => 'a/b+c'],
//     ['key' => 'flag',  'value' => null],
// ]

UriQuery::parse('a=1&%61=2')->decodedPairs();
// [['key' => 'a', 'value' => '1'], ['key' => 'a', 'value' => '2']]
~~~

Both views leave the original raw string unchanged. Rejoining the raw inspected fields with ampersands and their original equals-sign presence reconstructs the exact raw query. This does not define a factory accepting arbitrary lists: a singleton empty valueless field would join to the empty raw string, which has no pairs under the current rule. Reconstruction and matching contracts for future selection and generation remain open.

## Component versus completed URI

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriQuery;

HttpUri::parse('/orders')->uriQuery();              // null
HttpUri::parse('/orders?')->uriQuery()?->value();   // ''
HttpUri::parse('/orders?')->uriQuery()?->isEmpty(); // true

$uri = HttpUri::parse('/orders?tag=php&flag#top');

$uri->query();             // 'tag=php&flag'
$uri->uriQuery()?->value(); // 'tag=php&flag'
$uri->withQuery(UriQuery::parse('flag=')->value())->value();
// '/orders?flag=#top'
~~~

HttpUri::uriQuery() extracts the current raw query. An absent query is null; a present empty query is an empty UriQuery. Existing string accessors, replacement and builder signatures are unchanged. Pass value() explicitly when inserting a query; use null in the existing scalar setter to remove the query component.

## Equality, serialization and security

equals() compares the exact raw strings, not decoded maps or normalized equivalents. For example, 'flag' differs from 'flag=' and 'q=%2f' differs from 'q=%2F'. isEmpty() tests the empty raw string.

String conversion and version-1 scalar serialization preserve the exact raw value. Restoration validates it without normalization. Use only trusted serialized input. Returned raw and decoded strings, object dumps and serialized values can expose sensitive query data and are not redacted. Syntax validation and inspection do not establish safe destinations, resource identity or authorization.

See [ADR 0023](adr/0023-establish-uri-query-value-object.md) and [QueryInspection.php](../examples/HttpUri/QueryInspection.php).
