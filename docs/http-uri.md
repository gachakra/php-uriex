# HttpUri contracts

`HttpUri` is an immutable completed HTTP(S) URI or URI reference backed by PHP's native RFC 3986 implementation. `HttpUri::parse(string $value, HttpUriPolicy ...$policies)` does not resolve or normalize a reference implicitly. Default policies preserve spelling. An explicitly supplied maintained policy can change the current value; the object does not retain a history of pre-policy inputs.

## Raw values and presence

Textual accessors return raw components without structural delimiters. Optional fields return null when absent. An explicitly empty userinfo, query, fragment or port field is distinct from absence. The path always returns a string, including an empty string. `rawPort()` preserves spelling, `port()` returns an explicit numeric port or null for absent/empty port, and `effectivePort()` supplies the HTTP(S) default only with an explicit scheme when no numeric port is supplied. Zero is a numeric port, not absence.

`value()` and string conversion render the current raw reference, including the retained delimiters. Optional slash representation arguments affect only the returned string. See [representation](http-uri-representation.md).

The factory rejects malformed references, non-HTTP(S) schemes and empty hosts in authorities with InvalidArgumentException. It supports relative paths, network-path references, query-only and fragment-only references and the empty reference. It is not a validator of network ports, destinations, redirects or HTTP request suitability.

For structural path inspection, [uriPath()](uri-path.md) returns an independent UriPath of the current raw path. The scalar path() contract is unchanged.

For ordered query inspection, [uriQuery()](uri-query.md) returns an independent UriQuery of the current raw query, or null if the query is absent. A present empty query returns an empty UriQuery. The scalar query() contract is unchanged. withPath(), withQuery() and the corresponding builder setters also accept their respective component value objects; see [replacement](http-uri-replacement.md) and [builder](http-uri-builder.md).

## Equality and serialization

See [component selection and scoped comparison](http-uri-components.md) and [behavioral policies](http-uri-policies.md) for exact equality and serialization contracts. See [comparison conditions](http-uri-comparison.md) for explicit trailing-slash-insensitive comparison. The current writer uses schema version 2. Version 1 retains its serialized policies and supplies the historical `RepeatedPathSlashes::Preserve` setting. Legacy raw-only payloads use fixed historical defaults. Restoration validates rather than repairs a completed value. The package version is independent of the serialization schema. Native acceptance can differ between PHP patch versions.

## Userinfo and sensitive data

Userinfo is preserved as a URI component, not interpreted as authentication credentials. Its presence does not imply HTTP request suitability. [RFC 9110 §4.2.4](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.4) prohibits generating userinfo in HTTP message target URIs or field values and recommends treating untrusted HTTP(S) references with userinfo as errors.

Raw getters, value(), string conversion, object dumps and serialized data can expose sensitive values, including query data. Apply application-specific redaction before logging or exposing such information. Library-owned argument redaction and sanitized diagnostics are not a substitute for caller-owned data handling. Never pass untrusted PHP data to unserialize().

URI syntax and structural validity do not establish safe destinations, resource identity, authorization or application routing equivalence. The caller owns those decisions.

See the [documentation index](README.md).
