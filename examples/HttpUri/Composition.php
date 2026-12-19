<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Derive the references needed by an application without manually splitting URI text.
$uri = HttpUri::parse('https://catalog.example.com:8443/books/?lang=en#reviews');

// Choose a composition for each use: request reference, endpoint, or display label.
$requestReference = $uri->as(HttpUriComposition::Path_Query);
$endpoint = $uri->as(HttpUriComposition::Origin);
// The slash option affects the returned text, not the retained URI components.
$label = $uri->as(HttpUriComposition::Host_Port_Path)->value(
    without: UriSlash::AuthorityPrefix,
);

assert($requestReference->value() === '/books/?lang=en');
assert($endpoint->value() === 'https://catalog.example.com:8443');
assert($label === 'catalog.example.com:8443/books/');
assert($uri->value(without: UriSlash::Trailing) === 'https://catalog.example.com:8443/books?lang=en#reviews');

// Compare the URI structure relevant to a particular view, not resource identity.
$another = $uri->withFragment('details')->withQuery('lang=ja');
assert($uri->equalsOnly($another, HttpUriComponent::Path));
assert($uri->equalsExcept($another, HttpUriComponent::Query, HttpUriComponent::Fragment));
assert(!$uri->equals($another));
