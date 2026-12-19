<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\UriPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SensitiveParameterValue;

final class UriPathTransformationTest extends TestCase {

    #[DataProvider('joins')]
    public function testRawPathJoining(string $receiver, string $operand, string $appended, string $prepended): void {
        $path  = UriPath::parse($receiver);
        $other = UriPath::parse($operand);

        self::assertSame($appended, $path->append($operand)->value());
        self::assertSame($appended, $path->append($other)->value());
        self::assertSame($prepended, $path->prepend($operand)->value());
        self::assertSame($prepended, $path->prepend($other)->value());
        self::assertSame($receiver, $path->value());
        self::assertSame($operand, $other->value());
    }

    public static function joins(): iterable {
        yield 'both empty' => ['', '', '', ''];
        yield 'empty receiver' => ['', 'a', 'a', 'a'];
        yield 'empty receiver rooted operand' => ['', '//a/', '//a/', '//a/'];
        yield 'empty operand' => ['/a//', '', '/a//', '/a//'];
        yield 'root and empty' => ['/', '', '/', '/'];
        yield 'root and root' => ['/', '/', '/', '/'];
        yield 'root and rootless' => ['/', 'a', '/a', '/a/'];
        yield 'root and rooted' => ['/', '/a', '/a', '/a/'];
        yield 'rootless receiver and root' => ['a', '/', 'a/', '/a'];
        yield 'rootless' => ['a', 'b', 'a/b', 'b/a'];
        yield 'rooted receiver' => ['/a', 'b', '/a/b', '/b/a'];
        yield 'rooted operand' => ['a', '/b', 'a/b', '/b/a'];
        yield 'both rooted' => ['/a', '/b', '/a/b', '/b/a'];
        yield 'receiver trailing' => ['/a/', 'b', '/a/b', '/b/a/'];
        yield 'operand trailing' => ['/a', 'b/', '/a/b/', '/b/a'];
        yield 'shared boundary' => ['/a/', '/b/', '/a/b/', '/b/a/'];
        yield 'repeated junction' => ['/a//', '//b//', '/a///b//', '//b//a//'];
        yield 'repeated receiver leading' => ['//a', 'b', '//a/b', '/b//a'];
        yield 'slash only receiver' => ['///', 'b', '///b', '/b///'];
        yield 'slash only operand' => ['/a', '///', '/a///', '///a'];
        yield 'raw encoded spelling' => ['/a%2f', '%252F/%7e', '/a%2f/%252F/%7e', '/%252F/%7e/a%2f'];
        yield 'dot segments' => ['../a', './b/..', '../a/./b/..', './b/../../a'];
        yield 'colon and URI shaped data' => ['a:b', 'https://example.com/orders', 'a:b/https://example.com/orders', 'https://example.com/orders/a:b'];
        yield 'zero' => ['0', '0', '0/0', '0/0'];
    }

    #[DataProvider('segmentData')]
    public function testUnencodedSegmentData(string $data, string $encoded): void {
        $path = UriPath::parse('/products/');

        $appended  = $path->appendSegment($data);
        $prepended = $path->prependSegment($data);

        self::assertSame('/products/' . $encoded, $appended->value());
        self::assertSame('/' . $encoded . '/products/', $prepended->value());
        self::assertSame(['products', $data], $appended->decodedSegments());
        self::assertSame([$data, 'products', ''], $prepended->decodedSegments());
        self::assertSame($encoded, UriPath::parse('')->appendSegment($data)->value());
        self::assertSame($encoded, UriPath::parse('')->prependSegment($data)->value());
        self::assertSame('/products/', $path->value());
    }

    public static function segmentData(): iterable {
        yield 'plain' => ['detail', 'detail'];
        yield 'slash' => ['a/b', 'a%2Fb'];
        yield 'leading slash' => ['/a', '%2Fa'];
        yield 'percent spelling as data' => ['%2f', '%252f'];
        yield 'delimiters' => ['?#', '%3F%23'];
        yield 'plus and space' => ['a+b c', 'a%2Bb%20c'];
        yield 'colon' => ['a:b', 'a%3Ab'];
        yield 'dot' => ['.', '.'];
        yield 'dot dot' => ['..', '..'];
        yield 'utf8' => ["\xE3\x81\x82", '%E3%81%82'];
        yield 'arbitrary bytes' => ["\0\xFF", '%00%FF'];
        yield 'zero' => ['0', '0'];
    }

    #[DataProvider('invalidRawOperands')]
    public function testInvalidRawOperandsAreRejectedBeforeJoining(string $method, string $operand): void {
        $path = UriPath::parse('/orders');

        $this->expectException(InvalidArgumentException::class);

        $path->$method($operand);
    }

    public static function invalidRawOperands(): iterable {
        foreach (['append', 'prepend'] as $method) {
            foreach (['a?b', 'a#', '%', '%2', 'a b', "a\0b"] as $index => $operand) {
                yield $method . '-' . $index => [$method, $operand];
            }
        }
    }

    #[DataProvider('segmentMethods')]
    public function testEmptySegmentDataIsRejected(string $method): void {
        $this->expectException(InvalidArgumentException::class);

        UriPath::parse('/orders/')->$method('');
    }

    public static function segmentMethods(): iterable {
        yield ['appendSegment'];
        yield ['prependSegment'];
    }

    public function testJoiningTransformsTheReceiverForm(): void {
        $relative = UriPath::parse('a');
        $absolute = UriPath::parse('/b');

        self::assertSame('a/b', $relative->append($absolute)->value());
        self::assertSame('/a/b', $absolute->prepend($relative)->value());
        self::assertSame('a', $relative->value());
        self::assertSame('/b', $absolute->value());
    }

    public function testTransformationArgumentsAreRedacted(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $path = UriPath::parse('/fixture-secret-receiver');
            $operations = [
                'append'         => static fn() => $path->append('fixture-secret-operand?'),
                'prepend'        => static fn() => $path->prepend("fixture-secret-operand\0"),
                'appendSegment'  => static fn() => $path->appendSegment(''),
                'prependSegment' => static fn() => $path->prependSegment(''),
            ];

            foreach ($operations as $method => $operation) {
                try {
                    $operation();
                    self::fail('Expected InvalidArgumentException.');
                } catch (InvalidArgumentException $exception) {
                    self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
                    self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());

                    $found = false;
                    foreach ($exception->getTrace() as $frame) {
                        if (($frame['class'] ?? null) !== UriPath::class) {
                            continue;
                        }

                        if ($frame['function'] === $method) {
                            $found = true;
                        }

                        foreach ($frame['args'] ?? [] as $argument) {
                            self::assertInstanceOf(SensitiveParameterValue::class, $argument);
                        }

                        self::assertNotEmpty($frame['args']);
                    }
                    self::assertTrue($found);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }

    public function testExplicitCompositionWithHttpUri(): void {
        $uri  = HttpUri::parse('https://example.com/products?sort=name#top');
        $path = $uri->uriPath()->prepend('api')->appendSegment('a/b');

        self::assertSame('/api/products/a%2Fb', $path->value());
        self::assertSame('https://example.com/api/products/a%2Fb?sort=name#top', $uri->withPath($path->value())->value());
        self::assertSame('https://example.com/products?sort=name#top', $uri->value());

        $receiver = HttpUri::parse('https://example.com', RepeatedPathSlashes::Collapse);
        $repeated = UriPath::parse('/a//')->append('//b');

        self::assertSame('/a///b', $repeated->value());
        self::assertSame('/a/b', $receiver->withPath($repeated->value())->path());
        self::assertSame('/a///b', $repeated->value());
        self::assertTrue($path->equals(unserialize(serialize($path))));
    }

    public function testJoiningDoesNotResolveReferences(): void {
        $path = UriPath::parse('/shop/items')->append('../orders');

        self::assertSame('/shop/items/../orders', $path->value());
        self::assertSame('/orders', HttpUri::parse('https://example.com/shop/items')
            ->resolve(HttpUri::parse('../orders'))->path());
    }

    public function testJoinedPathStillRequiresContextValidation(): void {
        $path = UriPath::parse('//a')->append('b');

        self::assertSame('//a/b', $path->value());
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/old')->withPath($path->value());
    }
}
