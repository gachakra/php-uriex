<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use Notonza\PhpUriEx\UriPath;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Apply each desired form transformation explicitly; the path value is immutable.
$path = UriPath::parse('../orders//');

assert($path->toAbsolute()->value() === '/../orders//');
assert($path->toAbsolute()->removeDotSegments()->value() === '/orders//');
assert($path->toAbsolute()->removeDotSegments()->withoutTrailingSlash()->value() === '/orders');
assert($path->value() === '../orders//');

assert(UriPath::parse('//a///b/')->toRelative()->value() === 'a///b/');
assert(UriPath::parse('//a///b/')->collapseSlashes()->value() === '/a/b/');
// The collapse option on UriPath is construction-only, not a retained policy.
$collapsed = UriPath::parse('//a///b/', RepeatedPathSlashes::Collapse);
assert($collapsed->value() === '/a/b/');
assert($collapsed->append('//c')->value() === '/a/b//c');
assert(UriPath::parse('')->toAbsolute()->value() === '/');
assert(UriPath::parse('/')->toRelative()->value() === '');

// HttpUri maintains its policies when incorporating a raw path.
$base = HttpUri::parse('https://example.com/old?x=1', WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    RepeatedPathSlashes::Collapse);
$raw = UriPath::parse('a//../b');

// Root and remove dot segments before collapsing slashes; the order matters.
$explicit = $raw->toAbsolute()->removeDotSegments()->collapseSlashes();
assert($explicit->value() === '/a/b');
assert($base->withPath($explicit->value())->equalsIncludingPolicies($base->withPath($raw->value())));
assert($base->withPath($raw->value())->value() === 'https://example.com/a/b?x=1');

// Form conversion and dot removal do not resolve a reference against a base.
assert(UriPath::parse('../orders')->toAbsolute()->value() === '/../orders');
