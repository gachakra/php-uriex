# ADR 0023: Establish the UriQuery value object

- Status: Accepted (foundation contract)
- Date: 2026-12-18
- Related: [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md), [ADR 0017](0017-establish-uri-path-value-object.md)

## Context

RFC 3986 query syntax does not require key/value parameters. Applications nevertheless commonly interpret query data as ordered fields. Associative maps and form parsers can lose duplicates, spelling and the distinction between valueless and empty fields.

## Decision

UriQuery is a final readonly standalone raw query value. Native RFC 3986 parsing in a fixed query context validates exact raw spelling and rejects fragment leakage. The raw string is the sole stored value. No leading delimiter is stripped; a literal question mark is valid query data.

The explicit pairs() view splits nonempty raw queries at literal ampersands, then each field at its first literal equals sign. It returns a list of named arrays with string key and nullable string value. Null represents a missing equals sign, not a textual null. Preserve order, duplicates, empty fields and empty keys. An empty query yields an empty list; an ampersand alone yields two empty fields. Joining raw fields with their original equals presence reconstructs the raw query.

decodedPairs() percent-decodes each key and present value independently using rawurldecode(), preserving literal plus and arbitrary decoded bytes. It does not reinterpret decoded separators or infer PHP scalar types. Form encoding and alternate grammars are not adopted.

Exact equality compares raw strings. String conversion and versioned serialization preserve raw data and are not redacted. Restoration validates the raw value. HttpUri::uriQuery() returns null for absent query and a UriQuery for present query, including empty. Existing scalar accessors and setters remain unchanged.

## Alternatives and scope

A dedicated pair object may become useful when pair behavior warrants it; named arrays suffice for initial inspection. Associative maps lose duplicate names; parse_str() imposes form and PHP-specific conventions. A retained encoding policy is unnecessary for the explicit percent-decoded view. Lookup, selection, append, generation, form interpretation and object-valued setters remain separate decisions. No UriPath contract changes.
