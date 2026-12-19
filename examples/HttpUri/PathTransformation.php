<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Join raw path fragments, then encode a product identifier as one segment.
$uri  = HttpUri::parse('https://example.com/products/?sort=name#top');
$path = $uri->uriPath()->prepend('api')->appendSegment('a/b');

assert($path->value() === '/api/products/a%2Fb');
assert($path->decodedSegments() === ['api', 'products', 'a/b']);
// Reinsert the resulting raw path without changing the original URI.
assert($uri->withPath($path)->value() === 'https://example.com/api/products/a%2Fb?sort=name#top');
assert($uri->value() === 'https://example.com/products/?sort=name#top');

// Raw joins share the boundary slash; segment insertion always encodes data.
assert(UriPath::parse('/a//')->append('//b')->value() === '/a///b');
assert(UriPath::parse('/items')->append('a%2Fb')->value() === '/items/a%2Fb');
assert(UriPath::parse('/items')->appendSegment('a%2Fb')->value() === '/items/a%252Fb');

// The receiver's path form matters, even with the same ordered fragments.
assert(UriPath::parse('a')->append('/b')->value() === 'a/b');
assert(UriPath::parse('/b')->prepend('a')->value() === '/a/b');

// Joining path data is not reference resolution.
assert(UriPath::parse('/shop/items')->append('../orders')->value() === '/shop/items/../orders');
assert(HttpUri::parse('https://example.com/shop/items')->resolve(HttpUri::parse('../orders'))->path() === '/orders');

// Reconstruct a path from raw segments without joining away empty segments.
$structured = UriPath::fromSegments(['api', 'v2', 'a%2Fb', ''], absolute: true);
assert($structured->value() === '/api/v2/a%2Fb/');
assert(UriPath::fromSegments($structured->segments(), $structured->isAbsolute())->equals($structured));
assert(UriPath::fromSegments([])->value() === '');
assert(UriPath::fromSegments([''], absolute: true)->value() === '/');
