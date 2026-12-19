# PHP UriEx

[![Latest Stable Version](https://img.shields.io/packagist/v/notonza/php-uriex)](https://packagist.org/packages/notonza/php-uriex)
<br><sup>v1.0.0 released on December 10, 2026.</sup>

**One URI, multiple compositions.**

UriEx stands for **URI Extension**, enabling flexible, explicit, and expressive URI manipulation in PHP.
<br><sup>pronounced: [ "URI-E-X" | "U-ri-ex" | "yuriex" | whatever ]</sup>
<br>

Immutable URI objects, component-level operations, and structured composition for PHP >= 8.5.

<br>

```mermaid
---
config:
  flowchart:
    nodeSpacing: 2
    rankSpacing: 1
    padding: 2
    diagramPadding: 0
    subGraphTitleMargin:
      top: 0
      bottom: 0
  themeVariables:
    fontSize: 15px
---
flowchart TB
    subgraph One["<span style='font-size:20px;font-weight:600'>One URI</span>"]
        direction TB
        URL["<span style='white-space:nowrap;font-family:monospace;font-size:26px;font-weight:600'><span style='color:#64748b'>https</span>://<span style='color:#be185d'>reader</span>@<span style='color:#0d9488'>example.com</span>:<span style='color:#0891b2'>8443</span><span style='color:#2563eb'>/products/</span>?<span style='color:#b7791f'>page=2</span>#<span style='color:#9333ea'>details</span></span>"]
        subgraph Parts[" "]
            direction LR
            S["Scheme<br/>https"] ~~~ U["UserInfo<br/>reader"] ~~~ H["Host<br/>example.com"] ~~~ P["Port<br/>8443"] ~~~ A["Path<br/>/products/"] ~~~ Q["Query<br/>page=2"] ~~~ F["Fragment<br/>details"]
        end
        URL ~~~ Parts
    end
    subgraph Many["<span style='font-size:20px;font-weight:600'>Multiple compositions</span>"]
        direction LR
        O["Origin<br/>Scheme + Host + Port<br/><span style='white-space:nowrap'>https://example.com:8443</span>"]
        B["Authority<br/>UserInfo + Host + Port<br/><span style='white-space:nowrap'>//reader@example.com:8443</span>"]
        C["Path_Query<br/>Path + Query<br/><span style='white-space:nowrap'>/products/?page=2</span>"]
        O ~~~ B ~~~ C
    end
    One --> Many

    classDef scheme fill:#64748b18,stroke:#64748b,font-size:18px,stroke-width:1.2px
    classDef userinfo fill:#be185d18,stroke:#be185d,font-size:18px,stroke-width:1.2px
    classDef host fill:#0d948818,stroke:#0d9488,font-size:18px,stroke-width:1.2px
    classDef port fill:#0891b218,stroke:#0891b2,font-size:18px,stroke-width:1.2px
    classDef path fill:#2563eb18,stroke:#2563eb,font-size:18px,stroke-width:1.2px
    classDef query fill:#b7791f18,stroke:#b7791f,font-size:18px,stroke-width:1.2px
    classDef fragment fill:#9333ea18,stroke:#9333ea,font-size:18px,stroke-width:1.2px
    class S scheme
    class U userinfo
    class H,O,B host
    class P port
    class A path
    class Q,C query
    class F fragment
    style URL fill:transparent,stroke:transparent,font-size:26px,font-weight:600
    style One font-size:20px,font-weight:600,fill:transparent,stroke:#64748b
    style Many font-size:20px,font-weight:600,fill:transparent,stroke:#64748b
    style Parts fill:transparent,stroke:transparent
    style O font-size:17px
    style B font-size:17px
    style C font-size:17px
```

<br>

<a id="playing-with-policies"></a>
<a id="playing-with-legacy-uris"></a>

**Playing with legacy URIs**

Imagine a library importing route records from another system. Preserve their raw spelling when inspecting them, or publish them using the application's chosen URI conventions.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\Composition\HttpUriComposition as Composition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

$origin   = 'HTTPS://LIBRARY.EXAMPLE.COM:8443'; // From the CAPS LOCK era
$imported = HttpUri::parse('../Catalog//Books/?lang=ja#results'); // Old-school PATH

$fields = [Component::Path, Component::Query, Component::Fragment];

$preserved = HttpUri::parse($origin)
    ->replaceFrom($imported, ...$fields);

$published = HttpUri::parse(
    $origin,
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
    RepeatedPathSlashes::Collapse,
)->replaceFrom($imported, ...$fields);

$preserved->value();
// 'HTTPS://LIBRARY.EXAMPLE.COM:8443/../Catalog//Books/?lang=ja#results'

$published->value();
// 'https://library.example.com:8443/Catalog/Books/?lang=ja#results'

$published->as(Composition::Path_Query_Fragment)->value();
// '/Catalog/Books/?lang=ja#results'

$published->as(Composition::Origin_Path_Query)->value(without: UriSlash::Trailing);
// 'https://library.example.com:8443/Catalog/Books?lang=ja'

$preserved->equalsOnly(
    $published,
    Component::Query,
    Component::Fragment,
); // true
```

Same input, different policies, different URI values.

Choose policies at parse time and retain them for subsequent operations. The endpoint's policies govern the new reference, not the donor's policies. Mounting a rootless path on an endpoint is not resolving that reference against a base URI. The original imported reference stays unchanged.

See [PublishingReferences](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/PublishingReferences.php).

<br>

<a id="playing-with-paths-and-queries"></a>

**Playing with paths and queries**

Generate an export API reference from a catalog page. Reuse its multi-valued filters, preserve their original spelling, encode a report identifier as one path segment, and add export-specific data.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\Composition\HttpUriComposition as Composition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

$catalog = HttpUri::parse(
    'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results',
);
$query = $catalog->uriQuery() ?? UriQuery::parse('');

$query->decodedValues('tag'); // ['php', 'uri']

$filters = $query->only(
    ['tag', 'includeArchived'],
    QueryKeyMatching::Decoded,
);

$path = $catalog->uriPath()
    ->prepend('v2')
    ->append('exports')
    ->appendSegment('2026/12');

$exportQuery = $filters
    ->append('format', 'csv')
    ->appendData('filename', 'books & journals.csv');

$endpoint = HttpUri::parse('https://api.example.com');

$export = $catalog
    ->replaceFrom($endpoint, Component::ORIGIN)
    ->withPath($path)
    ->withQuery($exportQuery)
    ->as(Composition::Origin_Path_Query);

$export->value();
// 'https://api.example.com/v2/catalog/books/exports/2026%2F12?tag=php&%74ag=uri&includeArchived&format=csv&filename=books%20%26%20journals.csv'

$export->as(Composition::Path_Query)->value();
// '/v2/catalog/books/exports/2026%2F12?tag=php&%74ag=uri&includeArchived&format=csv&filename=books%20%26%20journals.csv'

$catalog->as(Composition::Path_Query_Fragment)->value();
// '/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results'
```

One search, multiple compositions.

The catalog still carries its page and fragment. The export retains only the selected search fields, changes the endpoint and path, and has no fragment. Both are derived from one immutable reference.

See [CatalogExport](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/CatalogExport.php).

<br>

**Extract meaningful URI compositions**

```php
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;

$uri = HttpUri::parse('https://reader@example.com:8443/products/?page=2#details');

$uri->value();
// 'https://reader@example.com:8443/products/?page=2#details'

$uri->as(HttpUriComposition::Origin)->value();
// 'https://example.com:8443'

$uri->as(HttpUriComposition::Authority)->value();
// '//reader@example.com:8443'

$uri->as(HttpUriComposition::Path_Query)->value();
// '/products/?page=2'

$uri->as(HttpUriComposition::WithoutFragment)->value();
// 'https://reader@example.com:8443/products/?page=2'

$uri->value(without: UriSlash::Trailing);
// 'https://reader@example.com:8443/products?page=2#details'
```

The original URI remains unchanged. A single structured reference can serve different purposes without manually assembling its delimiters. Userinfo is included here to illustrate the component model, not as a recommendation for HTTP request URIs.

## Beyond parsing

PHP provides native URI support. UriEx builds on PHP's native RFC 3986 URI implementation rather than replacing it.

Treat a URI as a structured reference, not merely a string to manipulate. Preserve component spelling and presence by default, select what matters to the application, and make intentional changes explicit.

UriEx distinguishes inspection, composition, replacement, transformation, behavioral policies, representation, normalization, resolution and comparison. A valid URI composition is not the same thing as a string representation for display, and neither guarantees that two references identify the same resource.

## Table of contents

- [Beyond parsing](#beyond-parsing)
- [Requirements and installation](#requirements-and-installation)
  - [Local development from a Git checkout](#local-development-from-a-git-checkout)
- [Choosing an approach](#choosing-an-approach)
- [HttpUri](#httpuri)
- [Useful patterns](#useful-patterns)
  - [Select and compare components](#select-and-compare-components)
  - [Switch endpoints](#switch-endpoints)
  - [Apply partial URI updates](#apply-partial-uri-updates)
  - [Keep search filters across pagination](#keep-search-filters-across-pagination)
  - [Navigation state and breadcrumbs](#navigation-state-and-breadcrumbs)
  - [Build URIs](#build-uris)
  - [Insert resource identifiers as path data](#insert-resource-identifiers-as-path-data)
  - [Resolve references](#resolve-references)
  - [Normalize explicitly](#normalize-explicitly)
- [UriPath and UriQuery](#uripath-and-uriquery)
  - [UriPath](#uripath)
  - [UriQuery](#uriquery)
  - [Compose transformed components](#compose-transformed-components)
  - [Build components from raw structures](#build-components-from-raw-structures)
- [Behavioral policies](#behavioral-policies)
- [Scope and security](#scope-and-security)
- [Roadmap](#roadmap)
- [Documentation and examples](#documentation-and-examples)
- [Running the HttpUri examples](#running-the-httpuri-examples)
  - [Running examples in Docker](#running-examples-in-docker)
- [About Notonza](#about-notonza)
- [License](#license)

## Requirements and installation

The Composer package is `notonza/php-uriex`. Its PSR-4 root namespace is `Notonza\PhpUriEx`.

The library requires PHP `^8.5` with the URI extension (`ext-uri`).

```bash
composer require notonza/php-uriex
```

Upgrading from v1? In v2.0.0, supporting types move into `Component`, `Composition`, `Policy` and `Option` namespaces. The primary value objects and builder retain their existing names. See the [namespace migration guide](https://github.com/gachakra/php-uriex/blob/main/docs/namespace-migration.md).

### Local development from a Git checkout

**Using local PHP**

```bash
composer install
vendor/bin/phpunit
```

**Using Docker**

```bash
docker compose up -d --build --remove-orphans
docker compose exec php bash
```

See [Running examples in Docker](#running-examples-in-docker) for requirements and further instructions. See [local development](https://github.com/gachakra/php-uriex/blob/main/docs/development/setup.md) for detailed setup, dependency synchronization and troubleshooting.

## Choosing an approach

| When you need to… | Use |
| --- | --- |
| Inspect, compare, compose or replace parts of an HTTP(S) URI or URI reference | `HttpUri` |
| Work directly with path segments, joining, form or lexical hierarchy | `UriPath` |
| Work with ordered query fields, duplicate keys or raw and decoded query data | `UriQuery` |
| Assemble components incrementally before validating the completed URI | `HttpUri::builder()` |

Extract path and query values from an existing `HttpUri`, or create them independently. Pass transformed component values directly to `withPath()`, `withQuery()` or the corresponding builder setters. Scalar inputs remain supported.

## HttpUri

An immutable value object for HTTP and HTTPS URIs and relative URI references in an HTTP context. Parsing preserves current raw spelling by default; resolution and normalization are explicit operations.

```php
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://example.com:00443/products/?');

$uri->scheme();           // 'HTTPS'
$uri->host();             // 'example.com'
$uri->rawPort();          // '00443'
$uri->port();             // 443
$uri->effectivePort();    // 443
$uri->path();             // '/products/'
$uri->query();            // ''
$uri->hasQuery();         // true
$uri->hasTrailingSlash(); // true
$uri->isHttps();          // true
$uri->isAbsolute();       // true
```

Absent optional components return null; explicit empty fields remain distinct. The path is always a string. A port field can be absent, empty, or numeric, including an explicitly supplied zero. Relative paths, network-path references, query-only and fragment-only references, and the empty reference are supported.

Malformed references and structures outside the HTTP URI model are rejected with `InvalidArgumentException`.

<a id="practical-use-cases"></a>

## Useful patterns

Choose an operation by what the application needs from its URI: a selected view, a changed reference, new component data or an explicit comparison.

### Select and compare components

A report view can compare the path independently of pagination, or inspect selected raw fields for an application-owned key. Use named composition patterns to create checked URI values, or select arbitrary raw components with cases and masks.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://example.com:00443/products/?');

$uri->componentsOnly(
    HttpUriComponent::ORIGIN,
    HttpUriComponent::Path,
);
// [
//     'scheme' => 'HTTPS',
//     'host'   => 'example.com',
//     'port'   => '00443',
//     'path'   => '/products/',
// ]

$other = $uri->withQuery('page=3');

$uri->equals($other);                              // false
$uri->equalsOnly($other, HttpUriComponent::Path);    // true
$uri->equalsExcept($other, HttpUriComponent::Query); // true
```

Raw equality includes component presence and raw port spelling. Policies can additionally be compared with `equalsIncludingPolicies()`. A comparison scope is not a claim of resource or HTTP origin equivalence.

See [selection and composition](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-components.md) and [slash representation](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-representation.md).

### Switch endpoints

Change the destination's scheme, host and port together, keeping the path and query.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$preview    = HttpUri::parse('http://preview.example.com:8080/reports?year=2026');
$production = HttpUri::parse('https://reports.example.com');

$preview->replaceFrom(
    $production,
    HttpUriComponent::ORIGIN,
)->value();
// 'https://reports.example.com/reports?year=2026'
```

Selected donor fields include absence: here the donor's absent port removes the preview port. Use `withPath()`, `withQuery()` and other individual replacement methods when only one component changes, or `transform()` to compute a new raw component from its current value.

See [replacement and transformation](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-replacement.md).

### Apply partial URI updates

A URI-shaped patch from application state can update only the fields it supplies. For example, switch the sort order without losing the current destination or fragment.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

$base  = HttpUri::parse('https://example.com/catalog?sort=name#results');
$patch = HttpUri::parse('?sort=price');

$base->overlay($patch)->value();
// 'https://example.com/catalog?sort=price#results'

$base->overlay(HttpUri::parse('?'))->value();
// 'https://example.com/catalog?#results'

$base->replaceFrom($patch, HttpUriComponent::ALL)->value();
// '?sort=price'

$base->withQuery(null)->value();
// 'https://example.com/catalog#results'
```

Overlay skips absent optional fields and an empty donor path; an explicitly empty optional field is copied. Exact replacement can remove a field that is absent in the donor. Use the operation that expresses the intended update, rather than treating absence and emptiness as the same.

See [Overlay](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/Overlay.php).

### Keep search filters across pagination

Change the page number of a search reference without parsing its query into a map or regenerating unrelated fields.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

$catalog = HttpUri::parse(
    'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results',
);

$query = ($catalog->uriQuery() ?? UriQuery::parse(''))
    ->except(['page'], QueryKeyMatching::Decoded)
    ->append('page', '4');

$catalog->withQuery($query)->value();
// 'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&page=4#results'
```

Decoded key matching also removes the percent-encoded spelling `%70age`. The other fields retain their original order, encoding and equals-sign presence. Append adds a new field; it does not implicitly replace a previous occurrence.

See [CatalogExport](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/CatalogExport.php) and [QueryTransformation](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/QueryTransformation.php).

### Navigation state and breadcrumbs

A navigation item may be considered active even when the current page has different pagination or a trailing slash. Choose that comparison explicitly.

```php
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;

$current = HttpUri::parse('https://example.com/orders/?page=2');
$link    = HttpUri::parse('https://example.com/orders');

$current->equals($link); // false
$current->equalsOnlyWith(
    $link,
    TrailingSlashComparison::Ignore,
    HttpUriComponent::ORIGIN,
    HttpUriComponent::Path,
); // true
```

Derive breadcrumb paths using lexical hierarchy, independently of the query.

```php
use Notonza\PhpUriEx\UriPath;

$section = UriPath::parse('/products');
$current = UriPath::parse('/products/books/detail');

$section->isAncestorOf($current);         // true
$section->isAncestorOf('/products-old');  // false
$current->parent()?->value();            // '/products/books'
```

These are deliberately chosen navigation relationships, not proofs of route equivalence, containment or authorization.

See [RouteComparison](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/RouteComparison.php) and [PathHierarchy](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/PathHierarchy.php).

### Build URIs

Use reusable mutable construction state to create immutable values. Branch independently with `clone()`.

```php
use Notonza\PhpUriEx\HttpUri;

$builder = HttpUri::builder()
    ->scheme('https')
    ->host('library.example.com')
    ->path('/books');

$first = $builder->clone()->query('page=1')->build();
$second = $builder->clone()->query('page=2')->build();

$first->value();  // 'https://library.example.com/books?page=1'
$second->value(); // 'https://library.example.com/books?page=2'
$builder->build()->value(); // 'https://library.example.com/books'
```

Construction is validated at `build()`, not after every setter. For application-owned query data, use PHP's standard `http_build_query()` with an explicit encoding convention and separator, as shown in [QueryParameters](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/QueryParameters.php).

See [builder](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-builder.md).

### Insert resource identifiers as path data

Treat an application identifier as one segment even when it contains a slash or an already percent-looking sequence.

```php
use Notonza\PhpUriEx\UriPath;

$items = UriPath::parse('/items');

$items->append('a%2Fb')->value();        // '/items/a%2Fb'
$items->appendSegment('a/b')->value();   // '/items/a%2Fb'
$items->appendSegment('a%2Fb')->value(); // '/items/a%252Fb'
```

Use `append()` when joining raw path fragments, and `appendSegment()` when inserting unencoded data. Encoding a segment does not establish how a particular server will route it.

See [PathTransformation](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/PathTransformation.php).

### Resolve references

```php
use Notonza\PhpUriEx\HttpUri;

$document = HttpUri::parse('https://docs.example.com/manual/chapter/');
$reference = HttpUri::parse('../images/diagram.svg');

$document->resolve($reference)->value();
// 'https://docs.example.com/manual/images/diagram.svg'

$reference->resolveAgainst($document)->value();
// 'https://docs.example.com/manual/images/diagram.svg'
```

Reference resolution requires an absolute HTTP(S) base and retains the receiver's policies. Absolute and network-path references can change the destination.

See [resolution](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-resolution.md).

### Normalize explicitly

```php
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('HTTPS://Example.COM:00443/a/../%7ebooks');

$uri->normalize()->value();
// 'https://example.com/~books'

$uri->value();
// 'HTTPS://Example.COM:00443/a/../%7ebooks'
```

Normalization follows the documented RFC 3986 and HTTP-specific rules. It preserves rootless dot segments and distinguishes absent and empty query or fragment fields. Normalization and resolution are distinct operations and need not commute.

See [normalization](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-normalization.md).

## UriPath and UriQuery

Work with path and query components as independent immutable values. Each preserves its raw representation while offering operations specific to its structure.

### UriPath

Inspect literal path segments, decode segment data explicitly, and navigate lexical path relationships.

```php
use Notonza\PhpUriEx\UriPath;

$path = UriPath::parse('/products/a%2Fb');

$path->segments();         // ['products', 'a%2Fb']
$path->decodedSegments();  // ['products', 'a/b']
$path->parent()?->value();  // '/products'

$path->isDescendantOf('/products'); // true
$path->isDescendantOf('/product');  // false

$path->appendSegment('review/1')->value();
// '/products/a%2Fb/review%2F1'
```

A decoded slash within a segment is data, not a new segment boundary. Path joining, form and slash transformations, and dot-segment removal are explicit operations. Lexical hierarchy does not establish routing equivalence or filesystem containment.

See [UriPath contracts](https://github.com/gachakra/php-uriex/blob/main/docs/uri-path.md).

### UriQuery

Inspect and select ordered query fields without converting them to an associative map. Duplicate names, raw spelling and valueless fields are preserved.

```php
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

$query = UriQuery::parse('tag=php&%74ag=uri&flag&empty=');

$query->values('tag');        // ['php']
$query->decodedValues('tag'); // ['php', 'uri']

$query->values('flag');       // [null]
$query->values('empty');      // ['']
$query->values('missing');    // []

UriQuery::parse('flag&empty=')->pairs();
// [
//     ['key' => 'flag',  'value' => null],
//     ['key' => 'empty', 'value' => ''],
// ]

$query->only(['tag'], QueryKeyMatching::Decoded)->value();
// 'tag=php&%74ag=uri'
```

Raw key matching is exact by default. Decoded matching in a selection operation retains the original raw fields. Percent decoding does not treat literal plus signs as spaces. Use `append()` for one raw field and `appendData()` for one field of unencoded byte data.

See [UriQuery contracts](https://github.com/gachakra/php-uriex/blob/main/docs/uri-query.md).

### Compose transformed components

Build a product API reference from an existing URI: insert an identifier as one path segment, discard pagination, retain repeated filters, and add new query data.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriQuery;

$uri = HttpUri::parse('https://example.com/products?tag=php&page=2&tag=uri&flag#top');

$path = $uri->uriPath()
    ->prepend('api')
    ->appendSegment('a/b');

$query = ($uri->uriQuery() ?? UriQuery::parse(''))
    ->except(['page'])
    ->append('format', 'json')
    ->appendData('q', 'a&b c');

$result = $uri
    ->withPath($path)
    ->withQuery($query);

$result->value();
// 'https://example.com/api/products/a%2Fb?tag=php&tag=uri&flag&format=json&q=a%26b%20c#top'
```

The original URI remains unchanged. Component operations preserve the raw information they do not intentionally change, and HttpUri validates the resulting reference under its maintained policies.

`uriPath()` always returns a `UriPath`. `uriQuery()` returns `null` for an absent query; a present empty query returns an empty `UriQuery`. Removing every field is not the same as removing the query component. Use `withQuery(null)` to remove the component explicitly.

### Build components from raw structures

Construct path and query values independently from ordered raw structures, then compose them using the builder.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;

$path = UriPath::fromSegments(['api', 'v2', 'books'], absolute: true);

$query = UriQuery::fromPairs([
    ['key' => 'tag',  'value' => 'php'],
    ['key' => 'tag',  'value' => 'uri'],
    ['key' => 'flag', 'value' => null],
]);

$uri = HttpUri::builder()
    ->scheme('https')
    ->host('api.example.com')
    ->path($path)
    ->query($query)
    ->build();

$uri->value();
// 'https://api.example.com/api/v2/books?tag=php&tag=uri&flag'
```

These factories accept raw URI data, not decoded application data, and do not encode it. Path rootedness is explicit. The query uses ordered pairs rather than an associative map, retaining duplicate keys and their order. A null value represents a field without an equals sign.

See [UriPath](https://github.com/gachakra/php-uriex/blob/main/docs/uri-path.md), [UriQuery](https://github.com/gachakra/php-uriex/blob/main/docs/uri-query.md) and [QueryTransformation](https://github.com/gachakra/php-uriex/blob/main/examples/HttpUri/QueryTransformation.php).

## Behavioral policies

HttpUri separates what a URI represents from how it behaves. Pass policies to `parse()` to apply them at construction and retain them for subsequent operations.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;

$uri = HttpUri::parse(
    'HTTPS://MEDIA.EXAMPLE.COM/a//b',
    SchemeAndHostCase::LowerCase,
    RepeatedPathSlashes::Collapse,
);

$uri->value(); // 'https://media.example.com/a/b'

$uri->withPath('/images//cover')->value();
// 'https://media.example.com/images/cover'
```

Use `withPolicies()` to create a new value with different policies from an existing reference.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

$reference = HttpUri::parse('../Orders');

$reference->withHost('Example.COM')->value();
// '//Example.COM/../Orders'

$uri = $reference->withPolicies(
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
);

$uri->withHost('Example.COM')->value();
// '//example.com/Orders'

$reference->value();
// '../Orders'
```

The same component operation can produce different results according to retained policies, without changing the original URI.

| Policy | Default | Other choices |
| --- | --- | --- |
| `WhenRelativePathWithHost` | `ToAbsolutePreservingDots` | `Throw`, `ToAbsoluteRemovingDots` |
| `SchemeAndHostCase` | `Preserve` | `LowerCase` |
| `RepeatedPathSlashes` | `Preserve` | `Collapse` |

Policies govern completed values and applicable construction or replacement operations. Transient slash representations do not persist policy settings, and neither case conversion nor slash collapse is general RFC normalization.

PHP serialization retains the current raw reference and all effective policies in a versioned scalar payload. The current schema is version 2, independent of the package version. Restoration validates the completed state without applying conversions.

See [behavioral policies and serialization](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri-policies.md).

## Scope and security

UriEx handles structural URI values, not network authorization, HTTP request-target suitability, redirect safety or resource identity. Applications must make those decisions separately. Userinfo is preserved as URI data, not interpreted as authentication credentials; see [RFC 9110 §4.2.4](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.4).

Raw accessors, string conversion, serialized data and object dumps can expose sensitive URI data. Do not log or serialize sensitive values to untrusted destinations without an appropriate application policy. Do not unserialize untrusted PHP data.

See [HttpUri contracts](https://github.com/gachakra/php-uriex/blob/main/docs/http-uri.md).

## Roadmap

The first stable release established the HTTP URI core. UriPath and UriQuery extend it with independent component values. Further component-oriented extensions can grow independently without making small uses more complex.

| Area | Status |
| --- | --- |
| HTTP URI core, policies, selection, composition, replacement, construction, normalization and resolution | Implemented |
| Inspection and executable application examples | Implemented |
| Component value objects: path and query | Implemented |
| Host and userinfo value objects | Under consideration |
| Advanced comparison and structured differences | Planned |

The roadmap describes intended areas, not committed signatures, delivery dates or release numbers. See the [development roadmap](https://github.com/gachakra/php-uriex/blob/main/docs/roadmap.md) and [architecture decisions](https://github.com/gachakra/php-uriex/blob/main/docs/adr/README.md).

## Documentation and examples

- [Documentation index](https://github.com/gachakra/php-uriex/blob/main/docs/README.md)
- [Executable examples](https://github.com/gachakra/php-uriex/blob/main/examples/README.md)

## Running the HttpUri examples

After [setting up your development environment](#local-development-from-a-git-checkout), run each script independently with assertions enabled:

```bash
php -d zend.assertions=1 -d assert.exception=1 examples/HttpUri/Composition.php
```

See the [complete example list](https://github.com/gachakra/php-uriex/blob/main/examples/README.md). Examples and development documentation are repository resources, not part of the Composer distribution archive.

### Running examples in Docker

Use Docker Compose 2.39.3 or later so that the local build provenance setting is correctly forwarded to Bake.

Follow the [Docker setup above](#local-development-from-a-git-checkout), then run the same example commands or `vendor/bin/phpunit` inside the PHP container. Exit the shell and run `docker compose down` when finished.

See [local development](https://github.com/gachakra/php-uriex/blob/main/docs/development/setup.md) for configuration, dependency synchronization and troubleshooting.

## About Notonza

PHP UriEx is an open-source project by [Notonza & Co.](https://notonza.dev).

## License

MIT

I call it ゆりえ
