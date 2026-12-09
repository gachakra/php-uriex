# ADR 0012: Resolve references before maintained URI policies

- Status: Accepted
- Date: 2026-12-10
- Related: ADR 0003, ADR 0004, ADR 0005, ADR 0007, ADR 0010

## Context

Reference resolution interprets an existing reference using an absolute base. It is not the conditional rooting operation used by component replacement. The native RFC 3986 implementation already supplies the resolution algorithm, with prior raw-fidelity observations recorded in ADR 0003.

## Decision

Provide resolve(HttpUri $reference) on the base and resolveAgainst(HttpUri $base) on the reference. Both require an absolute HTTP(S) base and use the native algorithm with the current raw reference. The receiver's effective policies survive; the other operand's settings are not transferred. Both operands are already completed values, and any previously discarded information cannot be recovered.

Extract the raw port from the native-derived rendering, check consistency with its numeric port, and obtain other raw components from native raw getters. Verify inherited scheme, authority, query and fragment against the RFC selection rules. When the reference has no scheme, authority or nonempty path, verify the exact inherited base path as well; no dot removal occurs on that inheritance branch. Validate the native-derived exact tuple against the HTTP model, then apply maintained policies and revalidate any changed result. Native path merging and literal dot removal precede these policies. Do not use the conditional host/rootless-path construction policy as an RFC algorithm.

Reject invalid bases, unsupported resulting structures and unexpected role or inherited-value changes. Sanitize native invalid-URI exceptions without retaining their diagnostic chains. No automatic normalization, network access, security authorization or serialization format change is introduced.

## Alternatives

- Implement the complete RFC resolution algorithm independently: duplicates native functionality and introduces an unnecessary second algorithm.
- Parse only native raw rendering: can lose the original IPv6 spelling; use raw getters and separate port extraction.
- Apply receiver policies to the reference before resolution: can erase empty path segments before RFC dot removal.
- Use ordinary component replacement: conflates conditional host/path construction and RFC reference interpretation.

## Verification

The prior native runtime observations support this design direction. New regression tests cover RFC examples, raw authority inheritance, empty delimiters, encoded dots, policy order and receiver policy ownership. New integration results and independent verification remain pending.

## Follow-up: initial stable scope and implementation status (2026-12-10)

Implemented and merged in [PR #29](https://github.com/gachakra/php-uriex/pull/29). The [independent review](https://github.com/gachakra/php-uriex/pull/29#pullrequestreview-6266512081) reported no actionable findings at the reviewed head, 13,680 resolution operations across both directions and three PHP runtimes (8.5.0, 8.5.13 and 8.6.0), exact inherited raw path and authority checks, and successful diagnostic regression checks. The [matching CI](https://github.com/gachakra/php-uriex/actions/runs/48369795890) passed. The previously pending verification statement is historical.
