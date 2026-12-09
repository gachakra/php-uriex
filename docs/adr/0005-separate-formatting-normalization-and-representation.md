# ADR 0005: Separate formatting, normalization and representation

- Status: Accepted (separation, retirement of generic formatting, slash representation and explicit normalization)
- Date: 2026-12-06
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0002](0002-separate-component-selection-from-url-composition.md), [ADR 0003](0003-structural-representation-of-uri-values.md), [ADR 0004](0004-path-structure-and-relative-references.md)

> Historical proposal below; see the dated follow-up for superseding decisions.

## Context

Applications need both valid immutable URI values and strings for display, comparisons, keys or integration. They may deliberately change the spelling of components, apply standards-based normalization, or omit delimiters for a particular textual representation. These operations have different contracts. A string may serve its purpose without being a valid URI or an equivalent reference.

## Design principles

Keep formatting, normalization and representation separate. Do not persist a Format or Composition policy in an HttpUri. A value contains its current component values; an operation may create a different value or a transient representation. A parse option applying formatting may be considered as shorthand for explicit parsing followed by format(), not as persistent instance state.

### Formatting

The current use case is explicit case conversion. A small scheme-specific enum is sufficient; do not introduce a complex format builder or a dedicated numeric zero-padding feature without a concrete need.

~~~php
enum HttpUriFormat {
    case LowerCase;
    case UpperCase;
}
~~~

Candidate APIs:

~~~php
$uri->format(HttpUriFormat::LowerCase);  // new HttpUri
$uri->value(HttpUriFormat::LowerCase);   // temporary string
$uri->toLowerCase();
$uri->toUpperCase();
$uri->toLowerCase(HttpUriComponent::Scheme, HttpUriComponent::Host);
~~~

No explicit component scope means all components for case conversion. Explicit enum cases or masks may restrict scope. This is a caller-requested transformation, not a claim that differently cased paths, queries or userinfo identify the same resource. Percent-encoding and character conversion policy must be explicit; do not decode reserved characters or accidentally introduce invalid syntax. format() must preserve component presence and structural roles and return a valid supported HttpUri, or reject the operation. value() can produce a string representation without creating a new value. Define whether temporary case conversion shares the same validity restrictions as format().

A previous alternative stored a persistent formatting rule and changed only how value() rendered; this was rejected because identity, getters and serialization would become ambiguous. A comprehensive Format Builder was also considered and deferred. An earlier idea to make the default value() silently collapse or unify slash variants is not adopted: represent the current structure by default and make changes explicit.

### Representation and slash controls

Adopt UriSlash as a distinct vocabulary, rather than a generic UriPart or extra component flags.

~~~php
enum UriSlash {
    case AuthorityPrefix;
    case Leading;
    case Trailing;
}
~~~

AuthorityPrefix is the // delimiter introducing authority; it is not part of HOST or PATH. Leading and Trailing describe path boundaries and are not independently selectable URI components. Use these controls for textual representation, not for structural format(). Explicit path transformations belong to UriPath or a URI replacement operation.

~~~php
$uri->as(HttpUriComposition::Host_Port_Path)
    ->value(without: UriSlash::AuthorityPrefix);
// 'example.com:8443/orders/'

$uri->value(with: UriSlash::Trailing);
$uri->value(without: UriSlash::Trailing);
~~~

Candidate semantics: preserve by default; with means ensure at least one relevant slash, without means omit the relevant run. Do not conflate ensuring a target state with appending or deleting exactly one slash. Trailing slashes belong to the path, before query and fragment delimiters. Removing the authority prefix from a scheme-bearing URI is not supported in this proposal; removing a leading slash between authority and nonempty path is likewise not supported. Omitting the prefix of a scheme-less authority is a text projection, not a valid equivalent HttpUri transformation. An output request contradictory to structural constraints should have a documented rejection policy, not silently ignore caller intent. A conflict between with and without for the same target must be addressed. Root, empty and slash-only paths need explicit rules; the proposal to preserve root under trailing removal is not settled.

Candidate combined value() arguments are format, a component scope for that format, with, and without. Names, accepted enum/array shapes, ordering, duplicate/conflicting flags, exception behavior and interaction between leading and trailing on the root are open. Do not introduce an arbitrary component selection mask in value() that would ambiguously imply composition. Use as() for valid structural projections and component access for arbitrary selection.

### Normalization

Adopt an explicit normalize() operation based on RFC 3986 syntax normalization and HTTP-specific RFC 9110 rules. It produces a new value (or an equivalent immutable value when unchanged). It is neither case conversion over all components nor a display policy.

Illustrative intended full normalization, subject to runtime verification and detailed contract:

| Component | Before | After |
| --- | --- | --- |
| Scheme | HTTPS | https |
| Host | Example.COM | example.com |
| HTTPS default port | 00443 | omitted |
| Non-default explicit port | 08443 | 8443 |
| Empty port | empty string | omitted |
| Percent encoding of unreserved character | %7e | ~ |
| Percent-encoded reserved slash | %2f | %2F |
| Rooted path | /a/../orders | /orders |
| Empty path of absolute HTTP(S) URI | empty string | / (HTTP normalization; see OPTIONS caveat) |

RFC 3986 syntax normalization includes scheme/host case, percent-encoding normalization and dot-segment handling. HTTP rules additionally concern default ports and empty paths. Do not guess a default scheme for a scheme-less reference. Do not erase significant leading relative dot segments without appropriate context. Do not routinely lowercase path/query/userinfo, reorder query pairs, remove empty query or fragment delimiters, collapse multiple slashes or strip trailing slashes. Explicit normalization can alter component presence, unlike formatting. Normalization is not a promise of identical application routing, resource content, security policy, or network access.

~~~php
$uri = HttpUri::parse('HTTPS://Example.COM:00443/a/../%7euser');
$uri->normalize()->value();
// illustrative: 'https://example.com/~user'
~~~

A scoped normalize(...components) is a candidate; whether a scope can exclude a component needed as context, and whether partial normalization preserves all unrelated values, must be defined. Prefer native URI operations where they satisfy the selected contract, supplement only measured gaps. Native RFC 3986 and WHATWG URL APIs may differ; verify their actual behavior, do not assume browser URL serialization is raw RFC representation.

## Consequences and implementation boundary

Formatting is intentional spelling transformation, normalization follows a named standards-based policy, and value() provides a representation without mutating state. Comparison may use normalization independently (ADR 0006). This separation avoids persistent preferences and duplicated interpretation. Test structural role preservation, idempotence of normalization and ensure-style output controls, raw fidelity of unrelated components, reserved encodings, empty path and delimiters, and scheme-less references. API and edge cases remain proposed; PHP 8.5 native behavior has not been verified here. No code or dependency changes are introduced.

## References

- [RFC 3986, section 6.2](https://www.rfc-editor.org/rfc/rfc3986.html#section-6.2)
- [RFC 9110, section 4.2.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3)
- [PHP URI extension](https://www.php.net/manual/en/book.uri.php)

## Follow-up decision: retire generic formatting APIs (2026-12-06)

**Accepted design direction; implementation pending.** This section supersedes the earlier HttpUriFormat, format(), value(format: ...), toLowerCase() and toUpperCase() candidates. The separation between intentional transformation, standards-based normalization and transient representation remains adopted, as do the independent UriSlash controls.

The only concrete use case of the generic formatting abstraction was case conversion. Other candidate responsibilities (slash controls, composition, port spelling and normalization) already belong to separate concepts. A general format builder, generic Format enum and dedicated case conversion methods would add API surface without a sufficiently distinct use case.

For explicit application-specific conversion, use component replacement or a candidate callable-based transformation (ADR 0006). Keep normalize() for standards-based normalization and value() for representations, including the previously proposed with/without slash controls. A string projection must not create an inconsistent underlying URI.

A persistent, narrowly scoped case policy is useful when applications want all scheme and host values to use lowercase spelling throughout the instance's lifetime.

~~~php
enum SchemeAndHostCase implements HttpUriPolicy {
    case Preserve;
    case LowerCase;
}
~~~

The default is Preserve. LowerCase applies to actual stored scheme and host values, not merely their rendered output. It must apply consistently to newly parsed, replaced or constructed components and, in the proposed lifecycle contract, to existing components when enabling the policy. Other components, presence and delimiters are preserved. Changing the policy back to Preserve does not restore discarded original spelling. This is distinct from the earlier rejected persistent display-only format preference, which could make getters, serialization and value() disagree.

RFC 3986 section 6.2.2.1 distinguishes case-insensitive scheme and host from generally case-sensitive remaining components. Its case normalization also recommends uppercase hex digits in percent triplets; do not confuse that independent spelling choice with lowercasing the host. SchemeAndHostCase is not a comprehensive RFC normalization mode. Specify ASCII and host-kind handling, percent-triplet preservation and native fidelity before implementation (ADR 0008). Do not apply a whole-string case conversion to path, query, userinfo or fragment merely to offer a symmetric policy. Such conversion can alter identifiers, credentials or encoded application data.

~~~php
$uri = HttpUri::parse(
    'HTTPS://EXAMPLE.COM/Orders?Category=Books',
    SchemeAndHostCase::LowerCase,
);
$uri->value(); // 'https://example.com/Orders?Category=Books'
~~~

The policy and its default are the design direction; the concrete API remains subject to the policy contracts in [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md). Normalize() remains explicit and independent of a generic formatting mode. In particular, Preserve permits deliberate normalization; it does not require restoration of earlier spelling. Future persistent normalization, percent-triplet case, trailing-slash, empty-path and port policies are candidates only. Evaluate real needs and interactions before introducing them.

## Follow-up decision: transient slash representation (2026-12-09)

**Accepted.** This decision supersedes the earlier rejection-oriented slash proposal. Structural validity remains mandatory for parsing and completed URI construction. Representation instead applies only options applicable to the original completed structure. It does not construct a URI, persist formatting state, or require callers to preclassify references.

The pure UriSlash enum contains AuthorityPrefix, Leading and Trailing. The value() method accepts UriSlash|array $with = [] and UriSlash|array $without = [], with list<UriSlash> array contracts. Duplicate cases within an argument are harmless; invalid lists and a case in both arguments are rejected independently of applicability. With ensures presence without reducing an existing slash run; without removes the entire applicable boundary run.

The original scheme and host determine authority-prefix and path-boundary applicability. Removing a scheme-less authority prefix does not remove the authority itself. A hostless empty or root path remains intact. For host-bearing empty or slash-only paths, without Trailing removes the entire optional path; with Leading or Trailing can add a single slash to an empty path if Trailing removal is not requested. Leading removal never removes a host/path boundary. This explicit precedence resolves overlapping positions without treating a valid option as an error. Other path boundary options act independently. Raw percent triplets, interior slashes, and non-path components remain untouched.

The default representation, component getters, equality, string casting and serialization are unchanged. A projected string is not guaranteed to parse as the same URI. See [the representation contract](../http-uri-representation.md) for examples.

## Follow-up: initial stable scope and implementation status (2026-12-10)

The maintained case and repeated-slash policies are implemented under ADR 0007. The transient slash representation contract is implemented independently. Explicit normalize() is implemented under [ADR 0013](0013-explicit-http-uri-normalization-with-relative-path-preservation.md), not a generic formatting mode or persistent normalization setting. Rootless dot-segment preservation, percent normalization and the rejection of authority-shaped hostless results follow that later decision. Additional comparison or normalization options remain uncommitted proposals.
