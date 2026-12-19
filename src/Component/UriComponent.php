<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Component;

/**
 * Common single-bit vocabulary of RFC 3986 components.
 * Composite constants denote selections, not additional components:
 * NONE selects nothing, AUTHORITY selects user info, host and port,
 * and ALL selects every component.
 *
 * The examples below use:
 * $uri = \Notonza\PhpUriEx\HttpUri::parse('https://guest@example.com:08443/books/?lang=ja#reviews');
 */
enum UriComponent: int {
    /**
     * Raw scheme without the colon.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Scheme->value); // ['scheme' => 'https']
     */
    case Scheme   = 0b0000001;

    /**
     * Raw user info without the '@' delimiter.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::UserInfo->value); // ['userInfo' => 'guest']
     */
    case UserInfo = 0b0000010;

    /**
     * Raw host without the port.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Host->value); // ['host' => 'example.com']
     */
    case Host     = 0b0000100;

    /**
     * Explicit raw port, including its original spelling.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Port->value); // ['port' => '08443']
     */
    case Port     = 0b0001000;

    /**
     * Raw path, including literal leading and trailing slashes.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Path->value); // ['path' => '/books/']
     */
    case Path     = 0b0010000;

    /**
     * Raw query without the '?' delimiter.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Query->value); // ['query' => 'lang=ja']
     */
    case Query    = 0b0100000;

    /**
     * Raw fragment without the '#' delimiter.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::Fragment->value); // ['fragment' => 'reviews']
     */
    case Fragment = 0b1000000;

    /**
     * Select no components.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::NONE); // []
     */
    public const int NONE      = 0b0000000;

    /**
     * Select user info, host and port.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::AUTHORITY);
     * // [
     * //     'userInfo' => 'guest',
     * //     'host'     => 'example.com',
     * //     'port'     => '08443',
     * // ]
     */
    public const int AUTHORITY = 0b0001110;

    /**
     * Select every common component.
     *
     * Example:
     * $uri->componentsOnly(UriComponent::ALL) === $uri->components(); // true
     */
    public const int ALL       = 0b1111111;
}
