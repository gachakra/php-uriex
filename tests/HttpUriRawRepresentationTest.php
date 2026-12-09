<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Uri\Rfc3986\Uri;

final class HttpUriRawRepresentationTest extends TestCase {

    #[DataProvider('rawReferenceProvider')]
    public function testRawRepresentation(
        string  $value,
        ?string $rawPort,
        ?int    $port,
        ?int    $effectivePort,
        ?string $host,
    ): void {
        $uri    = HttpUri::parse($value);
        $native = Uri::parse($value);

        self::assertInstanceOf(Uri::class, $native);
        self::assertSame($rawPort, $uri->rawPort());
        self::assertSame($port, $uri->port());
        self::assertSame($port, $native->getPort());
        self::assertSame($effectivePort, $uri->effectivePort());
        self::assertSame($host, $uri->host());
        self::assertSame($value, $uri->value());
        self::assertSame($value, (string) $uri);
        self::assertSame([
            'version'  => 2,
            'raw'      => $value,
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Preserve',
            ],
        ], $uri->__serialize());

        $restored = unserialize(serialize($uri), ['allowed_classes' => [HttpUri::class]]);

        self::assertInstanceOf(HttpUri::class, $restored);
        self::assertSame($value, $restored->value());
        self::assertSame($rawPort, $restored->rawPort());
        self::assertSame($port, $restored->port());
        self::assertSame($effectivePort, $restored->effectivePort());
        self::assertSame($host, $restored->host());
    }

    public static function rawReferenceProvider(): iterable {
        yield 'absent port' => ['HTTPS://Example.COM', null, null, 443, 'Example.COM'];
        yield 'empty port' => ['https://example.com:?#', '', null, 443, 'example.com'];
        yield 'zero port' => ['http://example.com:0/', '0', 0, 0, 'example.com'];
        yield 'padded zero' => ['http://example.com:000/', '000', 0, 0, 'example.com'];
        yield 'padded port' => ['HTTPS://Example.COM:00443/', '00443', 443, 443, 'Example.COM'];
        yield 'nondefault port' => ['http://example.com:8443', '8443', 8443, 8443, 'example.com'];
        yield 'HTTP default' => ['HTTP://example.com', null, null, 80, 'example.com'];
        yield 'HTTP empty port' => ['http://example.com:', '', null, 80, 'example.com'];
        yield 'syntactic port beyond network range' => ['https://example.com:65536', '65536', 65536, 65536, 'example.com'];
        yield 'network path no default' => ['//example.com/a:443', null, null, null, 'example.com'];
        yield 'network path empty port' => ['//example.com:', '', null, null, 'example.com'];
        yield 'network path explicit zero' => ['//example.com:0', '0', 0, 0, 'example.com'];
        yield 'network path padded port' => ['//example.com:008080', '008080', 8080, 8080, 'example.com'];
        yield 'userinfo colon without port' => ['https://user:fixture@example.com/a:443', null, null, 443, 'example.com'];
        yield 'userinfo and padded port' => ['https://u%40ser:p%3ass@example.com:00443/a?#', '00443', 443, 443, 'example.com'];
        yield 'empty userinfo and empty port' => ['https://@example.com:', '', null, 443, 'example.com'];
        yield 'compressed IPv6' => ['https://[2001:DB8::1]:00443/a?#', '00443', 443, 443, '[2001:DB8::1]'];
        yield 'IPv6 no port' => ['//[2001:DB8::1]', null, null, null, '[2001:DB8::1]'];
        yield 'mapped IPv6 and empty port' => ['https://[::FFFF:192.0.2.1]:', '', null, 443, '[::FFFF:192.0.2.1]'];
        yield 'encoded host' => ['https://%45xample.COM:00443', '00443', 443, 443, '%45xample.COM'];
        yield 'relative delimiters' => ['../a:443?port=:80#x:0', null, null, null, null];
        yield 'empty path and delimiters' => ['?#', null, null, null, null];
        yield 'encoded NUL' => ['/a%00?x=%00#%00', null, null, null, null];
        yield 'empty reference' => ['', null, null, null, null];
    }

    public function testLongZeroPaddedPortFollowsNativeAcceptance(): void {
        $rawPort = '00000000000000000000443';
        $value   = 'https://example.com:' . $rawPort;
        $native  = Uri::parse($value);

        if ($native === null) {
            $this->expectException(InvalidArgumentException::class);
            HttpUri::parse($value);
            return;
        }

        $uri = HttpUri::parse($value);

        self::assertSame($rawPort, $uri->rawPort());
        self::assertSame(443, $uri->port());
        self::assertSame(443, $native->getPort());
        self::assertSame($value, $uri->value());
    }

    public function testLegacyReaderIgnoresUnrelatedFields(): void {
        $value = 'HTTPS://[2001:DB8::1]:00443?#';
        $uri   = (new \ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

        $uri->__unserialize(['raw' => $value, 'extra' => 'ignored']);

        self::assertSame($value, $uri->value());
        self::assertSame('00443', $uri->rawPort());
        self::assertSame([
            'version'  => 2,
            'raw'      => $value,
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Preserve',
            ],
        ], $uri->__serialize());
    }
}
