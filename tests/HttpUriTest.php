<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUriTest extends TestCase {

    public function testAbsoluteUrlPreservesOriginalComponents(): void {
        $value = 'HTTPS://Example.COM:443/a//b/../%7e/?x=1&x=2#Part';
        $uri   = HttpUri::parse($value);

        self::assertSame($value, $uri->value());
        self::assertSame($value, (string) $uri);
        self::assertTrue($uri->isAbsolute());
        self::assertSame('HTTPS', $uri->scheme());
        self::assertSame('Example.COM', $uri->host());
        self::assertSame(443, $uri->port());
        self::assertSame('/a//b/../%7e/', $uri->path());
        self::assertSame('x=1&x=2', $uri->query());
        self::assertSame('Part', $uri->fragment());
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
        $uri = HttpUri::parse($value);

        self::assertSame($value, $uri->value());
        self::assertSame($value, (string) $uri);
        self::assertSame($scheme !== null, $uri->isAbsolute());
        self::assertSame($scheme, $uri->scheme());
        self::assertNull($uri->userInfo());
        self::assertSame($host, $uri->host());
        self::assertSame($port, $uri->port());
        self::assertSame($path, $uri->path());
        self::assertSame($query, $uri->query());
        self::assertSame($fragment, $uri->fragment());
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
        $uri = HttpUri::parse($value);

        self::assertSame($value, $uri->value());
        self::assertSame($value, (string) $uri);
        self::assertSame($userInfo, $uri->userInfo());
        self::assertSame($scheme, $uri->scheme());
        self::assertSame('example.com', $uri->host());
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
        $uri = HttpUri::parse($value);

        self::assertSame([
            'version'  => 2,
            'raw'      => $value,
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Preserve',
            ],
        ], $uri->__serialize());

        $restored = unserialize(serialize($uri));

        self::assertInstanceOf(HttpUri::class, $restored);
        self::assertSame($value, $restored->value());
        self::assertSame((string) $uri, (string) $restored);
        self::assertSame($uri->isAbsolute(), $restored->isAbsolute());
        self::assertSame($uri->scheme(), $restored->scheme());
        self::assertSame($uri->userInfo(), $restored->userInfo());
        self::assertSame($uri->host(), $restored->host());
        self::assertSame($uri->port(), $restored->port());
        self::assertSame($uri->path(), $restored->path());
        self::assertSame($uri->query(), $restored->query());
        self::assertSame($uri->fragment(), $restored->fragment());
    }

    public static function serializationProvider(): iterable {
        yield 'compressed IPv6' => ['https://[2001:DB8::1]/'];
        yield 'original components' => ['HTTPS://u%40ser:p%3ass@Example.COM:00443/a//b/../%7e/?x=1&x=2#Part'];
        yield 'relative reference' => ['/orders?#'];
        yield 'empty reference' => [''];
    }

    #[DataProvider('invalidSerializedDataProvider')]
    public function testRejectsInvalidSerializedData(array $data): void {
        $uri = (new \ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $uri->__unserialize($data);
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

        HttpUri::parse($value);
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
