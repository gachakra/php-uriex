# ADR 0014: Establish the HTTP URI core as the initial stable scope

- Status: Accepted (initial stable scope; see publication follow-up)
- Date: 2026-12-10
- Related: ADR 0006, ADR 0007, ADR 0008, ADR 0009, ADR 0010, ADR 0011, ADR 0012, ADR 0013

## Context

The initial roadmap included component value objects and advanced comparison/difference before a stable release. The native-backed HttpUri now supports the core application use cases of inspecting references, composing selected structures, switching endpoints, constructing values, applying explicit policies, comparing selected fields, normalizing and resolving references. Further component abstractions require distinct decisions about raw data, structural semantics, encoding and interpretation. Requiring all of them for the first stable release would couple their design schedules to a core that can already be used independently.

## Decision

The first stable release targets the existing HTTP URI core, including named inspection predicates and executable consumer examples. Stability means committing to the documented public contracts, not declaring all planned capabilities complete. Public scalar accessors, structural roles, absence versus explicit emptiness, named arguments, exceptions, immutable completed values, policy lifecycle and versioned serialization remain meaningful compatibility commitments. Entry points marked internal are not supported consumer APIs.

The inspection methods added in PR #30 observe current completed state. Optional component presence is non-null, including explicit empty fields; hasPath() means a nonempty path. Leading and trailing slash predicates inspect literal raw path boundaries, including the root. isEmpty() identifies the empty reference, independent of policy. isHttp() and isHttps() classify explicit schemes without regard to ASCII letter case. These methods neither transform the value nor determine HTTP request safety.

Use independently executable examples with assertions to show actual application uses. Keep application-owned parameter generation explicit and use native PHP functions where adequate. Examples and detailed repository documentation remain outside the runtime distribution archive; retain the existing allowlist.

## Alternatives

- Wait for all component value objects and advanced comparison/difference: broader initial functionality, but defers a usable core and creates pressure to prematurely stabilize distinct contracts.
- Publish without the consumer inspection increment or examples: possible at the runtime level, but weakens the clarity and demonstrability of daily use.
- Promise component object signatures or delivery versions now: prematurely constrains design before the corresponding contracts have been validated.

## Verification and publication

The core normalization/resolution work was independently reviewed in [PR #29](https://github.com/gachakra/php-uriex/pull/29#pullrequestreview-6266512081). [PR #30's independent review](https://github.com/gachakra/php-uriex/pull/30#pullrequestreview-6267577379) reported no actionable inspection API findings and no severe public-contract issue blocking the reviewed initial stable scope. Its example separator finding was corrected; the maintainer authorized proceeding without another independent review of the example/CI-only delta, as [recorded in the reply](https://github.com/gachakra/php-uriex/pull/30#discussion_r4862342923). The [integrated develop CI](https://github.com/gachakra/php-uriex/actions/runs/48385991097) passed.

Documentation alignment, final revision verification and maintainer authorization remain separate publication steps. This accepted scope does not assert that a stable package has already been released.

## Consequences

The [development roadmap](../roadmap.md) moves component value objects and advanced comparison/difference to subsequent increments. Path and query are the first component-oriented design priorities. Host, userinfo, further schemes and additional policies remain candidates, not promises of signatures or versions. The existing design records preserve their historical rationale; later accepted contracts take precedence over superseded proposals.

## Follow-up: publication (2026-12-18)

The initial stable HTTP URI core was published as [v1.0.0](https://github.com/gachakra/php-uriex/releases/tag/v1.0.0). The original verification and publication section records the decision-time state. Future releases continue to distinguish design acceptance, implementation, verification and publication.
