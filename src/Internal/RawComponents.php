<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUriComponent;
use Uri\Rfc3986\Uri;

/**
 * Temporary raw component tuple; not a completed or independently validated URI.
 *
 * @internal
 */
final readonly class RawComponents {

    public function __construct(
        #[\SensitiveParameter] public ?string $scheme,
        #[\SensitiveParameter] public ?string $userInfo,
        #[\SensitiveParameter] public ?string $host,
        #[\SensitiveParameter] public ?string $port,
        #[\SensitiveParameter] public string  $path,
        #[\SensitiveParameter] public ?string $query,
        #[\SensitiveParameter] public ?string $fragment,
    ) {}

    public static function fromNative(
        #[\SensitiveParameter] Uri     $uri,
        #[\SensitiveParameter] ?string $rawPort,
    ): self {
        return new self(
            $uri->getRawScheme(),
            $uri->getRawUserInfo(),
            $uri->getRawHost(),
            $rawPort,
            $uri->getRawPath(),
            $uri->getRawQuery(),
            $uri->getRawFragment(),
        );
    }

    /** @return array{scheme: ?string, userInfo: ?string, host: ?string, port: ?string, path: string, query: ?string, fragment: ?string} */
    public function all(): array {
        return [
            'scheme'   => $this->scheme,
            'userInfo' => $this->userInfo,
            'host'     => $this->host,
            'port'     => $this->port,
            'path'     => $this->path,
            'query'    => $this->query,
            'fragment' => $this->fragment,
        ];
    }

    public function component(HttpUriComponent $component): ?string {
        return $this->all()[lcfirst($component->name)];
    }

    /**
     * Select raw values, keeping presence and declaration order.
     *
     * @return array<string, ?string>
     */
    public function select(int $mask): array {
        $all      = $this->all();
        $selected = [];

        foreach (HttpUriComponent::cases() as $component) {
            if (($mask & $component->value) !== 0) {
                $key            = lcfirst($component->name);
                $selected[$key] = $all[$key];
            }
        }

        return $selected;
    }

    public function project(int $mask): self {
        $selected = $this->select($mask);

        return new self(
            $selected['scheme']   ?? null,
            $selected['userInfo'] ?? null,
            $selected['host']     ?? null,
            $selected['port']     ?? null,
            $selected['path']     ?? '',
            $selected['query']    ?? null,
            $selected['fragment'] ?? null,
        );
    }

    public function withHost(#[\SensitiveParameter] ?string $host): self {
        return new self(
            $this->scheme,
            $this->userInfo,
            $host,
            $this->port,
            $this->path,
            $this->query,
            $this->fragment,
        );
    }

    public function withPath(#[\SensitiveParameter] string $path): self {
        return new self(
            $this->scheme,
            $this->userInfo,
            $this->host,
            $this->port,
            $path,
            $this->query,
            $this->fragment,
        );
    }

    public function withSchemeAndHost(
        #[\SensitiveParameter] ?string $scheme,
        #[\SensitiveParameter] ?string $host,
    ): self {
        return new self(
            $scheme,
            $this->userInfo,
            $host,
            $this->port,
            $this->path,
            $this->query,
            $this->fragment,
        );
    }

    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->scheme === $other->scheme
            && $this->userInfo === $other->userInfo
            && $this->host === $other->host
            && $this->port === $other->port
            && $this->path === $other->path
            && $this->query === $other->query
            && $this->fragment === $other->fragment;
    }

    /**
     * Render raw components with delimiters determined by presence.
     * Rendering alone does not validate syntax or preserve intended roles on reparse.
     */
    public function render(): string {
        $value = $this->scheme === null ? '' : $this->scheme . ':';

        if ($this->host !== null) {
            $value .= '//';

            if ($this->userInfo !== null) {
                $value .= $this->userInfo . '@';
            }

            $value .= $this->host;

            if ($this->port !== null) {
                $value .= ':' . $this->port;
            }
        } elseif ($this->userInfo !== null || $this->port !== null) {
            throw new InvalidArgumentException('URI authority components require a host.');
        }

        $value .= $this->path;

        if ($this->query !== null) {
            $value .= '?' . $this->query;
        }

        if ($this->fragment !== null) {
            $value .= '#' . $this->fragment;
        }

        return $value;
    }
}
