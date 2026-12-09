# HTTP URI reference resolution

Resolution interprets an existing URI reference against an absolute HTTP(S) base. It is distinct from adding a host, appending a path segment, replacement, or normalization.

```php
use Notonza\PhpUriEx\HttpUri;

$base = HttpUri::parse('https://example.com/shop/items/');
$reference = HttpUri::parse('../orders');

assert($base->resolve($reference)->value() === 'https://example.com/shop/orders');
assert($reference->resolveAgainst($base)->value() === 'https://example.com/shop/orders');
```

Both operations use the native RFC 3986 resolution algorithm. The base must have an explicit HTTP(S) scheme, even when the reference is itself absolute. A trailing slash in the base changes the meaning of its final path segment. An absolute reference supplies its own scheme and authority; a scheme-less authority inherits the base scheme. A reference without scheme or authority and with an empty path inherits the base's exact raw path without dot removal, and inherits the query only when its own query is absent. The fragment always comes from the reference, including its absence. Encoded dots and encoded slashes are not decoded as part of reference resolution.

The receiver's policies are retained: resolve() retains the base's policies, while resolveAgainst() retains the reference's policies. Consequently, the two forms can produce different raw spellings when their receivers use different policies. Native structural resolution precedes maintained policies, and the conditional host/rootless-path construction policy is not used to perform RFC resolution.

Native raw getters and raw-port extraction preserve inherited raw spelling, presence and component roles. The result is checked against the supported HTTP model and revalidated before maintained policies are applied. Unexpected component changes and invalid results are rejected with InvalidArgumentException. Resolution does not authorize a destination or provide SSRF protection; absolute and scheme-less references may change the host.

References: [RFC 3986 section 5](https://www.rfc-editor.org/rfc/rfc3986.html#section-5), [PHP native resolve](https://www.php.net/manual/en/uri-rfc3986-uri.resolve.php).
