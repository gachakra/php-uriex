# HttpUri comparison conditions

Exact raw equality remains the default. `equals()`, `equalsOnly()`, `equalsExcept()` and `equalsIncludingPolicies()` retain their existing contracts. Explicit comparison conditions are transient: they neither change a URI nor become retained behavioral policies.

## Trailing slash comparison

~~~php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;

$a = HttpUri::parse('https://example.com/orders?page=1');
$b = HttpUri::parse('https://example.com/orders/?page=2');

$a->equalsWith($b, TrailingSlashComparison::Ignore); // false
$a->equalsOnlyWith($b, TrailingSlashComparison::Ignore, HttpUriComponent::Path); // true
$a->equalsExceptWith($b, TrailingSlashComparison::Ignore, HttpUriComponent::Query); // true
~~~

The three methods require an explicit condition. `Exact` agrees with the corresponding existing equality method. `Ignore` compares paths after removing the entire run of literal trailing slashes, except that a nonempty slash-only path compares as '/'. An empty path remains empty. This rule is independent of authority and scheme, including when only Path is selected.

| A (raw path) | B (raw path) | Ignore |
| --- | --- | --- |
| /orders | /orders/ | true |
| /orders/ | /orders/// | true |
| orders | /orders | false |
| / | /// | true |
| empty | / | false |
| /orders%2F | /orders/ | false |
| /a//b | /a/b | false |

Slash-only runs longer than one slash are shown as raw paths of valid authority-bearing references, not standalone URI references.

The relation compares canonical path representatives and is reflexive, symmetric and transitive. Other selected raw components retain strict spelling and presence comparison. Literal leading and interior slashes, encoded slashes, case, dot segments, query and fragment text are not normalized. In particular, an HTTP URI with an empty path does not compare equal to its root-path variant under this condition; explicit HTTP normalization has a different contract.

## Scope and state

`equalsOnlyWith($other, $comparison, ...$components)` and `equalsExceptWith($other, $comparison, ...$components)` use the existing [selection mask contract](http-uri-components.md), including validation of every argument, empty scopes, duplicate selectors, and caller-side scalar coercion for integer masks. If Path is not selected, the condition has no effect. All-component selection agrees with equalsWith(); no exclusions also agree with equalsWith().

Neither URI is mutated, reconstructed or normalized. Comparison does not apply retained policies anew or compare policy settings. Getters, representations and serialization remain unchanged.

This is an explicit application comparison, useful for navigation state where a caller deliberately treats trailing slash variants alike. It does not establish routing behavior, resource identity, safe destinations, authorization or HTTP origin equivalence.

See [the executable example](../examples/HttpUri/RouteComparison.php) and [ADR 0015](adr/0015-explicit-trailing-slash-comparison.md).
