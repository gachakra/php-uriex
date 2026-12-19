<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\Composition\HttpUriComposition as Composition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Reuse a catalog search reference to construct an export API request.
$catalog = HttpUri::parse(
    'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results',
);
$query = $catalog->uriQuery() ?? UriQuery::parse('');

assert($query->decodedValues('tag') === ['php', 'uri']);

// Select decoded filter names while retaining the original field spelling and duplicates.
$filters = $query->only(['tag', 'includeArchived'], QueryKeyMatching::Decoded);

// Join API path fragments and encode the reporting period as one segment.
$path = $catalog->uriPath()
    ->prepend('v2')
    ->append('exports')
    ->appendSegment('2026/12');

// Add a raw format field and encode the filename as application data.
$exportQuery = $filters
    ->append('format', 'csv')
    ->appendData('filename', 'books & journals.csv');

// Replace the origin and both component values, then omit the fragment via composition.
$export = $catalog
    ->replaceFrom(HttpUri::parse('https://api.example.com'), Component::ORIGIN)
    ->withPath($path->value())
    ->withQuery($exportQuery->value())
    ->as(Composition::Origin_Path_Query);

assert($export->value()
    === 'https://api.example.com/v2/catalog/books/exports/2026%2F12?tag=php&%74ag=uri&includeArchived&format=csv&filename=books%20%26%20journals.csv');
assert($export->as(Composition::Path_Query)->value()
    === '/v2/catalog/books/exports/2026%2F12?tag=php&%74ag=uri&includeArchived&format=csv&filename=books%20%26%20journals.csv');
assert($catalog->as(Composition::Path_Query_Fragment)->value()
    === '/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results');

// Replace every spelling of the pagination key without rebuilding unrelated filters.
$nextPage = $query
    ->except(['page'], QueryKeyMatching::Decoded)
    ->append('page', '4');

assert($catalog->withQuery($nextPage->value())->value()
    === 'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&page=4#results');
assert($catalog->value() === 'https://library.example.com/catalog/books/?tag=php&%74ag=uri&includeArchived&%70age=3#results');
