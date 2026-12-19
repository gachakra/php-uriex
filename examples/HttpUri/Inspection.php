<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Inspect a reference without normalizing its spelling or inventing a default port.
$uri = HttpUri::parse('HTTPS://docs.example.com:00443/guides/?lang=en#intro');

assert($uri->isAbsolute());
assert($uri->isHttps());
assert($uri->hasHost());
assert($uri->hasPort());
// Numeric interpretation and explicit raw port spelling answer different questions.
assert($uri->port() === 443);
assert($uri->rawPort() === '00443');
assert($uri->hasTrailingSlash());
// Selection returns raw fields, not a new URI.
assert($uri->componentsOnly(HttpUriComponent::Path, HttpUriComponent::Query) === [
    'path'  => '/guides/',
    'query' => 'lang=en',
]);

// An explicitly empty query is present until removed with null.
$emptyQuery = HttpUri::parse('?');
assert($emptyQuery->hasQuery());
assert($emptyQuery->query() === '');
assert(!$emptyQuery->isEmpty());
assert($emptyQuery->withQuery(null)->isEmpty());
