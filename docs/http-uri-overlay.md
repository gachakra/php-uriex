# HTTP URI overlay

Overlay applies selected, present donor components to a receiver. It returns an immutable completed HttpUri through the ordinary checked construction boundary. It is not exact replacement, query-pair merging or RFC reference resolution.

~~~php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$base = HttpUri::parse('https://example.com/catalog?sort=name#results');
$donor = HttpUri::parse('?sort=price');

$base->overlay($donor)->value();
// 'https://example.com/catalog?sort=price#results'

$base->overlayOnly($donor, HttpUriComponent::Query)->value();
// 'https://example.com/catalog?sort=price#results'

$base->overlayExcept($donor, HttpUriComponent::Query)->value();
// 'https://example.com/catalog?sort=name#results'
~~~

## Presence and selection

| Selected donor field | Action |
| --- | --- |
| Optional field: null | Retain receiver field |
| Optional field: empty string | Copy explicit empty value |
| Path: empty string | Retain receiver path |
| Path: '/' or any other nonempty string | Copy |
| Raw port, path, query or fragment: '0' | Copy |

Presence agrees with the existing component predicates: optional fields are present when non-null and Path is present when nonempty. A donor is a completed URI, not a patch containing independent removal instructions. Use exact replacement or with-methods to remove a component or clear the path.

overlay() selects all fields; overlayOnly() selects the union of the supplied cases and masks; overlayExcept() selects the complement of that union. Only with no arguments or NONE selects nothing; Except with no arguments or NONE selects everything. ALL reverses these effects. Duplicates are harmless, and every mask must be valid even when no donor fields are present. The existing [selection and caller-side scalar coercion contract](http-uri-components.md) applies. Excluding a field retains it from the receiver rather than removing it from the result.

## Construction and precedence

The donor's current raw values take precedence for selected present fields. Assemble the complete tuple before validation and apply the receiver's construction and maintained policies using the same boundary as replacement. The donor's policies and pre-policy history are not transferred. Unselected or absent donor fields retain receiver values in the candidate tuple, but applicable receiver policies can still change the completed result (for example, rooting a retained relative path when a host is added).

Incompatible combinations throw InvalidArgumentException. No dependent field is implicitly removed. Each call validates a single resulting tuple; a chain of overlays performs separate constructions, not one atomic multi-donor operation. Later present selected fields take precedence in a chain, subject to intermediate validation and policy effects.

## Distinct operations and security

With receiver `https://example.com/orders?old#top` and donor `?new`:

| Operation | Result |
| --- | --- |
| Exact replacement of ALL | ?new |
| Overlay | https://example.com/orders?new#top |
| RFC reference resolution | https://example.com/orders?new |

Overlay copies the complete raw query field, not individual query pairs. A host change can retain a previous userinfo, port, scheme, query or fragment. For example, overlaying `https://preview.example.com` on `https://example.com:8443/orders` retains port 8443 and the path. Choose fields and remove sensitive or inappropriate retained information deliberately. Overlay is not a safe endpoint switching or authorization mechanism, and syntax validation does not establish a safe network destination.

See [ADR 0016](adr/0016-presence-based-component-overlay.md), [replacement](http-uri-replacement.md) and the [executable example](../examples/HttpUri/Overlay.php).
