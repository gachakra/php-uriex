# ADR 0021: Strict lexical path hierarchy

- Status: Accepted
- Date: 2026-12-11
- Related: [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0009](0009-structural-path-relationships-and-query-transformation.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0018](0018-explicit-path-joining-and-segment-encoding.md), [ADR 0019](0019-explicit-path-form-and-slash-transformations.md)

## Context

Navigation sections, route groups and endpoint prefixes need structural relationships, not arbitrary character prefixes. The raw path model preserves empty segments, percent spelling and form. Neither RFC reference resolution nor filesystem parent rules define the intended standalone component hierarchy.

## Decision

Add parent(): ?self, isParentOf(string|self $path): bool, isChildOf(string|self $path): bool, isAncestorOf(string|self $path): bool and isDescendantOf(string|self $path): bool to UriPath. The predicates are strict (non-reflexive); equality is not ancestry. String operands use the default Preserve factory and invalid raw paths are rejected even when the receiver has no possible relationship. UriPath operands need no additional validation. No mutation, retained setting or new representation is introduced.

Define a lexical parent by removing the last literal slash and the suffix after it, retaining '/' when the removed boundary is the first slash. Empty, root and single-segment rootless paths have no parent (null). Root is the top of the rooted hierarchy; empty is an isolated value, not a universal relative root. Rooted and rootless paths do not share ancestry.

| Path | Parent |
| --- | --- |
| empty | null |
| / | null |
| a | null |
| /a | / |
| a/b | a |
| /a/b | /a |
| /a/ | /a |
| /a//b | /a/ |
| // | / |
| //a | / |
| ///a | // |
| /a%2Fb | / |
| /a/.. | /a |

Root is a deliberate boundary exception: ADR 0017 exposes '/' as a single empty raw segment, and there is no distinct rooted spelling for a zero-segment path and a single empty segment. Both '/a' and '//a' have '/' as their immediate lexical parent. Do not define immediate parenthood simply as a difference of one in count(segments()). The segment view itself is unchanged. The parent chain always terminates and each non-top path has exactly one parent.

Parent/child are the direct edge and its inverse; ancestor/descendant are the strict transitive closure of that edge and its inverse. Root is an ancestor of every other rooted path. For any other nonempty ancestor, the descendant must begin with the ancestor's exact raw spelling followed by a literal slash. This boundary-aware prefix check is equivalent to repeated parent traversal, not a character-prefix-only comparison.

Preserve trailing and repeated slashes. '/a/' is a child of '/a' and a parent of '/a//b', not a parent or ancestor of '/a/b'. Trailing separators are raw empty segments rather than ignored directory markers. Applications that intentionally compare route paths without trailing slashes can explicitly apply withoutTrailingSlash() to the operands first. Preserve raw case, percent spelling and literal dots; encoded slashes never become separators. No implicit normalization or resolution occurs.

~~~php
use Notonza\PhpUriEx\UriPath;

$section = UriPath::parse('/products');
$section->isAncestorOf('/products/books/detail'); // true
$section->isParentOf('/products/books/detail'); // false
$section->isAncestorOf('/products-old'); // false
UriPath::parse('/products/books/detail')->parent()?->value(); // '/products/books'
~~~

## Relationship to joining and future base operations

The [architecture review](https://github.com/gachakra/php-uriex/pull/46#pullrequestreview-6299394697) and [independent review](https://github.com/gachakra/php-uriex/pull/46#pullrequestreview-6299647676) support this hierarchy as a rooted tree for absolute paths, a forest for nonempty rootless paths, and an isolated empty value. Each parent edge strictly shortens the raw path and preserves its form; the chain has a unique terminating top value. Root remains a boundary exception, not an invented zero-segment object. Neither the lossless segment model nor the joining contract needs to change to express this hierarchy.

Lexical hierarchy and receiver-oriented joining (ADR 0018) are not inverse operations in general. For a non-root parent, a direct lexical edge adds a literal separator and a possibly empty segment. Joining instead shares or inserts a separator at the junction. For example:

~~~php
use Notonza\PhpUriEx\UriPath;

$parent = UriPath::parse('/a/');
$parent->isParentOf('/a//b'); // true
$parent->append('b')->value(); // '/a/b'
$parent->append('b')->parent()?->value(); // '/a'
~~~

Likewise, '/a' and '//a' have the same immediate parent '/' despite different segment lists. These distinctions are deliberate, not defects in hierarchy or joining. Do not assume that a parent and a final segment can always reconstruct the original path through append().

Future stripBase() and replaceBase() decisions must explicitly establish whether equality as well as strict ancestry qualifies, how the root and empty boundaries are handled, whether the exact remaining raw suffix (including empty segments) can be preserved, how result form is represented, and whether reconstruction or a round trip is guaranteed. A structural prefix operation must not silently inherit the junction-sharing behavior of append()/prepend() or the semantics of RFC reference relativization. These are questions for a subsequent decision, not adopted signatures or behavior.

If depth() is introduced, distinguish the number of parent edges to a top value from count(segments()). For example, '/' has one raw segment but no parent; both '/a' and '//a' are one parent edge from root despite different raw segment counts. No hierarchy depth API is adopted here. Derived relationships need neither additional stored state nor a common hierarchy abstraction shared with other components or libraries.

## Alternatives

- Ignore trailing slashes by default: useful for some routes, but discards an observable raw segment distinction. Prefer an explicit transformation.
- Treat empty as a universal relative root or return it from parent() of a single rootless segment: rejected for this increment; empty denotes no path, not an established relative base.
- Count segments for immediate depth: fails to distinguish the representational root boundary. Use an exact lexical parent chain instead.
- Decode or resolve dots before comparison: rejected; raw hierarchy and normalized/reference semantics are separate.
- Add hierarchy policies, depth, siblings, ancestor collections, or base stripping/replacement now: deferred until concrete contracts justify them. No general abstraction is required for the five operations.

## Verification and acceptance (2026-12-12)

Both reviews reported no actionable findings and support the five operations and strict raw hierarchy contract.

- Reviewed implementation: `f1e8facbb912dc3bb6bbe6901047bf6dadc27600`.
- Reviewed base and merge base: `8b8bc1e1743dcdedba7bee187ee4afc9daac0959` (develop).

### Architecture review

The Enum Architect inspected the complete ten-file comparison, the relevant ADRs, source, PHPDoc, guide, example and tests. An isolated reduced PHP 8.4.24 CLI fixture copied the lexical operations and helpers but substituted a nonvalidating factory for native parse(). The independently generated segment corpus comprised 1,548 distinct paths, 2,396,304 ordered pairs, 1,538 direct edges and 3,635 strict ancestor pairs. Parent retrieval, complete chain termination and 19,170,432 predicate checks (all four predicates, string and fixture-object operands) passed. This evidence is limited to the lexical algorithm: native parsing, production PHPUnit, redaction and serialization were not independently executed by that reviewer.

### Independent native review

The independent reviewer exercised PHP 8.5.0 and 8.5.13 in isolated CLI containers and PHP 8.6.0 locally, all with ext-uri. A top-down oracle assigned edges while generating paths, independently of splitting and prefix comparison. On each runtime, the reviewer verified full parent chains, all four predicates across 1,849 paths and 3,418,801 ordered object pairs, 124,213 string-operand pairs and 38,100 transitive triples. The corpus covered empty, rooted and rootless forms, repeated and trailing slashes, prefix collisions, percent spelling, literal dots, colons and textual zero.

All four predicates rejected malformed string operands even for receivers without eligible relationships. Ninety-six negative checks per runtime covered malformed escapes, delimiters, invalid raw bytes and NUL. Exercised predicate, parse and validation arguments were redacted; native exception data was not chained. Existing public signatures and representative outputs matched Base. Sixty-eight UriPath and HttpUri fixtures restored byte-for-byte in both directions between Base and HEAD on each runtime, and calling the new operations did not modify the receiver's serialized bytes.

PHPUnit passed on each runtime (861 tests; 174,914 assertions on PHP 8.5.0 and 174,917 on PHP 8.5.13 and 8.6.0). Eleven documentation snippets and fourteen executable examples passed with assertions enabled. Composer validation, strict PSR-4 generation and matching Git and Composer archives passed in the review environment.

The [Tests workflow](https://github.com/gachakra/php-uriex/actions/runs/48790934098) and [Reviewer Infrastructure workflow](https://github.com/gachakra/php-uriex/actions/runs/48790934155) passed on the reviewed implementation. The maintainer accepts the five operations and the specified hierarchy contract after these reviews. The future base and depth questions above remain open.

## Consequences

No new dependency, stored state, HttpUri policy, or serialization change.

Lexical ancestry is not authorization, filesystem containment or a guarantee of route equivalence: '/products/../admin' is lexically below '/products' but explicit dot removal changes it. Base removal, replacement and RFC reference relativization remain independent decisions. Implementation acceptance and release remain separate.
