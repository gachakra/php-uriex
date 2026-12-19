<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Policy;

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
    /**
     * Reject a nonempty rootless path candidate when a host is present.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::builder(WhenRelativePathWithHost::Throw)
     *     ->host('example.com')->path('../books')->build();
     * // throws InvalidArgumentException
     */
    case Throw;

    /**
     * Root the path while preserving its literal dot segments (default).
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::builder(WhenRelativePathWithHost::ToAbsolutePreservingDots)
     *     ->host('example.com')->path('../books')->build()->value();
     * // '//example.com/../books'
     */
    case ToAbsolutePreservingDots;

    /**
     * Root the path and remove literal dot segments before slash collapse.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::builder(WhenRelativePathWithHost::ToAbsoluteRemovingDots)
     *     ->host('example.com')->path('../books')->build()->value();
     * // '//example.com/books'
     */
    case ToAbsoluteRemovingDots;
}
