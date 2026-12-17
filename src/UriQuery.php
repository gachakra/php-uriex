<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Stringable;
use Uri\Rfc3986\Uri;

/**
 * An immutable raw RFC 3986 query, independent of its enclosing URI.
 */
final readonly class UriQuery implements Stringable {

    private function __construct(
        #[\SensitiveParameter] private string $query,
    ) {}

    /**
     * Parse raw query component text without a leading delimiter.
     * A literal question mark is valid query data.
     *
     * Example:
     * UriQuery::parse('tag=php&flag')->value(); // 'tag=php&flag'
     *
     * @throws InvalidArgumentException If the raw query is invalid.
     */
    public static function parse(#[\SensitiveParameter] string $query): self {
        self::validate($query);

        return new self($query);
    }

    private static function validate(#[\SensitiveParameter] string $query): void {
        if (str_contains($query, "\0")) {
            throw new InvalidArgumentException('Invalid URI query.');
        }

        $uri = Uri::parse('https://example.invalid/?' . $query);

        if ($uri === null || $uri->getRawQuery() !== $query || $uri->getRawFragment() !== null) {
            throw new InvalidArgumentException('Invalid URI query.');
        }
    }

    /**
     * Return the exact raw query without its delimiter.
     *
     * Example:
     * UriQuery::parse('q=%2f')->value(); // 'q=%2f'
     */
    public function value(): string {
        return $this->query;
    }

    /**
     * Interpret the query as ordered ampersand-separated fields.
     * Split each field at its first equals sign. Preserve duplicate keys,
     * empty fields and raw spelling. A missing equals sign yields null.
     * An empty query has no pairs.
     *
     * Example:
     * UriQuery::parse('flag&empty=')->pairs();
     * // [['key' => 'flag', 'value' => null], ['key' => 'empty', 'value' => '']]
     *
     * @return list<array{key: string, value: ?string}>
     */
    public function pairs(): array {
        if ($this->isEmpty()) {
            return [];
        }

        $pairs = [];

        foreach (explode('&', $this->query) as $field) {
            $parts   = explode('=', $field, 2);
            $pairs[] = ['key' => $parts[0], 'value' => $parts[1] ?? null];
        }

        return $pairs;
    }

    /**
     * Percent-decode each key and present value independently.
     * Preserve literal plus signs and allow arbitrary decoded bytes.
     * Do not reinterpret decoded delimiters as structural separators.
     *
     * Example:
     * UriQuery::parse('q=a%2Fb+c')->decodedPairs(); // [['key' => 'q', 'value' => 'a/b+c']]
     *
     * @return list<array{key: string, value: ?string}>
     */
    public function decodedPairs(): array {
        return array_map(
            static fn(array $pair): array => [
                'key'   => rawurldecode($pair['key']),
                'value' => $pair['value'] === null ? null : rawurldecode($pair['value']),
            ],
            $this->pairs(),
        );
    }

    /**
     * Return whether the raw query has no characters.
     *
     * Example:
     * UriQuery::parse('')->isEmpty(); // true
     */
    public function isEmpty(): bool {
        return $this->query === '';
    }

    /**
     * Compare exact raw query values without decoding or normalization.
     *
     * Example:
     * UriQuery::parse('flag')->equals(UriQuery::parse('flag=')); // false
     */
    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->query === $other->query;
    }

    /**
     * Return the exact raw query as a string.
     *
     * Example:
     * (string) UriQuery::parse('q=php'); // 'q=php'
     */
    public function __toString(): string {
        return $this->value();
    }

    /**
     * Serialize the raw value as versioned scalar data. It is not redacted.
     *
     * Example:
     * UriQuery::parse('flag')->__serialize(); // ['version' => 1, 'raw' => 'flag']
     *
     * @return array{version: int, raw: string}
     */
    public function __serialize(): array {
        return ['version' => 1, 'raw' => $this->query];
    }

    /**
     * Restore a validated raw query without conversions.
     *
     * Example:
     * unserialize(serialize(UriQuery::parse('flag=')))->value(); // 'flag='
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the serialized state is invalid.
     */
    public function __unserialize(#[\SensitiveParameter] array $data): void {
        if (count($data) !== 2 || ($data['version'] ?? null) !== 1 || !is_string($data['raw'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized URI query.');
        }

        self::validate($data['raw']);
        $this->query = $data['raw'];
    }
}
