<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Structural slash positions available for transient URI representations.
 */
enum UriSlash {
    case AuthorityPrefix;
    case Leading;
    case Trailing;
}
