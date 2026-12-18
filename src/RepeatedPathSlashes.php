<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Treatment of adjacent literal slashes in the raw path.
 * Maintained by HttpUri; construction-only when supplied to UriPath::parse().
 */
enum RepeatedPathSlashes implements HttpUriPolicy {
    case Preserve;
    case Collapse;
}
