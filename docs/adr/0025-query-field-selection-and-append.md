# ADR 0025: Query field selection and append

- Status: Accepted (initial transformation contract; implementation under independent review)
- Date: 2026-12-18
- Related: [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md), [ADR 0009](0009-structural-path-relationships-and-query-transformation.md), [ADR 0023](0023-establish-uri-query-value-object.md), [ADR 0024](0024-explicit-query-key-lookup.md), [ADR 0018](0018-explicit-path-joining-and-segment-encoding.md)

## Context

Applications may remove pagination or control parameters, retain selected search filters, or add parameters while preserving unrelated raw query fields. The ordered interpretation adopted in ADR 0023 retains empty fields and valueless entries. A field transformation must preserve those fields, not merely produce a string with similar application-level meaning.

## Decision: select by key

Add immutable only(array $keys, QueryKeyMatching $matching = QueryKeyMatching::Raw) and except(array $keys, QueryKeyMatching $matching = QueryKeyMatching::Raw). Selector values must be strings; array indexes are ignored. Non-string selectors are rejected even on empty queries. Empty strings, arbitrary comparison bytes, repeated selectors and empty selector arrays are valid.

Use exact raw key comparison by default. QueryKeyMatching::Decoded explicitly compares percent-decoded keys against already decoded selector strings, following ADR 0024. Decode stored keys once for comparison, without form interpretation, case folding or decoding selector arguments. The matching choice applies only to that operation; it is not retained in the value or serialization. The result always contains the original raw fields. Unlike the decoded lookup view, decoded matching does not imply decoded output.

Retain all occurrences that match (only) or all occurrences that do not match (except). Preserve receiver order, original percent spelling, empty fields and missing versus present equals signs. Selector order and duplicate selectors do not alter occurrence count or order. An empty selector array selects no fields in only() and omits no fields in except(); a missing key follows the same membership rule. No key is implicitly generated.

~~~php
use Notonza\PhpUriEx\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('a=1&%61=%2F&flag');

$query->only(['a'])->value();                             // 'a=1'
$query->only(['a'], QueryKeyMatching::Decoded)->value();  // 'a=1&%61=%2F'
$query->except(['a'], QueryKeyMatching::Decoded)->value();// 'flag'
~~~

## Decision: append one field

append(string $key, ?string $value = null) accepts one raw key and nullable raw value, not a whole query or an associative map. Reject raw literal ampersand in either operand and raw literal equals in the key: these would create structural fields or move data across the key/value boundary. Literal equals in a present value is allowed. Other invalid raw syntax is rejected by the existing native-backed validation. Null produces a valueless field; an empty string produces a field with an equals sign. Appending does not replace or deduplicate previous fields.

appendData(string $key, ?string $value = null) accepts unencoded key/value byte data and applies rawurlencode() once to the key and each present value before raw append. A literal percent is data; no automatic detection of already encoded strings is adopted. Null remains valueless. This is not form encoding or typed data generation.

~~~php
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('tag=php&');

$query->append('tag', 'uri')->value();      // 'tag=php&&tag=uri'
$query->append('q', 'a%2Fb')->value();      // 'tag=php&&q=a%2Fb'
$query->appendData('q', 'a/b')->value();    // 'tag=php&&q=a%2Fb'
$query->appendData('q', 'a%2Fb')->value();  // 'tag=php&&q=a%252Fb'
~~~

Exact field concatenation differs from UriPath junction sharing (ADR 0018). An existing trailing ampersand represents a trailing empty field and must not be consumed as the new field's separator. Empty raw query has zero fields; append to it adds one field without a leading separator.

## Representability and reconstruction

Serialize retained or appended raw fields with their original equals presence and one literal ampersand between fields. Zero fields produce the empty raw query. Two empty valueless fields produce '&'. A single empty valueless field would produce the empty raw string, which ADR 0023 interprets as zero fields. Reject this unrepresentable result with InvalidArgumentException rather than silently losing the field or synthesizing another. This applies both to selection and to appending an empty valueless field to the empty query. An empty key with an explicit value or an empty valueless field alongside other fields is representable.

| Operation | Result |
| --- | --- |
| only(['missing']) on a | empty query (zero fields) |
| only(['']) on a& | InvalidArgumentException |
| except(['a']) on a& | InvalidArgumentException |
| only(['']) on a&& | & |
| append('', null) on a | a& |
| append('', '') on empty query | = |
| append('', null) on empty query | InvalidArgumentException |

Validate a changed reconstructed raw string through the existing parse() boundary. An operation with no raw change may return the receiver. The source remains immutable, including on failure. No query component is implicitly removed from an HttpUri; inserting an empty transformed value via withQuery() retains the query delimiter, while removing it still requires null.

## Alternatives and consequences

- Silently discarding or duplicating a singleton empty field would violate the retained-field contract. No new stored structure is introduced to represent it.
- A persistent decoding mode conflates matching with the value. A transient enum communicates the selection criterion without affecting exact equality or serialization.
- An associative map, implicit decoding or form parsing would lose raw data or infer semantics that the query does not establish.
- A single append accepting unspecified raw or unencoded input is ambiguous. Separate raw append and explicit byte-data encoding; leave typed generation, batch append, set/merge, predicate selection and conflict policies for later decisions.

No existing UriQuery, UriPath or HttpUri API or serialization contract changes. Transformed queries may not preserve signatures or other consumer-specific semantics; callers remain responsible for application interpretation and security.
