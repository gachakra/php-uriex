# ADR 0021: Strict lexical path hierarchy

- Status: Proposed (implementation candidate for review)
- Date: 2026-12-11
- Related: [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0009](0009-structural-path-relationships-and-query-transformation.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0018](0018-explicit-path-joining-and-segment-encoding.md), [ADR 0019](0019-explicit-path-form-and-slash-transformations.md)

## Context

Navigation sections, route groups and endpoint prefixes need structural relationships, not arbitrary character prefixes. The raw path model preserves empty segments, percent spelling and form. Neither RFC reference resolution nor filesystem parent rules define the intended standalone component hierarchy.

## Proposed decision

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

## Alternatives

- Ignore trailing slashes by default: useful for some routes, but discards an observable raw segment distinction. Prefer an explicit transformation.
- Treat empty as a universal relative root or return it from parent() of a single rootless segment: rejected for this increment; empty denotes no path, not an established relative base.
- Count segments for immediate depth: fails to distinguish the representational root boundary. Use an exact lexical parent chain instead.
- Decode or resolve dots before comparison: rejected; raw hierarchy and normalized/reference semantics are separate.
- Add hierarchy policies, depth, siblings, ancestor collections, or base stripping/replacement now: deferred until concrete contracts justify them. No general abstraction is required for the five operations.

## Verification and consequences

Verify parent retrieval and inverse relationships, strictness, transitive closure, form isolation, root and repeated-slash boundaries, raw/encoded differences, invalid string operand rejection and redaction. Compare the prefix predicate against an independently constructed segment-based parent chain on a synthetic path matrix. Confirm unchanged existing APIs and serialization and run supported native PHP tests and examples. No new dependency, stored state, HttpUri policy, or serialization change.

Lexical ancestry is not authorization, filesystem containment or a guarantee of route equivalence: '/products/../admin' is lexically below '/products' but explicit dot removal changes it. Base removal, replacement and RFC reference relativization remain independent decisions. Implementation acceptance and release remain separate.
