<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Extract the path as its own value without including the query.
$uri  = HttpUri::parse('https://example.com/products/a%2Fb//?page=1');
$path = $uri->uriPath();

assert($path->value() === '/products/a%2Fb//');
// Split before decoding: an encoded slash is data inside a single segment.
assert($path->segments() === ['products', 'a%2Fb', '', '']);
assert($path->decodedSegments() === ['products', 'a/b', '', '']);
assert($path->isAbsolute());
assert($path->hasTrailingSlash());

// A standalone relative path remains unchanged when a containing URI roots it.
$relative = UriPath::parse('products/a%2Fb');

assert($relative->isRelative());
assert($uri->withPath($relative->value())->value() === 'https://example.com/products/a%2Fb?page=1');
assert($relative->value() === 'products/a%2Fb');
assert(UriPath::parse('')->segments() === []);
assert(UriPath::parse('/')->segments() === ['']);

// URI-shaped raw path data and path extraction are different operations.
$text = 'https://example.com/orders';
$path = UriPath::parse($text);

assert($path->value() === $text);
assert($path->segments() === ['https:', '', 'example.com', 'orders']);
assert($path->isRelative());
assert(HttpUri::parse($text)->uriPath()->value() === '/orders');
