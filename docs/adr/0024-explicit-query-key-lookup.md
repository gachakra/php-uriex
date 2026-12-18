# ADR 0024: Explicit query key lookup

- Status: Accepted (initial lookup contract)
- Date: 2026-12-18
- Related: [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md), [ADR 0009](0009-structural-path-relationships-and-query-transformation.md), [ADR 0023](0023-establish-uri-query-value-object.md)

## Context

Consumers reading pagination, search filters or flag fields need key presence and value lookup without converting an ordered query into a PHP associative map or changing its raw spelling. A nullable single value cannot distinguish an absent key from an existing valueless field. Arbitrarily choosing the first or last occurrence also hides duplicates.

## Decision

Expose two explicit inspection views for key lookup on UriQuery. They reuse the interpretations established in ADR 0023 rather than adding a new grammar or retained matching policy.

| Method | Key comparison | Result |
| --- | --- | --- |
| values(string $key) | Exact raw key | Ordered list of raw nullable values |
| decodedValues(string $key) | Exact percent-decoded key | Ordered list of percent-decoded nullable values |
| hasKey(string $key) | Exact raw key | Whether at least one field matches |
| hasDecodedKey(string $key) | Exact percent-decoded key | Whether at least one field matches |

Keys are compared byte-for-byte with strict string equality. The argument is already in the requested representation, is not decoded or encoded, and is not required to be a valid raw query key: lookup only compares it with the selected inspection view. Case, raw percent-triplet spelling, whitespace and numeric-looking strings are not normalized. Decoded keys may contain arbitrary bytes; literal plus is not a space. Distinct raw keys can match the same decoded key.

Value lists use `list<?string>`. Preserve every matching occurrence in query order, including duplicates and null for missing equals signs. An absent key returns []; a valueless field returns [null]; an empty value returns ['']. Textual zero and null remain strings. Presence is the non-emptiness of the corresponding value list, not the truthiness of its contents. An empty query has no matching keys, whereas an actual empty-name field can match the empty string.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('a=1&%61=%2F&a&flag&empty=');

$query->values('a');        // ['1', null]
$query->decodedValues('a'); // ['1', '/', null]
$query->values('flag');     // [null]
$query->values('empty');    // ['']
$query->values('missing');  // []
~~~

Lookup does not construct a new UriQuery, change the raw string, affect equality or serialization, or affect HttpUri presence semantics. A missing URI-level query still returns null from HttpUri::uriQuery().

## Alternatives and scope

- An associative map loses raw key spelling or repeated occurrences; do not create one implicitly.
- A nullable single-value accessor is insufficient to distinguish a missing key from a valueless field. A first/last/unique accessor or a result object may be considered separately when a use case establishes its occurrence and absence contract.
- A boolean decode argument or retained matching policy is unnecessary for these two explicit views. Independent combinations of matching and output representation are not adopted; callers needing them may inspect pairs() directly.
- Reuse the existing pair views and strict matching logic, without a new dependency, stored index or caching policy. Presence is derived from the same lookup contract.

Selection, append, replacement, generation, form decoding and reconstruction of an unrepresentable singleton empty valueless field remain separate concerns. No change to UriPath, HttpUri setters, existing UriQuery signatures or serialization format is adopted.

Lookup is not authorization or an assurance that another query consumer uses the same grammar or duplicate handling. Values and keys may be sensitive; returned data is not redacted.
