<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUriComponent;
use Notonza\PhpUriEx\TrailingSlashComparison;
use Notonza\PhpUriEx\UriSlash;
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

    /**
     * Select present raw fields for overlay: skip null optional fields and an empty path.
     * Explicitly empty optional values and '0' remain present.
     *
     * @return array<string, string>
     */
    public function selectPresent(int $mask): array {
        $selected = $this->select($mask);
        $present  = [];

        foreach ($selected as $key => $value) {
            if ($value !== null && ($key !== 'path' || $value !== '')) {
                $present[$key] = $value;
            }
        }

        return $present;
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

    /**
     * Replace selected raw fields in one tuple without validating or applying policies.
     * Missing keys retain their original values; explicit null replaces an optional field.
     *
     * @param array{scheme?: ?string, userInfo?: ?string, host?: ?string, port?: ?string, path?: string, query?: ?string, fragment?: ?string} $components
     */
    public function withComponents(#[\SensitiveParameter] array $components): self {
        return new self(...array_replace($this->all(), $components));
    }

    public function withHost(#[\SensitiveParameter] ?string $host): self {
        return $this->withComponents(['host' => $host]);
    }

    public function withPath(#[\SensitiveParameter] string $path): self {
        return $this->withComponents(['path' => $path]);
    }

    public function withSchemeAndHost(
        #[\SensitiveParameter] ?string $scheme,
        #[\SensitiveParameter] ?string $host,
    ): self {
        return $this->withComponents([
            'scheme' => $scheme,
            'host'   => $host,
        ]);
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
     * Compare selected components with a transient path comparison condition.
     * Neither tuple is changed or interpreted as a new URI.
     */
    public function equalsWith(
        #[\SensitiveParameter]
        self                    $other,
        TrailingSlashComparison $comparison,
        int                     $mask,
    ): bool {
        $left  = $this->select($mask);
        $right = $other->select($mask);

        if ($comparison === TrailingSlashComparison::Ignore && ($mask & HttpUriComponent::Path->value) !== 0) {
            $left['path']  = $this->pathWithoutTrailingSlashes();
            $right['path'] = $other->pathWithoutTrailingSlashes();
        }

        return $left === $right;
    }

    private function pathWithoutTrailingSlashes(): string {
        $path = rtrim($this->path, '/');

        // A nonempty slash-only path represents a rooted path, not an empty path.
        return $path === '' && $this->path !== '' ? '/' : $path;
    }

    /**
     * Render raw components with delimiters determined by presence.
     * Rendering alone does not validate syntax or preserve intended roles on reparse.
     */
    public function render(): string {
        return $this->renderReference($this->path, true);
    }

    /**
     * Render a completed tuple without changing its components.
     *
     * @param UriSlash|list<UriSlash> $with
     * @param UriSlash|list<UriSlash> $without
     */
    public function represent(
        #[\SensitiveParameter] UriSlash|array $with,
        #[\SensitiveParameter] UriSlash|array $without,
    ): string {
        $with    = self::slashOptions($with);
        $without = self::slashOptions($without);

        foreach ($with as $option) {
            if (in_array($option, $without, true)) {
                throw new InvalidArgumentException('Conflicting URI slash options.');
            }
        }

        $authority = $this->host !== null;
        $prefix    = $this->scheme !== null || !in_array(UriSlash::AuthorityPrefix, $without, true);
        $path      = $this->path;

        // All applicability decisions use the original tuple, not intermediate text.
        // A hostless empty reference or root is not an optional path delimiter.
        if ($authority && trim($path, '/') === '') {
            // For an empty or slash-only authority path, trailing removal governs
            // the optional path as a whole; leading removal cannot remove the boundary.
            if (in_array(UriSlash::Trailing, $without, true)) {
                $path = '';
            } elseif ($path === '' && (in_array(UriSlash::Leading, $with, true) || in_array(UriSlash::Trailing, $with, true))) {
                $path = '/';
            }
        } elseif ($path !== '' && $path !== '/') {
            if (!$authority) {
                if (in_array(UriSlash::Leading, $without, true)) {
                    $path = ltrim($path, '/');
                } elseif (in_array(UriSlash::Leading, $with, true) && !str_starts_with($path, '/')) {
                    $path = '/' . $path;
                }
            }

            if (in_array(UriSlash::Trailing, $without, true)) {
                $path = rtrim($path, '/');
            } elseif (in_array(UriSlash::Trailing, $with, true) && !str_ends_with($path, '/')) {
                $path .= '/';
            }
        }

        return $this->renderReference($path, $prefix);
    }

    /**
     * @param UriSlash|list<UriSlash> $options
     * @return list<UriSlash>
     */
    private static function slashOptions(#[\SensitiveParameter] UriSlash|array $options): array {
        if ($options instanceof UriSlash) {
            return [$options];
        }

        if (!array_is_list($options)) {
            throw new InvalidArgumentException('URI slash options must be a list.');
        }

        foreach ($options as $option) {
            if (!$option instanceof UriSlash) {
                throw new InvalidArgumentException('Invalid URI slash option.');
            }
        }

        return $options;
    }

    private function renderReference(
        #[\SensitiveParameter] string $path,
        bool   $authorityPrefix,
    ): string {
        $value = $this->scheme === null ? '' : $this->scheme . ':';

        if ($this->host !== null) {
            $value .= $authorityPrefix ? '//' : '';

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

        $value .= $path;

        if ($this->query !== null) {
            $value .= '?' . $this->query;
        }

        if ($this->fragment !== null) {
            $value .= '#' . $this->fragment;
        }

        return $value;
    }
}
