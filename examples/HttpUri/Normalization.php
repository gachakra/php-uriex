<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Make normalization an explicit operation rather than a side effect of parsing.
$raw = HttpUri::parse('HTTPS://CATALOG.EXAMPLE.COM:00443/a/../%7ebooks?tag=%41&tag=%42');
$normalized = $raw->normalize();

assert($normalized->value() === 'https://catalog.example.com/~books?tag=A&tag=B');
assert($normalized->equalsIncludingPolicies($normalized->normalize()));
assert(!$raw->equals($normalized));

// This is an explicitly normalized comparison, not a resource-identity guarantee.
$other = HttpUri::parse('https://catalog.example.com/~books?tag=A&tag=B');
assert($raw->normalize()->equals($other->normalize()));

// Decoding unreserved characters may expose dot segments; operation order matters.
$base = HttpUri::parse('https://example.com/a/b');
$reference = HttpUri::parse('%2e/../x');

assert($base->resolve($reference)->normalize()->value() === 'https://example.com/a/x');
assert($base->resolve($reference->normalize())->value() === 'https://example.com/x');
