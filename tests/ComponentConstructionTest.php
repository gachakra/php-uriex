<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ComponentConstructionTest extends TestCase {

    public function testPathConstructionRoundTripsRawPath(): void {
        foreach (['', '/', '//', '///', 'a', 'a/', 'a//b', '/a', '/a//b/', '//a', '/a%2Fb/%2f', '../a', 'a:b', '/a+b'] as $raw) {
            $path = UriPath::parse($raw);
            $copy = UriPath::fromSegments($path->segments(), absolute: $path->isAbsolute());

            self::assertSame($raw, $copy->value());
            self::assertSame($path->segments(), $copy->segments());
            self::assertSame($path->isAbsolute(), $copy->isAbsolute());
        }

        self::assertSame('api/v2/users', UriPath::fromSegments(['api', 'v2', 'users'])->value());
        self::assertSame('/api/a%2Fb/', UriPath::fromSegments(['api', 'a%2Fb', ''], absolute: true)->value());
        self::assertSame('/a//', UriPath::fromSegments(['a', '', ''], absolute: true)->value());
    }

    #[DataProvider('invalidPathStructureProvider')]
    public function testInvalidPathStructureIsRejected(array $segments, bool $absolute): void {
        $this->expectException(InvalidArgumentException::class);

        UriPath::fromSegments($segments, $absolute);
    }

    public static function invalidPathStructureProvider(): iterable {
        yield 'rooted zero segments' => [[], true];
        yield 'rootless singleton empty' => [[''], false];
        yield 'rootless leading empty' => [['', 'a'], false];
        yield 'rootless leading empty pair' => [['', ''], false];
        yield 'non-list' => [[1 => 'a'], false];
        yield 'associative' => [['a' => 'b'], false];
        yield 'non-string' => [[1], false];
        yield 'null' => [[null], false];
        yield 'literal slash' => [['a/b'], true];
        yield 'literal query delimiter' => [['a?b'], false];
        yield 'literal fragment delimiter' => [['a#b'], true];
        yield 'malformed escape' => [['a%2'], false];
        yield 'NUL' => [["a\0b"], true];
        yield 'space' => [['a b'], false];
    }

    public function testQueryConstructionRoundTripsRawQuery(): void {
        foreach (['', 'flag', 'flag=', 'flag=0', '=', '&', '&&', 'a&', '&a', 'a=b=c', 'a=1&%61=%2f', 'q=a%2Fb+c', '?key', '1=one&1=two'] as $raw) {
            $query = UriQuery::parse($raw);
            $copy  = UriQuery::fromPairs($query->pairs());

            self::assertSame($raw, $copy->value());
            self::assertSame($query->pairs(), $copy->pairs());
        }

        self::assertSame('tag=php&tag=uri&flag&empty=', UriQuery::fromPairs([
            ['key' => 'tag',  'value' => 'php'],
            ['key' => 'tag',  'value' => 'uri'],
            ['key' => 'flag', 'value' => null],
            ['value' => '', 'key' => 'empty'],
        ])->value());
    }

    #[DataProvider('invalidQueryStructureProvider')]
    public function testInvalidQueryStructureIsRejected(array $pairs): void {
        $this->expectException(InvalidArgumentException::class);

        UriQuery::fromPairs($pairs);
    }

    public static function invalidQueryStructureProvider(): iterable {
        yield 'singleton empty valueless' => [[['key' => '', 'value' => null]]];
        yield 'non-list' => [[1 => ['key' => 'a', 'value' => 'b']]];
        yield 'map' => [['a' => 'b']];
        yield 'non-array' => [['a']];
        yield 'missing value' => [[['key' => 'a']]];
        yield 'missing key' => [[['value' => 'a']]];
        yield 'wrong shape' => [[['name' => 'a', 'value' => null]]];
        yield 'extra entry' => [[['key' => 'a', 'value' => null, 'extra' => 'b']]];
        yield 'numeric key' => [[['key' => 1, 'value' => 'b']]];
        yield 'numeric value' => [[['key' => 'a', 'value' => 1]]];
        yield 'boolean value' => [[['key' => 'a', 'value' => false]]];
        yield 'key ampersand' => [[['key' => 'a&b', 'value' => null]]];
        yield 'key equals' => [[['key' => 'a=b', 'value' => null]]];
        yield 'value ampersand' => [[['key' => 'a', 'value' => 'b&c']]];
        yield 'fragment delimiter' => [[['key' => 'a', 'value' => 'b#c']]];
        yield 'malformed escape' => [[['key' => 'a', 'value' => '%2']]];
        yield 'NUL' => [[['key' => "a\0b", 'value' => 'c']]];
        yield 'space' => [[['key' => 'a', 'value' => 'b c']]];
    }

    public function testComponentsCanBeComposedDirectly(): void {
        $path  = UriPath::fromSegments(['api', 'v2'], absolute: true);
        $query = UriQuery::fromPairs([['key' => 'flag', 'value' => null]]);
        $uri   = HttpUri::parse('https://example.com/old?before#top')->withPath($path)->withQuery($query);

        self::assertSame('https://example.com/api/v2?flag#top', $uri->value());
        self::assertSame('https://example.com/api/v2?#top', $uri->withQuery(UriQuery::fromPairs([]))->value());
        self::assertSame('https://example.com/api/v2#top', $uri->withQuery(null)->value());
    }
}
