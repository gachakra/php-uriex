<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Policy;

/**
 * Treatment of adjacent literal slashes in the raw path.
 * Maintained by HttpUri; construction-only when supplied to \Notonza\PhpUriEx\UriPath::parse().
 *
 * Preserve (the default) keeps adjacent slashes. Collapse replaces each run
 * of literal slashes with one slash; percent-encoded slashes are unaffected.
 */
enum RepeatedPathSlashes implements HttpUriPolicy {
    /**
     * Keep literal slash runs as supplied (default).
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('https://example.com/a//b', RepeatedPathSlashes::Preserve)->value();
     * // 'https://example.com/a//b'
     */
    case Preserve;

    /**
     * Collapse literal slash runs without decoding encoded slashes.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('https://example.com/a//b%2Fc', RepeatedPathSlashes::Collapse)->value();
     * // 'https://example.com/a/b%2Fc'
     */
    case Collapse;
}
