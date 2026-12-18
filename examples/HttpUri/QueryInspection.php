<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$uri   = HttpUri::parse('https://example.com/products?tag=php&tag=uri&flag&empty=&q=a%2Fb');
$query = $uri->uriQuery();

assert($query !== null);
assert($query->pairs() === [
    ['key' => 'tag',   'value' => 'php'],
    ['key' => 'tag',   'value' => 'uri'],
    ['key' => 'flag',  'value' => null],
    ['key' => 'empty', 'value' => ''],
    ['key' => 'q',     'value' => 'a%2Fb'],
]);
assert($query->decodedPairs()[4]['value'] === 'a/b');
assert(HttpUri::parse('/products')->uriQuery() === null);
assert(HttpUri::parse('/products?')->uriQuery()?->isEmpty() === true);
assert($uri->withQuery(UriQuery::parse('flag=')->value())->value() === 'https://example.com/products?flag=');
