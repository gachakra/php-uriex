<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Stringable;
use Uri\Rfc3986\Uri;

/**
 * An immutable raw RFC 3986 path, independent of its enclosing URI.
 */
final readonly class UriPath implements Stringable {

    private function __construct(
        #[\SensitiveParameter] private string $path,
    ) {}

    /**
     * Parse a raw path without normalizing or interpreting it as a URI reference.
     *
     * Example:
     * UriPath::parse('//orders/%2f')->value(); // '//orders/%2f'
     *
     * @throws InvalidArgumentException If the raw path is invalid.
     */
    public static function parse(#[\SensitiveParameter] string $path): self {
        self::validate($path);

        return new self($path);
    }

    private static function validate(#[\SensitiveParameter] string $path): void {
        // Avoid the native NUL-byte ValueError on PHP 8.5.0.
        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('Invalid URI path.');
        }

        // A temporary authority and, if necessary, a leading slash isolate the
        // path grammar from reference-level authority and scheme interpretation.
        $candidate = $path === '' || str_starts_with($path, '/') ? $path : '/' . $path;
        $uri       = Uri::parse('https://example.invalid' . $candidate);

        if ($uri === null || $uri->getRawPath() !== $candidate
            || $uri->getRawQuery() !== null || $uri->getRawFragment() !== null) {
            throw new InvalidArgumentException('Invalid URI path.');
        }
    }

    /**
     * Return the exact raw path.
     *
     * Example:
     * UriPath::parse('/a/%2f/')->value(); // '/a/%2f/'
     */
    public function value(): string {
        return $this->path;
    }

    /**
     * Return raw segments, preserving empty segments and percent spelling.
     * Exclude the single leading slash that indicates rooted form.
     * An empty path has no segments; the root path has one empty segment.
     *
     * Example:
     * UriPath::parse('/a//b/')->segments(); // ['a', '', 'b', '']
     *
     * @return list<string>
     */
    public function segments(): array {
        if ($this->isEmpty()) {
            return [];
        }

        return explode('/', $this->hasLeadingSlash() ? substr($this->path, 1) : $this->path);
    }

    /**
     * Decode each raw segment separately, without changing segment boundaries.
     * Literal plus signs are preserved; decoded strings may contain arbitrary bytes.
     *
     * Example:
     * UriPath::parse('/a%2Fb/c+d')->decodedSegments(); // ['a/b', 'c+d']
     *
     * @return list<string>
     */
    public function decodedSegments(): array {
        return array_map(rawurldecode(...), $this->segments());
    }

    /**
     * Return whether the path has no characters.
     *
     * Example:
     * UriPath::parse('')->isEmpty(); // true
     */
    public function isEmpty(): bool {
        return $this->path === '';
    }

    /**
     * Return whether the path is exactly one slash.
     *
     * Example:
     * UriPath::parse('/')->isRoot(); // true
     * UriPath::parse('//')->isRoot(); // false
     */
    public function isRoot(): bool {
        return $this->path === '/';
    }

    /**
     * Return whether the path is rooted, including the root itself.
     * This is a path-form predicate, not URI scheme presence.
     *
     * Example:
     * UriPath::parse('/orders')->isAbsolute(); // true
     */
    public function isAbsolute(): bool {
        return $this->hasLeadingSlash();
    }

    /**
     * Return whether the path is nonempty and rootless.
     * The empty path is neither absolute nor relative in this classification.
     *
     * Example:
     * UriPath::parse('../orders')->isRelative(); // true
     * UriPath::parse('')->isRelative(); // false
     */
    public function isRelative(): bool {
        return !$this->isEmpty() && !$this->isAbsolute();
    }

    /**
     * Return whether the path starts with a literal slash.
     *
     * Example:
     * UriPath::parse('/')->hasLeadingSlash(); // true
     */
    public function hasLeadingSlash(): bool {
        return str_starts_with($this->path, '/');
    }

    /**
     * Return whether the path ends with a literal slash.
     *
     * Example:
     * UriPath::parse('/orders/')->hasTrailingSlash(); // true
     */
    public function hasTrailingSlash(): bool {
        return str_ends_with($this->path, '/');
    }

    /**
     * Compare exact raw path values, without normalization or decoding.
     *
     * Example:
     * UriPath::parse('/%7e')->equals(UriPath::parse('/~')); // false
     */
    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->path === $other->path;
    }

    /**
     * Return the exact raw path as a string.
     *
     * Example:
     * (string) UriPath::parse('/orders/'); // '/orders/'
     */
    public function __toString(): string {
        return $this->value();
    }

    /**
     * Serialize the raw value as versioned scalar data. It is not redacted.
     *
     * Example:
     * UriPath::parse('/orders')->__serialize(); // ['version' => 1, 'raw' => '/orders']
     *
     * @return array{version: int, raw: string}
     */
    public function __serialize(): array {
        return ['version' => 1, 'raw' => $this->path];
    }

    /**
     * Restore a validated raw path without conversions.
     *
     * Example:
     * unserialize(serialize(UriPath::parse('/orders/')))->value(); // '/orders/'
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the serialized state is invalid.
     */
    public function __unserialize(#[\SensitiveParameter] array $data): void {
        if (count($data) !== 2 || ($data['version'] ?? null) !== 1 || !is_string($data['raw'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized URI path.');
        }

        self::validate($data['raw']);
        $this->path = $data['raw'];
    }
}
