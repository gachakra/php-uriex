<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Read ordered query fields without converting them to an associative array.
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
assert($query->hasKey('flag'));
// Distinguish a bare field, an empty assigned value, and an absent key.
assert($query->values('flag') === [null]);
assert($query->values('empty') === ['']);
assert($query->values('missing') === []);
assert($query->values('tag') === ['php', 'uri']);
assert($query->values('q') === ['a%2Fb']);
assert($query->decodedValues('q') === ['a/b']);

// Raw and decoded key lookup are separate operations; decoding occurs once.
$encoded = UriQuery::parse('a=1&%61=%2F&flag');
assert($encoded->values('a') === ['1']);
assert($encoded->decodedValues('a') === ['1', '/']);
assert($encoded->hasKey('%61'));
assert(!$encoded->hasDecodedKey('%61'));

// URI-level absence differs from a present query with no fields.
assert(HttpUri::parse('/products')->uriQuery() === null);
assert(HttpUri::parse('/products?')->uriQuery()?->isEmpty() === true);
assert($uri->withQuery(UriQuery::parse('flag=')->value())->value() === 'https://example.com/products?flag=');
