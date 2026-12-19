<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Adopt consistent scheme, host, and path spelling without changing the original value.
$raw = HttpUri::parse('HTTPS://MEDIA.EXAMPLE.COM/a//b');
$consistent = $raw->withPolicies(SchemeAndHostCase::LowerCase, RepeatedPathSlashes::Collapse);

assert($raw->value() === 'HTTPS://MEDIA.EXAMPLE.COM/a//b');
assert($consistent->value() === 'https://media.example.com/a/b');
// Maintained policies also apply to a later replacement.
assert($consistent->withPath('/images//cover')->value() === 'https://media.example.com/images/cover');

// Choose the same policy set during parsing rather than after construction.
$parsed = HttpUri::parse(
    'HTTPS://MEDIA.EXAMPLE.COM/a//b',
    SchemeAndHostCase::LowerCase,
    RepeatedPathSlashes::Collapse,
);

assert($parsed->equalsIncludingPolicies($consistent));
assert($parsed->withPath('/images//cover')->value() === 'https://media.example.com/images/cover');

// Construction policies operate on candidates, not on reference-resolution semantics.
$builder = HttpUri::builder(
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    RepeatedPathSlashes::Collapse,
)->path('a//../b');

assert($builder->build()->value() === 'a/../b');
assert($builder->host('example.com')->build()->value() === '//example.com/a/b');
