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

    #[DataProvider('lookups')]
    public function testKeyLookup(string $raw, string $key, array $values, array $decoded): void {
        $query = UriQuery::parse($raw);
        $state = $query->__serialize();

        self::assertSame($values, $query->values($key));
        self::assertSame($decoded, $query->decodedValues($key));
        self::assertSame($values !== [], $query->hasKey($key));
        self::assertSame($decoded !== [], $query->hasDecodedKey($key));
        self::assertSame($raw, $query->value());
        self::assertSame($state, $query->__serialize());
    }

    public static function lookups(): iterable {
        yield 'missing' => ['x=1', 'flag', [], []];
        yield 'valueless' => ['flag', 'flag', [null], [null]];
        yield 'empty value' => ['flag=', 'flag', [''], ['']];
        yield 'zero and textual null' => ['flag=0&flag=null', 'flag', ['0', 'null'], ['0', 'null']];
        yield 'all in order' => ['flag&other=1&flag=&flag=0&flag=0&flag=null', 'flag', [null, '', '0', '0', 'null'], [null, '', '0', '0', 'null']];
        yield 'raw versus decoded' => ['a=1&%61=%2F&a&%61=', 'a', ['1', null], ['1', '/', null, '']];
        yield 'raw encoded key only' => ['a=1&%61=%2F&a&%61=', '%61', ['%2F', ''], []];
        yield 'raw encoded spelling' => ['%2f=lower&%2F=upper', '%2f', ['lower'], []];
        yield 'decoded equivalent spelling' => ['%2f=lower&%2F=upper', '/', [], ['lower', 'upper']];
        yield 'case sensitive' => ['A=1&a=2&%41=3', 'A', ['1'], ['1', '3']];
        yield 'numeric names' => ['0=x&01=y&0&0e0=z', '0', ['x', null], ['x', null]];
        yield 'leading zero' => ['0=x&01=y&1=z', '01', ['y'], ['y']];
        yield 'empty query' => ['', '', [], []];
        yield 'empty fields' => ['a&&=x&', '', [null, 'x', null], [null, 'x', null]];
        yield 'explicit empty name and value' => ['=', '', [''], ['']];
        yield 'literal plus' => ['a+b=x+y&a%2Bb=x%2By&a%20b=z', 'a+b', ['x+y'], ['x+y', 'x+y']];
        yield 'space is not plus' => ['a+b=x&a%20b=z', 'a b', [], ['z']];
        yield 'decoded delimiters' => ['a%26b=x%3Dy%26z', 'a&b', [], ['x=y&z']];
        yield 'decoded brackets' => ['ids%5B%5D=10', 'ids[]', [], ['10']];
        yield 'decoded arbitrary bytes' => ['%00%FF=%00%FF', "\0\xFF", [], ["\0\xFF"]];
        yield 'decode only once' => ['%2561=%252f', '%61', [], ['%2f']];
        yield 'literal percent lookup' => ['%25=x', '%', [], ['x']];
        yield 'unmatched arbitrary raw key' => ['a=1', '#invalid', [], []];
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
        self::assertNull(HttpUri::parse('/orders')->uriQuery()?->values('tag'));
        self::assertSame([], HttpUri::parse('/orders?')->uriQuery()?->values('tag'));

        $uri   = HttpUri::parse('/orders?tag=php&tag=uri&flag#top');
        $query = $uri->uriQuery();

        self::assertInstanceOf(UriQuery::class, $query);
        self::assertSame(['php', 'uri'], $query->values('tag'));
        self::assertTrue($query->hasKey('flag'));
        self::assertSame([null], $query->values('flag'));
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
