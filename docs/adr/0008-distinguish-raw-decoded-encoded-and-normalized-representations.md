# ADR 0008: Distinguish raw, decoded, encoded and normalized representations

- Status: Proposed (design principles; detailed API and technical verification pending)
- Date: 2026-12-06
- Related: [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md)

## Context

URI values are structured references. Encoded application data may contain characters that are also URI delimiters. Query strings may have different encoding conventions. Applications can also embed a complete URI as data in another URI or encode it for transport. These uses need different contracts; a generic encoding or formatting setting would conflate them.

## Proposed principles

Distinguish the current raw component spelling, its decoded data, component-aware encoding of new data, normalized URI representation and external transport encoding. Preserve raw values and component presence by default. A decoded string is not necessarily a syntactically valid URI component in the same structural position. Do not treat percent encoding as encryption, authentication, sanitization or security validation.

| Operation | Example | Meaning |
| --- | --- | --- |
| Raw path access | /products/a%2Fb | preserve encoded spelling and segment boundary |
| Decoded segment access | a/b | data in one segment, not two |
| Encode segment data | a/b -> a%2Fb | insert data without creating a delimiter |
| Normalize encoded spelling | %2f -> %2F | retain encoded slash; normalize hex spelling |
| Normalize unreserved data | %7e -> ~ | explicit standards-based normalization |
| Encode a complete URI as data | https://example.com -> https%3A%2F%2Fexample.com | external data encoding, not structural URI conversion |

Use native PHP encoding and URI facilities when their contracts suffice. The library's value is preserving structural roles and the distinctions among representations. Do not introduce a competing general encoder or parser without demonstrated need.

## Path and component encoding

Component-aware encoding should distinguish raw URI syntax from unencoded input data. A candidate UriPath operation appendSegment() can accept data for one segment; appending a raw multi-segment path has a different meaning. Explicit raw and decoded accessors or constructors may be needed. Names and accepted input types are not decided.

~~~php
// Illustrative candidate, not a final API.
$path = UriPath::parse('/products');
$path->appendSegment('a/b')->value(); // '/products/a%2Fb'
~~~

Define handling of percent signs, invalid escapes, UTF-8 or arbitrary bytes, reserved characters, empty segments, encoded dots and already encoded input. Avoid double encoding or decoding delimiter octets into new structural separators. Do not confuse a dot-segment operation on literal raw segments with percent normalization. For a deliberately unencoded segment containing '.' or '..', evaluate its interaction with reference resolution rather than assuming escaping guarantees inert data in every consumer.

Percent-triplet hex case and letter case of the component text are separate concerns. SchemeAndHostCase::LowerCase (ADR 0005) should not imply lowercasing encoded data or a global percent-case policy. RFC 3986 case normalization recommends uppercase triplet hex digits and lowercase scheme/host. A future percent-triplet convention is a candidate only; explicit normalize() is distinct. Verify native behavior and raw fidelity for registered names, IP literals, percent triplets and applicable host grammar. IDNA/Punycode conversion belongs to a future UriHost contract, with explicit Unicode/ASCII representations and validation; do not silently equate URI and IRI parsing.

## Query interpretation and generation

A raw RFC 3986 query is not inherently a form-encoded key/value map. A possible UriQuery model preserves ordered pairs where that interpretation is chosen, duplicate keys, valueless versus empty entries, raw spelling, and absent versus empty query at the URI boundary.

Query encoding is a candidate persistent policy for a query value, not necessarily an HttpUri policy:

~~~php
enum QueryEncoding {
    case Rfc3986;
    case FormUrlEncoded;
}
~~~

Under a percent-encoding convention for query parameter data, a space can be %20; application/x-www-form-urlencoded uses + for a space. A literal plus needs explicit treatment (e.g. %2B in encoded parameter data). A raw + in an RFC query is not universally a space. Do not guess the interpretation from its presence. Separate interpretation of existing raw data from how newly generated values are encoded, and specify whether an explicit policy change re-encodes existing entries or only affects subsequent writes.

A candidate QueryArrayFormat offers Indexed, Brackets, Repeated and CommaSeparated patterns (e.g. ids[0]=10, ids[]=10, repeated ids=10 fields or ids=10,20 before encoding). These are application conventions, not universal URI array syntax. Define escaping, delimiter ambiguity, order, duplicate names, empty arrays, nested values, and round-trip limitations before supporting each pattern. Query ordering, duplicate-key operations, null handling, and boolean spelling are further candidates. No implicit sorting, deduplication or loss of raw information is adopted.

## Transport encodings

Base64, Base64url and Base62 encode data, not URI structure. Standard Base64 includes + and /; RFC 4648 Base64url replaces them with - and _. Padding is a separate convention and may be omitted only under an appropriate enclosing contract. Base62 has multiple conventions; do not assume a universal mapping. None protects confidentiality or integrity.

A URI can be encoded as a complete data value for a cursor, redirect parameter or integration payload. Base64url is a plausible convenience function, but standard PHP functions and available extensions may already suffice. A future explicit conversion returning a string or a factory decoding and parsing that string can be evaluated separately. Do not persist a Base64/Base64url/Base62 setting on HttpUri or replace its structural URI representation with transport text. No dedicated codec, extension dependency or new public API is committed to.

## Alternatives and verification

A single UriEncoding enum for all of the above would obscure the distinction between structure-preserving component encoding, data interpretation, normalization and transport encoding. Prefer separate contracts and introduce only those supported by concrete use cases.

Before implementation, verify native raw/normalized getters, percent triplets, encoded reserved and unreserved data, Unicode and invalid input, encoded slash and dot segments, literal plus in queries, duplicates and empty/absent distinctions. Exercise component round trips and structural validation after explicit transformations. Keep sensitive URI data out of diagnostic text and honor existing argument-redaction boundaries. Transport encodings are not a substitute for validation after decoding. All APIs and examples here remain proposals; no code, dependency or runtime verification is introduced.

## References

- [RFC 3986, sections 2, 3 and 6.2.2](https://www.rfc-editor.org/rfc/rfc3986.html)
- [RFC 4648, sections 3–5](https://www.rfc-editor.org/rfc/rfc4648.html)
- [WHATWG URL Standard: application/x-www-form-urlencoded](https://url.spec.whatwg.org/#application/x-www-form-urlencoded)

## Follow-up: UriPath foundation (2026-12-11)

[ADR 0017](0017-establish-uri-path-value-object.md) adopts the standalone raw path value, path-form predicates, raw and decoded segment inspection and HttpUri::uriPath(). Path transformations, hierarchy, base operations and component-object input types remain separate proposals.

## Follow-up: path joining and segment data (2026-12-11)

[ADR 0018](0018-explicit-path-joining-and-segment-encoding.md) proposes the first UriPath transformation increment: raw path joining and explicit encoding of nonempty segment data. Slash and form transformations, hierarchy and base operations remain separate decisions.
