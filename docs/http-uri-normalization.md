# HTTP URI normalization

Normalization is an explicit immutable-value operation based on RFC 3986 syntax normalization and HTTP-specific rules from RFC 9110. It is not a persistent policy, transient representation, reference resolution or request-target validator.

```php
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://Example.COM:00443/a/../%7euser');

assert($uri->normalize()->value() === 'https://example.com/~user');
assert($uri->value() === 'HTTPS://Example.COM:00443/a/../%7euser');
```

## Contract

- Lowercase scheme and host, retaining the existing IP-literal spelling apart from case.
- Decode percent-encoded ASCII unreserved bytes; uppercase hexadecimal digits of all remaining escapes. Reserved delimiters, non-ASCII bytes and encoded NUL stay encoded.
- Remove an empty port, omit explicit default HTTP/HTTPS ports (80/443), and use decimal spelling for other explicit numeric ports, including zero. Do not guess a scheme for a scheme-less reference.
- Remove literal dot segments in rooted paths after percent normalization, including dots exposed by decoding. Keep rootless dot segments; removing them without a base may change reference interpretation. In rootless paths percent normalization still applies, so encoded dots can become literal dots.
- Use / for an empty path with an explicit HTTP(S) scheme, not for a scheme-less reference. This is ordinary URI normalization; RFC 9110's OPTIONS request-target exception is outside this method's contract.
- Preserve absent versus empty query and fragment, empty userinfo, query order, duplicate pairs, case-sensitive data and literal plus signs. Preserve repeated slashes except as affected by dot removal or an existing maintained slash policy. Do not strip trailing slashes independently.

```php
assert(HttpUri::parse('//Example.COM:00443')->normalize()->value() === '//example.com:443');
assert(HttpUri::parse('/a/%2e%2e/b')->normalize()->value() === '/b');
assert(HttpUri::parse('a/..')->normalize()->value() === 'a/..');
assert(HttpUri::parse('%2e%2e/%7e')->normalize()->value() === '../~');
assert(HttpUri::parse('/A%2fb?x=2&x=1#')->normalize()->value() === '/A%2Fb?x=2&x=1#');
```

## Construction and policies

The operation retains the receiver's effective policies. Preserve allows an explicit transformation; it does not restore earlier spelling. Already completed values may have lost information through policies before normalization is invoked. The normalized tuple is validated before maintained policies are applied; changed final roles are checked again. Conditional host/rootless-path conversion is not used to normalize. A hostless rooted path that becomes an authority-shaped path after dot removal is rejected rather than silently reinterpreted or repaired.

A successful normalization is idempotent under the retained policies. It does not imply equivalent application routing, authorization, safety or HTTP request semantics. Normalization and resolution need not commute: percent normalization may expose an encoded dot segment that native resolution of the original raw reference would not remove. Applications requiring an exact reference interpretation should resolve the raw reference first.

References: [RFC 3986 section 6.2.2](https://www.rfc-editor.org/rfc/rfc3986.html#section-6.2.2), [RFC 9110 section 4.2.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.3).
