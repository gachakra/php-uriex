<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use Notonza\PhpUriEx\UriPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SensitiveParameterValue;

final class UriPathTest extends TestCase {

    #[DataProvider('paths')]
    public function testRawPathAndSegments(string $raw, array $segments, array $decoded, bool $absolute, bool $trailing): void {
        $path = UriPath::parse($raw);

        self::assertSame($raw, $path->value());
        self::assertSame($raw, (string) $path);
        self::assertSame($segments, $path->segments());
        self::assertSame($decoded, $path->decodedSegments());
        self::assertSame($raw === '', $path->isEmpty());
        self::assertSame($raw === '/', $path->isRoot());
        self::assertSame($absolute, $path->isAbsolute());
        self::assertSame($absolute, $path->hasLeadingSlash());
        self::assertSame($raw !== '' && !$absolute, $path->isRelative());
        self::assertSame($trailing, $path->hasTrailingSlash());
        self::assertSame($raw, ($absolute ? '/' : '') . implode('/', $segments));
        self::assertTrue($path->equals(UriPath::parse($raw)));
        self::assertTrue($path->equals(unserialize(serialize($path))));
    }

    public static function paths(): iterable {
        yield 'empty' => ['', [], [], false, false];
        yield 'root' => ['/', [''], [''], true, true];
        yield 'double root' => ['//', ['', ''], ['', ''], true, true];
        yield 'triple root' => ['///', ['', '', ''], ['', '', ''], true, true];
        yield 'rootless' => ['orders', ['orders'], ['orders'], false, false];
        yield 'rooted' => ['/orders', ['orders'], ['orders'], true, false];
        yield 'trailing' => ['/orders/', ['orders', ''], ['orders', ''], true, true];
        yield 'repeated trailing' => ['orders///', ['orders', '', '', ''], ['orders', '', '', ''], false, true];
        yield 'interior empty' => ['/a//b', ['a', '', 'b'], ['a', '', 'b'], true, false];
        yield 'leading empty' => ['//a', ['', 'a'], ['', 'a'], true, false];
        yield 'dots' => ['./a/../b', ['.', 'a', '..', 'b'], ['.', 'a', '..', 'b'], false, false];
        yield 'encoded slash' => ['/a%2Fb/%2f', ['a%2Fb', '%2f'], ['a/b', '/'], true, false];
        yield 'encoded percent' => ['/%252F', ['%252F'], ['%2F'], true, false];
        yield 'encoded dots' => ['/%2e/%2E%2E', ['%2e', '%2E%2E'], ['.', '..'], true, false];
        yield 'plus and spaces' => ['/a+b/c%20d', ['a+b', 'c%20d'], ['a+b', 'c d'], true, false];
        yield 'encoded delimiters' => ['/%3f%23', ['%3f%23'], ['?#'], true, false];
        yield 'encoded utf8' => ['/%E3%81%82', ['%E3%81%82'], ["\xE3\x81\x82"], true, false];
        yield 'encoded bytes' => ['/%00%FF', ['%00%FF'], ["\0\xFF"], true, false];
        yield 'colon in first segment' => ['a:b', ['a:b'], ['a:b'], false, false];
        yield 'pchar punctuation' => ["/!$&'()*+,;=:@-._~", ["!$&'()*+,;=:@-._~"], ["!$&'()*+,;=:@-._~"], true, false];
        yield 'zero' => ['0', ['0'], ['0'], false, false];
    }

    #[DataProvider('invalidPaths')]
    public function testRejectsInvalidRawPaths(string $raw): void {
        $this->expectException(InvalidArgumentException::class);

        UriPath::parse($raw);
    }

    public static function invalidPaths(): iterable {
        yield 'query' => ['/orders?new'];
        yield 'empty query' => ['/orders?'];
        yield 'fragment' => ['/orders#top'];
        yield 'empty fragment' => ['#'];
        yield 'space' => ['a b'];
        yield 'tab' => ["a\tb"];
        yield 'newline' => ["a\nb"];
        yield 'nul' => ["a\0b"];
        yield 'backslash' => ['a\b'];
        yield 'incomplete percent' => ['/%'];
        yield 'short percent' => ['/%2'];
        yield 'invalid percent' => ['/%zz'];
        yield 'brackets' => ['/a[b]'];
        yield 'unencoded unicode' => ["/\xE3\x81\x82"];
        yield 'unencoded byte' => ["/\xFF"];
    }

    public function testEqualityIsExact(): void {
        foreach ([['', '/'], ['a', '/a'], ['/a', '/a/'], ['/a//b', '/a/b'],
            ['/%2f', '/%2F'], ['/%7e', '/~'], ['/A', '/a'], ['/a/../b', '/b']] as [$a, $b]) {
            self::assertFalse(UriPath::parse($a)->equals(UriPath::parse($b)));
            self::assertFalse(UriPath::parse($b)->equals(UriPath::parse($a)));
        }
    }

    public function testHttpUriAccessUsesCompletedRawValue(): void {
        $uri = HttpUri::parse('https://example.com/a//b/%2f/?#', RepeatedPathSlashes::Collapse);
        $before = $uri->__serialize();
        $path = $uri->uriPath();

        self::assertInstanceOf(UriPath::class, $path);
        self::assertSame('/a/b/%2f/', $path->value());
        self::assertSame($uri->path(), $path->value());
        self::assertSame(['a', 'b', '%2f', ''], $path->segments());
        self::assertSame($before, $uri->__serialize());
        self::assertTrue(HttpUri::parse('?')->uriPath()->isEmpty());
        self::assertSame('//a', HttpUri::parse('https://example.com//a')->uriPath()->value());
        self::assertSame('a:b', UriPath::parse('a:b')->value());
        self::assertSame('https://example.com/a:b?#', $uri->withPath(UriPath::parse('a:b')->value())->value());
        self::assertSame('//example.com/a:b', HttpUri::builder()->host('example.com')->path(UriPath::parse('a:b')->value())->build()->value());
    }

    #[DataProvider('contextDependentPaths')]
    public function testHttpUriStillValidatesComponentRoles(string $path): void {
        $value = UriPath::parse($path);

        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/old')->withPath($value->value());
    }

    public static function contextDependentPaths(): iterable {
        yield 'authority-shaped path' => ['//orders'];
        yield 'first segment colon' => ['a:b'];
        yield 'URI-shaped path' => ['https://example.com/orders'];
    }

    public function testUriShapedPathDataIsNotReferenceExtraction(): void {
        $text = 'https://example.com/orders';
        $path = UriPath::parse($text);
        $uri  = HttpUri::parse($text);

        self::assertSame($text, $path->value());
        self::assertSame(['https:', '', 'example.com', 'orders'], $path->segments());
        self::assertSame($path->segments(), $path->decodedSegments());
        self::assertTrue($path->isRelative());
        self::assertSame('/orders', $uri->uriPath()->value());
        self::assertFalse($path->equals($uri->uriPath()));
        self::assertTrue($path->equals(unserialize(serialize($path))));

        $receiver = HttpUri::parse('https://preview.example.com');
        $result   = $receiver->withPath($path->value());

        self::assertSame('preview.example.com', $result->host());
        self::assertSame('/https://example.com/orders', $result->path());
        self::assertSame('https://preview.example.com/https://example.com/orders', $result->value());
        self::assertTrue($result->equals(HttpUri::builder()->scheme('https')->host('preview.example.com')
            ->path($path->value())->build()));
        self::assertSame('https://preview.example.com', $receiver->value());
        self::assertSame($text, $path->value());
    }

    public function testHostlessBuilderRejectsUriShapedPathData(): void {
        $path = UriPath::parse('https://example.com/orders');
        $builder = HttpUri::builder()->path($path->value());

        $this->expectException(InvalidArgumentException::class);

        $builder->build();
    }

    public function testHttpUriRetainsConstructionPolicy(): void {
        $path = UriPath::parse('a/../b');
        $uri  = HttpUri::parse('//example.com', WhenRelativePathWithHost::ToAbsoluteRemovingDots);

        self::assertSame('/b', $uri->withPath($path->value())->path());
        self::assertSame('a/../b', $path->value());
    }

    #[DataProvider('invalidSerializedStates')]
    public function testInvalidSerializedStatesAreRejected(array $data): void {
        $path = (new ReflectionClass(UriPath::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $path->__unserialize($data);
    }

    public static function invalidSerializedStates(): iterable {
        yield 'missing' => [[]];
        yield 'unknown version' => [['version' => 2, 'raw' => '/a']];
        yield 'string version' => [['version' => '1', 'raw' => '/a']];
        yield 'null path' => [['version' => 1, 'raw' => null]];
        yield 'integer path' => [['version' => 1, 'raw' => 0]];
        yield 'extra field' => [['version' => 1, 'raw' => '/a', 'extra' => true]];
        yield 'invalid path' => [['version' => 1, 'raw' => '/a?b']];
    }

    public function testValidationArgumentsAreRedacted(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $operations = [
                static fn() => UriPath::parse('/fixture-secret?'),
                static fn() => UriPath::parse("/fixture-secret\0"),
                static fn() => (new ReflectionClass(UriPath::class))->newInstanceWithoutConstructor()
                    ->__unserialize(['version' => 1, 'raw' => '/fixture-secret#']),
            ];

            foreach ($operations as $operation) {
                try {
                    $operation();
                    self::fail('Expected InvalidArgumentException.');
                } catch (InvalidArgumentException $exception) {
                    self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
                    self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());

                    foreach ($exception->getTrace() as $frame) {
                        if (($frame['class'] ?? null) === UriPath::class) {
                            self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0]);
                        }
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
}
