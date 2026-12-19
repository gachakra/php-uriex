<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$catalog = HttpUri::parse('https://catalog.example.com/books');

// The application owns the parameter schema and chooses its encoding convention.
$parameters = [
    'keyword' => 'science fiction',
    'sort'    => 'title',
    'page'    => 1,
];

// Encode application-owned parameters, then derive the next page by changing only its query.
$first = $catalog->withQuery(http_build_query($parameters, arg_separator: '&', encoding_type: PHP_QUERY_RFC3986));

$parameters['page'] = 2;
$second = $first->withQuery(http_build_query($parameters, arg_separator: '&', encoding_type: PHP_QUERY_RFC3986));

assert($first->value() === 'https://catalog.example.com/books?keyword=science%20fiction&sort=title&page=1');
assert($second->value() === 'https://catalog.example.com/books?keyword=science%20fiction&sort=title&page=2');
assert($first->equalsExcept($second, HttpUriComponent::Query));

// Raw query data may contain duplicate names and valueless fields.
// Passing it through an associative-array parser would not preserve all information.
$raw = HttpUri::parse('/books?tag=php&tag=uri&flag&empty=');
assert($raw->query() === 'tag=php&tag=uri&flag&empty=');
assert($raw->withFragment('results')->query() === $raw->query());
