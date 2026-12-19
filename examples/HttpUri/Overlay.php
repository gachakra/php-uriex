<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Apply a partial reference without treating absent fields as removal requests.
$base  = HttpUri::parse('https://example.com/catalog?sort=name#results');
$patch = HttpUri::parse('?sort=price');

assert($base->overlay($patch)->value() === 'https://example.com/catalog?sort=price#results');
// A present empty query clears the query text but retains its delimiter.
assert($base->overlay(HttpUri::parse('?'))->value() === 'https://example.com/catalog?#results');
assert($base->overlay(HttpUri::parse(''))->equalsIncludingPolicies($base));

// Limit the overlay to a selected component set or exclude protected fields.
$preview = HttpUri::parse('https://preview.example.com/items?sort=date');

assert($base->overlayOnly($preview, Component::Host)->value()
    === 'https://preview.example.com/catalog?sort=name#results');
assert($base->overlayExcept($preview, Component::Query)->value()
    === 'https://preview.example.com/items?sort=name#results');

// Exact replacement can deliberately remove absent fields; overlay cannot.
assert($base->replaceFrom($patch, Component::ALL)->value() === '?sort=price');
assert($base->withQuery(null)->value() === 'https://example.com/catalog#results');
assert($base->value() === 'https://example.com/catalog?sort=name#results');
