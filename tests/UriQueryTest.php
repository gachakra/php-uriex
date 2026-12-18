<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\UriQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class UriQueryTest extends TestCase {

    #[DataProvider('queries')]
    public function testRawAndDecodedPairs(string $raw, array $pairs, array $decoded): void {
        $query = UriQuery::parse($raw);

        self::assertSame($raw, $query->value());
        self::assertSame($raw, (string) $query);
        self::assertSame($pairs, $query->pairs());
        self::assertSame($decoded, $query->decodedPairs());
        self::assertSame($raw === '', $query->isEmpty());
        self::assertSame($raw, implode('&', array_map(
            static fn(array $pair): string => $pair['key'] . ($pair['value'] === null ? '' : '=' . $pair['value']),
            $pairs,
        )));
        self::assertTrue($query->equals(UriQuery::parse($raw)));
        self::assertTrue($query->equals(unserialize(serialize($query))));
    }

    public static function queries(): iterable {
        $pair = static fn(string $key, ?string $value): array => ['key' => $key, 'value' => $value];

        yield 'empty' => ['', [], []];

        foreach ([
            'flag' => [$pair('flag', null)],
            'flag=' => [$pair('flag', '')],
            'flag=0' => [$pair('flag', '0')],
            'flag=null' => [$pair('flag', 'null')],
            '0=1&01=2&0' => [$pair('0', '1'), $pair('01', '2'), $pair('0', null)],
            'tag=php&tag=uri' => [$pair('tag', 'php'), $pair('tag', 'uri')],
            'a=1&&b=2&' => [$pair('a', '1'), $pair('', null), $pair('b', '2'), $pair('', null)],
            '&' => [$pair('', null), $pair('', null)],
            '=value' => [$pair('', 'value')],
            '=' => [$pair('', '')],
            'a=b=c' => [$pair('a', 'b=c')],
            'a;b?c/d' => [$pair('a;b?c/d', null)],
            '?key' => [$pair('?key', null)],
            'a+b=c+d' => [$pair('a+b', 'c+d')],
        ] as $raw => $pairs) {
            yield $raw => [$raw, $pairs, $pairs];
        }

        yield 'encoded delimiters' => ['a%26b=x%3Dy%2Bz', [$pair('a%26b', 'x%3Dy%2Bz')], [$pair('a&b', 'x=y+z')]];
        yield 'encoded brackets' => ['ids%5B%5D=10', [$pair('ids%5B%5D', '10')], [$pair('ids[]', '10')]];
        yield 'encoded names' => ['a=1&%61=2', [$pair('a', '1'), $pair('%61', '2')], [$pair('a', '1'), $pair('a', '2')]];
        yield 'encoded bytes' => ['q=%00%FF%20', [$pair('q', '%00%FF%20')], [$pair('q', "\0\xFF ")]];
        yield 'decode once' => ['q=%252f', [$pair('q', '%252f')], [$pair('q', '%2f')]];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQuery(string $raw): void {
        $this->expectException(InvalidArgumentException::class);

        UriQuery::parse($raw);
    }

    public static function invalidQueries(): iterable {
        foreach (['a#b', '#', 'a b', "a\0b", "a\tb", "a\nb", '%', '%2', '%zz', 'a\b', 'a[b]', "\xFF", "\xE3\x81\x82"] as $raw) {
            yield [$raw];
        }
    }

    public function testExactEquality(): void {
        foreach ([['flag', 'flag='], ['a=%2f', 'a=%2F'], ['a=1&b=2', 'b=2&a=1'], ['a=1', 'a=1&'], ['q=+', 'q=%2B']] as [$a, $b]) {
            self::assertFalse(UriQuery::parse($a)->equals(UriQuery::parse($b)));
        }
    }

    public function testHttpUriIntegration(): void {
        self::assertNull(HttpUri::parse('/orders')->uriQuery());
        self::assertSame('', HttpUri::parse('/orders?')->uriQuery()?->value());

        $uri   = HttpUri::parse('/orders?tag=php&tag=uri&flag#top');
        $query = $uri->uriQuery();

        self::assertInstanceOf(UriQuery::class, $query);
        self::assertSame($uri->query(), $query->value());
        self::assertSame('/orders?flag=#top', $uri->withQuery(UriQuery::parse('flag=')->value())->value());
        self::assertSame('/orders?tag=php&tag=uri&flag#top', $uri->value());
    }

    #[DataProvider('invalidStates')]
    public function testInvalidSerializedState(array $data): void {
        $query = (new ReflectionClass(UriQuery::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $query->__unserialize($data);
    }

    public static function invalidStates(): iterable {
        yield [[]];
        yield [['version' => 2, 'raw' => 'a']];
        yield [['version' => '1', 'raw' => 'a']];
        yield [['version' => 1, 'raw' => null]];
        yield [['version' => 1, 'raw' => 0]];
        yield [['version' => 1, 'raw' => 'a', 'extra' => true]];
        yield [['version' => 1, 'raw' => 'a#b']];
    }
}
