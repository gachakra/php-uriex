<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Select and extend fields while preserving duplicates, flags, and their order.
$uri   = HttpUri::parse('https://example.com/products?tag=php&page=2&tag=uri&flag#top');
$query = $uri->uriQuery();

assert($query !== null);
assert($query->only(['tag', 'flag'])->value() === 'tag=php&tag=uri&flag');

// Append raw values when already encoded; appendData encodes application data.
$updated = $query->except(['page'])->append('format', 'json')->appendData('q', 'a&b c');
assert($uri->withQuery($updated)->value() === 'https://example.com/products?tag=php&tag=uri&flag&format=json&q=a%26b%20c#top');

// Combine independent path and query transformations in one immutable URI update.
$path   = $uri->uriPath()->prepend('api')->appendSegment('a/b');
$result = $uri->withPath($path)->withQuery($updated);
assert($result->value() === 'https://example.com/api/products/a%2Fb?tag=php&tag=uri&flag&format=json&q=a%26b%20c#top');
assert($uri->value() === 'https://example.com/products?tag=php&page=2&tag=uri&flag#top');

// Decoded selection may match multiple raw spellings without rewriting them.
$encoded = UriQuery::parse('a=1&%61=%2F&flag');
assert($encoded->except(['a'])->value() === '%61=%2F&flag');
assert($encoded->only(['a'], QueryKeyMatching::Decoded)->value() === 'a=1&%61=%2F');
assert($encoded->except(['a'], QueryKeyMatching::Decoded)->value() === 'flag');

// Preserve existing empty fields when appending a new field.
assert(UriQuery::parse('a&')->append('b', '2')->value() === 'a&&b=2');
assert(UriQuery::parse('a')->append('')->value() === 'a&');

// Assemble independent components from ordered raw structures.
$path  = UriPath::fromSegments(['api', 'v2', 'a%2Fb'], absolute: true);
$query = UriQuery::fromPairs([
    ['key' => 'tag',  'value' => 'php'],
    ['key' => 'tag',  'value' => 'uri'],
    ['key' => 'flag', 'value' => null],
]);

$uri = HttpUri::builder()->scheme('https')->host('example.com')->path($path)->query($query)->build();
assert($uri->value() === 'https://example.com/api/v2/a%2Fb?tag=php&tag=uri&flag');
assert(UriQuery::fromPairs($query->pairs())->equals($query));
assert(UriQuery::fromPairs([])->value() === '');
assert(UriQuery::fromPairs([['key' => '', 'value' => '']])->value() === '=');
assert($uri->withQuery(UriQuery::fromPairs([]))->value() === 'https://example.com/api/v2/a%2Fb?');

// Compose a new API reference without converting component values to strings.
$path = UriPath::fromSegments(['api', 'v2', 'books'], absolute: true);

$uri = HttpUri::builder()
    ->scheme('https')
    ->host('api.example.com')
    ->path($path)
    ->query($query)
    ->build();

assert($uri->value() === 'https://api.example.com/api/v2/books?tag=php&tag=uri&flag');
