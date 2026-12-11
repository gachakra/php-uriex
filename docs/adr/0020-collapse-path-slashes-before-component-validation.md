# ADR 0020: Collapse path slashes before component validation

- Status: Proposed (implementation candidate for review)
- Date: 2026-12-11
- Related: [ADR 0007](0007-separate-uri-values-from-behavioral-policies.md), [ADR 0017](0017-establish-uri-path-value-object.md), [ADR 0019](0019-explicit-path-form-and-slash-transformations.md)

## Context

ADR 0019 delegates repeated slash collapse to UriPath. Its no-op guards recover the clean-path overhead, but paths requiring conversion still incur two additional native component parses, before and after collapse. The independent benchmark recorded 21.03 microseconds on the previous base and 31.48 microseconds on the optimized implementation for a 2,478-byte repeated-slash parse workload. These values belong to the environment and revisions recorded in ADR 0019, not a new benchmark.

For the current HttpUri::parse() Collapse path, the complete original URI is validated, a standalone UriPath is validated, the path is collapsed and validated again, and the changed enclosing URI is validated. The intermediate standalone value is not needed. The maintainer proposed performing the narrow transformation before the component factory validates the completed result.

## Proposed decision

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

Have collapseSlashes() delegate to parse(..., RepeatedPathSlashes::Collapse) for a changed value, preserving its no-op receiver reuse. HttpUri uses the same factory in the existing guarded Collapse branch. This keeps one collapse algorithm and one component validation boundary. For a changed Collapse parse, source-level native parse count decreases from four to three; actual performance requires measurement.

## Why validation can follow this specific transformation

Under the raw RFC 3986 path grammar in the fixed-authority validation context of ADR 0017, slash collapse only shortens runs of literal separators. It retains at least one slash from each nonempty run. It neither deletes non-slash bytes nor changes the order of those bytes. A malformed percent triplet interrupted by a slash remains interrupted; query/fragment delimiters, raw NUL, invalid bytes and other prohibited characters remain present. The empty/nonempty distinction and leading/trailing form are preserved. Consequently the raw path grammar accepts an input if and only if it accepts its collapsed form. Repeated slashes in a standalone path are allowed before collapse.

This grammar argument does not by itself prove every supported PHP patch's native parser accepts precisely the same inputs before and after collapse. Verify the acceptance equivalence using the existing native-backed Preserve factory and independent collapse oracle. Test raw bytes, malformed and valid percent triplets, literal and encoded separators, empty/root/relative forms, long paths, native rejection and redaction.

No generalized validation-after-transformation rule is adopted. Dot removal can erase a malformed segment (for example /bad%ZZ/../orders); it must not repair unvalidated input. Dot removal, normalization and other operations retain their current validation contracts. Do not add a general preprocessing callback.

## Enclosing URI boundary

HttpUri continues to validate the original intended roles before maintained conversion and the changed final roles afterwards. A valid standalone path can have an invalid role in an enclosing URI: a hostless intended path beginning with double slash cannot become valid merely because Collapse would remove a slash. Conditional rooting and dot removal still precede maintained Collapse. Exact composition and restoration still check their retained invariants. No change to HTTP URI public signatures, persistent policies, resolution, transient representation or serialization is proposed.

## Alternatives

- Independent UriPathFactory: unnecessary; the existing static factory can perform this operation and preserve private construction.
- Public unchecked factory or native-object shortcut: does not address all intermediate states and would require separate invariant proofs.
- Duplicate the regular expression in HttpUri: undermines the component capability decision of ADR 0019.
- Retain two component validations: conservative but redundant for this specific grammar-preserving operation if native compatibility is verified.
- Add a general construction strategy or policy engine: broader than this evidence supports.

## Verification and consequences

Acceptance of this candidate requires independent native-runtime equivalence checks on PHP 8.5.0, a current supported PHP 8.5 patch and later supported PHP where available; differential HttpUri compatibility and a repeat base/head benchmark using the ADR 0019 workloads, with emphasis on paths that actually change. No measured improvement is claimed before execution. The final enclosing URI validation remains necessary; this is not a security authorization or routing equivalence operation.

Hierarchy, base operations, empty-segment insertion and other transformation optimizations remain separate decisions. No dependency or serialization changes.
