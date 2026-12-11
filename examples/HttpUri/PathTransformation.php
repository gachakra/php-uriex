<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$uri  = HttpUri::parse('https://example.com/products/?sort=name#top');
$path = $uri->uriPath()->prepend('api')->appendSegment('a/b');

assert($path->value() === '/api/products/a%2Fb');
assert($path->decodedSegments() === ['api', 'products', 'a/b']);
assert($uri->withPath($path->value())->value() === 'https://example.com/api/products/a%2Fb?sort=name#top');
assert($uri->value() === 'https://example.com/products/?sort=name#top');

assert(UriPath::parse('/a//')->append('//b')->value() === '/a///b');
assert(UriPath::parse('/items')->append('a%2Fb')->value() === '/items/a%2Fb');
assert(UriPath::parse('/items')->appendSegment('a%2Fb')->value() === '/items/a%252Fb');

// Joining path data is not reference resolution.
assert(UriPath::parse('/shop/items')->append('../orders')->value() === '/shop/items/../orders');
assert(HttpUri::parse('https://example.com/shop/items')->resolve(HttpUri::parse('../orders'))->path() === '/orders');
