# ADR 0003: Structural representation of URI values

- Status: Proposed (technical verification pending)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md)

## Context

UriEx is an application-oriented URI library: One URI, multiple compositions. Its purpose is to preserve meaningful reference information while allowing applications to select, compose, replace and transform it. It builds on native PHP URI support rather than replacing the standard parser.

At the time of this record, HttpUri is a final readonly Stringable object composing a native Uri\Rfc3986\Uri with a separate original input string. parse() supports HTTP(S) and relative references in an HTTP context, rejects malformed input and empty hosts for authority-bearing references, and value() returns the original input. Scalar accessors expose raw components except port(), which exposes an explicit numeric value. Serialization currently stores the original reference and reparses it. This is implemented behavior, not the proposed behavior below.

Keeping the complete input string is useful for exact round trips, but structural transformations require reconstruction anyway. A new value may be constructed from components rather than a single caller-supplied string. Storing format options or a second original input on every transformed object risks introducing ambiguity about which representation is authoritative.

## Proposed decision

Treat the completed immutable HttpUri as a structure with one authoritative current set of components, not a raw input plus mutable rendering preferences. Preserve raw component spelling and meaningful presence information wherever the chosen construction policy does not explicitly change them. The current structure, rather than an independent historical input string, should determine value() and __toString().

A possible internal representation has scheme, userinfo, host, raw port, path, query and fragment. Optional components distinguish null from an empty string. Path is always present, including the empty string. Delimiters follow from structural presence, not truthiness. The native URI remains the parsing, validation and normalization substrate.

~~~php
/** @internal */
final readonly class RawComponents {

    public function __construct(
        public ?string $scheme,
        public ?string $userInfo,
        public ?string $host,
        public ?string $port,
        public string  $path,
        public ?string $query,
        public ?string $fragment,
    ) {}
}
~~~

This is an illustrative data shape, not a required extra class. Native Uri plus minimal supplementary raw state may be sufficient. If native raw getters and rendering can retain all required distinctions, avoid redundant storage. If supplemental fields are needed, define one construction path that keeps them consistent with native state. Do not allow two independently mutable sources of truth.

The no-argument value() should render the current structure. Exact input replay remains possible for lossless construction; it is not a blanket guarantee when the caller requests a construction policy or transformation that changes the structure (e.g. root-based path shorthand, if adopted). Do not conflate current raw spelling with original historical input. A separate rawValue() is unnecessary unless a concrete distinct contract emerges. Do not introduce implicit formatting or normalization into value().

### Raw port and presence

Keep port(): ?int as the explicit numeric port, null if omitted or empty. Introduce rawPort(): ?string and effectivePort(): ?int as design commitments; their implementation is pending.

| Input | rawPort() | port() | effectivePort() |
| --- | --- | --- | --- |
| https://example.com | null | null | 443 |
| https://example.com: | '' | null | 443 |
| HTTPS://example.com:00443 | '00443' | 443 | 443 |
| https://example.com:8443 | '8443' | 8443 | 8443 |
| https://example.com:0 | '0' | 0 | 0 |
| http://example.com | null | null | 80 |
| //example.com:8443 | '8443' | 8443 | 8443 |
| //example.com | null | null | null |

The effective port depends on scheme and explicit numeric port, never on truthiness or a guessed scheme. Raw selection retains the raw spelling and does not supply a default. Port range and network suitability remain separate from the syntactic representation and must be assessed against native behavior and the supported HTTP model.

### Reconstruction, invariants and security

Render delimiters only when structurally applicable: scheme colon, authority prefix, userinfo separator, port colon, query and fragment delimiters. Preserve explicit empty optional fields. Reconstruction must validate that the resulting URI retains intended roles, values and presence, not merely that its string parses. Do not use unvalidated string concatenation or a general-purpose URL regex as a substitute for native parsing. A path beginning with // after dropping authority, a first-segment colon in a rootless path, or delimiter characters introduced by replacement need particular care.

All construction, transformations, builders and deserialization must preserve the established HTTP(S) scheme/host invariants and existing security protections. Preserve raw NUL rejection before native parsing, sensitive argument redaction in library-owned frames, and sanitized errors; do not catch unrelated failures or claim to redact caller-owned frames. Encoded data is not a literal NUL. Parsing and normalization do not authorize network access or establish SSRF safety. Serialization may contain secrets; it is not redacted. Do not expose real credentials or diagnostic input in examples or tests.

Changing the serialized representation or parse/value contract is a compatibility decision, not an incidental internal refactor. Existing serialized rootless references must not silently become rooted because deserialization passes through a new convenience default. Decide the wire contract and migration explicitly.

## Alternatives considered

- Retain the complete original string alongside native Uri indefinitely. This preserves exact input by construction but requires a reliable way to derive new raw values on transformation; it remains a viable fallback if native support is insufficient.
- Store every raw component alongside native Uri. This simplifies explicit reconstruction but duplicates state; choose it only if justified by measured gaps or a clear structural responsibility.
- Store native Uri only. Prefer this if all required raw distinctions survive native APIs; do not assume that normalized rendering is lossless.
- Store output-format preferences in the value. Not adopted: this makes the value's identity and rendering context ambiguous. See ADR 0005.

## Verification required before implementation

Run actual PHP 8.5 ext-uri tests on the supported runtime versions. Compare raw getters, normalized getters, raw/full rendering, numeric port and native immutable modifications. Cover original scheme/host case, IPv6 spelling and brackets, absent/empty/zero/leading-zero ports, empty userinfo/query/fragment, empty/root paths, percent-encoding case, dot segments, repeated slashes and relative references. Check that unrelated components survive transformations and composition without reinterpretation. Compare RFC 3986 and WHATWG native APIs for fidelity, normalization and resolution; browser-compatible processing is not automatically the correct storage model. No PHP 8.5 execution evidence is claimed here.

Review reconstruction and serialization regression cases against existing tests, including sensitive-input error paths. Record actual observations before selecting a final internal representation.

## Consequences

The current structure becomes the explicit value, with construction policies separate from completed state. Raw fidelity remains a requirement, not an assumption about native behavior. Format, composition and normalization create new values or output text according to their contracts. Existing implementation and public API remain unchanged until a later approved implementation.

## References

- [PHP URI extension](https://www.php.net/manual/en/book.uri.php)
- [RFC 3986, sections 3 and 6](https://www.rfc-editor.org/rfc/rfc3986.html#section-3)
- [RFC 9110, section 4.2.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3)
