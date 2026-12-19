<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUriSlashRepresentationTest extends TestCase {

    #[DataProvider('representationProvider')]
    public function testRepresentation(
        string         $input,
        UriSlash|array $with,
        UriSlash|array $without,
        string         $expected,
    ): void {
        $uri        = HttpUri::parse($input);
        $components = $uri->components();
        $serialized = $uri->__serialize();

        self::assertSame($expected, $uri->value(with: $with, without: $without));
        self::assertSame($input, $uri->value());
        self::assertSame($input, (string) $uri);
        self::assertSame($components, $uri->components());
        self::assertSame($serialized, $uri->__serialize());
        self::assertTrue($uri->equalsIncludingPolicies(HttpUri::parse($input)));
    }

    public static function representationProvider(): iterable {
        $authority = UriSlash::AuthorityPrefix;
        $leading   = UriSlash::Leading;
        $trailing  = UriSlash::Trailing;

        yield 'default' => ['HTTPS://[2001:DB8::1]:00443/a//?#', [], [], 'HTTPS://[2001:DB8::1]:00443/a//?#'];
        yield 'prefix removed' => ['//u%40ser@[2001:DB8::1]:00443/a/?#', [], $authority, 'u%40ser@[2001:DB8::1]:00443/a/?#'];
        yield 'scheme requires prefix' => ['https://example.com/a', [], $authority, 'https://example.com/a'];
        yield 'no authority to add' => ['/a', $authority, [], '/a'];
        yield 'authority already present' => ['//example.com', $authority, [], '//example.com'];
        yield 'no authority to remove' => ['a', [], $authority, 'a'];
        yield 'authority boundary preserved' => ['//example.com//a', [], [$authority, $leading], 'example.com//a'];
        yield 'absolute boundary preserved' => ['https://example.com//a', [], $leading, 'https://example.com//a'];
        yield 'relative leading added' => ['a', $leading, [], '/a'];
        yield 'relative leading removed' => ['/a/', [], $leading, 'a/'];
        yield 'relative root preserved' => ['/?x=1#', [], [$leading, $trailing], '/?x=1#'];
        yield 'root mixed options ignored' => ['/', $leading, $trailing, '/'];
        yield 'empty reference preserved' => ['', [$leading, $trailing], [], ''];
        yield 'query-only preserved' => ['?x=1', $trailing, [], '?x=1'];
        yield 'fragment-only preserved' => ['#x', $leading, [], '#x'];
        yield 'host empty path leading' => ['https://example.com', $leading, [], 'https://example.com/'];
        yield 'host empty path trailing' => ['//example.com?#', $trailing, [], '//example.com/?#'];
        yield 'host empty path both' => ['//example.com', [$leading, $trailing], [], '//example.com/'];
        yield 'host empty path mixed' => ['//example.com', $leading, $trailing, '//example.com'];
        yield 'host root leading preserved' => ['https://example.com/', [], $leading, 'https://example.com/'];
        yield 'host root trailing removed' => ['https://example.com/', [], $trailing, 'https://example.com'];
        yield 'host repeated slash path leading preserved' => ['https://example.com//', [], $leading, 'https://example.com//'];
        yield 'host repeated slash path trailing removed' => ['https://example.com///?#', [], $trailing, 'https://example.com?#'];
        yield 'host root mixed' => ['https://example.com/', $leading, $trailing, 'https://example.com'];
        yield 'trailing with preserves run' => ['a///', $trailing, [], 'a///'];
        yield 'trailing without removes run' => ['/a//b///?x=//#/', [], $trailing, '/a//b?x=//#/'];
        yield 'trailing before empty delimiters' => ['/a?#', $trailing, [], '/a/?#'];
        yield 'encoded slash unaffected' => ['/a%2F', [], $trailing, '/a%2F'];
        yield 'leading and trailing independent' => ['/a//', $trailing, $leading, 'a//'];
        yield 'duplicate and unordered options' => ['//example.com/a///', [], [$trailing, $authority, $trailing], 'example.com/a'];
    }

    public function testCompositionUsesItsOwnStructure(): void {
        $uri = HttpUri::parse('https://example.com:00443/a///');
        $projected = $uri->as(HttpUriComposition::Host_Port_Path);

        self::assertSame('example.com:00443/a', $projected->value(without: [UriSlash::AuthorityPrefix, UriSlash::Leading, UriSlash::Trailing]));
        self::assertSame('//example.com:00443/a///', $projected->value());
        self::assertSame('https://example.com:00443/a///', $uri->value());
    }

    #[DataProvider('invalidOptionsProvider')]
    public function testRejectsInvalidOptions(UriSlash|array $with, UriSlash|array $without): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('')->value(with: $with, without: $without);
    }

    public static function invalidOptionsProvider(): iterable {
        yield 'conflicting case even if inapplicable' => [UriSlash::AuthorityPrefix, UriSlash::AuthorityPrefix];
        yield 'conflicting lists' => [[UriSlash::Leading, UriSlash::Trailing], [UriSlash::Trailing]];
        yield 'invalid with element' => [['Trailing'], []];
        yield 'invalid without element' => [[], [HttpUriComponent::Path]];
        yield 'associative list' => [[], ['slash' => UriSlash::Trailing]];
        yield 'nested list' => [[[UriSlash::Leading]], []];
    }
}
