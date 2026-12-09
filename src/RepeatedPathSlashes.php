<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Maintained treatment of adjacent literal slashes in the raw path.
 */
enum RepeatedPathSlashes implements HttpUriPolicy {
    case Preserve;
    case Collapse;
}
