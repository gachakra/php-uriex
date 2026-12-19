# HttpUri behavioral policies

HttpUri keeps the current raw URI components separate from the immutable settings governing future operations. The supported policy types are closed native enums implementing HttpUriPolicy; the marker interface is not a plugin registration mechanism.

~~~php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

$reference = HttpUri::parse(
    '../Orders?#',
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
);

$uri = $reference->withHost('EXAMPLE.COM');

$reference->value(); // '../Orders?#'
$uri->value();       // '//example.com/Orders?#'
~~~

## Effective settings

| Policy type | Default |
| --- | --- |
| WhenRelativePathWithHost | ToAbsolutePreservingDots |
| SchemeAndHostCase | Preserve |
| RepeatedPathSlashes | Preserve |

~~~php
$uri->policies(); // array keyed by the three concrete policy class names
$uri->policy(SchemeAndHostCase::class); // SchemeAndHostCase::LowerCase

$changed = $uri->withPolicies(WhenRelativePathWithHost::Throw);
$changed->policy(SchemeAndHostCase::class); // SchemeAndHostCase::LowerCase
~~~

Both parse() and withPolicies() accept variadic policy cases. Duplicate policy types (even identical cases) and unsupported marker-interface implementations are rejected with InvalidArgumentException. Argument order is irrelevant. withPolicies() changes only the supplied policy types and leaves the receiver unchanged. Selecting the default case explicitly resets that setting. policies() returns a snapshot, including the effective defaults, and policy() performs checked lookup by concrete policy class name.

## Host and path replacement

withHost(?string $host) replaces the raw host, removing it with null. withPath(string|UriPath $path) replaces the raw path, including the empty string. A UriPath contributes its current raw value. The arguments represent raw components, not URI strings or decoded values. Other components are retained. Invalid component syntax or a resulting structural conflict is rejected, rather than silently removing dependent components or repairing their interpretation.

WhenRelativePathWithHost applies only when the intended result combines a nonempty host with a nonempty rootless path. Parsing a valid relative reference does not trigger it.

| Intended host and path | Throw | ToAbsolutePreservingDots | ToAbsoluteRemovingDots |
| --- | --- | --- | --- |
| example.com, ../Orders | reject | //example.com/../Orders | //example.com/Orders |
| example.com, %2E%2e/Orders | reject | //example.com/%2E%2e/Orders | //example.com/%2E%2e/Orders |
| example.com, /a/../Orders | unchanged path | unchanged path | unchanged path |
| example.com, empty path | unchanged path | unchanged path | unchanged path |

~~~php
$base = HttpUri::parse(
    'https://example.com:00443/Old?#',
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
);

$base->withPath('../Orders')->value();
// 'https://example.com:00443/Orders?#'
~~~

ToAbsoluteRemovingDots roots the path and removes only complete literal dot segments according to RFC 3986 section 5.2.4. Encoded dots are not decoded. Dot removal itself does not collapse repeated slashes. This is not reference resolution or general normalization. Invalid syntax is checked before conversion, including malformed percent escapes, literal NUL bytes and unexpected component delimiters.

SchemeAndHostCase::LowerCase applies to the actual stored scheme and host, including when a replacement explicitly supplies uppercase letters. Percent triplets retain their exact spelling. It does not change userinfo, port, path, query or fragment, and does not expand or compress an IP literal. Switching back to Preserve does not recover discarded case spelling. Preserve means no additional case conversion.

~~~php
$uri = HttpUri::parse(
    'HTTPS://%4AEXAMPLE%4a.COM:00443/Orders',
    SchemeAndHostCase::LowerCase,
);

$uri->value(); // 'https://%4Aexample%4a.com:00443/Orders'
$uri->rawPort(); // '00443'
$uri->withPolicies(SchemeAndHostCase::Preserve)
    ->withHost('EXAMPLE.COM')->value();
// 'https://EXAMPLE.COM:00443/Orders'
~~~

RepeatedPathSlashes::Collapse replaces each run of two or more adjacent literal slashes in the raw path with one slash. Preserve (the default) leaves those runs intact. Authority delimiters, percent-encoded slashes, query and fragment are unaffected. Collapse does not remove dot segments and is not RFC normalization.

~~~php
use Notonza\PhpUriEx\Option\UriSlash;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;

$uri = HttpUri::parse(
    'https://example.com//a///b//',
    RepeatedPathSlashes::Collapse,
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
);

$uri->path(); // '/a/b/'
$uri->value(without: UriSlash::Trailing); // 'https://example.com/a/b'
$uri->withPath('a//../b')->path(); // '/a/b'
~~~

Validation of the input precedes all conversions. Conditional rooting and literal dot removal precede slash collapse within the same operation, preserving empty segments until dot removal has interpreted them. Scheme/host case conversion affects independent components. An already-collapsed completed path cannot recover previously removed empty segments when a later operation adds a host or when Preserve is selected.

These conversions use the receiver's effective settings; there is no per-operation override. The final raw tuple is checked against native parsing, so a string that parses with different component roles is not accepted as a successful replacement.

## Equality

equals() compares the current raw components exactly, including presence and raw port spelling. It does not compare policy settings or establish normalized resource identity. equalsIncludingPolicies() additionally compares the effective enum cases.

~~~php
$a = HttpUri::parse('../Orders');
$b = $a->withPolicies(WhenRelativePathWithHost::Throw);

$a->equals($b);                  // true
$a->equalsIncludingPolicies($b); // false
~~~

## Serialization and restoration

The policy-bearing writer stores the current raw reference and every effective policy, including defaults, in a versioned scalar payload. The schema version is independent of the package version.

~~~php
HttpUri::parse('https://example.com:00443/Orders', SchemeAndHostCase::LowerCase)
    ->__serialize();

// [
//     'version'  => 2,
//     'raw'      => 'https://example.com:00443/Orders',
//     'policies' => [
//         'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
//         'SchemeAndHostCase'        => 'LowerCase',
//         'RepeatedPathSlashes'      => 'Preserve',
//     ],
// ]
~~~

Version 2 requires exactly these three top-level keys and all three supported policy keys, with valid scalar identifiers. Version 1 remains readable with its exact original two policy keys and the fixed historical RepeatedPathSlashes::Preserve setting. Key order is irrelevant. Unknown, null or non-integer versions are rejected without legacy fallback. Restoration validates the completed state rather than applying conversions. For example, a serialized uppercase host paired with LowerCase, or a repeated raw path slash paired with Collapse, is rejected.

The previous unversioned raw-only payload remains readable, with fixed historical defaults (ToAbsolutePreservingDots, SchemeAndHostCase::Preserve and RepeatedPathSlashes::Preserve), exact raw spelling and the historical tolerance of unrelated extra keys. Extra legacy fields cannot select policies. Acceptance still depends on the supported native PHP parser: a reference accepted on a newer patch may be rejected by an older patch. Serialized URI data is not redacted and may contain sensitive information.

See [ADR 0003](adr/0003-structural-representation-of-uri-values.md), [ADR 0004](adr/0004-path-structure-and-relative-references.md) and [ADR 0007](adr/0007-separate-uri-values-from-behavioral-policies.md) for the design rationale and remaining staged operation families.
