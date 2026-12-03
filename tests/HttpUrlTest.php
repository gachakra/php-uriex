<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUrlTest extends TestCase {

    public function testAbsoluteUrlPreservesOriginalComponents(): void {
        $value = 'HTTPS://Example.COM:443/a//b/../%7e/?x=1&x=2#Part';
        $url   = HttpUrl::parse($value);

        self::assertSame($value, $url->value());
        self::assertSame($value, (string) $url);
        self::assertTrue($url->isAbsolute());
        self::assertSame('HTTPS', $url->scheme());
        self::assertSame('Example.COM', $url->host());
        self::assertSame(443, $url->port());
        self::assertSame('/a//b/../%7e/', $url->path());
        self::assertSame('x=1&x=2', $url->query());
        self::assertSame('Part', $url->fragment());
    }

    #[DataProvider('referenceProvider')]
    public function testReferences(
        string  $value,
        ?string $scheme,
        ?string $host,
        ?int    $port,
        string  $path,
        ?string $query,
        ?string $fragment,
    ): void {
        $url = HttpUrl::parse($value);

        self::assertSame($value, $url->value());
        self::assertSame($value, (string) $url);
        self::assertSame($scheme !== null, $url->isAbsolute());
        self::assertSame($scheme, $url->scheme());
        self::assertNull($url->userInfo());
        self::assertSame($host, $url->host());
        self::assertSame($port, $url->port());
        self::assertSame($path, $url->path());
        self::assertSame($query, $url->query());
        self::assertSame($fragment, $url->fragment());
    }

    public static function referenceProvider(): iterable {
        yield 'host only' => ['http://example.com', 'http', 'example.com', null, '', null, null];
        yield 'root path' => ['https://example.com/', 'https', 'example.com', null, '/', null, null];
        yield 'empty port' => ['https://example.com:/', 'https', 'example.com', null, '/', null, null];
        yield 'zero port' => ['https://example.com:0/', 'https', 'example.com', 0, '/', null, null];
        yield 'port with leading zeros' => ['https://example.com:00443/', 'https', 'example.com', 443, '/', null, null];
        yield 'network path' => ['//example.com:8080/a', null, 'example.com', 8080, '/a', null, null];
        yield 'absolute path' => ['/orders/', null, null, null, '/orders/', null, null];
        yield 'relative path' => ['../orders', null, null, null, '../orders', null, null];
        yield 'query only' => ['?page=2', null, null, null, '', 'page=2', null];
        yield 'fragment only' => ['#top', null, null, null, '', null, 'top'];
        yield 'empty query and fragment' => ['/orders?#', null, null, null, '/orders', '', ''];
        yield 'empty reference' => ['', null, null, null, '', null, null];
        yield 'encoded delimiters' => ['/a%2fb?x=%23#%2f', null, null, null, '/a%2fb', 'x=%23', '%2f'];
    }

    #[DataProvider('userInfoProvider')]
    public function testPreservesUserInfo(string $value, string $userInfo, ?string $scheme): void {
        $url = HttpUrl::parse($value);

        self::assertSame($value, $url->value());
        self::assertSame($value, (string) $url);
        self::assertSame($userInfo, $url->userInfo());
        self::assertSame($scheme, $url->scheme());
        self::assertSame('example.com', $url->host());
    }

    public static function userInfoProvider(): iterable {
        yield 'username and password' => ['https://user:password@example.com/orders', 'user:password', 'https'];
        yield 'username only' => ['http://user@example.com', 'user', 'http'];
        yield 'empty password' => ['https://user:@example.com', 'user:', 'https'];
        yield 'empty userinfo' => ['https://@example.com', '', 'https'];
        yield 'encoded delimiters' => ['https://u%40ser:p%3ass@example.com', 'u%40ser:p%3ass', 'https'];
        yield 'network reference' => ['//user:password@example.com/orders', 'user:password', null];
    }

    #[DataProvider('serializationProvider')]
    public function testSerializationPreservesOriginalComponents(string $value): void {
        $url = HttpUrl::parse($value);

        self::assertSame(['raw' => $value], $url->__serialize());

        $restored = unserialize(serialize($url));

        self::assertInstanceOf(HttpUrl::class, $restored);
        self::assertSame($value, $restored->value());
        self::assertSame((string) $url, (string) $restored);
        self::assertSame($url->isAbsolute(), $restored->isAbsolute());
        self::assertSame($url->scheme(), $restored->scheme());
        self::assertSame($url->userInfo(), $restored->userInfo());
        self::assertSame($url->host(), $restored->host());
        self::assertSame($url->port(), $restored->port());
        self::assertSame($url->path(), $restored->path());
        self::assertSame($url->query(), $restored->query());
        self::assertSame($url->fragment(), $restored->fragment());
    }

    public static function serializationProvider(): iterable {
        yield 'compressed IPv6' => ['https://[2001:DB8::1]/'];
        yield 'original components' => ['HTTPS://u%40ser:p%3ass@Example.COM:00443/a//b/../%7e/?x=1&x=2#Part'];
        yield 'relative reference' => ['/orders?#'];
        yield 'empty reference' => [''];
    }

    #[DataProvider('invalidSerializedDataProvider')]
    public function testRejectsInvalidSerializedData(array $data): void {
        $url = (new \ReflectionClass(HttpUrl::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $url->__unserialize($data);
    }

    public static function invalidSerializedDataProvider(): iterable {
        yield 'missing raw' => [[]];
        yield 'non-string raw' => [['raw' => 123]];
        yield 'malformed reference' => [['raw' => '/a%zz']];
        yield 'unsupported scheme' => [['raw' => 'ftp://example.com']];
    }

    #[DataProvider('invalidReferenceProvider')]
    public function testRejectsInvalidOrUnsupportedReferences(string $value): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUrl::parse($value);
    }

    public static function invalidReferenceProvider(): iterable {
        yield 'unsupported scheme' => ['ftp://example.com'];
        yield 'non-HTTP URI' => ['mailto:user@example.com'];
        yield 'missing authority' => ['https:/orders'];
        yield 'empty authority' => ['https:///orders'];
        yield 'empty network host' => ['///orders'];
        yield 'userinfo without host' => ['https://user@/orders'];
        yield 'malformed userinfo' => ['https://u%zz@example.com'];
        yield 'unescaped space' => ['/a b'];
        yield 'malformed percent escape' => ['/a%zz'];
        yield 'malformed IP literal' => ['https://[not-an-ip]/'];
    }
}
