<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Independently selectable URI components in RFC 3986 syntax order.
 * Each case represents one bit; composite constants are integer masks.
 *
 * PATH includes the entire path, including trailing slashes.
 * HOST includes the entire host, not only its registrable domain.
 * PORT selects the explicit port component, not a scheme-dependent default.
 *
 * Example:
 * UrlComponent::PATH->value; // 16
 * UrlComponent::AUTHORITY; // 14 (USER_INFO, HOST, PORT)
 * UrlComponent::ORIGIN; // 13 (SCHEME, HOST, PORT)
 * UrlComponent::HOST->value | UrlComponent::PATH->value; // 20
 */
enum UrlComponent: int {
    case SCHEME    = 0b0000001;
    case USER_INFO = 0b0000010;
    case HOST      = 0b0000100;
    case PORT      = 0b0001000;
    case PATH      = 0b0010000;
    case QUERY     = 0b0100000;
    case FRAGMENT  = 0b1000000;

    public const int NONE      = 0b0000000;
    public const int AUTHORITY = 0b0001110;
    // A selection mask, not a normalized HTTP origin.
    public const int ORIGIN    = 0b0001101;
    public const int ALL       = 0b1111111;
}
