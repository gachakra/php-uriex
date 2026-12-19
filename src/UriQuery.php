<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
use Stringable;
use Uri\Rfc3986\Uri;

/**
 * An immutable raw RFC 3986 query, independent of its enclosing URI.
 */
final readonly class UriQuery implements Stringable {

    /**
     * Store the validated raw query text without an enclosing URI or interpretation cache.
     */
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

    /**
     * Construct a query from an ordered list of raw named-array fields.
     * Preserve duplicates and raw spelling; null omits the equals sign.
     * No percent encoding, scalar inference or form decoding is performed.
     *
     * Example:
     * UriQuery::fromPairs([
     *     ['key' => 'tag', 'value' => 'php'],
     *     ['key' => 'tag', 'value' => 'uri'],
     *     ['key' => 'flag', 'value' => null],
     * ])->value(); // 'tag=php&tag=uri&flag'
     *
     * @param list<array{key: string, value: ?string}> $pairs
     * @throws InvalidArgumentException If the fields are invalid or have no exact raw representation.
     */
    public static function fromPairs(#[\SensitiveParameter] array $pairs): self {
        if (!array_is_list($pairs)) {
            throw new InvalidArgumentException('URI query pairs must be a list.');
        }

        $fields = [];

        foreach ($pairs as $pair) {
            if (!is_array($pair) || count($pair) !== 2 || !is_string($pair['key'] ?? null)
                || !array_key_exists('value', $pair)
                || ($pair['value'] !== null && !is_string($pair['value']))) {
                throw new InvalidArgumentException('URI query pairs must contain a string key and a string or null value.');
            }

            $fields[] = self::rawField($pair['key'], $pair['value']);
        }

        return self::parse(self::joinFields($fields));
    }

    /**
     * Validate raw query grammar in an isolated native URI query context.
     * Require exact raw query preservation and no introduced fragment.
     *
     * @throws InvalidArgumentException If the raw query cannot be represented faithfully.
     */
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
     * // [
     * //     ['key' => 'flag',  'value' => null],
     * //     ['key' => 'empty', 'value' => ''],
     * // ]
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
     * Return all raw values whose raw key exactly matches the supplied key.
     * Preserve order, duplicate values and null for valueless fields.
     * Return an empty list when no field matches.
     *
     * Example:
     * UriQuery::parse('flag&flag=&flag=0')->values('flag'); // [null, '', '0']
     *
     * @return list<?string>
     */
    public function values(#[\SensitiveParameter] string $key): array {
        return self::valuesForKey($this->pairs(), $key);
    }

    /**
     * Return all percent-decoded values whose decoded key exactly matches
     * the supplied key. The supplied key is already decoded data.
     * Preserve order, duplicate values and null for valueless fields.
     *
     * Example:
     * UriQuery::parse('a=1&%61=%2F')->decodedValues('a'); // ['1', '/']
     *
     * @return list<?string>
     */
    public function decodedValues(#[\SensitiveParameter] string $key): array {
        return self::valuesForKey($this->decodedPairs(), $key);
    }

    /**
     * Select values by exact key equality in the supplied raw or decoded view.
     * Preserve occurrence order, duplicates and null for valueless fields.
     *
     * @param list<array{key: string, value: ?string}> $pairs
     * @return list<?string>
     */
    private static function valuesForKey(#[\SensitiveParameter] array $pairs, #[\SensitiveParameter] string $key): array {
        $values = [];

        foreach ($pairs as $pair) {
            if ($pair['key'] === $key) {
                $values[] = $pair['value'];
            }
        }

        return $values;
    }

    /**
     * Retain every field with a key matching any supplied selector.
     * Compare keys in the requested view; retain the original raw fields.
     * Preserve receiver order and all matching occurrences.
     *
     * Example:
     * UriQuery::parse('tag=php&page=2&tag=uri')->only(['tag'])->value(); // 'tag=php&tag=uri'
     *
     * @param array<array-key, string> $keys Key selectors; array indexes are ignored.
     * @throws InvalidArgumentException If a selector is not a string or the retained fields cannot be represented.
     */
    public function only(
        #[\SensitiveParameter] array $keys,
        QueryKeyMatching             $matching = QueryKeyMatching::Raw,
    ): self {
        return $this->select($keys, $matching, true);
    }

    /**
     * Omit every field with a key matching any supplied selector.
     * Compare keys in the requested view; retain the original raw fields.
     * Preserve receiver order and all remaining occurrences.
     *
     * Example:
     * UriQuery::parse('a=1&%61=2&b=3')->except(['a'], QueryKeyMatching::Decoded)->value(); // 'b=3'
     *
     * @param array<array-key, string> $keys Key selectors; array indexes are ignored.
     * @throws InvalidArgumentException If a selector is not a string or the retained fields cannot be represented.
     */
    public function except(
        #[\SensitiveParameter] array $keys,
        QueryKeyMatching             $matching = QueryKeyMatching::Raw,
    ): self {
        return $this->select($keys, $matching, false);
    }

    /**
     * Implement both retaining and excluding matches over ordered raw fields.
     * Compare raw or once-decoded keys as requested; reconstruct only the
     * original raw fields. Validate every selector before inspecting the query.
     *
     * @param array<array-key, string> $keys
     * @throws InvalidArgumentException If a selector is invalid or the result is unrepresentable.
     */
    private function select(#[\SensitiveParameter] array $keys, QueryKeyMatching $matching, bool $retainMatches): self {
        foreach ($keys as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Query key selectors must be strings.');
            }
        }

        $fields = [];

        foreach ($this->pairs() as $pair) {
            $key = match ($matching) {
                QueryKeyMatching::Raw     => $pair['key'],
                QueryKeyMatching::Decoded => rawurldecode($pair['key']),
            };

            if (in_array($key, $keys, true) === $retainMatches) {
                $fields[] = self::rawField($pair['key'], $pair['value']);
            }
        }

        return $this->withFields($fields);
    }

    /**
     * Append exactly one raw field without replacing earlier occurrences.
     * The key cannot contain literal ampersand or equals separators.
     * The value cannot contain a literal ampersand; null omits the equals sign.
     *
     * Example:
     * UriQuery::parse('tag=php&')->append('tag', 'uri')->value(); // 'tag=php&&tag=uri'
     *
     * @throws InvalidArgumentException If the field is invalid or cannot be represented.
     */
    public function append(#[\SensitiveParameter] string $key, #[\SensitiveParameter] ?string $value = null): self {
        $fields   = $this->isEmpty() ? [] : explode('&', $this->query);
        $fields[] = self::rawField($key, $value);

        return $this->withFields($fields);
    }

    /**
     * Append exactly one field of unencoded byte data.
     * Percent-encode the key and any present value once using rawurlencode().
     * Null omits the equals sign; an empty string retains it.
     *
     * Example:
     * UriQuery::parse('tag=php')->appendData('q', 'a&b+c')->value(); // 'tag=php&q=a%26b%2Bc'
     *
     * @throws InvalidArgumentException If the resulting field cannot be represented.
     */
    public function appendData(#[\SensitiveParameter] string $key, #[\SensitiveParameter] ?string $value = null): self {
        return $this->append(rawurlencode($key), $value === null ? null : rawurlencode($value));
    }

    /**
     * Render one raw field, adding an equals sign exactly when a value is present.
     * Reject literal separators that would change the requested field structure.
     * The caller is responsible for validating the completed query.
     *
     * @throws InvalidArgumentException If raw field data introduces a structural separator.
     */
    private static function rawField(#[\SensitiveParameter] string $key, #[\SensitiveParameter] ?string $value): string {
        if (str_contains($key, '&') || str_contains($key, '=') || ($value !== null && str_contains($value, '&'))) {
            throw new InvalidArgumentException('Raw query field contains a structural separator.');
        }

        return $key . ($value === null ? '' : '=' . $value);
    }

    /**
     * Reassemble an ordered list of raw fields and validate the resulting query.
     * Reject the singleton empty valueless field because its spelling would
     * represent zero fields. Reuse the receiver if the raw query is unchanged.
     *
     * @param list<string> $fields
     * @throws InvalidArgumentException If the field list has no valid raw representation.
     */
    private function withFields(#[\SensitiveParameter] array $fields): self {
        $raw = self::joinFields($fields);

        return $raw === $this->query ? $this : self::parse($raw);
    }

    /**
     * Join ordered raw fields without losing the singleton empty-field distinction.
     *
     * @param list<string> $fields
     * @throws InvalidArgumentException If a singleton empty valueless field is unrepresentable.
     */
    private static function joinFields(#[\SensitiveParameter] array $fields): string {
        if ($fields === ['']) {
            throw new InvalidArgumentException('A single empty valueless query field has no raw representation.');
        }

        return implode('&', $fields);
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
     * Return whether at least one raw key exactly matches the supplied key,
     * even when every matching field is valueless or empty.
     *
     * Example:
     * UriQuery::parse('flag')->hasKey('flag'); // true
     */
    public function hasKey(#[\SensitiveParameter] string $key): bool {
        return $this->values($key) !== [];
    }

    /**
     * Return whether at least one percent-decoded key exactly matches
     * the supplied, already decoded key.
     *
     * Example:
     * UriQuery::parse('ids%5B%5D=10')->hasDecodedKey('ids[]'); // true
     */
    public function hasDecodedKey(#[\SensitiveParameter] string $key): bool {
        return $this->decodedValues($key) !== [];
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
