<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\HttpUriComponent;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$uri = HttpUri::parse('HTTPS://docs.example.com:00443/guides/?lang=en#intro');

assert($uri->isAbsolute());
assert($uri->isHttps());
assert($uri->hasHost());
assert($uri->hasPort());
assert($uri->port() === 443);
assert($uri->rawPort() === '00443');
assert($uri->hasTrailingSlash());
assert($uri->componentsOnly(HttpUriComponent::Path, HttpUriComponent::Query) === [
    'path'  => '/guides/',
    'query' => 'lang=en',
]);

$emptyQuery = HttpUri::parse('?');
assert($emptyQuery->hasQuery());
assert($emptyQuery->query() === '');
assert(!$emptyQuery->isEmpty());
assert($emptyQuery->withQuery(null)->isEmpty());
