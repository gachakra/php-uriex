<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Composition;

use Notonza\PhpUriEx\Component\HttpUriComponent;

/**
 * Named structural projections of an HTTP URI's current components.
 * \Notonza\PhpUriEx\HttpUri::as() retains only the selected components and validates the result;
 * a composition neither synthesizes missing components nor repairs the projection.
 *
 * The examples below use:
 * $uri = \Notonza\PhpUriEx\HttpUri::parse('https://guest@example.com:08443/books/?lang=ja#reviews');
 *
 * @implements UriComposition<HttpUriComponent>
 */
enum HttpUriComposition: int implements UriComposition {
    /** @use UriCompositionTrait<HttpUriComponent> */
    use UriCompositionTrait;

    /**
     * Keep every component.
     *
     * Example:
     * $uri->as(HttpUriComposition::Full)->value();
     * // 'https://guest@example.com:08443/books/?lang=ja#reviews'
     */
    case Full                 = HttpUriComponent::ALL;

    /**
     * Keep scheme, host and port; exclude user info.
     *
     * Example:
     * $uri->as(HttpUriComposition::Origin)->value();
     * // 'https://example.com:08443'
     */
    case Origin               = HttpUriComponent::ORIGIN;

    /**
     * Keep origin and path.
     *
     * Example:
     * $uri->as(HttpUriComposition::Origin_Path)->value();
     * // 'https://example.com:08443/books/'
     */
    case Origin_Path          = HttpUriComponent::ORIGIN | HttpUriComponent::Path->value;

    /**
     * Keep origin, path and query.
     *
     * Example:
     * $uri->as(HttpUriComposition::Origin_Path_Query)->value();
     * // 'https://example.com:08443/books/?lang=ja'
     */
    case Origin_Path_Query    = HttpUriComponent::ORIGIN | HttpUriComponent::Path->value | HttpUriComponent::Query->value;

    /**
     * Keep user info, host and port as a network-path reference.
     *
     * Example:
     * $uri->as(HttpUriComposition::Authority)->value();
     * // '//guest@example.com:08443'
     */
    case Authority            = HttpUriComponent::AUTHORITY;

    /**
     * Keep authority and path.
     *
     * Example:
     * $uri->as(HttpUriComposition::Authority_Path)->value();
     * // '//guest@example.com:08443/books/'
     */
    case Authority_Path       = HttpUriComponent::AUTHORITY | HttpUriComponent::Path->value;

    /**
     * Keep authority, path and query.
     *
     * Example:
     * $uri->as(HttpUriComposition::Authority_Path_Query)->value();
     * // '//guest@example.com:08443/books/?lang=ja'
     */
    case Authority_Path_Query = HttpUriComponent::AUTHORITY | HttpUriComponent::Path->value | HttpUriComponent::Query->value;

    /**
     * Keep host and port without user info or scheme.
     *
     * Example:
     * $uri->as(HttpUriComposition::Host_Port)->value();
     * // '//example.com:08443'
     */
    case Host_Port            = HttpUriComponent::Host->value | HttpUriComponent::Port->value;

    /**
     * Keep host, port and path.
     *
     * Example:
     * $uri->as(HttpUriComposition::Host_Port_Path)->value();
     * // '//example.com:08443/books/'
     */
    case Host_Port_Path       = HttpUriComponent::Host->value | HttpUriComponent::Port->value | HttpUriComponent::Path->value;

    /**
     * Keep host, port, path and query.
     *
     * Example:
     * $uri->as(HttpUriComposition::Host_Port_Path_Query)->value();
     * // '//example.com:08443/books/?lang=ja'
     */
    case Host_Port_Path_Query = HttpUriComponent::Host->value | HttpUriComponent::Port->value | HttpUriComponent::Path->value | HttpUriComponent::Query->value;

    /**
     * Keep only the path.
     *
     * Example:
     * $uri->as(HttpUriComposition::Path)->value();
     * // '/books/'
     */
    case Path                 = HttpUriComponent::Path->value;

    /**
     * Keep path and query.
     *
     * Example:
     * $uri->as(HttpUriComposition::Path_Query)->value();
     * // '/books/?lang=ja'
     */
    case Path_Query           = HttpUriComponent::Path->value | HttpUriComponent::Query->value;

    /**
     * Keep path and fragment.
     *
     * Example:
     * $uri->as(HttpUriComposition::Path_Fragment)->value();
     * // '/books/#reviews'
     */
    case Path_Fragment        = HttpUriComponent::Path->value | HttpUriComponent::Fragment->value;

    /**
     * Keep path, query and fragment.
     *
     * Example:
     * $uri->as(HttpUriComposition::Path_Query_Fragment)->value();
     * // '/books/?lang=ja#reviews'
     */
    case Path_Query_Fragment  = HttpUriComponent::Path->value | HttpUriComponent::Query->value | HttpUriComponent::Fragment->value;

    /**
     * Keep every component except the query.
     *
     * Example:
     * $uri->as(HttpUriComposition::WithoutQuery)->value();
     * // 'https://guest@example.com:08443/books/#reviews'
     */
    case WithoutQuery         = HttpUriComponent::ALL & ~HttpUriComponent::Query->value;

    /**
     * Keep every component except the fragment.
     *
     * Example:
     * $uri->as(HttpUriComposition::WithoutFragment)->value();
     * // 'https://guest@example.com:08443/books/?lang=ja'
     */
    case WithoutFragment      = HttpUriComponent::ALL & ~HttpUriComponent::Fragment->value;

    /**
     * Supply the HTTP component vocabulary in its declaration order for mask expansion.
     *
     * @return list<HttpUriComponent>
     */
    protected static function componentCases(): array {
        return HttpUriComponent::cases();
    }
}
