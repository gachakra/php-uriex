<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Behavior when an intended URI contains a nonempty host and a rootless path.
 * Empty paths, rooted paths and standalone relative references are unaffected.
 *
 * Throw rejects the rootless path. ToAbsolutePreservingDots (the default)
 * prepends a slash without removing dot segments. ToAbsoluteRemovingDots
 * prepends a slash and removes literal dot segments.
 *
 * This policy does not resolve a reference against a base URI.
 */
enum WhenRelativePathWithHost implements HttpUriPolicy {
    case Throw;
    case ToAbsolutePreservingDots;
    case ToAbsoluteRemovingDots;
}
