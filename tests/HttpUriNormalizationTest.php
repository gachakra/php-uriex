<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUriNormalizationTest extends TestCase {

    #[DataProvider('normalizationCases')]
    public function testNormalizationAndIdempotence(string $input, string $expected): void {
        $uri        = HttpUri::parse($input);
        $normalized = $uri->normalize();

        self::assertSame($expected, $normalized->value());
        self::assertSame($input, $uri->value());
        self::assertSame($uri->policies(), $normalized->policies());
        self::assertTrue($normalized->equalsIncludingPolicies($normalized->normalize()));
        self::assertTrue($normalized->equalsIncludingPolicies(unserialize(serialize($normalized))));
    }

    public static function normalizationCases(): iterable {
        yield 'full HTTP normalization' => ['HTTPS://Example.COM:00443/a/../%7euser', 'https://example.com/~user'];
        yield 'HTTP default port' => ['HTTP://Example.COM:00080', 'http://example.com/'];
        yield 'non-default port' => ['https://example.com:08443', 'https://example.com:8443/'];
        yield 'non-default HTTP port' => ['http://example.com:00443', 'http://example.com:443/'];
        yield 'empty port' => ['https://example.com:', 'https://example.com/'];
        yield 'explicit zero' => ['http://example.com:000', 'http://example.com:0/'];
        yield 'non-network port' => ['https://example.com:65536', 'https://example.com:65536/'];
        yield 'scheme-less numeric port' => ['//Example.COM:00443', '//example.com:443'];
        yield 'scheme-less empty port' => ['//Example.COM:', '//example.com'];
        yield 'scheme-less empty path' => ['//Example.COM?#', '//example.com?#'];
        yield 'IPv6 spelling' => ['HTTPS://[2001:DB8::1]:00443', 'https://[2001:db8::1]/'];
        yield 'IPv4 mapped spelling' => ['http://[::FFFF:192.0.2.1]:80', 'http://[::ffff:192.0.2.1]/'];
        yield 'registered-name percent case' => ['https://%45XAMPLE%2eCOM/', 'https://example.com/'];
        yield 'encoded reserved host' => ['https://EX%2fAMPLE.COM/', 'https://ex%2Fample.com/'];
        yield 'userinfo and delimiters' => ['HTTPS://%41:%7e%3a@example.com:?#', 'https://A:~%3A@example.com/?#'];
        yield 'empty userinfo' => ['https://@example.com?', 'https://@example.com/?'];
        yield 'encoded reserved and case-sensitive data' => ['/A%2fB/%3f/%23/%25/%00/%ff?Q=%2b+%41#%7e%2f', '/A%2FB/%3F/%23/%25/%00/%FF?Q=%2B+A#~%2F'];
        yield 'non-ASCII bytes' => ['/caf%c3%a9?x=%e3%81%82', '/caf%C3%A9?x=%E3%81%82'];
        yield 'unreserved punctuation' => ['/%2d%2e%5f%7e', '/-._~'];
        yield 'rooted dot segments' => ['/a/../b', '/b'];
        yield 'encoded dots' => ['/a/%2e%2e/b', '/b'];
        yield 'mixed dots' => ['/a/.%2E/b/.', '/b/'];
        yield 'above root' => ['/../../b', '/b'];
        yield 'trailing parent' => ['/a/..', '/'];
        yield 'trailing slash' => ['/a/b/', '/a/b/'];
        yield 'repeated slashes' => ['https://example.com/a//b///', 'https://example.com/a//b///'];
        yield 'dot removal with empty segment' => ['/a//../b', '/a/b'];
        yield 'rootless parents' => ['../../orders', '../../orders'];
        yield 'rootless terminal parent' => ['a/..', 'a/..'];
        yield 'rootless literal dot' => ['./a/./b', './a/./b'];
        yield 'rootless encoded dot' => ['%2e%2e/%7e/a/..', '../~/a/..'];
        yield 'rootless encoded colon' => ['a%3ab', 'a%3Ab'];
        yield 'query order and duplicates' => ['/A?b=%32&a=1&a=2&empty=&flag+#X', '/A?b=2&a=1&a=2&empty=&flag+#X'];
        yield 'empty reference' => ['', ''];
        yield 'empty query' => ['?', '?'];
        yield 'empty fragment' => ['#', '#'];
        yield 'both empty delimiters' => ['?#', '?#'];
        yield 'hostless root' => ['/', '/'];
    }

    public function testNormalizationRetainsAllPolicyCombinations(): void {
        foreach (WhenRelativePathWithHost::cases() as $path) {
            foreach (SchemeAndHostCase::cases() as $case) {
                foreach (RepeatedPathSlashes::cases() as $slashes) {
                    $uri = HttpUri::parse('HTTPS://EXAMPLE.COM:00443/a//%2e%2e/b%7e?', $path, $case, $slashes);
                    $normalized = $uri->normalize();
                    $expected = $slashes === RepeatedPathSlashes::Collapse
                        ? 'https://example.com/b~?'
                        : 'https://example.com/a/b~?';

                    self::assertSame($expected, $normalized->value());
                    self::assertSame($uri->policies(), $normalized->policies());
                    self::assertTrue($normalized->equalsIncludingPolicies($normalized->normalize()));
                }
            }
        }
    }

    public function testNormalizationAndResolutionAreSeparateOperations(): void {
        $base = HttpUri::parse('https://example.com/a/b?old');
        $ref  = HttpUri::parse('%2e%2e/c%7e');

        self::assertSame('https://example.com/a/%2e%2e/c%7e', $base->resolve($ref)->value());
        self::assertSame('https://example.com/c~', $base->resolve($ref->normalize())->value());
        self::assertSame('https://example.com/c~', $base->resolve($ref)->normalize()->value());
        self::assertSame('https://example.com/a/?old', HttpUri::parse('https://example.com/a/?old')
            ->resolve(HttpUri::parse(''))->value());
        self::assertSame('a/..', HttpUri::parse('a/..')->normalize()->value());
    }

    public function testNormalizationAndResolutionNeedNotCommute(): void {
        $base = HttpUri::parse('https://example.com/a/b');
        $ref  = HttpUri::parse('%2e/../x');

        // A literal parent removes the still-encoded segment before normalization.
        self::assertSame('https://example.com/a/x', $base->resolve($ref)->normalize()->value());

        // Normalizing first exposes a literal dot, so the parent removes a different segment.
        self::assertSame('https://example.com/x', $base->resolve($ref->normalize())->value());
    }

    public function testRejectsNormalizedPathThatWouldBecomeAuthority(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/a/..//example.com')->normalize();
    }

    public function testNormalizationFailureRedactsLibraryArguments(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            HttpUri::parse('/a/..//fixture-secret?fixture-secret')->normalize();
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
            self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());

            foreach ($exception->getTrace() as $frame) {
                if (($frame['class'] ?? null) !== HttpUri::class) {
                    continue;
                }

                foreach ($frame['args'] ?? [] as $argument) {
                    self::assertTrue($argument instanceof \SensitiveParameterValue);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
}
