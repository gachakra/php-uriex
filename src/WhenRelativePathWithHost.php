<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Behavior when an intended URI contains a nonempty host and a rootless path.
 * Empty paths, rooted paths and standalone relative references are unaffected.
 */
enum WhenRelativePathWithHost implements HttpUriPolicy {
    case Throw;
    case ToAbsolutePreservingDots;
    case ToAbsoluteRemovingDots;
}
