<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$uri   = HttpUri::parse('https://example.com/products?tag=php&page=2&tag=uri&flag#top');
$query = $uri->uriQuery();

assert($query !== null);
assert($query->only(['tag', 'flag'])->value() === 'tag=php&tag=uri&flag');

$updated = $query->except(['page'])->append('format', 'json')->appendData('q', 'a&b c');
assert($uri->withQuery($updated->value())->value() === 'https://example.com/products?tag=php&tag=uri&flag&format=json&q=a%26b%20c#top');

$path   = $uri->uriPath()->prepend('api')->appendSegment('a/b');
$result = $uri->withPath($path->value())->withQuery($updated->value());
assert($result->value() === 'https://example.com/api/products/a%2Fb?tag=php&tag=uri&flag&format=json&q=a%26b%20c#top');
assert($uri->value() === 'https://example.com/products?tag=php&page=2&tag=uri&flag#top');

$encoded = UriQuery::parse('a=1&%61=%2F&flag');
assert($encoded->except(['a'])->value() === '%61=%2F&flag');
assert($encoded->only(['a'], QueryKeyMatching::Decoded)->value() === 'a=1&%61=%2F');
assert($encoded->except(['a'], QueryKeyMatching::Decoded)->value() === 'flag');

assert(UriQuery::parse('a&')->append('b', '2')->value() === 'a&&b=2');
assert(UriQuery::parse('a')->append('')->value() === 'a&');
