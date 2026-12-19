<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Option;

/**
 * Transient comparison condition for literal trailing path slashes.
 * Exact compares the raw paths as they are. Ignore disregards runs of literal
 * trailing slashes while preserving the distinction between an empty path and
 * a rooted path. It does not normalize interior slashes or other components.
 */
enum TrailingSlashComparison {
    /**
     * Require the same raw path spelling, including trailing slashes.
     *
     * Example:
     * $left  = \Notonza\PhpUriEx\HttpUri::parse('/books/');
     * $right = \Notonza\PhpUriEx\HttpUri::parse('/books');
     * $left->equalsWith($right, TrailingSlashComparison::Exact); // false
     */
    case Exact;

    /**
     * Ignore literal trailing slash runs, but distinguish empty path from root.
     *
     * Example:
     * $left  = \Notonza\PhpUriEx\HttpUri::parse('/books/');
     * $right = \Notonza\PhpUriEx\HttpUri::parse('/books');
     * $left->equalsWith($right, TrailingSlashComparison::Ignore); // true
     */
    case Ignore;
}
