# ADR 0003: Structural representation of URI values

- Status: Accepted (native-backed representation and checked construction implemented; dependent proposals tracked separately)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0005](0005-separate-formatting-normalization-and-representation.md)

> Historical proposal below; see the dated follow-up for the accepted representation and runtime evidence.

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

## Follow-up decision: native-backed structural representation (2026-12-09)

**Accepted storage direction; implementation pending.** This follow-up resolves the storage alternatives in the original proposal. The earlier verification section is retained as the historical investigation plan. Detailed API signatures, internal component helper types and normalization remain subject to their individual contracts and implementation review. The subsequent follow-up in ADR 0007 records the accepted initial policy lifecycle, internal policy aggregate and serialization schema.

### Runtime evidence

The standalone RFC 3986 observation probe in [PR #14](https://github.com/gachakra/php-uriex/pull/14), at [c498fbb](https://github.com/gachakra/php-uriex/commit/c498fbb0f1d8beec7223af5fe27805e8d4ee5bfe), was run in the [Native URI probe workflow](https://github.com/gachakra/php-uriex/actions/runs/48120252075) with PHP/ext-uri 8.5.0 and 8.5.13, both with 64-bit integers. The initial investigation is also recorded in [run 47703013085](https://github.com/gachakra/php-uriex/actions/runs/47703013085). The follow-up addresses the raw-fidelity and final-state measurement concerns raised in the independent [technical review](https://github.com/gachakra/php-uriex/pull/14#pullrequestreview-6245856757) and [architecture review](https://github.com/gachakra/php-uriex/pull/7#pullrequestreview-6245855308).

Each follow-up job emitted all 151 planned observations: 53 parse, 38 mutation, 38 resolution, 9 equality and 13 finalization cases. The following counts refer to the native parser's accepted inputs, including some inputs outside the HttpUri model; they are observations, not a regression-suite pass rate.

| Observation | PHP 8.5.0 | PHP 8.5.13 |
| --- | ---: | ---: |
| Accepted parse inputs | 48 | 49 |
| Native raw rendering exactly matches input | 43/48 | 44/49 |
| Rendering from raw components exactly matches input | 48/48 | 49/49 |
| Raw port extracted from native rendering matches extraction from input | 48/48 | 49/49 |
| Component rendering reparses to the same raw tuple | 48/48 | 49/49 |
| Native serialization loses original raw host spelling | 5 | 5 |
| Resolution cases with explicit expected raw tuples matching | 11/11 | 11/11 |

For example, native getRawHost() preserves '[2001:DB8::1]' in https://[2001:DB8::1]:00443/, whereas native toRawString() expands the IPv6 address. The raw component renderer restores the original spelling, including :00443. Native serialization and reparsing of native-rendered text lose the original IPv6 spelling. The IPv4-mapped IPv6 cases exhibit the same limitation. The raw-port experiment distinguishes null, empty string, '0' and '00443', including authorities with userinfo or bracketed IP literals.

The two observed version differences are acceptance of a very long zero-padded port (rejected in 8.5.0, accepted in 8.5.13) and rejection of a literal NUL (ValueError in 8.5.0, null in 8.5.13). Preserve native acceptance boundaries and the existing raw-NUL guard; do not bypass native validation or silently narrow the supported platform. The tested native parser also accepts port 65536, which is not evidence of a usable network port.

The existing [Tests workflow](https://github.com/gachakra/php-uriex/actions/runs/48120252143) succeeded for the probe PR, including PHP and Docker jobs. This is inspected CI evidence, not an independently rerun PHP 8.5 test suite for the new architecture. The experiment does not prove fidelity for every valid URI, platform or future patch. WHATWG comparison is explicitly deferred because the selected storage decision concerns RFC 3986. No performance or memory benchmark has been conducted.

### Accepted representation

The completed immutable HttpUri retains:

- A native Uri\Rfc3986\Uri as the principal representation of the current URI, exposing its raw scheme, userinfo, host, path, query and fragment.
- The current raw port as a nullable string, supplementing the native numeric port API.
- The effective instance-scoped policies (ADR 0007), separate from URI component values.

Together, the native value and supplemental raw port represent one logical raw component tuple. The native object is not a second independently editable representation. Construction must establish consistency between its numeric port and the supplemental spelling and presence. Do not retain an independent historical input string or duplicate all seven raw components as permanent fields. The current raw string can be reconstructed from the tuple when requested; serialization must use that representation, not native serialization. Preserve the existing lossless default parse/value contract, including compressed IPv6. Any uncovered fidelity gap must be investigated and resolved before replacing the current representation, rather than silently losing information.

Use native parsing first for supplied reference text (after existing security prechecks). Extract raw port only from an already validated authority, distinguishing userinfo colons and bracketed hosts from the port separator. For a native-derived result, extraction from native raw rendering is supported by the observed cases, but requires the same focused validation and regression coverage. The raw getter is not a general parser. Never reconstruct the host spelling from native raw rendering when the raw host getter is available. Retain the public numeric port() contract and the rawPort()/effectivePort() direction above.

The no-argument value() and __toString() render the current seven-component tuple, with delimiters controlled by structural presence. An empty path is not a root path; absent optional fields are not empty fields. A transformation or expressly chosen policy can change current spelling; it does not justify keeping a separate historical value. The logical component model is independent of whether each component has its own persistent property.

### Construction boundary

Holding a native URI does not require delegating every operation to native mutators. For example, native withHost() roots an existing rootless path, while native withPath() rejects a rootless path when a host is present. Removing a host from //example.com//orders, or setting a hostless path to //orders, can insert a disambiguating /. prefix; a first-segment colon can cause insertion of ./ . These are native behavior, not authorized UriEx repairs.

Use a shared final-state construction path for component-driven operations:

1. Obtain a temporary raw tuple from the retained value, or collect intended raw values from construction inputs.
2. Apply the requested component changes atomically; do not create intermediate completed values solely to sequence native mutations.
3. Validate the component inputs before policy conversion can hide malformed data, then apply only the explicitly applicable retained policies in the library-defined order (ADR 0007). In particular, the conditional host/rootless-path rule in ADR 0004 is evaluated before a native operation can hide the intended rootless path. Empty and already rooted paths are not triggers.
4. Validate the supported HTTP(S) structural dependencies and lexical roles, render the intended post-policy tuple, and parse the result through native RFC 3986 validation.
5. Compare the reparsed raw tuple, including raw port and presence, to the intended post-policy tuple. Reject unexpected repairs, delimiter injection or reinterpretation; successful parsing or raw-string replay alone is insufficient.
6. Construct the new immutable value with consistent native state, raw port and effective policies.

The probe demonstrates why the comparison is necessary: rendering a path '/a?injected=1' as a path, a query containing an unencoded fragment delimiter, or a host containing an unencoded port separator can produce native-valid text with different component roles. The structural-shape check and native parse are not substitutes for the expected-tuple check. Four valid finalization fixtures matched the intended tuple; three other native-accepted fixtures failed the intended-tuple comparison, one was rejected by native parsing, and five were rejected by the preliminary shape check. This experiment does not establish a production validation implementation.

For initial parse, preserve the supplied raw reference under the default policies; distinguish authorized invariant changes from unexpected parser effects. Verify the reconstructed value against the original input before relying on the new storage model. For composition and replacement, retain the established boundaries in ADRs 0002, 0004 and 0006; do not allow a general repair rule. Copying an absent donor component, including port, remains a contract to specify rather than a side effect.

The temporary tuple may be an array with an explicit shape or a typed internal value object; its concrete type, namespace and helper names are not decided. A builder may retain incomplete construction state independently. No new public structural storage type is required. Keep raw inputs and intermediate values within the existing sensitive-argument/error boundaries, including the raw-NUL check before native parsing. Do not log actual URI data or propagate unredacted native exception traces.

### Delegation and trade-offs

| Responsibility | Direction |
| --- | --- |
| Parsing and basic URI syntax validation | Native RFC 3986 |
| Current raw component access | Native raw getters plus supplemental raw port |
| Component selection, composition and atomic replacement | UriEx |
| Final HTTP(S) invariants and expected-tuple validation | UriEx |
| Current raw rendering and serialization | UriEx |
| Reference resolution | Prefer native resolution, then extract and validate the result |
| Normalization | Use native capabilities selectively under the explicit UriEx contract |
| Behavioral policies and equality | UriEx |

Native resolution preserved the expected raw authority, padded/empty ports, query/fragment presence and percent spelling in the additional cases, including literal dot removal without encoded-dot removal. Native normalized rendering, in contrast, can decode and remove encoded dots; it must not implement ToAbsoluteRemovingDots. Native resolution can produce unsupported HTTP-model results, including https:80, empty hosts and other schemes; validate the result. This is evidence supporting selective delegation, not a complete resolution or normalization contract.

The selected representation avoids duplicate permanent component fields and allows the retained native value to serve resolution and normalization without reconstructing it solely for those operations. A temporary tuple and native parsing are still needed for structural changes. Supplemental raw-port consistency is the principal extra state-management responsibility. A component-only permanent representation would make direct field access straightforward and avoid that synchronization, but would require obtaining native state again for native-dependent operations. Retaining a raw string plus native state remains the existing baseline and a fallback if raw fidelity cannot be achieved. Storing all components alongside native state is not justified by the current evidence. Extracting the raw port on every access instead of retaining it is also possible, but repeatedly depends on native rendering; prefer the retained supplement. Do not claim a measured performance or memory advantage.

### Remaining implementation gates

- Verify the new construction and rendering paths against the existing parse/accessor/value/serialization and security regression tests, adding focused tests at the supported minimum and a selected current patch. Test null/empty/zero/padded ports, compressed and mapped IPv6, delimiter boundaries and unchanged raw fields. Investigate mismatches rather than changing accepted input or spelling contracts incidentally.
- Implement and verify the initial policy application order, lifecycle, typed internal HttpUriPolicies aggregate, supported lookup, fixed legacy defaults and versioned serialization/restoration contract recorded in ADR 0007's follow-up. The effective policies must survive serialization; native serialization is not an acceptable substitute. The initial policies belong to v1, even if the structural foundation and policy implementation are reviewed in separate PRs.
- Define raw structural equality using the current raw tuple independently of native equals() and retained policies; keep normalized comparison explicit and separate (ADRs 0006 and 0007). The exact comparison APIs remain proposed.
- Keep further normalization, resolution, component value objects and comparison/difference contracts staged; the storage decision does not imply adoption of every proposed operation or completion of independent review.

No production code, public API, dependency or release is changed by this decision. The recorded direction is accepted; the implementation and independent verification remain separate.

## Follow-up: initial stable scope and implementation status (2026-12-10)

The native-backed representation and raw-port supplement were implemented in PR #22. Subsequent PRs #25–#30 added maintained policies and versioned serialization, selection and exact composition, representation, atomic replacement and construction, normalization and resolution, and inspection predicates. The checked tuple boundary is now shared by replacement and the builder; native resolution and selective native normalization follow ADRs 0012 and 0013. The historical implementation gates above describe the earlier state, not current outstanding work. See [ADR 0014](0014-establish-http-uri-core-as-initial-stable-scope.md) for the adopted initial stable scope and verification references.
