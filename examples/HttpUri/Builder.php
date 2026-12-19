<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Keep a reusable construction template with an application-selected case convention.
$service = HttpUri::builder(SchemeAndHostCase::LowerCase)
    ->scheme('HTTPS')
    ->host('LIBRARY.EXAMPLE.COM')
    ->path(UriPath::parse('/v2/books'));

// Branch the mutable builder before assigning independent page parameters.
$firstPage = $service->clone()
    ->query(UriQuery::parse('page=1'))
    ->build();

$secondPage = $service->clone()
    ->query('page=2')
    ->build();

assert($firstPage->value() === 'https://library.example.com/v2/books?page=1');
assert($secondPage->value() === 'https://library.example.com/v2/books?page=2');
assert($service->build()->value() === 'https://library.example.com/v2/books');

// Start a fresh builder from a completed URI; null removes the old query.
$details = $firstPage->toBuilder()
    ->query(null)
    ->path('/v2/books/42')
    ->build();

assert($details->value() === 'https://library.example.com/v2/books/42');
assert($firstPage->query() === 'page=1');
