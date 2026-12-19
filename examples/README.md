# Executable examples

These examples show how to use HttpUri in application code without requiring a framework or making network requests. All URI data is synthetic.

Install the repository dependencies using PHP 8.5 with ext-uri:

```sh
composer install
```

Run one example, or all examples with assertions enabled:

```sh
php -d zend.assertions=1 -d assert.exception=1 examples/HttpUri/Composition.php
for example in examples/HttpUri/*.php; do
    php -d zend.assertions=1 -d assert.exception=1 "$example" || exit 1
done
```

The scripts complete silently when their assertions pass.

| Example | Application use |
| --- | --- |
| [PublishingReferences](HttpUri/PublishingReferences.php) | Apply publication policies and derive URI compositions from imported route data |
| [CatalogExport](HttpUri/CatalogExport.php) | Reuse search filters for an export API and change pagination without rewriting other fields |
| [Inspection](HttpUri/Inspection.php) | Presence, scheme classification, raw values |
| [PathInspection](HttpUri/PathInspection.php) | Raw and decoded path segments and path form |
| [PathTransformation](HttpUri/PathTransformation.php) | Join path fragments and encode application segment data |
| [PathForm](HttpUri/PathForm.php) | Explicit path form, slash and literal dot transformations |
| [PathHierarchy](HttpUri/PathHierarchy.php) | Strict lexical path ancestry and navigation structure |
| [Composition](HttpUri/Composition.php) | Request references, endpoint extraction, display and scoped comparison |
| [RouteComparison](HttpUri/RouteComparison.php) | Explicit trailing-slash comparison for navigation state |
| [EndpointReplacement](HttpUri/EndpointReplacement.php) | Change endpoints while preserving path and query |
| [Overlay](HttpUri/Overlay.php) | Apply present components of a partial reference |
| [Builder](HttpUri/Builder.php) | Reusable construction state and independent branches |
| [BehavioralPolicies](HttpUri/BehavioralPolicies.php) | Maintain deliberate URI conventions |
| [Resolution](HttpUri/Resolution.php) | Resolve document references |
| [Normalization](HttpUri/Normalization.php) | Explicit normalized comparison and operation order |
| [QueryInspection](HttpUri/QueryInspection.php) | Ordered raw and decoded query fields and presence |
| [QueryTransformation](HttpUri/QueryTransformation.php) | Raw-preserving query selection, field append and construction from ordered raw components |
| [QueryParameters](HttpUri/QueryParameters.php) | Build application-owned query parameters with PHP's standard encoder |

These examples are repository resources, not distributed runtime classes. They do not imply URL authorization, safe network destinations or application-specific equivalence.
