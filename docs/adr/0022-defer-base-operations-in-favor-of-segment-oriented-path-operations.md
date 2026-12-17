# ADR 0022: Defer base operations in favor of segment-oriented path operations

- Status: Accepted
- Date: 2026-12-18
- Related: [ADR 0009](0009-structural-path-relationships-and-query-transformation.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0018](0018-explicit-path-joining-and-segment-encoding.md), [ADR 0021](0021-strict-lexical-path-hierarchy.md)

## Context

ADR 0009 proposed base stripping, base replacement and reference relativization. ADR 0021 adopted strict lexical hierarchy without adopting those operations. A base is a caller-selected reference point, not an intrinsic property of a completed UriPath. A path can have many ancestors and potential application prefixes. For example, '/api/v1/' may be an application base for '/api/v1/users' even though it is not its lexical ancestor under ADR 0021.

## Decision

Defer base, prefix and leading replacement operations. Within future UriPath design, investigate operations on the path's own ordered segments before reassessing matching-based conveniences. This is a prioritization decision, not a permanent rejection. Reference relativization remains a separate RFC-related question.

The accepted decision concerns deferral and the relative design priority within UriPath. The segment operations discussed below remain exploratory. No particular signature, storage change, or implementation sequence is adopted. This priority does not require completing UriPath's structural operations before introducing UriQuery or other component value objects. Component value objects may evolve independently and be released together in focused increments; exact release scope remains a separate decision.

## Alternatives and rationale

### Base removal and replacement

Candidates included stripBase($base) and replaceBase($base, $replacement). If replacement with an empty path removes exactly the matched prefix, stripBase($base) duplicates replaceBase($base, ''). Returning a rootless remainder instead would be a distinct form conversion and could lose empty-segment information. For example, removing '/a' from '/a//b' leaves '//b' as raw suffix, not 'b'. Root, empty paths, equality, mismatch handling (exception, unchanged value or nullable result), and reconstruction require explicit contracts. No choice is adopted.

### Leading matching and naming

replacePrefix(), replaceStart(), replaceLeading() and replaceStarting() were considered as alternatives to replaceBase(). Prefix describes matching; start and leading describe position; leading also has a natural trailing counterpart. Starting alone is less idiomatic. None is adopted.

Replacing '/api/v1' with '/api/v2' at the beginning of '/api/v1/proxy/api/v1/users' could preserve the later occurrence, unlike global string replacement. Segment-aware matching must also distinguish '/api/v1' from '/api/v10'. This is useful behavior, but does not establish a distinct base abstraction.

For operands '/api/v1/' and '/api/v2/', exact raw prefix matching does not match receiver '/api/v1'. Ignoring trailing slashes implicitly would discard an observable distinction: the segment lists are ['api', 'v1', ''] and ['api', 'v1'] respectively for the trailing and non-trailing forms. Using '/api/v1' and '/api/v2' with a segment-boundary contract could preserve the receiver's suffix, including repeated and trailing slashes.

### Deriving replacement scope from both operands

Another proposal compares the search and replacement operands from their final segments backwards, excluding their longest common suffix from the replacement scope. For '/api/v1/' and '/api/v2/', the common empty segment would leave '/api/v1' and '/api/v2' as the effective leading change. This could preserve the receiver's original trailing form without unconditional slash tolerance.

However, for '/api/v1/users' and '/api/v2/users', removing the common 'users' segment from the matching condition as well would allow '/api/v1/products' to become '/api/v2/products'. That broadens applicability beyond the supplied search operand. Replacement scope and match scope must be distinguished. Comparing two completed paths to derive a structural difference is also distinct from applying a replacement. No common-suffix algorithm, implicit tolerance or difference/patch contract is adopted.

### Application rewriting and composition

A route rewrite can supply a source prefix and target prefix dynamically:

~~~php
$source = $route->externalPath();
$target = $route->internalPath();
$path = $requestUri->uriPath()->replacePrefix($source, $target);
~~~

This is illustrative, not an existing API. If route matching has already established the source and extracted a remainder, the existing UriPath::parse($target)->append($remainder) can suffice for ordinary junction-sharing composition. It is not universally equivalent to exact suffix preservation (ADR 0021). If the match range is known, positional segment operations could avoid supplying the receiver's existing prefix again. A matching-based convenience can still combine validation, boundary matching and replacement when the match has not already been established. No measured demand or necessity is claimed.

### Value matching versus positional operations

A candidate replaceSegments(['api', 'v1'], ['api', 'v2']) leaves the occurrence selection ambiguous when the same sequence appears multiple times. First, all, leading and trailing matches are different contracts. Positional operations instead identify elements of the receiver directly.

Illustrative candidates include segment inspection by index, slicing, insertion, removal, replacement, splicing and leading/trailing count-based operations. For '/api/v1/proxy/api/v1/users', insertSegment(2, 'develop') could insert before 'proxy' without searching for repeated values. replaceSegment(1, 'v2') could address the first version segment explicitly. These examples assume zero-based indexing for illustration only.

### Segment reconstruction is not generic collection manipulation

The segment list alone is insufficient to reconstruct every path: '/a' and 'a' both expose ['a'] but have different forms. Removing the only segment from '/a' raises the question of whether the result is '/' or the empty path; a distinct rooted zero-segment spelling does not exist. Removing the first segment from rootless 'a//b' leaves ['', 'b']; joining those strings with '/' produces '/b', which is rooted. Silently dropping the empty segment would lose information. These are unresolved form and reconstruction decisions, not specified deletion results.

The segment view, internal representation, positional transformation, joining and lexical hierarchy are distinct. In particular, exact segment insertion is not the existing junction-sharing append/prepend contract, and segment count is not necessarily hierarchy depth (ADR 0021).

## Open questions and next steps

Establish the segment model and reconstruction contract before choosing public signatures. The existing raw string representation and segments()/decodedSegments() views remain valid; a stored sequence or separate segment value object is not mandated. Consider raw versus unencoded inputs, exact percent spelling, encoded slash, empty segments, root and empty paths, rooted versus rootless reconstruction, index and range validity, and removal of all segments. Distinguish exact segment insertion from existing junction-sharing append/prepend behavior. Preserve unrelated raw data and validate completed values. Do not infer filesystem containment, routing equivalence or authorization.

Revisit matching-based operations when concrete use cases justify their additional contract, for example when the match position is not known, an externally supplied sequence must be verified before transformation, or existing composition and positional operations cannot express the intended change naturally. Matching and replacement scope, boundary semantics and mismatch behavior must still be explicit. No implementation, dependency, serialization change or release commitment follows from this decision.
