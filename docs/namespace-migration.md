# Namespace migration (next major version)

The next major version groups supporting types by responsibility. The primary entry points remain unchanged:

- `Notonza\PhpUriEx\HttpUri`
- `Notonza\PhpUriEx\HttpUriBuilder`
- `Notonza\PhpUriEx\UriPath`
- `Notonza\PhpUriEx\UriQuery`

Update imports and fully qualified references to the following types. Names in the table are relative to `Notonza\PhpUriEx\`.

| Previous name | New name |
| --- | --- |
| `HttpUriComponent` | `Component\HttpUriComponent` |
| `UriComponent` | `Component\UriComponent` |
| `HttpUriComposition` | `Composition\HttpUriComposition` |
| `UriComposition` | `Composition\UriComposition` |
| `Traits\UriCompositionTrait` | `Composition\UriCompositionTrait` |
| `HttpUriPolicy` | `Policy\HttpUriPolicy` |
| `WhenRelativePathWithHost` | `Policy\WhenRelativePathWithHost` |
| `SchemeAndHostCase` | `Policy\SchemeAndHostCase` |
| `RepeatedPathSlashes` | `Policy\RepeatedPathSlashes` |
| `QueryKeyMatching` | `Option\QueryKeyMatching` |
| `TrailingSlashComparison` | `Option\TrailingSlashComparison` |
| `UriSlash` | `Option\UriSlash` |

For example:

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;

$uri = HttpUri::parse('HTTPS://EXAMPLE.COM/orders/', SchemeAndHostCase::LowerCase);

$uri->as(HttpUriComposition::Origin_Path)->value(); // 'https://example.com/orders/'
$uri->componentsOnly(HttpUriComponent::Path); // ['path' => '/orders/']
$uri->equalsWith(
    HttpUri::parse('https://example.com/orders'),
    TrailingSlashComparison::Ignore,
); // true
```

The short type names, case names, masks, method signatures apart from the relocated types, named arguments, and URI processing behavior remain the same. `Policy` contains the supported instance-scoped HTTP URI policy vocabulary (including the slash setting that can also be used at UriPath construction). `Option` holds operation-scoped choices; its members do not implement `HttpUriPolicy`.

### Compatibility considerations

- Update imports, type declarations, dynamic class references, reflection, and application code using policy class names as keys. `HttpUri::policies()` and `policy()` use the new concrete enum class names.
- If implementing the composition interface or using its trait, import their new names.
- The old fully qualified type names are not aliases in the new version. Native PHP serialization of a relocated enum or of an application object referring to the old type is not automatically migrated.
- The custom serialized formats for `HttpUri`, `UriPath`, and `UriQuery` retain their existing class names and schemas. The `HttpUri` policy payload uses stable scalar identifiers, not namespaced enum objects.

Composer continues to autoload the package via the existing PSR-4 prefix. No classmap or compatibility shim is needed.

See [ADR 0026](adr/0026-organize-uri-types-by-responsibility.md) for the architectural decision.
