<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Treatment of adjacent literal slashes in the raw path.
 * Maintained by HttpUri; construction-only when supplied to UriPath::parse().
 *
 * Preserve (the default) keeps adjacent slashes. Collapse replaces each run
 * of literal slashes with one slash; percent-encoded slashes are unaffected.
 */
enum RepeatedPathSlashes implements HttpUriPolicy {
    case Preserve;
    case Collapse;
}
