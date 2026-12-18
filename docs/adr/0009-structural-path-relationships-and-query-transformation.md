# ADR 0009: Structural path relationships and query transformation

- Status: Proposed (use-case-driven extensions; detailed contracts and implementation deferred)
- Date: 2026-12-07
- Related: [ADR 0001](0001-separate-uri-components-from-path-policies.md), [ADR 0004](0004-path-structure-and-relative-references.md), [ADR 0006](0006-compose-uri-component-value-objects-and-operation-families.md), [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md), [ADR 0008](0008-distinguish-raw-decoded-encoded-and-normalized-representations.md)

## Context

Application code often needs to retain most of a URI while changing an endpoint, selecting query parameters, or comparing route hierarchies. Query generation for an external API may require conventions that differ from the defaults of PHP's http_build_query(). These problems motivate independent component operations, not another general parser.

This record collects prospective extensions to the existing architecture using independent illustrative examples. It does not establish usage frequency, uniqueness, adoption of the proposed APIs, or an implementation commitment. Keep application-specific business decisions outside the generic structural operations.

## Path relationships

A path is a sequence of segments with syntactically significant separators, not a filesystem directory or a guarantee of server routing semantics. Comparing character prefixes alone is insufficient: /products/books and /products-old have different segment relationships to /products.

| Candidate operation | Intended meaning |
| --- | --- |
| isParentOf() / isChildOf() | immediate structural relationship |
| isAncestorOf() / isDescendantOf() | relationship across segment depth |
| relativeTo() | relative reference or relative path under a defined base contract |
| stripBase() | remove an explicitly matched segment prefix |
| replaceBase() | replace a matching segment prefix with another path |
| withTrailingSlash() / withoutTrailingSlash() | explicit boundary transformation |

~~~php
$base = UriPath::parse('/products');
$path = UriPath::parse('/products/books/detail');

$base->isAncestorOf($path); // illustrative: true
$base->isAncestorOf(UriPath::parse('/products-old')); // false
$path->stripBase($base)->value(); // illustrative: 'books/detail'
~~~

These names and outcomes are candidates, not an implemented contract. Decide strict ancestry versus self-inclusive containment, immediate-parent semantics, root and empty paths, relative versus absolute form, trailing slash comparison, repeated slashes and empty segments. Compare raw or explicitly normalized/decoded segments under a documented contract; encoded slash must not become a segment separator. Do not implicitly remove dot segments or assume lexical containment is authorization, filesystem containment or protection against traversal. A route-specific comparison can intentionally disregard a trailing slash, but that does not establish general URI equality (ADR 0001).

Keep segment-prefix removal distinct from RFC reference relativization: /products may be a conceptual prefix, whereas an RFC base ending in /products is not equivalent to /products/. The latter distinction matters when resolving a relative reference. Do not silently collapse repeated slashes or treat empty and root paths as identical in all contexts.

## Query operations

Applications need to preserve search or pagination state while removing a control parameter, adding a filter or combining transformation parameters. Preserve ordered pairs, duplicate names, raw spelling and the difference between a valueless field and an explicitly empty value. A raw URI query is not inherently an associative map or HTML form (ADR 0008).

| Candidate operation | Responsibility |
| --- | --- |
| append() | add pairs without replacing existing duplicates |
| set() | replace values associated with a selected key under a defined rule |
| merge() | combine multiple pairs or query values with an explicit conflict contract |
| only() / except() | retain or omit selected keys |
| filter() / reject() | select pairs by a predicate |

~~~php
// Independent illustrative examples.
$query = UriQuery::parse('keyword=books&page=2&sort=title');
$query->except(['page'])->value(); // 'keyword=books&sort=title'

$query = UriQuery::parse('tag=php&tag=uri&flag&empty=');
$query->append('tag', 'web')->value();
// 'tag=php&tag=uri&flag&empty=&tag=web'
~~~

Determine whether key selection operates on raw or decoded names and how encoding interpretation is chosen. Specify which occurrences set() replaces and where the resulting values appear, collision behavior for merge(), empty pair handling, null versus empty and URI-level absence versus empty query. Predicate APIs should identify the pair representation and must not retain callables in the resulting value. Bulk changes should preserve unrelated values and validate before constructing a completed URI. Do not automatically sort or deduplicate. Signed URIs may cease to verify after changes; signing and destination authorization are distinct concerns.

## Query data generation and independent policy axes

External API conventions can differ along multiple independent axes. Candidate settings include:

| Axis | Examples (not final names) |
| --- | --- |
| Array representation | indexed brackets, empty brackets, repeated keys, comma-separated |
| Boolean representation | literal true/false, numeric 1/0 |
| Null handling | omit, or a specified explicit representation |
| Encoding | percent-encoded parameter data, form-urlencoded conventions |

For typed input such as ['ids' => [10, 20], 'active' => true], one API may expect ids[0]=10&ids[1]=20&active=1, another ids[]=10&ids[]=20&active=true. These are readable pre-encoding representations; actual serialization must encode appropriately. A convention can also require empty brackets for a scalar list but indexed brackets for a list of nested objects. An unconditional array-format enum alone may not express that rule. A preset or deliberate strategy could become useful, but no generic plugin system is adopted.

Distinguish the following stages:

1. Convert typed application input into pairs, while boolean, null, array and scalar types are known.
2. Interpret existing raw query text under an explicitly chosen grammar.
3. Transform pairs or interpret an existing structured convention when enough information is available.
4. Serialize using the chosen encoding rules.

Do not infer that a parsed string "true" originated as a boolean, or that a literal plus always means space. Conversion between array conventions can be lossy or ambiguous. Define handling of nested lists, associative keys, sparse indices, duplicates, separators, null and empty values. Persistent policies for UriQuery are candidates, not automatically HttpUri policies. Separate generation rules from interpretation of existing raw data. Reuse native query facilities when their actual supported-version contracts suffice.

## Connection to URI construction

Environment switching can require moving scheme, host and port together while retaining a path and query. This supports the atomic replacement direction in ADR 0006.

~~~php
$uri = HttpUri::parse('http://example.com:8080/orders?page=2');
$target = HttpUri::parse('https://preview.example.com');
$uri->replaceFrom($target, HttpUriComponent::ORIGIN);
// Candidate result if absence is copied: https://preview.example.com/orders?page=2
~~~

Copying an absent port versus preserving the receiver's port is a deliberate contract, not a side effect. Do not implement the group as intermediate valid HttpUri values when a valid final result requires changing dependent components together. Preserve structural roles and receiver policies; the host/path conversion is limited to the accepted policy in ADR 0004. Exact replacement signatures and absence semantics remain proposed.

Shared path operations may also help a future FileUri handle local and remote document references. File URI authority, OS path conversion, Windows drive and UNC syntax, encoding and filesystem safety require separate contracts. A domain-oriented UriHost may later distinguish host, registrable domain and public suffix under an explicit PSL policy; no network or trust guarantee follows. Neither extension changes the scope of HttpUri or creates a dependency on another library.

## Implementation and verification boundary

The immediate prerequisite is native PHP URI technical verification (ADR 0003): raw fidelity, port spelling, component presence, path boundaries, native mutation and resolution, and serialization. Build the Component Model and structural validation before dependent public operations. Introduce the accepted behavioral-policy direction and composition on that foundation. Replacement, construction, normalization and resolution can follow as their contracts become verifiable. Component value objects and comparison/difference may be introduced in focused increments; the ordering is a proposal and small internal component abstractions may be needed earlier.

Validate the path and query examples with independently authored synthetic cases when implementing. Test raw/decoded distinctions, segment boundaries, duplicate keys, absence versus empty, encoding, atomic replacement and reference resolution. Use the supported PHP platform and native features; verify future QueryParams and path-segment facilities before relying on them. Do not publish or introduce a dependency simply to match a feature list. No implementation, runtime test or new dependency is introduced by this record.

## References

- [RFC 3986, sections 3.3, 3.4, 5 and 6](https://www.rfc-editor.org/rfc/rfc3986.html)
- [WHATWG URL Standard: application/x-www-form-urlencoded](https://url.spec.whatwg.org/#application/x-www-form-urlencoded)

## Follow-up: query key inspection and lookup (2026-12-10)

Key presence and value lookup deserve explicit contracts alongside pair selection and transformation. For example, pagination, filtering and optional UI state often require reading a named field without rewriting the query. Candidate operations include has(), a single-value lookup, and an all-occurrences lookup; exact names, return types and missing-key behavior remain undecided.

Distinguish absent keys, valueless fields, explicitly empty values, nonempty textual values (including '0' and 'null') and repeated names. Do not use truthiness, an inferred scalar type or an associative-array conversion to determine presence. A nullable single-value result alone may not distinguish absence from a valueless field. Specify whether lookup matches raw or explicitly decoded names, how duplicate occurrences are selected or reported, and whether absence is represented by a result type, a nullable result with a separate presence predicate, or an exception. Preserve ordered pairs and the original raw representation; do not implicitly normalize or discard fields.

This is a proposed component-level contract, not an extension to the existing scalar HttpUri::query() accessor or a commitment to a particular API.

## Follow-up: UriPath foundation (2026-12-11)

[ADR 0017](0017-establish-uri-path-value-object.md) adopts the standalone raw path value, path-form predicates, raw and decoded segment inspection and HttpUri::uriPath(). Path transformations, hierarchy, base operations and component-object input types remain separate proposals.

## Follow-up: strict lexical hierarchy (2026-12-11)

[ADR 0021](0021-strict-lexical-path-hierarchy.md) adopts the concrete parent/child and ancestor/descendant contract for UriPath, preserving raw segment boundaries with an explicit root exception. Base operations and reference relativization remain separate proposals.

## Follow-up: defer base operations (2026-12-18)

[ADR 0022](0022-defer-base-operations-in-favor-of-segment-oriented-path-operations.md) records the accepted deferral of base, prefix and leading replacement operations in favor of investigating segment-oriented operations. The earlier candidates remain historical proposals; no replacement or relativization contract is adopted. This relative priority within UriPath does not make further path operations a prerequisite for the UriQuery foundation or a joint component release.
