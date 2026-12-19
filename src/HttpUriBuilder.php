<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Notonza\PhpUriEx\Internal\HttpUriPolicies;
use Notonza\PhpUriEx\Internal\RawComponents;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;

/**
 * Mutable construction state for an immutable HttpUri.
 * Setters retain raw candidates without validating URI syntax or applying policies.
 * Obtain a builder through HttpUri::builder() or HttpUri::toBuilder().
 */
final class HttpUriBuilder {

    /**
     * Initialize mutable construction state from raw candidates and effective policies.
     * Use HttpUri::builder() or HttpUri::toBuilder() as the public entry points.
     *
     * @internal
     */
    public function __construct(
        #[\SensitiveParameter] private RawComponents   $components,
        private HttpUriPolicies $effectivePolicies,
    ) {}

    /**
     * Copy the current construction state for independent modification.
     * Both this method and PHP's clone operator preserve the raw candidates and policies.
     *
     * Example:
     * $base = HttpUri::builder()->path('/orders');
     * $base->clone()->host('example.com')->build()->value(); // '//example.com/orders'
     * $base->build()->value(); // '/orders'
     */
    public function clone(): self {
        // Both stored objects are immutable; future edits replace, rather than mutate, them.
        return clone $this;
    }

    /**
     * Set the raw scheme, or remove it with null.
     *
     * Example:
     * HttpUri::builder()->scheme('HTTPS')->host('example.com')->build()->scheme(); // 'HTTPS'
     */
    public function scheme(#[\SensitiveParameter] ?string $scheme): self {
        $this->components = $this->components->withComponents(['scheme' => $scheme]);

        return $this;
    }

    /**
     * Set raw userinfo without its delimiter, or remove it with null.
     *
     * Example:
     * HttpUri::builder()->host('example.com')->userInfo('')->build()->value(); // '//@example.com'
     */
    public function userInfo(#[\SensitiveParameter] ?string $userInfo): self {
        $this->components = $this->components->withComponents(['userInfo' => $userInfo]);

        return $this;
    }

    /**
     * Set the raw host, or remove it with null.
     *
     * Example:
     * HttpUri::builder()->host('example.com')->build()->value(); // '//example.com'
     */
    public function host(#[\SensitiveParameter] ?string $host): self {
        $this->components = $this->components->withComponents(['host' => $host]);

        return $this;
    }

    /**
     * Set the explicit numeric port using decimal spelling, or remove it with null.
     *
     * Example:
     * HttpUri::builder()->host('example.com')->port(8443)->build()->value(); // '//example.com:8443'
     */
    public function port(#[\SensitiveParameter] ?int $port): self {
        $this->components = $this->components->withComponents(['port' => $port === null ? null : (string) $port]);

        return $this;
    }

    /**
     * Set the raw port spelling, including an empty string or leading zeros; null removes it.
     *
     * Example:
     * HttpUri::builder()->host('example.com')->rawPort('00443')->build()->value(); // '//example.com:00443'
     */
    public function rawPort(#[\SensitiveParameter] ?string $port): self {
        $this->components = $this->components->withComponents(['port' => $port]);

        return $this;
    }

    /**
     * Set the raw path from a string or UriPath; an empty value represents an empty path.
     *
     * Example:
     * HttpUri::builder()->path(UriPath::parse('orders/'))->build()->value(); // 'orders/'
     */
    public function path(#[\SensitiveParameter] string|UriPath $path): self {
        $this->components = $this->components->withComponents(['path' => $path instanceof UriPath ? $path->value() : $path]);

        return $this;
    }

    /**
     * Set the raw query from a string or UriQuery without its delimiter; null removes it, empty retains the delimiter.
     *
     * Example:
     * HttpUri::builder()->path('/orders')->query(UriQuery::parse(''))->build()->value(); // '/orders?'
     */
    public function query(#[\SensitiveParameter] string|UriQuery|null $query): self {
        $this->components = $this->components->withComponents(['query' => $query instanceof UriQuery ? $query->value() : $query]);

        return $this;
    }

    /**
     * Set the raw fragment without its delimiter; null removes it, empty retains the delimiter.
     *
     * Example:
     * HttpUri::builder()->path('/orders')->fragment('')->build()->value(); // '/orders#'
     */
    public function fragment(#[\SensitiveParameter] ?string $fragment): self {
        $this->components = $this->components->withComponents(['fragment' => $fragment]);

        return $this;
    }

    /**
     * Update only the supplied policy types without converting any stored raw components.
     * The same builder is returned; unsupported or duplicate policy types are rejected immediately.
     *
     * Example:
     * HttpUri::builder()->path('a//b')->withPolicies(\Notonza\PhpUriEx\Policy\RepeatedPathSlashes::Collapse)
     *     ->build()->value(); // 'a/b'
     *
     * @throws InvalidArgumentException If a policy type is unsupported or duplicated.
     */
    public function withPolicies(#[\SensitiveParameter] HttpUriPolicy ...$policies): self {
        $this->effectivePolicies = $this->effectivePolicies->with($policies);

        return $this;
    }

    /**
     * Construct a checked immutable value from the current raw candidates and effective policies.
     * A successful or failed build does not consume or modify this builder.
     *
     * Example:
     * HttpUri::builder(\Notonza\PhpUriEx\Policy\WhenRelativePathWithHost::ToAbsoluteRemovingDots)
     *     ->host('example.com')->path('a/../b')->build()->value(); // '//example.com/b'
     *
     * @throws InvalidArgumentException If the intended URI cannot form a valid HttpUri.
     */
    public function build(): HttpUri {
        return HttpUri::fromComponents($this->components, $this->effectivePolicies);
    }
}
