# ADR 0020: Collapse path slashes before component validation

- Status: Accepted
- Date: 2026-12-11
- Related: [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0019](0019-explicit-path-form-and-slash-transformations.md)

## Context

ADR 0019 delegates repeated slash collapse to UriPath. Its no-op guards recover the clean-path overhead, but paths requiring conversion still incur two additional native component parses, before and after collapse. The independent benchmark recorded 21.03 microseconds on the previous base and 31.48 microseconds on the optimized implementation for a 2,478-byte repeated-slash parse workload. These values belong to the environment and revisions recorded in ADR 0019, not a new benchmark.

Before this change, for the HttpUri::parse() Collapse path, the complete original URI is validated, a standalone UriPath is validated, the path is collapsed and validated again, and the changed enclosing URI is validated. The intermediate standalone value is not needed. The maintainer proposed performing the narrow transformation before the component factory validates the completed result.

## Decision

Extend the existing static factory additively:

~~~php
public static function parse(
    #[\SensitiveParameter]
    string              $path,
    RepeatedPathSlashes $slashes = RepeatedPathSlashes::Preserve,
): self
~~~

Preserve remains the default and the raw input contract is unchanged. Collapse replaces each literal slash run of length at least two by one slash, then invokes the existing native-backed component validator once before constructing the readonly value. No unvalidated UriPath is created. No new factory class or unchecked constructor is needed.

Reuse RepeatedPathSlashes as the vocabulary for how to handle adjacent literal slashes. It implements HttpUriPolicy for maintained HttpUri use, but on UriPath::parse() its meaning is a one-shot construction choice. It is not retained, does not influence later append/prepend operations, and is not included in the serialized value. Do not accept arbitrary HttpUriPolicy values or a variadic policy set. The existing enum's role in HttpUri is unchanged. Reusing the enum avoids a duplicate Preserve/Collapse type for the same transformation.

Have collapseSlashes() delegate to parse(..., RepeatedPathSlashes::Collapse) for a changed value, preserving its no-op receiver reuse. HttpUri uses the same factory in the existing guarded Collapse branch. This keeps one collapse algorithm and one component validation boundary. For a changed Collapse parse, source-level native parse count decreases from four to three; measured performance is recorded below.

## Why validation can follow this specific transformation

Under the raw RFC 3986 path grammar in the fixed-authority validation context of ADR 0017, slash collapse only shortens runs of literal separators. It retains at least one slash from each nonempty run. It neither deletes non-slash bytes nor changes the order of those bytes. A malformed percent triplet interrupted by a slash remains interrupted; query/fragment delimiters, raw NUL, invalid bytes and other prohibited characters remain present. The empty/nonempty distinction and leading/trailing form are preserved. Consequently the raw path grammar accepts an input if and only if it accepts its collapsed form. Repeated slashes in a standalone path are allowed before collapse.

This grammar argument does not by itself prove every supported PHP patch's native parser accepts precisely the same inputs before and after collapse. Verify the acceptance equivalence using the existing native-backed Preserve factory and independent collapse oracle. Test raw bytes, malformed and valid percent triplets, literal and encoded separators, empty/root/relative forms, long paths, native rejection and redaction.

No generalized validation-after-transformation rule is adopted. Dot removal can erase a malformed segment (for example /bad%ZZ/../orders); it must not repair unvalidated input. Dot removal, normalization and other operations retain their current validation contracts. Do not add a general preprocessing callback.

## Enclosing URI boundary

HttpUri continues to validate the original intended roles before maintained conversion and the changed final roles afterwards. A valid standalone path can have an invalid role in an enclosing URI: a hostless intended path beginning with double slash cannot become valid merely because Collapse would remove a slash. Conditional rooting and dot removal still precede maintained Collapse. Exact composition and restoration still check their retained invariants. No change to HTTP URI public signatures, persistent policies, resolution, transient representation or serialization is introduced.

## Alternatives

- Independent UriPathFactory: unnecessary; the existing static factory can perform this operation and preserve private construction.
- Public unchecked factory or native-object shortcut: does not address all intermediate states and would require separate invariant proofs.
- Duplicate the regular expression in HttpUri: undermines the component capability decision of ADR 0019.
- Retain two component validations: conservative but redundant for this specific grammar-preserving operation if native compatibility is verified.
- Add a general construction strategy or policy engine: broader than this evidence supports.

## Independent verification and acceptance (2026-12-11)

The [independent review](https://github.com/gachakra/php-uriex/pull/45#pullrequestreview-6298836934) reported no actionable findings and confirmed the narrow validation order and construction-only use of RepeatedPathSlashes.

- Reviewed base and merge base: `0092f7f2e4f84e741e939b7bdd6c2332cb5f3179` (develop, after ADR 0019).
- Reviewed implementation: `e9037db7a3d0949072022f468466e032f8c86b68`.

The reviewer directly exercised the native RFC 3986 parser on original and independently collapsed paths in the fixed-authority component context, with a separate grammar check. Acceptance agreed across 200,232 cases per runtime on PHP 8.5.0, 8.5.13 and 8.6.0 with ext-uri. The scanner changed 200,227 cases; 1,945 cases were valid. Coverage included byte placements, two-byte percent candidates in uninterrupted and interrupted positions, delimiters, encoded data and paths up to 295 KB. The native NUL behavior differs (ValueError on 8.5.0, null on the other tested versions), but both public factory modes consistently reject NUL with InvalidArgumentException and the exercised exception arguments are redacted.

Default and Collapse factory outcomes matched the native outcomes and independent spelling oracle. Construction-only semantics, no-op reuse, serialization, malformed input and retained policy invariants passed. All 49,512 Base/HEAD HttpUri observations per runtime matched byte-for-byte over all 12 policy sets, covering construction, replacement, builder, normalization, both resolution directions, composition, representations, serialization, restoration and exceptions.

PHPUnit passed on all three runtimes: 805 tests, with 14,360 assertions on 8.5.0 and 14,363 on 8.5.13 and 8.6.0. Nine guide snippets and thirteen executable examples passed with assertions enabled. The independent reviewer also verified Composer validation, strict PSR-4 generation and matching Git and Composer archives. The [Tests workflow](https://github.com/gachakra/php-uriex/actions/runs/48784337334) and [Reviewer Infrastructure workflow](https://github.com/gachakra/php-uriex/actions/runs/48784337303) passed on the reviewed implementation.

### Repeat benchmark

The reviewer used the same PHP 8.5.13 container and ext-uri as the ADR 0019 follow-up, with CLI OPcache/JIT disabled. All 15 previous workloads were replayed over nine paired rounds, alternating Base–HEAD and HEAD–Base order. After warm-up each measurement timed 16,000 short calls or 1,800 long calls. All serialized result hashes matched. The six workloads reported in the review are reproduced below; the other nine numerical results were not supplied. Times are medians in microseconds per call; Change is the median of paired percentage changes, not the ratio of the two displayed time medians.

| Workload | Path | Base µs | HEAD µs | Change |
| --- | ---: | ---: | ---: | ---: |
| Default parse, control | clean, 17 B | 1.63 | 1.65 | +0.3% |
| Parse with Collapse | clean, 17 B | 1.71 | 1.77 | +3.5% |
| Parse with Collapse | repeated slashes, 20 B | 4.24 | 3.96 | −9.3% |
| Parse with Collapse | clean, 2,320 B | 8.00 | 7.80 | −2.0% |
| Parse with Collapse | repeated slashes, 2,478 B | 31.14 | 24.67 | **−21.7%** |
| Normalize with Collapse | clean, 2,320 B | 9.16 | 9.17 | −3.3% |

The 2,478-byte repeated-slash workload improved in all nine pairs, with reductions of 13.5–23.0%. The 20-byte repeated-slash workload ranged from a 13.2% reduction to a 3.6% increase. Unchanged-path workloads had small mixed changes within the measured spread. Source inspection confirms that a changed Collapse parse now uses three native parser invocations instead of four, retaining both enclosing URI validations.

The earlier ADR 0019 values of 21.03 and 31.48 microseconds for the 2,478-byte workload are historical measurements from a different session; they are not a paired comparison against this HEAD. The present measurements establish improvement against the immediate base in the tested environment, not universal throughput or HTTP latency guarantees. The remaining component validation is deliberate.

The maintainer accepts this decision following independent review. This narrow optimization does not authorize bypassing other component validation or changing the enclosing URI validation order. Implementation acceptance is distinct from publication.

## Consequences

The final enclosing URI validation remains necessary; this is not a security authorization or routing equivalence operation.

Hierarchy, base operations, empty-segment insertion and other transformation optimizations remain separate decisions. No dependency or serialization changes.
