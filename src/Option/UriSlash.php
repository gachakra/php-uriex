<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Option;

/**
 * Structural slash positions available for transient URI representations.
 *
 * AuthorityPrefix addresses the '//' before a host when no scheme is present.
 * Leading and Trailing address optional path delimiters, subject to the URI's
 * original structure. These options affect representation, not stored components.
 */
enum UriSlash {
    /**
     * Address the authority prefix; it may be omitted only when no scheme is present.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('//example.com/books')->value(without: UriSlash::AuthorityPrefix);
     * // 'example.com/books'
     */
    case AuthorityPrefix;

    /**
     * Request a leading slash where the original path structure permits it.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('books')->value(with: UriSlash::Leading); // '/books'
     */
    case Leading;

    /**
     * Request or omit optional trailing path slashes.
     *
     * Example:
     * \Notonza\PhpUriEx\HttpUri::parse('/books/')->value(without: UriSlash::Trailing); // '/books'
     */
    case Trailing;
}
