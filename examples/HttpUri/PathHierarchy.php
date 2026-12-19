<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Identify the current resource's lexical path hierarchy independently of its query.
$section = UriPath::parse('/products');
$current = HttpUri::parse('https://example.com/products/books/detail?view=full')->uriPath();

assert($section->isAncestorOf($current));
assert(!$section->isParentOf($current));
assert($current->isDescendantOf($section));
assert($current->parent()?->value() === '/products/books');
// Ancestry requires a segment boundary and excludes equality.
assert(!$section->isAncestorOf('/products-old'));
assert(!$section->isAncestorOf($section));

// Raw path hierarchy is strict; choose any trailing-slash conversion explicitly.
assert(!$section->withTrailingSlash()->isAncestorOf('/products/books'));
assert($section->withTrailingSlash()->isParentOf('/products//books'));
assert(UriPath::parse('/')->isParentOf('//books'));
assert(UriPath::parse('/')->parent() === null);
assert(UriPath::parse('')->parent() === null);
assert(UriPath::parse('/products%2Fbooks')->parent()?->value() === '/');

// Lexical ancestry does not imply traversal protection or routing equivalence.
assert($section->isAncestorOf('/products/../admin'));
assert(!$section->isAncestorOf(UriPath::parse('/products/../admin')->removeDotSegments()));
