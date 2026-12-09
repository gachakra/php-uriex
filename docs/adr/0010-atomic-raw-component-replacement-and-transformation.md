# ADR 0010: Atomic raw component replacement and callable transformation

- Status: Accepted
- Date: 2026-12-10
- Related: ADR 0002, ADR 0003, ADR 0006, ADR 0007, ADR 0009

## Context

Changing an endpoint while retaining a path and query requires structural replacement, not composition or string concatenation. Sequential immutable replacements can fail on intermediate structures or apply lossy policies too early. An optional component may be absent or present with an empty raw value.

## Decision

Provide individual with-methods corresponding to existing scalar accessors, withPort(?int) for decimal numeric spelling and withRawPort(?string) for raw spelling. A generic replace(HttpUriComponent, ?string) uses raw values; Path rejects null. Avoid a combined numeric/string port contract that makes representation less explicit.

replaceFrom selects donor fields using the existing case/mask union; replaceFromExcept selects its complement. Copy selected raw fields including null and empty string. Retain unselected fields and receiver policies. A donor's absence is an intentional removal when selected, not an implicit instruction to retain the previous value. Presence-only copying would be a different operation. No separate origin-copy shortcut is required.

Assemble the complete intended raw tuple before invoking the existing checked construction path. Validate lexical roles before lossy policy conversions, apply conditional rooting and literal dot removal if applicable, apply maintained policies, and validate changed final roles. Reject incompatible structures; do not remove dependent fields implicitly. Do not finalize intermediate updates. The source is the donor's completed value, not its historical pre-policy input.

transform(HttpUriComponent, callable) computes one raw field from the current raw value. Invoke the callable once; do not retain it. An absent optional component supplies null, Path supplies a string, and Port supplies raw spelling. Reject non-string/non-null results and null Path. Propagate callback exceptions unchanged; caller-owned execution and diagnostics are outside the library's redaction boundary. Protect URI-bearing arguments in library-owned frames.

## Consequences

Replacement, selection, exact composition, representation and policy remain distinct. Reuse the existing native validation boundary and internal raw tuple; no new generic operation engine is required. Atomic donor replacement provides a useful operation without requiring a Builder. Builder and multi-callback or arbitrary multi-field update interfaces remain separate decisions. No serialization schema change is required. This decision does not claim that URI values are safe HTTP request targets.

## Alternatives

- Sequential setters: cannot express every valid final tuple and may apply policy prematurely.
- Skip absent donor fields: useful for a different merge contract, but ambiguous for explicit selected replacement.
- Accept a callable in replace(): mixes explicit replacement with computation and obscures callback contracts.
- Generic callback collection: unnecessary for the initial single-component transformation; defer until there is a concrete atomic multi-callback use case.
