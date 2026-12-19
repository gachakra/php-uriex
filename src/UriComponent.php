<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Common single-bit vocabulary of RFC 3986 components.
 * Composite constants denote selections, not additional components:
 * NONE selects nothing, AUTHORITY selects user info, host and port,
 * and ALL selects every component.
 */
enum UriComponent: int {
    case Scheme   = 0b0000001;
    case UserInfo = 0b0000010;
    case Host     = 0b0000100;
    case Port     = 0b0001000;
    case Path     = 0b0010000;
    case Query    = 0b0100000;
    case Fragment = 0b1000000;

    public const int NONE      = 0b0000000;
    public const int AUTHORITY = 0b0001110;
    public const int ALL       = 0b1111111;
}
