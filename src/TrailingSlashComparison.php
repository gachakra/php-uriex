<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Transient comparison condition for literal trailing path slashes.
 * Ignore preserves the distinction between an empty path and a rooted path.
 */
enum TrailingSlashComparison {
    case Exact;
    case Ignore;
}
