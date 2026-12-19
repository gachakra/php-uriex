# ADR 0026 — Organize URI types by responsibility

- Status: Accepted for the next major version (not a change to 1.x)
- Date: 2026-12-20

## Context

The root namespace initially held most types. As component selection, named composition, retained behavioral settings, and transient operation choices grew, conceptually distinct types became difficult to locate. A directory structure should reflect the roles established by ADRs 0001, 0002, 0005, 0007, 0015, 0024 and 0025, rather than whether a type happens to be an enum.

## Decision

Retain the principal values `HttpUri`, `UriPath`, `UriQuery`, and the construction entry point `HttpUriBuilder` in the root. Place supporting types in the following subnamespaces and matching directories, under the existing PSR-4 prefix:

| Namespace | Responsibility |
| --- | --- |
| `Component` | Common and HTTP-specific component selection vocabulary |
| `Composition` | Named compositions, their contract, and the composition trait |
| `Policy` | The supported maintained HttpUri policy vocabulary and its marker |
| `Option` | Explicit, operation-scoped query matching, path comparison and representation choices |
| `Internal` | Existing non-public implementation support (unchanged) |

`UriPath` and `UriQuery` are values, not selection vocabulary, so they remain principal entry points. `RepeatedPathSlashes` remains in `Policy` because it is a maintained HttpUri policy, despite its additional construction-only use by UriPath. Comparison, representation and query matching settings are not instance-scoped HttpUri policies; grouping them in `Option` does not introduce a shared abstraction or marker interface.

No behavior, enum cases, masks, or method contracts other than the namespaces of supporting types are changed. The existing Composer PSR-4 mapping and internal implementation namespace remain in place.

## Alternatives

- Keep all public types in one flat namespace: preserves imports but fails to communicate the growing separation of responsibilities.
- Move files while retaining original fully qualified names using a classmap: preserves existing imports but separates the source layout from the namespace and requires a second autoload convention.
- Keep legacy names as aliases: reduces immediate import migration but retains two vocabularies and adds an ongoing compatibility surface.

For a major release, a single clear namespace vocabulary is preferred.

## Consequences

Fully qualified names of the relocated enums, interface types and trait change. Current examples, API guides, and tests must use the new imports. Historical ADRs describe their original context and are not rewritten. Policy class-string keys change, and serialized standalone enums using the old fully qualified names require migration. The custom URI value serialization schemas remain stable; the stored policy identifiers are independent of namespaces.

The change is intentionally confined to a major release. See [migration guidance](../namespace-migration.md) for the complete mapping and compatibility details.
