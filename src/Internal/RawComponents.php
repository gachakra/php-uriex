<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;
use Notonza\PhpUriEx\Option\UriSlash;
use Uri\Rfc3986\Uri;

/**
 * Immutable raw component tuple used by HttpUri inspection, replacement and construction.
 * Retains optional-field presence and explicit port spelling without interpreting policies.
 * A tuple is not a completed or independently validated URI.
 *
 * @internal
 */
final readonly class RawComponents {

    /**
     * Store raw component candidates without syntax or cross-component validation.
     * Null denotes absence for optional fields; the path is always a string.
     * An empty optional string denotes a present field, not absence.
     */
    public function __construct(
        #[\SensitiveParameter] public ?string $scheme,
        #[\SensitiveParameter] public ?string $userInfo,
        #[\SensitiveParameter] public ?string $host,
        #[\SensitiveParameter] public ?string $port,
        #[\SensitiveParameter] public string  $path,
        #[\SensitiveParameter] public ?string $query,
        #[\SensitiveParameter] public ?string $fragment,
    ) {}

    /**
     * Capture raw fields from a native RFC 3986 URI and its separately extracted port.
     * The caller must supply the corresponding raw port spelling and ensure fidelity;
     * the native numeric port alone cannot distinguish leading zeros or an empty field.
     *
     * Example:
     * $uri = Uri::parse('https://example.com:00443/orders?');
     * RawComponents::fromNative($uri, '00443')->port; // '00443'
     */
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

    /**
     * Return every raw field in component declaration order, including absent fields.
     *
     * Example:
     * $raw = new RawComponents('https', null, 'example.com', '00443', '', '', null);
     * $raw->all();
     * // [
     * //     'scheme'   => 'https',
     * //     'userInfo' => null,
     * //     'host'     => 'example.com',
     * //     'port'     => '00443',
     * //     'path'     => '',
     * //     'query'    => '',
     * //     'fragment' => null,
     * // ]
     *
     * @return array{scheme: ?string, userInfo: ?string, host: ?string, port: ?string, path: string, query: ?string, fragment: ?string}
     */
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

    /**
     * Return one raw component by its enum case, preserving null and empty strings.
     * Path always returns a string; Port returns the raw spelling, not a number.
     */
    public function component(HttpUriComponent $component): ?string {
        return $this->all()[lcfirst($component->name)];
    }

    /**
     * Select raw values by a component mask, keeping presence and declaration order.
     * Selected absent fields remain null; unselected keys are omitted.
     * The caller is responsible for validating the mask.
     *
     * Example:
     * $raw = new RawComponents('https', null, 'example.com', '00443', '/orders', null, null);
     * $raw->select(HttpUriComponent::ORIGIN);
     * // [
     * //     'scheme' => 'https',
     * //     'host'   => 'example.com',
     * //     'port'   => '00443',
     * // ]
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
     * Explicitly empty optional values and '0' remain present. The caller validates the mask.
     *
     * Example:
     * $raw = new RawComponents(null, null, null, null, '', '', null);
     * $raw->selectPresent(HttpUriComponent::ALL); // ['query' => '']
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

    /**
     * Produce a tuple containing only the selected components.
     * Set unselected optional fields to null and an unselected path to an empty string.
     * The caller validates the mask and the resulting URI roles.
     *
     * Example:
     * $raw = new RawComponents('https', null, 'example.com', null, '/orders', 'page=2', 'top');
     * $raw->project(HttpUriComponent::Path->value | HttpUriComponent::Query->value)
     *     ->render(); // '/orders?page=2'
     */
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
     * Example:
     * $raw = new RawComponents(null, null, null, null, '/orders', 'page=2', null);
     * $raw->withComponents(['query' => null])->render(); // '/orders'
     * $raw->withComponents(['query' => ''])->render();   // '/orders?'
     * $raw->render(); // '/orders?page=2'
     *
     * @param array{scheme?: ?string, userInfo?: ?string, host?: ?string, port?: ?string, path?: string, query?: ?string, fragment?: ?string} $components
     */
    public function withComponents(#[\SensitiveParameter] array $components): self {
        return new self(...array_replace($this->all(), $components));
    }

    /**
     * Replace only the raw host, retaining other fields even if they now conflict.
     * Validation of the resulting authority is the caller's responsibility.
     */
    public function withHost(#[\SensitiveParameter] ?string $host): self {
        return $this->withComponents(['host' => $host]);
    }

    /**
     * Replace only the raw path, without rooting, normalization or validation.
     */
    public function withPath(#[\SensitiveParameter] string $path): self {
        return $this->withComponents(['path' => $path]);
    }

    /**
     * Replace the scheme and host together without changing other fields.
     * Used by the maintained case policy; the result is not independently validated.
     */
    public function withSchemeAndHost(
        #[\SensitiveParameter] ?string $scheme,
        #[\SensitiveParameter] ?string $host,
    ): self {
        return $this->withComponents([
            'scheme' => $scheme,
            'host'   => $host,
        ]);
    }

    /**
     * Compare all seven raw fields using strict scalar equality.
     * Presence, spelling and raw port representation participate in the comparison.
     */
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
     * The caller selects a validated component mask; Ignore affects only a selected path.
     *
     * Example:
     * $left  = new RawComponents(null, null, null, null, '/orders/', 'page=1', null);
     * $right = new RawComponents(null, null, null, null, '/orders', 'page=2', null);
     *
     * $left->equalsWith(
     *     $right,
     *     TrailingSlashComparison::Ignore,
     *     HttpUriComponent::Path->value,
     * ); // true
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

    /**
     * Remove literal trailing slashes for comparison, not representation.
     * A nonempty slash-only path compares as root; an empty path remains empty.
     */
    private function pathWithoutTrailingSlashes(): string {
        $path = rtrim($this->path, '/');

        // A nonempty slash-only path represents a rooted path, not an empty path.
        return $path === '' && $this->path !== '' ? '/' : $path;
    }

    /**
     * Render raw components with delimiters determined by presence.
     * Rendering alone does not validate syntax or preserve intended roles on reparse.
     *
     * Example:
     * $raw = new RawComponents('https', null, 'example.com', '00443', '/orders', '', null);
     * $raw->render(); // 'https://example.com:00443/orders?'
     *
     * @throws InvalidArgumentException If userinfo or port is present without a host.
     */
    public function render(): string {
        return $this->renderReference($this->path, true);
    }

    /**
     * Render a completed tuple without changing its components.
     * Apply only structurally applicable transient slash options. The result is
     * a string representation, not necessarily a valid or equivalent URI.
     *
     * Example:
     * $raw = new RawComponents(null, null, 'example.com', null, '/orders/', null, null);
     * $raw->represent([], [UriSlash::AuthorityPrefix, UriSlash::Trailing]);
     * // 'example.com/orders'
     *
     * @param UriSlash|list<UriSlash> $with
     * @param UriSlash|list<UriSlash> $without
     * @throws InvalidArgumentException If options conflict or are invalid, or authority fields lack a host.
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
     * Normalize a single slash case or a list into a validated list of cases.
     * Reject non-list arrays and non-UriSlash elements.
     *
     * @param UriSlash|list<UriSlash> $options
     * @return list<UriSlash>
     * @throws InvalidArgumentException If options are invalid.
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

    /**
     * Assemble reference text from the supplied path representation and prefix choice.
     * Preserve optional-field delimiters according to null versus empty presence.
     * Reject userinfo or port without a host; do not otherwise validate URI syntax.
     *
     * @throws InvalidArgumentException If userinfo or port is present without a host.
     */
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
