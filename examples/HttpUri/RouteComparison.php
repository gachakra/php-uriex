<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Decide whether a link is active even if pagination and trailing slashes differ.
$current = HttpUri::parse('https://example.com/orders/?page=2');
$link    = HttpUri::parse('https://example.com/orders');
$ignore  = TrailingSlashComparison::Ignore;

// The slash condition does not implicitly ignore query or other components.
assert(!$current->equals($link));
assert(!$current->equalsWith($link, $ignore));
assert($current->equalsOnlyWith($link, $ignore, HttpUriComponent::ORIGIN, HttpUriComponent::Path));
assert($current->equalsExceptWith($link, $ignore, HttpUriComponent::Query));

// Explicit comparison leaves both references unchanged.
assert($current->value() === 'https://example.com/orders/?page=2');
assert($link->value() === 'https://example.com/orders');

// An application may use this relation for navigation state, not authorization.
assert(!HttpUri::parse('')->equalsWith(HttpUri::parse('/'), $ignore));
assert(!HttpUri::parse('/orders%2F')->equalsWith(HttpUri::parse('/orders/'), $ignore));
