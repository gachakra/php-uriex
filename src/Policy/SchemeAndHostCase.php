<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Policy;

/**
 * Maintained spelling of the actual raw scheme and host components.
 *
 * Preserve (the default) keeps their spelling. LowerCase lowercases ASCII
 * letters in the scheme and host without rewriting percent-encoded triplets.
 */
enum SchemeAndHostCase implements HttpUriPolicy {
    /**
     * Retain the spelling of the scheme and host (default).
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('HTTPS://EXAMPLE.COM/Books', SchemeAndHostCase::Preserve)->value();
     * // 'HTTPS://EXAMPLE.COM/Books'
     */
    case Preserve;

    /**
     * Lowercase the scheme and raw host letters without changing the path.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('HTTPS://EXAMPLE.COM/Books', SchemeAndHostCase::LowerCase)->value();
     * // 'https://example.com/Books'
     */
    case LowerCase;
}
