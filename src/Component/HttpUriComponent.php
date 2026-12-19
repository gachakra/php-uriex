<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Component;

/**
 * HTTP-specific component vocabulary using the common RFC 3986 bit positions.
 * ORIGIN selects scheme, host and raw port (not user info); it is not HTTP
 * origin equivalence. AUTHORITY selects user info, host and port.
 *
 * The examples below use:
 * $uri = \Notonza\PhpUriEx\HttpUri::parse('https://guest@example.com:08443/books/?lang=ja#reviews');
 */
enum HttpUriComponent: int {
    /**
     * Raw scheme without the colon.
     *
     * Example:
     * $uri->component(HttpUriComponent::Scheme); // 'https'
     */
    case Scheme   = UriComponent::Scheme->value;

    /**
     * Raw user info without the '@' delimiter.
     *
     * Example:
     * $uri->component(HttpUriComponent::UserInfo); // 'guest'
     */
    case UserInfo = UriComponent::UserInfo->value;

    /**
     * Raw host without the port.
     *
     * Example:
     * $uri->component(HttpUriComponent::Host); // 'example.com'
     */
    case Host     = UriComponent::Host->value;

    /**
     * Explicit raw port, including its original spelling.
     *
     * Example:
     * $uri->component(HttpUriComponent::Port); // '08443'
     */
    case Port     = UriComponent::Port->value;

    /**
     * Raw path, including literal leading and trailing slashes.
     *
     * Example:
     * $uri->component(HttpUriComponent::Path); // '/books/'
     */
    case Path     = UriComponent::Path->value;

    /**
     * Raw query without the '?' delimiter.
     *
     * Example:
     * $uri->component(HttpUriComponent::Query); // 'lang=ja'
     */
    case Query    = UriComponent::Query->value;

    /**
     * Raw fragment without the '#' delimiter.
     *
     * Example:
     * $uri->component(HttpUriComponent::Fragment); // 'reviews'
     */
    case Fragment = UriComponent::Fragment->value;

    /**
     * Empty selection, not an additional URI component.
     *
     * Example:
     * $uri->componentsOnly(HttpUriComponent::NONE); // []
     */
    public const int NONE      = UriComponent::NONE;

    /**
     * Select user info, host and raw port, without the scheme.
     *
     * Example:
     * $uri->componentsOnly(HttpUriComponent::AUTHORITY);
     * // [
     * //     'userInfo' => 'guest',
     * //     'host'     => 'example.com',
     * //     'port'     => '08443',
     * // ]
     */
    public const int AUTHORITY = UriComponent::AUTHORITY;

    /**
     * Select scheme, host and raw port, excluding user info.
     *
     * Example:
     * $uri->componentsOnly(HttpUriComponent::ORIGIN);
     * // [
     * //     'scheme' => 'https',
     * //     'host'   => 'example.com',
     * //     'port'   => '08443',
     * // ]
     */
    public const int ORIGIN    = 0b0001101;

    /**
     * Select all seven raw component values, including absent ones.
     *
     * Example:
     * $uri->componentsOnly(HttpUriComponent::ALL) === $uri->components(); // true
     */
    public const int ALL       = UriComponent::ALL;
}
