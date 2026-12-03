<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Stringable;
use Uri\Rfc3986\Uri;

final readonly class HttpUrl implements Stringable {

    private function __construct(
        private string $raw,
        private Uri $uri,
    ) {}

    /**
     * Parse an HTTP(S) URL or a relative URI reference for use in an HTTP context.
     *
     * @throws InvalidArgumentException If the reference is malformed or unsupported.
     */
    public static function parse(string $value): self {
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

        return new self($value, $uri);
    }

    /**
     * Return the original URI reference without normalization.
     */
    public function value(): string {
        return $this->raw;
    }

    public function __toString(): string {
        return $this->value();
    }

    /**
     * Serialize only the original reference; the parsed URI is derived state.
     *
     * @return array{raw: string}
     */
    public function __serialize(): array {
        return ['raw' => $this->raw];
    }

    /**
     * Reconstruct the parsed URI through the same validation as parse().
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the serialized reference is invalid.
     */
    public function __unserialize(array $data): void {
        if (!is_string($data['raw'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized HTTP URL.');
        }

        $url = self::parse($data['raw']);

        $this->raw = $url->raw;
        $this->uri = $url->uri;
    }

    /**
     * Return whether an HTTP(S) scheme is explicitly present.
     */
    public function isAbsolute(): bool {
        return $this->scheme() !== null;
    }

    /**
     * Return the raw scheme, or null if absent.
     */
    public function scheme(): ?string {
        return $this->uri->getRawScheme();
    }

    /**
     * Return the raw userinfo without its delimiter, or null if absent.
     *
     * The returned value may contain sensitive information.
     */
    public function userInfo(): ?string {
        return $this->uri->getRawUserInfo();
    }

    /**
     * Return the raw host, or null if absent.
     */
    public function host(): ?string {
        return $this->uri->getRawHost();
    }

    /**
     * Return the explicit port as an integer, or null if absent or empty.
     * The original port spelling, including leading zeros, is preserved in value().
     */
    public function port(): ?int {
        return $this->uri->getPort();
    }

    /**
     * Return the raw path, including any trailing slash.
     */
    public function path(): string {
        return $this->uri->getRawPath();
    }

    /**
     * Return the raw query without its delimiter, or null if absent.
     */
    public function query(): ?string {
        return $this->uri->getRawQuery();
    }

    /**
     * Return the raw fragment without its delimiter, or null if absent.
     */
    public function fragment(): ?string {
        return $this->uri->getRawFragment();
    }
}
