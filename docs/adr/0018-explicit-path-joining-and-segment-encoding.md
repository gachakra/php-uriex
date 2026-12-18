# ADR 0018: Explicit path joining and segment encoding

- Status: Accepted (implementation under independent review)
- Date: 2026-12-11
- Related: [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md), [ADR 0017](0017-establish-uri-path-value-object.md)

## Context

Route construction and endpoint customization need to combine path fragments and insert individual application values without turning encoded data into structural delimiters. ADR 0017 establishes a lossless raw segment view; joining is a deliberate transformation, not an inspection or reference-resolution operation.

## Decision

Add immutable append(string|self $path), prepend(string|self $path), appendSegment(string $segment) and prependSegment(string $segment). Raw path inputs may have either form and may include multiple segments. Validate a string operand independently before joining; validate the resulting raw path using the existing UriPath factory. No URI policy, normalization, dot-segment removal or reference resolution is applied. A rooted suffix never replaces a nonempty receiver.

Join two nonempty raw path strings at one junction: insert one slash if neither side supplies a junction slash; keep the existing slash if exactly one side supplies it; share exactly one slash if both sides supply it. Preserve every other character, including other slashes and percent spelling. Empty raw operands are identities. Append retains the form of the nonempty receiver; prepend retains rooted form if either operand is rooted (prepend a leading slash when the receiver is rooted and the prefix is rootless). This is a path join, not exact concatenation of segment lists: a boundary slash can serve as the joining delimiter, rather than keeping a terminal empty segment separate from the following operand.

| Receiver | Operand | Append | Prepend |
| --- | --- | --- | --- |
| empty | /a | /a | /a |
| /a | empty | /a | /a |
| / | b | /b | /b/ |
| / | / | / | / |
| a | /b | a/b | /b/a |
| /a/ | b | /a/b | /b/a/ |
| /a// | //b | /a///b | //b/a// |
| //a | b | //a/b | /b//a |

### Receiver-oriented transformation

Appending a rooted suffix to a relative path and prepending a relative prefix to a rooted path are different transformations of different receivers. The operations are not a single ordered binary join with interchangeable invocation forms.

~~~php
use Notonza\PhpUriEx\UriPath;

UriPath::parse('a')->append('/b')->value(); // 'a/b'
UriPath::parse('/b')->prepend('a')->value(); // '/a/b'
~~~

Append retains the nonempty receiver's form because a suffix contributes path data, not a new root. Prepending a rootless prefix must not silently de-root a rooted receiver. A rooted prefix can explicitly introduce rooted form to a rootless receiver. An empty receiver adopts the operand's form. This is a receiver-oriented form contract, not an alternative junction algorithm. Operand-reversal equality is not promised. Pure ordered joining would lose rootedness when prepending a rootless prefix to a rooted receiver; rooting whenever either operand is rooted would change a rootless receiver when appending a rooted suffix.

The segment methods accept one nonempty string of unencoded bytes, encode with rawurlencode(), then use the same joining contract. Slash, percent, query/fragment delimiters, spaces and arbitrary bytes are data, not existing raw syntax. Dot and dot-dot strings remain literal dot segments; percent encoding is not a traversal defense. Empty data is rejected explicitly rather than treating it as an absent raw operand or selecting an ambiguous empty-segment insertion rule. Explicit empty-segment construction can be considered separately; existing raw empty segments remain supported.

## Alternatives

- Trim all boundary slashes: rejected because repeated slashes can be meaningful.
- Concatenate segment lists exactly: distinct operation, would introduce extra separators when joining common trailing/leading slash boundaries.
- Treat a rooted suffix as replacement or resolve a relative suffix: rejected because composition and RFC reference interpretation are separate operations.
- Infer whether input is raw or encoded: rejected; explicit operation names distinguish raw path syntax and unencoded segment data.
- Add a construction policy, generic encoder or shared component interface: not required.

## Scope and consequences

No changes to HttpUri signatures, maintained policies, native validation or either serialization contract. Insertion into HttpUri still uses its checked construction boundary. Leading/trailing slash transformation, form conversion, empty-segment insertion, hierarchy and base operations remain separate decisions. No general associativity or resolution equivalence is promised. The maintainer accepted the receiver-oriented contract on 2026-12-11 following architecture review. Implementation is subject to independent review before merging; adoption does not establish a released API.

## Follow-up: explicit path transformation capability (2026-12-11)

[ADR 0019](0019-explicit-path-form-and-slash-transformations.md) proposes explicit UriPath form, slash and rooted literal dot-segment operations and delegation of the existing dot-removal and slash-collapse implementation from HttpUri. The path owns the transformation capability; HttpUri retains applicability, validation order, final URI roles and maintained policy semantics. No existing policy or serialization contract changes are proposed.
