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

final class HttpUriResolutionTest extends TestCase {

    #[DataProvider('referenceCases')]
    public function testReferenceResolution(string $reference, string $expected): void {
        $base = HttpUri::parse('http://a/b/c/d;p?q');
        $ref  = HttpUri::parse($reference);

        self::assertSame($expected, $base->resolve($ref)->value());
        self::assertSame($expected, $ref->resolveAgainst($base)->value());
        self::assertSame('http://a/b/c/d;p?q', $base->value());
        self::assertSame($reference, $ref->value());
    }

    public static function referenceCases(): iterable {
        // RFC 3986 section 5.4 examples within the supported HTTP model.
        yield ['g', 'http://a/b/c/g'];
        yield ['./g', 'http://a/b/c/g'];
        yield ['g/', 'http://a/b/c/g/'];
        yield ['/g', 'http://a/g'];
        yield ['//g', 'http://g'];
        yield ['?y', 'http://a/b/c/d;p?y'];
        yield ['g?y', 'http://a/b/c/g?y'];
        yield ['#s', 'http://a/b/c/d;p?q#s'];
        yield ['g#s', 'http://a/b/c/g#s'];
        yield ['g?y#s', 'http://a/b/c/g?y#s'];
        yield [';x', 'http://a/b/c/;x'];
        yield ['g;x', 'http://a/b/c/g;x'];
        yield ['g;x?y#s', 'http://a/b/c/g;x?y#s'];
        yield ['', 'http://a/b/c/d;p?q'];
        yield ['.', 'http://a/b/c/'];
        yield ['./', 'http://a/b/c/'];
        yield ['..', 'http://a/b/'];
        yield ['../', 'http://a/b/'];
        yield ['../g', 'http://a/b/g'];
        yield ['../..', 'http://a/'];
        yield ['../../', 'http://a/'];
        yield ['../../g', 'http://a/g'];
        yield ['../../../g', 'http://a/g'];
        yield ['/./g', 'http://a/g'];
        yield ['/../g', 'http://a/g'];
        yield ['g.', 'http://a/b/c/g.'];
        yield ['.g', 'http://a/b/c/.g'];
        yield ['g..', 'http://a/b/c/g..'];
        yield ['..g', 'http://a/b/c/..g'];
        yield ['./../g', 'http://a/b/g'];
        yield ['./g/.', 'http://a/b/c/g/'];
        yield ['g/./h', 'http://a/b/c/g/h'];
        yield ['g/../h', 'http://a/b/c/h'];
        yield ['g;x=1/./y', 'http://a/b/c/g;x=1/y'];
        yield ['g?y/../x', 'http://a/b/c/g?y/../x'];
        yield ['g#s/../x', 'http://a/b/c/g#s/../x'];
        yield ['https://other.example/a/../b', 'https://other.example/b'];
        yield ['%2e%2e/g%2f', 'http://a/b/c/%2e%2e/g%2f'];
        yield ['a//../b', 'http://a/b/c/a/b'];
        yield ['?', 'http://a/b/c/d;p?'];
        yield ['#', 'http://a/b/c/d;p?q#'];
    }

    public function testAuthorityAndRawPortInheritance(): void {
        $base = HttpUri::parse('HTTPS://user:info@[2001:DB8::1]:00443/a/b?old=1#old');

        self::assertSame('HTTPS://user:info@[2001:DB8::1]:00443/c%2f', $base->resolve(HttpUri::parse('../c%2f'))->value());
        self::assertSame('HTTPS://user:info@[2001:DB8::1]:00443/a/b?old=1', $base->resolve(HttpUri::parse(''))->value());
        self::assertSame('HTTPS://@Other.EXAMPLE:/p?#', $base->resolve(HttpUri::parse('//@Other.EXAMPLE:/p?#'))->value());
        self::assertSame('http://Other.EXAMPLE:0/p', $base->resolve(HttpUri::parse('http://Other.EXAMPLE:0/p'))->value());
        self::assertSame('HTTPS://Other.EXAMPLE/p', $base->resolve(HttpUri::parse('//Other.EXAMPLE/p'))->value());
        self::assertSame('00443', $base->resolve(HttpUri::parse(''))->rawPort());
        self::assertSame('', $base->resolve(HttpUri::parse('//example.com:'))->rawPort());
        self::assertNull($base->resolve(HttpUri::parse('//example.com'))->rawPort());
        self::assertSame(0, $base->resolve(HttpUri::parse('//example.com:0'))->port());
    }

    public function testBasePathAndQueryPresence(): void {
        self::assertSame('https://example.com/shop/orders', HttpUri::parse('https://example.com/shop/items/')->resolve(HttpUri::parse('../orders'))->value());
        self::assertSame('https://example.com/orders', HttpUri::parse('https://example.com/shop/items')->resolve(HttpUri::parse('../orders'))->value());
        self::assertSame('https://example.com/orders', HttpUri::parse('https://example.com')->resolve(HttpUri::parse('orders'))->value());
        self::assertSame('https://example.com?', HttpUri::parse('https://example.com?#old')->resolve(HttpUri::parse(''))->value());
        self::assertSame('https://example.com/path#', HttpUri::parse('https://example.com/path')->resolve(HttpUri::parse('#'))->value());
    }

    public function testResolutionPrecedesMaintainedReceiverPolicies(): void {
        $base = HttpUri::parse(
            'HTTPS://EXAMPLE.COM/a/b/',
            WhenRelativePathWithHost::Throw,
            RepeatedPathSlashes::Collapse,
            SchemeAndHostCase::LowerCase,
        );
        $reference = HttpUri::parse('a//../b//c');
        $resolved  = $base->resolve($reference);

        self::assertSame('https://example.com/a/b/a/b/c', $resolved->value());
        self::assertSame($base->policies(), $resolved->policies());
        self::assertSame('https://example.com/a/b/a/b//c', $reference->resolveAgainst($base)->value());
        self::assertSame($reference->policies(), $reference->resolveAgainst($base)->policies());

        $relative = HttpUri::parse('../c', WhenRelativePathWithHost::Throw, SchemeAndHostCase::LowerCase);

        self::assertSame('https://example.com/a/c', $relative->resolveAgainst(HttpUri::parse('HTTPS://EXAMPLE.COM/a/b/'))->value());
    }

    public function testInheritedPathIsNotNormalizedDuringResolution(): void {
        $base = HttpUri::parse('https://example.com/a//./%2e/../b?old#old');

        foreach ([
            ['', 'https://example.com/a//./%2e/../b?old'],
            ['?', 'https://example.com/a//./%2e/../b?'],
            ['#', 'https://example.com/a//./%2e/../b?old#'],
            ['?#', 'https://example.com/a//./%2e/../b?#'],
        ] as [$reference, $expected]) {
            $ref = HttpUri::parse($reference);

            self::assertSame($expected, $base->resolve($ref)->value());
            self::assertSame($expected, $ref->resolveAgainst($base)->value());
        }

        self::assertSame('https://example.com?#', HttpUri::parse('https://example.com?old')
            ->resolve(HttpUri::parse('?#'))->value());
    }

    #[DataProvider('relativeBases')]
    public function testReverseResolutionRejectsRelativeBase(string $base): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('https://example.com')->resolveAgainst(HttpUri::parse($base));
    }

    public function testInvalidBaseRedactsLibraryArguments(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $base = HttpUri::parse('/fixture-secret');
            $ref  = HttpUri::parse('https://fixture-secret@example.com');

            foreach ([
                static fn() => $base->resolve($ref),
                static fn() => $ref->resolveAgainst($base),
            ] as $operation) {
                try {
                    $operation();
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
                            self::assertTrue(
                                $argument instanceof \SensitiveParameterValue
                                || $argument instanceof \Notonza\PhpUriEx\Internal\HttpUriPolicies,
                            );
                        }
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }

    #[DataProvider('relativeBases')]
    public function testRelativeBaseIsRejected(string $base): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse($base)->resolve(HttpUri::parse('https://example.com'));
    }

    public static function relativeBases(): iterable {
        yield [''];
        yield ['/orders'];
        yield ['//example.com/orders'];
        yield ['orders'];
    }
}
