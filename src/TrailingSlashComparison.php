<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Transient comparison condition for literal trailing path slashes.
 * Exact compares the raw paths as they are. Ignore disregards runs of literal
 * trailing slashes while preserving the distinction between an empty path and
 * a rooted path. It does not normalize interior slashes or other components.
 */
enum TrailingSlashComparison {
    case Exact;
    case Ignore;
}
