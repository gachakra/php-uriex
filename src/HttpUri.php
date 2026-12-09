<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Notonza\PhpUriEx\Internal\RawComponents;
use Stringable;
use Uri\Rfc3986\Uri;

final readonly class HttpUri implements Stringable {

    private function __construct(
        #[\SensitiveParameter]
        private Uri     $uri,
        #[\SensitiveParameter]
        private ?string $rawPort,
    ) {}

    /**
     * Parse an HTTP(S) URL or a relative URI reference for use in an HTTP context.
     * URI arguments are redacted in this library's exception trace frames, not in caller-owned frames.
     *
     * Example:
     * HttpUri::parse('https://example.com/orders'); // HttpUri
     * HttpUri::parse('/orders'); // HttpUri
     * HttpUri::parse('ftp://example.com'); // throws InvalidArgumentException
     *
     * @throws InvalidArgumentException If the reference is malformed or unsupported.
     */
    public static function parse(#[\SensitiveParameter] string $value): self {
        // PHP 8.5.0 throws ValueError for a raw NUL byte before native parsing (GH-20366).
        // Reject it here so neither the native trace nor the original input escapes.
        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException('Invalid URI reference.');
        }

        $uri = Uri::parse($value);

        if ($uri === null) {
            throw new InvalidArgumentException('Invalid URI reference.');
        }

        $scheme = $uri->getScheme();
        $host   = $uri->getRawHost();

        if ($scheme !== null && !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only HTTP and HTTPS schemes are supported.');
        }

        if (($scheme !== null || str_starts_with($value, '//')) && ($host === null || $host === '')) {
            throw new InvalidArgumentException('An HTTP URL authority requires a non-empty host.');
        }

        $rawPort = self::extractRawPort($value);

        if (!self::portMatches($rawPort, $uri->getPort())) {
            throw new InvalidArgumentException('URI port representation mismatch.');
        }

        $result = new self($uri, $rawPort);

        if ($result->value() !== $value) {
            throw new InvalidArgumentException('URI component representation mismatch.');
        }

        return $result;
    }

    /**
     * Render the current raw URI components without normalization.
     *
     * Example:
     * HttpUri::parse('HTTPS://Example.COM:00443/orders?')->value();
     * // 'HTTPS://Example.COM:00443/orders?'
     */
    public function value(): string {
        return $this->rawComponents()->render();
    }

    /**
     * Return the raw scheme, or null if absent.
     *
     * Example:
     * HttpUri::parse('HTTPS://example.com')->scheme(); // 'HTTPS'
     * HttpUri::parse('/orders')->scheme(); // null
     */
    public function scheme(): ?string {
        return $this->uri->getRawScheme();
    }

    /**
     * Return the raw userinfo without its delimiter, or null if absent.
     *
     * The returned value may contain sensitive information.
     *
     * Example:
     * HttpUri::parse('https://user:password@example.com')->userInfo(); // 'user:password'
     * HttpUri::parse('https://@example.com')->userInfo(); // ''
     * HttpUri::parse('https://example.com')->userInfo(); // null
     */
    public function userInfo(): ?string {
        return $this->uri->getRawUserInfo();
    }

    /**
     * Return the raw host, or null if absent.
     *
     * Example:
     * HttpUri::parse('https://Example.COM:8443')->host(); // 'Example.COM'
     * HttpUri::parse('https://[2001:DB8::1]/')->host(); // '[2001:DB8::1]'
     * HttpUri::parse('/orders')->host(); // null
     */
    public function host(): ?string {
        return $this->uri->getRawHost();
    }

    /**
     * Return the raw port spelling, or null if absent.
     *
     * Example:
     * HttpUri::parse('https://example.com:00443')->rawPort(); // '00443'
     * HttpUri::parse('https://example.com:')->rawPort(); // ''
     * HttpUri::parse('https://example.com')->rawPort(); // null
     */
    public function rawPort(): ?string {
        return $this->rawPort;
    }

    /**
     * Return the explicit port as an integer, or null if absent or empty.
     * The original port spelling, including leading zeros, is preserved in value().
     *
     * Example:
     * HttpUri::parse('https://example.com:8443')->port(); // 8443
     * HttpUri::parse('https://example.com:00443')->port(); // 443
     * HttpUri::parse('https://example.com:0')->port(); // 0
     * HttpUri::parse('https://example.com:')->port(); // null
     * HttpUri::parse('https://example.com')->port(); // null
     */
    public function port(): ?int {
        return $this->uri->getPort();
    }

    /**
     * Return the explicit numeric port, or the default for an explicit HTTP(S) scheme.
     * An absent scheme does not imply a default port. An explicit zero is retained.
     * This is not a network-port range or destination validity check.
     *
     * Example:
     * HttpUri::parse('https://example.com:')->effectivePort(); // 443
     * HttpUri::parse('http://example.com:0')->effectivePort(); // 0
     * HttpUri::parse('//example.com')->effectivePort(); // null
     */
    public function effectivePort(): ?int {
        return $this->port() ?? match ($this->uri->getScheme()) {
            'http'  => 80,
            'https' => 443,
            default => null,
        };
    }

    /**
     * Return the raw path, including any trailing slash.
     *
     * Example:
     * HttpUri::parse('https://example.com/orders/')->path(); // '/orders/'
     * HttpUri::parse('/a//b/%7e')->path(); // '/a//b/%7e'
     * HttpUri::parse('https://example.com')->path(); // ''
     */
    public function path(): string {
        return $this->uri->getRawPath();
    }

    /**
     * Return the raw query without its delimiter, or null if absent.
     *
     * Example:
     * HttpUri::parse('/orders?page=2&page=3')->query(); // 'page=2&page=3'
     * HttpUri::parse('/orders?')->query(); // ''
     * HttpUri::parse('/orders')->query(); // null
     */
    public function query(): ?string {
        return $this->uri->getRawQuery();
    }

    /**
     * Return the raw fragment without its delimiter, or null if absent.
     *
     * Example:
     * HttpUri::parse('/orders#top')->fragment(); // 'top'
     * HttpUri::parse('/orders#')->fragment(); // ''
     * HttpUri::parse('/orders')->fragment(); // null
     */
    public function fragment(): ?string {
        return $this->uri->getRawFragment();
    }

    private function rawComponents(): RawComponents {
        return new RawComponents(
            $this->scheme(),
            $this->userInfo(),
            $this->host(),
            $this->rawPort(),
            $this->path(),
            $this->query(),
            $this->fragment(),
        );
    }

    // Extract only from a reference already accepted by the native parser.
    // Authority delimiters, userinfo and bracketed IP literals are handled separately.
    private static function extractRawPort(#[\SensitiveParameter] string $value): ?string {
        if (preg_match('~\A(?:[A-Za-z][A-Za-z0-9+.-]*:)?//([^/?#]*)~', $value, $authority) !== 1) {
            return null;
        }

        $hostPort = $authority[1];
        $at       = strrpos($hostPort, '@');

        if ($at !== false) {
            $hostPort = substr($hostPort, $at + 1);
        }

        if (preg_match('~\A(?:\[[^\]]*\]|[^:]*)(?::([0-9]*))?\z~', $hostPort, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new InvalidArgumentException('Invalid URI authority representation.');
        }

        return $parts[1] ?? null;
    }

    private static function portMatches(#[\SensitiveParameter] ?string $rawPort, #[\SensitiveParameter] ?int $numericPort): bool {
        if ($rawPort === null || $rawPort === '') {
            return $numericPort === null;
        }

        // Compare decimal spellings rather than casting potentially overflowing input.
        $digits = ltrim($rawPort, '0');

        return $numericPort !== null && ($digits === '' ? '0' : $digits) === (string) $numericPort;
    }

    /**
     * Return whether an HTTP(S) scheme is explicitly present.
     *
     * Example:
     * HttpUri::parse('https://example.com')->isAbsolute(); // true
     * HttpUri::parse('//example.com')->isAbsolute(); // false
     * HttpUri::parse('/orders')->isAbsolute(); // false
     */
    public function isAbsolute(): bool {
        return $this->scheme() !== null;
    }

    /**
     * Return the current raw URI reference as a string.
     *
     * Example:
     * (string) HttpUri::parse('https://example.com/orders?'); // 'https://example.com/orders?'
     */
    public function __toString(): string {
        return $this->value();
    }

    /**
     * Serialize only the current raw reference, not the native URI object.
     * The serialized value may contain sensitive information and is not redacted.
     *
     * Example:
     * $uri = HttpUri::parse('https://[2001:DB8::1]/');
     * $uri->__serialize(); // ['raw' => 'https://[2001:DB8::1]/']
     *
     * @return array{raw: string}
     */
    public function __serialize(): array {
        return ['raw' => $this->value()];
    }

    /**
     * Reconstruct the parsed URI through the same validation as parse().
     * Redaction applies to this method's arguments, not to PHP's unserialize() caller frame.
     *
     * Example:
     * $uri = HttpUri::parse('https://[2001:DB8::1]/');
     * $restored = unserialize(serialize($uri));
     * $restored->host(); // '[2001:DB8::1]'
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the serialized reference is invalid.
     */
    public function __unserialize(#[\SensitiveParameter] array $data): void {
        if (!is_string($data['raw'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized HTTP URL.');
        }

        $uri = self::parse($data['raw']);

        $this->uri     = $uri->uri;
        $this->rawPort = $uri->rawPort;
    }
}
