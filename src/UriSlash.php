<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Structural slash positions available for transient URI representations.
 *
 * AuthorityPrefix addresses the '//' before a host when no scheme is present.
 * Leading and Trailing address optional path delimiters, subject to the URI's
 * original structure. These options affect representation, not stored components.
 */
enum UriSlash {
    case AuthorityPrefix;
    case Leading;
    case Trailing;
}
