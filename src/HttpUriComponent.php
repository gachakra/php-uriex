<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * HTTP-specific component vocabulary using the common RFC 3986 bit positions.
 * ORIGIN selects scheme, host and raw port (not user info); it is not HTTP
 * origin equivalence. AUTHORITY selects user info, host and port.
 */
enum HttpUriComponent: int {
    case Scheme   = UriComponent::Scheme->value;
    case UserInfo = UriComponent::UserInfo->value;
    case Host     = UriComponent::Host->value;
    case Port     = UriComponent::Port->value;
    case Path     = UriComponent::Path->value;
    case Query    = UriComponent::Query->value;
    case Fragment = UriComponent::Fragment->value;

    public const int NONE      = UriComponent::NONE;
    public const int AUTHORITY = UriComponent::AUTHORITY;
    public const int ORIGIN    = 0b0001101;
    public const int ALL       = UriComponent::ALL;
}
