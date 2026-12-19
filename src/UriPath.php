<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Stringable;
use Uri\Rfc3986\Uri;

/**
 * An immutable raw RFC 3986 path, independent of its enclosing URI.
 */
final readonly class UriPath implements Stringable {

    /**
     * Store a validated raw path without retaining a construction-time slash choice.
     */
    private function __construct(
        #[\SensitiveParameter] private string $path,
    ) {}

    /**
     * Parse raw path component text, preserving its spelling by default.
     * Optionally collapse repeated literal slashes before validating the result.
     * The slash choice is construction-only and is not retained on the value.
     * Do not decode escapes, remove dots or interpret the path as a URI reference.
     *
     * Example:
     * UriPath::parse('//orders/%2f')->value(); // '//orders/%2f'
     * UriPath::parse('//orders/%2f', RepeatedPathSlashes::Collapse)->value(); // '/orders/%2f'
     *
     * @throws InvalidArgumentException If the raw path is invalid or slash collapse fails.
     */
    public static function parse(
        #[\SensitiveParameter]
        string              $path,
        RepeatedPathSlashes $slashes = RepeatedPathSlashes::Preserve,
    ): self {
        if ($slashes === RepeatedPathSlashes::Collapse) {
            // Intentionally collapse before validation (ADR 0020).
            // Collapsing literal slash runs preserves raw path syntax validity,
            // so validating both before and after collapse is redundant.
            $path = preg_replace('~/{2,}~', '/', $path)
                ?? throw new InvalidArgumentException('Unable to collapse URI path slashes.');
        }

        self::validate($path);

        return new self($path);
    }

    /**
     * Construct a path from an ordered list of raw segments and its rootedness.
     * Preserve empty segments, percent spelling and dots. No encoding or joining
     * normalization is performed. The absolute flag denotes a literal leading slash.
     *
     * Example:
     * UriPath::fromSegments(['api', 'a%2Fb', ''], absolute: true)->value(); // '/api/a%2Fb/'
     * UriPath::fromSegments([''], absolute: true)->value(); // '/'
     *
     * @param list<string> $segments
     * @throws InvalidArgumentException If the segments or requested form have no exact raw representation.
     */
    public static function fromSegments(#[\SensitiveParameter] array $segments, bool $absolute = false): self {
        if (!array_is_list($segments)) {
            throw new InvalidArgumentException('URI path segments must be a list.');
        }

        foreach ($segments as $segment) {
            if (!is_string($segment) || str_contains($segment, '/')) {
                throw new InvalidArgumentException('URI path segments must be raw strings without literal slashes.');
            }
        }

        if (($absolute && $segments === []) || (!$absolute && ($segments[0] ?? null) === '')) {
            throw new InvalidArgumentException('URI path segment list has no exact representation in the requested form.');
        }

        return self::parse(($absolute ? '/' : '') . implode('/', $segments));
    }

    /**
     * Validate raw path grammar in an isolated native URI authority context.
     * Temporarily root nonempty rootless input for validation only; ensure the
     * candidate remains a path, without introducing query or fragment fields.
     *
     * @throws InvalidArgumentException If the raw path cannot be represented faithfully.
     */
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
     * Join a raw path after this path. Empty operands are identities.
     * Share one slash when both operands supply a junction slash; insert one
     * when neither does. Preserve all other raw characters.
     * A nonempty receiver retains its path form; a rooted suffix does not
     * replace or root a rootless receiver. An empty receiver adopts the suffix.
     *
     * Example:
     * UriPath::parse('/shop/')->append('items/detail')->value(); // '/shop/items/detail'
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function append(#[\SensitiveParameter] string|self $path): self {
        $suffix = is_string($path) ? self::parse($path) : $path;

        return self::parse(self::join($this->path, $suffix->path));
    }

    /**
     * Join a raw path before this path. Empty operands are identities.
     * Preserve rooted receiver form even with a rootless prefix. A rooted prefix
     * can root a rootless receiver; an empty receiver adopts the prefix.
     * Share or insert a single junction slash, as in append().
     * This transforms the receiver, not an interchangeable ordered binary join.
     *
     * Example:
     * UriPath::parse('/shop/items')->prepend('api')->value(); // '/api/shop/items'
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function prepend(#[\SensitiveParameter] string|self $path): self {
        $prefix = is_string($path) ? self::parse($path) : $path;

        $joined = self::join($prefix->path, $this->path);

        if ($this->isAbsolute() && !$prefix->isAbsolute() && !str_starts_with($joined, '/')) {
            $joined = '/' . $joined;
        }

        return self::parse($joined);
    }

    /**
     * Append one nonempty segment of unencoded byte data.
     * Encode the data once using rawurlencode(); do not interpret slashes
     * or percent signs as existing URI syntax.
     *
     * Example:
     * UriPath::parse('/products')->appendSegment('a/b')->value(); // '/products/a%2Fb'
     *
     * @throws InvalidArgumentException If the segment is empty.
     */
    public function appendSegment(#[\SensitiveParameter] string $segment): self {
        return $this->append(self::encodeSegment($segment));
    }

    /**
     * Prepend one nonempty segment of unencoded byte data.
     * Apply the same encoding and joining contracts as appendSegment() and prepend().
     *
     * Example:
     * UriPath::parse('/items')->prependSegment('my shop')->value(); // '/my%20shop/items'
     *
     * @throws InvalidArgumentException If the segment is empty.
     */
    public function prependSegment(#[\SensitiveParameter] string $segment): self {
        return $this->prepend(self::encodeSegment($segment));
    }

    /**
     * Encode nonempty unencoded byte data once as a single raw segment.
     * Reject empty data rather than treating it as an identity path operand.
     *
     * @throws InvalidArgumentException If the segment is empty.
     */
    private static function encodeSegment(#[\SensitiveParameter] string $segment): string {
        if ($segment === '') {
            throw new InvalidArgumentException('Segment data must be nonempty.');
        }

        return rawurlencode($segment);
    }

    /**
     * Join two raw path fragments by sharing or inserting one junction slash.
     * Treat empty operands as identities; preserve all other spelling and slashes.
     * Receiver-oriented form handling belongs to append() or prepend().
     */
    private static function join(
        #[\SensitiveParameter] string $left,
        #[\SensitiveParameter] string $right,
    ): string {
        if ($left === '' || $right === '') {
            return $left . $right;
        }

        $leftSlash  = str_ends_with($left, '/');
        $rightSlash = str_starts_with($right, '/');

        if ($leftSlash && $rightSlash) {
            return $left . substr($right, 1);
        }

        return $left . ($leftSlash || $rightSlash ? '' : '/') . $right;
    }

    /**
     * Ensure rooted form, including converting an empty path to root.
     * Preserve existing leading slash runs and literal dot segments.
     *
     * Example:
     * UriPath::parse('../orders')->toAbsolute()->value(); // '/../orders'
     * UriPath::parse('')->toAbsolute()->value(); // '/'
     */
    public function toAbsolute(): self {
        return $this->hasLeadingSlash() ? $this : self::parse('/' . $this->path);
    }

    /**
     * Remove the entire leading literal slash run.
     * Slash-only paths become empty; the result is not a resolved reference.
     *
     * Example:
     * UriPath::parse('//orders/')->toRelative()->value(); // 'orders/'
     * UriPath::parse('/')->toRelative()->value(); // ''
     */
    public function toRelative(): self {
        return $this->hasLeadingSlash() ? self::parse(ltrim($this->path, '/')) : $this;
    }

    /**
     * Ensure a trailing literal slash without collapsing existing slashes.
     * The empty path becomes root.
     *
     * Example:
     * UriPath::parse('orders')->withTrailingSlash()->value(); // 'orders/'
     */
    public function withTrailingSlash(): self {
        return $this->hasTrailingSlash() ? $this : self::parse($this->path . '/');
    }

    /**
     * Remove trailing literal slashes, preserving root for slash-only paths.
     * An empty path stays empty. Use toRelative() to remove a slash-only root.
     *
     * Example:
     * UriPath::parse('/orders///')->withoutTrailingSlash()->value(); // '/orders'
     * UriPath::parse('///')->withoutTrailingSlash()->value(); // '/'
     */
    public function withoutTrailingSlash(): self {
        $path = rtrim($this->path, '/');

        $path = $path === '' && $this->isAbsolute() ? '/' : $path;

        return $path === $this->path ? $this : self::parse($path);
    }

    /**
     * Replace each repeated literal slash run with one slash.
     * Do not decode escapes or remove dot segments.
     *
     * Example:
     * UriPath::parse('//a///b/%2f//')->collapseSlashes()->value(); // '/a/b/%2f/'
     */
    public function collapseSlashes(): self {
        return str_contains($this->path, '//')
            ? self::parse($this->path, RepeatedPathSlashes::Collapse)
            : $this;
    }

    /**
     * Remove complete literal dot segments from a rooted path using RFC 3986
     * section 5.2.4 semantics. Keep empty segments unless consumed by dot removal.
     * Empty paths are unchanged; rootless paths require an explicit form decision.
     *
     * Example:
     * UriPath::parse('/a//../b')->removeDotSegments()->value(); // '/a/b'
     * UriPath::parse('../orders')->toAbsolute()->removeDotSegments()->value(); // '/orders'
     *
     * @throws InvalidArgumentException If the path is nonempty and rootless.
     */
    public function removeDotSegments(): self {
        if ($this->isEmpty()) {
            return $this;
        }

        if (!$this->isAbsolute()) {
            throw new InvalidArgumentException('Dot segment removal requires a rooted URI path.');
        }

        $segments = $this->segments();
        $last     = count($segments) - 1;
        $output   = [];

        foreach ($segments as $index => $segment) {
            if ($segment === '.' || $segment === '..') {
                if ($segment === '..') {
                    array_pop($output);
                }

                if ($index === $last) {
                    $output[] = '';
                }
            } else {
                $output[] = $segment;
            }
        }

        $path = '/' . implode('/', $output);

        return $path === $this->path ? $this : self::parse($path);
    }

    /**
     * Return the immediate lexical parent, without interpreting dot segments.
     * Remove the final literal slash and segment, retaining root when needed.
     * Empty, root and single-segment rootless paths have no parent.
     *
     * Example:
     * UriPath::parse('/orders/items')->parent()?->value(); // '/orders'
     * UriPath::parse('/orders/')->parent()?->value(); // '/orders'
     * UriPath::parse('/')->parent(); // null
     */
    public function parent(): ?self {
        $path = $this->parentPath();

        return $path === null ? null : self::parse($path);
    }

    /**
     * Compute the raw lexical parent without creating another UriPath.
     * Return null when no parent exists; retain root at the first slash boundary.
     */
    private function parentPath(): ?string {
        if ($this->isEmpty() || $this->isRoot()) {
            return null;
        }

        $boundary = strrpos($this->path, '/');

        return match ($boundary) {
            false   => null,
            0       => '/',
            default => substr($this->path, 0, $boundary),
        };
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
     * Return whether this path is the immediate lexical parent of another.
     * Raw string operands are validated as standalone paths.
     *
     * Example:
     * UriPath::parse('/orders')->isParentOf('/orders/items'); // true
     * UriPath::parse('/orders')->isParentOf('/orders-old'); // false
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function isParentOf(#[\SensitiveParameter] string|self $path): bool {
        $other = is_string($path) ? self::parse($path) : $path;

        return $this->path === $other->parentPath();
    }

    /**
     * Return whether this path is an immediate lexical child of another.
     *
     * Example:
     * UriPath::parse('/orders/items')->isChildOf('/orders'); // true
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function isChildOf(#[\SensitiveParameter] string|self $path): bool {
        $other = is_string($path) ? self::parse($path) : $path;

        return $other->isParentOf($this);
    }

    /**
     * Return whether this path is a strict lexical ancestor of another.
     * Root is an ancestor of every other rooted path; empty has no relations.
     * Otherwise require an exact raw prefix followed by a literal slash.
     * Preserve trailing and repeated slashes, dots and percent spelling.
     *
     * Example:
     * UriPath::parse('/orders')->isAncestorOf('/orders/items/1'); // true
     * UriPath::parse('/orders/')->isAncestorOf('/orders/items'); // false
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function isAncestorOf(#[\SensitiveParameter] string|self $path): bool {
        $other = is_string($path) ? self::parse($path) : $path;

        if ($this->isEmpty()) {
            return false;
        }

        if ($this->isRoot()) {
            return $other->isAbsolute() && !$other->isRoot();
        }

        return str_starts_with($other->path, $this->path . '/');
    }

    /**
     * Return whether this path is a strict lexical descendant of another.
     *
     * Example:
     * UriPath::parse('/orders/items/1')->isDescendantOf('/orders'); // true
     *
     * @throws InvalidArgumentException If the supplied raw path is invalid.
     */
    public function isDescendantOf(#[\SensitiveParameter] string|self $path): bool {
        $other = is_string($path) ? self::parse($path) : $path;

        return $other->isAncestorOf($this);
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
