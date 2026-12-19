# HTTP URI replacement and transformation

Replacement changes selected raw values and returns a new HttpUri. It does not change the receiver. Unlike exact composition, ordinary replacement applies the receiver's existing construction and maintained-state policies. Neither operation implies HTTP request suitability.

## Individual replacements

```php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('https://example.com:00443/orders?old#top');

assert($uri->withPort(443)->value() === 'https://example.com:443/orders?old#top');
assert($uri->withRawPort('')->value() === 'https://example.com:/orders?old#top');
assert($uri->withQuery(null)->value() === 'https://example.com:00443/orders#top');
assert($uri->withQuery('')->value() === 'https://example.com:00443/orders?#top');
assert($uri->replace(HttpUriComponent::Path, '/products')->path() === '/products');
```

The withScheme, withUserInfo, withHost, withPort, withRawPort, withPath, withQuery and withFragment methods replace one field. The generic replace method uses the same raw string contract as component(), including raw port spelling. Null removes an optional component; Path requires a string. Delimiters are not included in the inputs. Numeric port replacement does not impose a network-port range beyond the existing native parsing and fidelity boundary. PHP's ordinary scalar argument coercion rules apply to typed entry points.

withPath() accepts a raw string or UriPath; withQuery() accepts a raw string, UriQuery or null. A component object contributes its exact current raw value, not a normalized representation or a policy. The ordinary checked replacement boundary still validates URI roles and applies receiver policies. The generic replace() and transform() contracts remain scalar.

```php
$path  = $uri->uriPath()->appendSegment('42');
$query = $uri->uriQuery()?->append('format', 'json');

$updated = $uri->withPath($path)->withQuery($query);
assert($updated->value() === 'https://example.com:00443/orders/42?old&format=json#top');
```

See [ADR 0027](adr/0027-accept-component-value-objects-in-http-uri-construction.md).

## Atomic donor replacement

```php
$uri = HttpUri::parse('http://localhost:8080/orders?page=2');
$donor = HttpUri::parse('https://example.com');

assert($uri->replaceFrom($donor, HttpUriComponent::ORIGIN)->value()
    === 'https://example.com/orders?page=2');
assert($uri->replaceFrom($donor, HttpUriComponent::Scheme, HttpUriComponent::Host)->value()
    === 'https://example.com:8080/orders?page=2');
assert($uri->replaceFromExcept($donor, HttpUriComponent::Port)->value()
    === 'https://example.com:8080');
```

Selection uses the same case and bitmask union as componentsOnly/Except. Duplicate cases and overlapping masks are harmless. NONE or no arguments to replaceFrom selects nothing; no arguments to replaceFromExcept selects all. Selected absent and empty values are copied exactly, not skipped. Unselected components are retained subject to explicitly applicable receiver policies. Donor policies are not transferred. The donor's already completed raw state is the source; discarded information cannot be recovered.

Non-strict PHP callers may coerce scalar selectors to integer masks before the library validates them. For example, `false` may become `0` (NONE): `replaceFrom($donor, false)` then selects nothing, whereas `replaceFromExcept($donor, false)` selects every donor component. Numeric strings may also become valid but unintended masks. Validate untyped external selectors at the call site; strict callers should pass component cases or integer masks explicitly.

The entire intended tuple is assembled before validation. For instance, removing Scheme and AUTHORITY together can succeed when removing Host alone fails. Incompatible structures or component reinterpretation throw InvalidArgumentException. Conditional rooting and dot removal apply only under the established host/rootless-path policy, then maintained policies apply. Validation precedes lossy conversion and is repeated for changed final tuples. The operation does not perform a series of intermediate completed-value replacements.

For presence-based copying rather than exact replacement, see [overlay](http-uri-overlay.md). Selected absence remains a removal instruction only for exact replacement.

## Callable transformation

```php
$uri = HttpUri::parse('/ORDERS?');

assert($uri->transform(HttpUriComponent::Path, strtolower(...))->value() === '/orders?');
assert($uri->transform(HttpUriComponent::Query, static fn(string $value): ?string => null)->value()
    === '/ORDERS');
```

The callable is invoked once with the current raw value (a string for Path and present components, null for absent optional components). Port receives raw spelling, not an integer. A callback must accept the supplied value and return a string or, for optional components, null. Non-string results are rejected without implicit conversion. A result is an ordinary replacement candidate and is subject to the same validation and policy contracts. The callable is not retained or serialized.

Callback exceptions propagate unchanged. Caller-supplied callables own their execution, exception messages and stack frames; the library cannot redact them or undo callback side effects. Library-owned URI-bearing arguments remain sensitive.

Multiple arbitrary edits and multiple callback transformations are separate API design questions. This increment introduces no callback collection or premature component value-object abstraction.
