# ADR 0028 — Construct components from raw structures

- Status: Accepted (initial raw structure contract)
- Date: 2026-12-20
- Related: ADR 0008, ADR 0017, ADR 0018, ADR 0022, ADR 0023, ADR 0025, ADR 0027

## Context

UriPath and UriQuery expose lossless structural observations over their canonical raw strings. Applications need to construct components from ordered segments and query pairs, as well as inspect existing components. A structural construction must not silently introduce, discard or reinterpret elements.

## Decision

Provide `UriPath::fromSegments(array $segments, bool $absolute = false)` and `UriQuery::fromPairs(array $pairs)` as raw factories. Both require zero-based lists. Validate array shape and element types without coercion and reuse the existing raw parse validation boundary.

Path segments are raw strings containing no literal slash. Join with a single slash between segments and add a leading slash only when absolute is true. Empty segments may express repeated or trailing slashes. An empty list with absolute false denotes the empty path; with absolute true it is unrepresentable because root has one empty segment. A list starting with an empty segment in non-rooted form is unrepresentable. Reject these cases rather than silently introducing a root or losing elements. Existing URI role validation remains separate.

Query pairs are named arrays with exactly a string key and string or null value. Null means no equals delimiter. Use the same raw field rendering, separator checks and singleton-empty-field boundary as append and selection. Literal ampersand or equals in a key and literal ampersand in a present value cannot encode an individual field without changing its structure. Duplicate keys, repeated empty fields, raw spelling and order are retained. An empty list produces the empty query; a singleton empty valueless field is unrepresentable.

The factory observations are exact: reconstructing from segments() and isAbsolute(), or from pairs(), reproduces the original raw component. The factories do not apply normalization, slash collapsing, decoding, data inference or encoding. URI-level validity and nullable query presence are the responsibility of the enclosing URI. Raw storage and serialization stay unchanged.

## Alternatives

- Infer rootedness from the first element or use a leading empty element as a marker: conflicts with the existing segment observation, which excludes the first structural slash.
- Treat unrepresentable lists as empty or rooted: loses structural information or changes the requested form.
- Accept associative arrays or arbitrary scalar data: obscures duplicates, value presence and encoding; belongs to separate generation conventions.
- Automatically encode input data: prevents exact reconstruction of raw spelling; an explicitly named data-generation factory could be investigated separately.

## Consequences

Raw structural construction composes naturally with the existing component values and dedicated HttpUri setters. Consumers retain responsibility for producing raw component strings, for example by percent-encoding data before passing it. Positional editing, encoded data generation, and query merge/replacement remain independent decisions.
