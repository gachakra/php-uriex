# HTTP URI builder

A mutable HttpUriBuilder represents construction state, not a completed URI. Use HttpUri::builder() for a fresh state or HttpUri::toBuilder() for a snapshot of an existing completed value.

## Construction

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

$builder = HttpUri::builder(
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    RepeatedPathSlashes::Collapse,
);

$builder->scheme('https')->path('a//../b');
$builder->host('example.com')->rawPort('00443')->query('');

$uri = $builder->build();
assert($uri->value() === 'https://example.com:00443/a/b?');

$builder->withPolicies(RepeatedPathSlashes::Preserve, WhenRelativePathWithHost::ToAbsolutePreservingDots);
assert($builder->build()->value() === 'https://example.com:00443/a//../b?');
assert($uri->value() === 'https://example.com:00443/a/b?');
```

The component setters mutate and return the same builder. The path and query setters also accept UriPath and UriQuery respectively, projecting their current raw values into the candidate state. They accept raw values, using null to remove optional fields and an empty string for an empty path or present empty optional field where valid. port(?int) chooses decimal spelling; rawPort(?string) preserves raw spelling. URI syntax and cross-component structure are validated only at build(). Invalid intermediate state can be corrected before building. Policy types and duplicates are checked when supplied, but conversions are deferred.

A build invokes the same checked component construction path as ordinary replacement: validate intended roles, apply conditional rooting and literal dot removal where applicable, apply maintained policies, and revalidate changed final roles. No implicit deletion or repair of unrelated components is performed. A failed build throws InvalidArgumentException and leaves the builder unchanged. A successful build also leaves the stored candidates unchanged; each result is an immutable snapshot. Previously collapsed completed values cannot recover the information that was already lost before toBuilder().

For example, component objects can be supplied without an explicit value() call:

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;

$uri = HttpUri::builder()
    ->path(UriPath::parse('/orders'))
    ->query(UriQuery::parse('flag'))
    ->build();

assert($uri->value() === '/orders?flag');
```

A standalone path can still be invalid in the enclosing URI role. The builder stores raw candidates and checks that role only at build(), just as with scalar input.

## Derivation and branching

```php
$base = HttpUri::parse('HTTPS://example.com:00443/orders?')->toBuilder();

$preview = $base->clone()->host('preview.example.com')->build();
$production = (clone $base)->host('production.example.com')->build();

assert($preview->value() === 'HTTPS://preview.example.com:00443/orders?');
assert($production->value() === 'HTTPS://production.example.com:00443/orders?');
assert($base->build()->value() === 'HTTPS://example.com:00443/orders?');
```

Both clone() and PHP's clone operator support independent branches, including incomplete candidates and effective policy settings. Assigning the same builder to another variable does not clone it. Setters on one branch cannot change another branch or any already completed HttpUri. The builder's withPolicies method mutates its construction configuration; unlike HttpUri::withPolicies, it does not produce or convert a completed value.

Use direct immutable replacement when one completed operation is sufficient. Use the builder when several changes, conditional construction or reusable branches need to be assembled before final validation. No builder interface, generic setter collection or serialization compatibility contract is introduced here.
