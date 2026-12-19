<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\QueryKeyMatching;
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

    #[DataProvider('selections')]
    public function testSelection(string $raw, array $keys, QueryKeyMatching $matching, string $only, string $except): void {
        $query = UriQuery::parse($raw);

        self::assertSame($only, $query->only($keys, $matching)->value());
        self::assertSame($except, $query->except($keys, $matching)->value());
        self::assertSame($raw, $query->value());
    }

    public static function selections(): iterable {
        $raw     = QueryKeyMatching::Raw;
        $decoded = QueryKeyMatching::Decoded;

        yield 'order and duplicates' => ['tag=php&page=2&tag=uri&flag&empty=', ['flag', 'tag', 'tag'], $raw, 'tag=php&tag=uri&flag', 'page=2&empty='];
        yield 'raw key equality' => ['a=1&%61=%2F&a&b=', ['a'], $raw, 'a=1&a', '%61=%2F&b='];
        yield 'decoded key equality' => ['a=1&%61=%2F&a&b=', ['a'], $decoded, 'a=1&%61=%2F&a', 'b='];
        yield 'raw escape spelling' => ['%2f=x&%2F=y', ['%2f'], $raw, '%2f=x', '%2F=y'];
        yield 'decoded escape spelling' => ['%2f=x&%2F=y', ['/'], $decoded, '%2f=x&%2F=y', ''];
        yield 'decoded argument not decoded again' => ['a=1&%61=2&%2561=3', ['%61'], $decoded, '%2561=3', 'a=1&%61=2'];
        yield 'literal plus' => ['a+b=1&a%2Bb=2&a%20b=3', ['a+b'], $decoded, 'a+b=1&a%2Bb=2', 'a%20b=3'];
        yield 'decoded delimiters' => ['a%26b=1&c=2', ['a&b'], $decoded, 'a%26b=1', 'c=2'];
        yield 'decoded arbitrary bytes' => ['%00%FF=%00%FF&x=1', ["\0\xFF"], $decoded, '%00%FF=%00%FF', 'x=1'];
        yield 'strict case and numeric keys' => ['a=1&A=2&0=x&01=y&0e0=z', ['a', '0'], $raw, 'a=1&0=x', 'A=2&01=y&0e0=z'];
        yield 'selector indexes ignored' => ['a=1&b=2&c=3', [7 => 'b', 'other' => 'a'], $raw, 'a=1&b=2', 'c=3'];
        yield 'empty selectors' => ['a=1&&b=2&', [], $raw, '', 'a=1&&b=2&'];
        yield 'unmatched selectors' => ['a=1', ['missing', '#invalid'], $raw, '', 'a=1'];
        yield 'empty query' => ['', [''], $raw, '', ''];
        yield 'empty name' => ['a&&=x&b=2&', [''], $raw, '&=x&', 'a&b=2'];
        yield 'two empty fields' => ['&', [''], $raw, '&', ''];
        yield 'empty name with explicit equals' => ['a&=', [''], $raw, '=', 'a'];
        yield 'first equals and spelling' => ['q=a=b=%2f&flag&other=x', ['q', 'flag'], $raw, 'q=a=b=%2f&flag', 'other=x'];
    }

    #[DataProvider('invalidSelections')]
    public function testInvalidSelection(string $raw, array $keys, QueryKeyMatching $matching, bool $only): void {
        $query = UriQuery::parse($raw);

        $this->expectException(InvalidArgumentException::class);

        if ($only) {
            $query->only($keys, $matching);
        } else {
            $query->except($keys, $matching);
        }
    }

    public static function invalidSelections(): iterable {
        yield 'only singleton empty field' => ['a&', [''], QueryKeyMatching::Raw, true];
        yield 'except singleton empty field' => ['&a', ['a'], QueryKeyMatching::Raw, false];
        yield 'decoded except singleton empty field' => ['&%61', ['a'], QueryKeyMatching::Decoded, false];

        foreach ([[0], [false], [null], [['a']]] as $keys) {
            yield ['a&0=1', $keys, QueryKeyMatching::Raw, true];
            yield ['', $keys, QueryKeyMatching::Decoded, false];
        }
    }

    #[DataProvider('appends')]
    public function testAppend(string $raw, string $key, ?string $value, bool $data, string $expected): void {
        $query  = UriQuery::parse($raw);
        $result = $data ? $query->appendData($key, $value) : $query->append($key, $value);

        self::assertSame($expected, $result->value());
        self::assertSame([
            ...$query->pairs(),
            [
                'key'   => $data ? rawurlencode($key) : $key,
                'value' => $data && $value !== null ? rawurlencode($value) : $value,
            ],
        ], $result->pairs());
        self::assertSame($raw, $query->value());
    }

    public static function appends(): iterable {
        yield 'empty receiver' => ['', 'tag', 'php', false, 'tag=php'];
        yield 'duplicate name' => ['tag=php', 'tag', 'uri', false, 'tag=php&tag=uri'];
        yield 'valueless' => ['a=1', 'flag', null, false, 'a=1&flag'];
        yield 'empty value' => ['flag', 'flag', '', false, 'flag&flag='];
        yield 'trailing empty field' => ['a&', 'b', '2', false, 'a&&b=2'];
        yield 'append to two empty fields' => ['&', 'b', null, false, '&&b'];
        yield 'append empty valueless field' => ['a', '', null, false, 'a&'];
        yield 'append another empty valueless field' => ['a&', '', null, false, 'a&&'];
        yield 'empty key with empty value' => ['', '', '', false, '='];
        yield 'empty key with value' => ['', '', 'x', false, '=x'];
        yield 'raw spelling and equals' => ['q=%2f', '%61', 'x=y=%2F+', false, 'q=%2f&%61=x=y=%2F+'];
        yield 'raw encoded separators' => ['', 'a%26b%3D', 'x%26y', false, 'a%26b%3D=x%26y'];
        yield 'literal question mark' => ['', '?a', 'b?c/d', false, '?a=b?c/d'];
        yield 'data encoding' => ['q=%2f', 'a&b=', 'x+y #?', true, 'q=%2f&a%26b%3D=x%2By%20%23%3F'];
        yield 'encoded looking data' => ['', '%61', '%2F', true, '%2561=%252F'];
        yield 'binary data' => ['', "\0\xFF", "\xFF\0", true, '%00%FF=%FF%00'];
        yield 'data empty valueless field' => ['a', '', null, true, 'a&'];
        yield 'data empty key and value' => ['', '', '', true, '='];
        yield 'data valueless key' => ['', 'a b', null, true, 'a%20b'];
        yield 'data empty value' => ['', 'a+b', '', true, 'a%2Bb='];
    }

    #[DataProvider('invalidAppends')]
    public function testInvalidAppend(string $raw, string $key, ?string $value, bool $data): void {
        $query = UriQuery::parse($raw);

        $this->expectException(InvalidArgumentException::class);

        if ($data) {
            $query->appendData($key, $value);
        } else {
            $query->append($key, $value);
        }
    }

    public static function invalidAppends(): iterable {
        yield 'singleton raw empty field' => ['', '', null, false];
        yield 'singleton data empty field' => ['', '', null, true];
        yield 'raw key ampersand' => ['a=1', 'x&y', 'z', false];
        yield 'raw key equals' => ['', 'x=y', null, false];
        yield 'raw value ampersand' => ['', 'x', 'a&b', false];
        yield 'raw key fragment' => ['', 'x#y', null, false];
        yield 'raw value fragment' => ['a', 'x', 'y#z', false];
        yield 'raw malformed key escape' => ['a', 'x%2', 'y', false];
        yield 'raw malformed value escape' => ['', 'x', '%zz', false];
        yield 'raw key whitespace' => ['', 'x y', '', false];
        yield 'raw value NUL' => ['', 'x', "\0", false];
        yield 'raw brackets' => ['', 'ids[]', '1', false];
        yield 'raw non-UTF-8 byte' => ['', "\xFF", null, false];
    }

    public function testQueryTransformationIntegration(): void {
        $uri   = HttpUri::parse('/orders?tag=php&page=2&tag=uri#top');
        $query = $uri->uriQuery();

        self::assertInstanceOf(UriQuery::class, $query);
        $updated = $query->except(['page'])->appendData('q', 'a&b c');

        self::assertSame('/orders?tag=php&tag=uri&q=a%26b%20c#top', $uri->withQuery($updated->value())->value());
        self::assertSame('/orders?#top', $uri->withQuery($query->only([])->value())->value());
        self::assertSame('/orders?tag=php&page=2&tag=uri#top', $uri->value());
        self::assertTrue($updated->equals(unserialize(serialize($updated))));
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
