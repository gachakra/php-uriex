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

Both views leave the original raw string unchanged. Rejoining the raw inspected fields with ampersands and their original equals-sign presence reconstructs the exact raw query. A singleton empty valueless field would join to the empty raw string, which has no pairs under the current rule. Construction from pairs, selection and append reject this unrepresentable result.

## Constructing from raw pairs

`UriQuery::fromPairs(array $pairs)` accepts a zero-based ordered list of named arrays with exactly two entries, `key: string` and `value: string|null`. Array member order within a pair is immaterial. It preserves occurrence order, duplicate keys, null versus empty values, raw spelling and representable empty fields. It does not infer data types, encode inputs or handle associative query maps.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::fromPairs([
    ['key' => 'tag',   'value' => 'php'],
    ['key' => 'tag',   'value' => 'uri'],
    ['key' => 'flag',  'value' => null],
    ['key' => 'empty', 'value' => ''],
    ['key' => 'q',     'value' => 'a%2Fb+c'],
]);
$query->value(); // 'tag=php&tag=uri&flag&empty=&q=a%2Fb+c'
UriQuery::fromPairs([])->value(); // ''
~~~

A key containing a literal ampersand or equals sign, or a value containing a literal ampersand, would introduce unrequested field structure and is rejected. Other raw syntax is validated as usual. A single empty-name valueless field is unrepresentable, but two such fields produce '&', and an empty name with an empty value produces '='. Non-list input, missing or extra pair members and non-string/non-null data are rejected rather than coerced. For every existing UriQuery, `UriQuery::fromPairs($query->pairs())` reconstructs its exact raw value. See [ADR 0028](adr/0028-construct-components-from-raw-structures.md) and [QueryTransformation.php](../examples/HttpUri/QueryTransformation.php).

## Key presence and value lookup

Use values() for exact raw key lookup and decodedValues() for exact decoded key lookup. Both return zero-based lists of all matching values, in original occurrence order. Their corresponding predicates, hasKey() and hasDecodedKey(), test whether at least one field matches.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('tag=php&tag=uri&flag&empty=&a=1&%61=%2F');

$query->values('tag');            // ['php', 'uri']
$query->values('flag');           // [null]
$query->values('empty');          // ['']
$query->values('missing');        // []
$query->hasKey('flag');           // true
$query->hasKey('missing');        // false

$query->values('a');              // ['1']
$query->values('%61');            // ['%2F']
$query->decodedValues('a');       // ['1', '/']
$query->hasDecodedKey('a');       // true
$query->hasDecodedKey('%61');     // false
~~~

A missing key returns an empty list, not null. Null inside a nonempty list is a matching valueless field; an empty string is a matching value. No occurrence is silently chosen, deduplicated or coerced to another type. A query without fields has no keys, while a real empty-name field can be found using the empty string as the key.

The supplied key is already in the desired representation. Match exact bytes, without case folding, percent-escape normalization, coercion or form semantics. The decoded view decodes the stored fields once, not the lookup argument; it may match several distinct raw names, and literal plus stays plus. A lookup argument is comparison data, not a new raw component to validate or insert. Unmatched keys return [] or false, including keys that could not occur in a valid raw query. Lookups neither modify the query nor reconstruct it as another query. They do not determine how other consumers interpret duplicate keys.

See [ADR 0024](adr/0024-explicit-query-key-lookup.md).

## Key selection and field append

only() retains every field whose key matches any supplied selector; except() omits every such field. Both take an array of string selectors (array indexes are ignored), with optional QueryKeyMatching::Raw or QueryKeyMatching::Decoded. Raw matching is the default. A decoded match compares the stored key decoded once to the supplied already decoded selector, while the resulting fields always retain their exact raw spelling.

~~~php
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('a=1&%61=%2F&flag');

$query->only(['a'])->value();                             // 'a=1'
$query->only(['a'], QueryKeyMatching::Decoded)->value();  // 'a=1&%61=%2F'
$query->except(['a'], QueryKeyMatching::Decoded)->value();// 'flag'
~~~

Retain receiver order, duplicates, empty fields and equals presence. Duplicate or reordered selectors never duplicate or reorder fields. only([]) returns the empty query; except([]) retains the query. Non-string selector values throw InvalidArgumentException. Matching does not validate the selector as raw syntax or reinterpret plus as space.

append() takes one raw key and nullable raw value. Literal ampersand in either operand or literal equals in the key would introduce structure, so those inputs are rejected. Literal equals in a value is valid; all raw fields must satisfy the existing native-backed query validation. appendData() accepts unencoded byte strings, encoding the key and each present value once with rawurlencode(). The default null value appends a valueless field; an empty string appends an equals sign.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('tag=php&');

$query->append('tag', 'uri')->value();      // 'tag=php&&tag=uri'
$query->append('flag')->value();            // 'tag=php&&flag'
$query->append('empty', '')->value();       // 'tag=php&&empty='
$query->append('q', 'a%2Fb')->value();      // 'tag=php&&q=a%2Fb'
$query->appendData('q', 'a/b')->value();    // 'tag=php&&q=a%2Fb'
$query->appendData('q', 'a%2Fb')->value();  // 'tag=php&&q=a%252Fb'
~~~

Append never replaces an existing field or consumes an existing trailing empty field. An empty query has zero fields; one appended field therefore has no leading ampersand. Selecting zero fields returns the empty query. Selecting a single empty valueless field, for example only(['']) on 'a&', throws InvalidArgumentException because the empty raw string represents zero fields. Appending an empty valueless field to the empty query also throws; an empty valueless field alongside other fields is valid, as is an empty key with a present value. Neither transformation silently loses or creates a field to repair an unrepresentable result.

~~~php
use Notonza\PhpUriEx\HttpUri;

$uri   = HttpUri::parse('/products?tag=php&page=2&tag=uri#top');
$query = $uri->uriQuery();
assert($query !== null);

$updated = $query->except(['page'])->append('format', 'json');
$uri->withQuery($updated)->value();
// '/products?tag=php&tag=uri&format=json#top'

$uri->withQuery($query->only([]))->value();
// '/products?#top'
~~~

The source object is unchanged, and removing every field is not the same as removing the URI query component. See [ADR 0025](adr/0025-query-field-selection-and-append.md) and [QueryTransformation.php](../examples/HttpUri/QueryTransformation.php).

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
$uri->withQuery(UriQuery::parse('flag='))->value();
// '/orders?flag=#top'
~~~

HttpUri::uriQuery() extracts the current raw query. An absent query is null; a present empty query is an empty UriQuery. The scalar accessor remains unchanged. Pass a UriQuery or raw string to withQuery() or HttpUriBuilder::query(); a UriQuery contributes its current raw value. Use null to remove the query component, not an empty UriQuery.

## Equality, serialization and security

equals() compares the exact raw strings, not decoded maps or normalized equivalents. For example, 'flag' differs from 'flag=' and 'q=%2f' differs from 'q=%2F'. isEmpty() tests the empty raw string.

String conversion and version-1 scalar serialization preserve the exact raw value. Restoration validates it without normalization. Use only trusted serialized input. Returned raw and decoded strings, object dumps and serialized values can expose sensitive query data and are not redacted. Syntax validation and inspection do not establish safe destinations, resource identity or authorization.

See [ADR 0023](adr/0023-establish-uri-query-value-object.md) and [QueryInspection.php](../examples/HttpUri/QueryInspection.php).
