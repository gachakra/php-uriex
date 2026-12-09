<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\SchemeAndHostCase;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$service = HttpUri::builder(SchemeAndHostCase::LowerCase)
    ->scheme('HTTPS')
    ->host('LIBRARY.EXAMPLE.COM')
    ->path('/v2/books');

$firstPage = $service->clone()
    ->query('page=1')
    ->build();

$secondPage = $service->clone()
    ->query('page=2')
    ->build();

assert($firstPage->value() === 'https://library.example.com/v2/books?page=1');
assert($secondPage->value() === 'https://library.example.com/v2/books?page=2');
assert($service->build()->value() === 'https://library.example.com/v2/books');

$details = $firstPage->toBuilder()
    ->query(null)
    ->path('/v2/books/42')
    ->build();

assert($details->value() === 'https://library.example.com/v2/books/42');
assert($firstPage->query() === 'page=1');
