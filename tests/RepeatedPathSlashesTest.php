<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class RepeatedPathSlashesTest extends TestCase {

    #[DataProvider('pathProvider')]
    public function testMaintainedPathSpelling(string $input, string $expected): void {
        $original  = HttpUri::parse($input);
        $collapsed = HttpUri::parse($input, RepeatedPathSlashes::Collapse);

        self::assertSame($input, $original->value());
        self::assertSame($expected, $collapsed->value());
        self::assertSame($expected, $original->withPolicies(RepeatedPathSlashes::Collapse)->value());
        self::assertSame($expected, $collapsed->withPolicies(RepeatedPathSlashes::Preserve)->value());
        self::assertSame(RepeatedPathSlashes::Collapse, $collapsed->policy(RepeatedPathSlashes::class));
        self::assertTrue($collapsed->equalsIncludingPolicies($collapsed->as(HttpUriComposition::Full)));
    }

    public static function pathProvider(): iterable {
        yield 'empty' => ['', ''];
        yield 'root' => ['/', '/'];
        yield 'relative' => ['a//b///', 'a/b/'];
        yield 'absolute path' => ['/a//b', '/a/b'];
        yield 'authority empty' => ['//example.com?#', '//example.com?#'];
        yield 'slash only' => ['https://example.com///', 'https://example.com/'];
        yield 'raw non-path preserved' => [
            'HTTPS://u%40ser@[2001:DB8::1]:00443//a///%2F//?x=//#//',
            'HTTPS://u%40ser@[2001:DB8::1]:00443/a/%2F/?x=//#//',
        ];
        yield 'literal dots not removed by collapse' => ['/a//../.../%2E%2E//b', '/a/../.../%2E%2E/b'];
        yield 'query-only' => ['?x=//#//', '?x=//#//'];
    }

    public function testDotRemovalPrecedesCollapseWithinOneOperation(): void {
        $base = HttpUri::parse(
            'HTTPS://EXAMPLE.COM/old',
            RepeatedPathSlashes::Collapse,
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            SchemeAndHostCase::LowerCase,
        );

        self::assertSame('https://example.com/a/b', $base->withPath('a//../b')->value());
        self::assertSame('https://example.com/a/b', HttpUri::parse(
            'HTTPS://EXAMPLE.COM/old',
            SchemeAndHostCase::LowerCase,
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
        )->withPath('a//../b')->value());
        self::assertSame('https://example.com/a/../b', $base->withPath('/a//../b')->value());
        self::assertSame('https://example.com/a/../b', $base
            ->withPolicies(WhenRelativePathWithHost::ToAbsolutePreservingDots)
            ->withPath('a//../b')->value());

        $relative = HttpUri::parse(
            'a//../b',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
        );

        self::assertSame('a/../b', $relative->path());
        self::assertSame('//example.com/b', $relative->withHost('example.com')->value());
    }

    public function testRepresentationAndCompositionRemainIndependent(): void {
        $uri = HttpUri::parse('https://example.com//a///b//', RepeatedPathSlashes::Collapse);

        self::assertSame('/a/b/', $uri->path());
        self::assertSame('https://example.com/a/b', $uri->value(without: UriSlash::Trailing));
        self::assertSame('https://example.com/a/b/', $uri->value());
        self::assertSame('/a/b/', $uri->as(HttpUriComposition::Path)->value());
        self::assertSame(RepeatedPathSlashes::Collapse, $uri->as(HttpUriComposition::Path)->policy(RepeatedPathSlashes::class));
        self::assertTrue($uri->equals(HttpUri::parse($uri->value())));
        self::assertFalse($uri->equalsIncludingPolicies(HttpUri::parse($uri->value())));
    }

    #[DataProvider('invalidInputProvider')]
    public function testCollapseDoesNotRepairInvalidInput(string $input): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse($input, RepeatedPathSlashes::Collapse);
    }

    public static function invalidInputProvider(): iterable {
        yield 'empty authority' => ['///a'];
        yield 'bad escape' => ['/a//%zz'];
        yield 'NUL' => ["/a//\0"];
    }

    public function testInvalidReplacementIsRejectedBeforeCollapse(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/a', RepeatedPathSlashes::Collapse)->withPath('//b');
    }

    public function testThrowPolicyStillApplies(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('//example.com', RepeatedPathSlashes::Collapse, WhenRelativePathWithHost::Throw)
            ->withPath('a//b');
    }

    public function testVersionTwoRoundTripAndHistoricalReaders(): void {
        $uri = HttpUri::parse('https://example.com//a///?#', RepeatedPathSlashes::Collapse);

        self::assertSame([
            'version'  => 2,
            'raw'      => 'https://example.com/a/?#',
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Collapse',
            ],
        ], $uri->__serialize());

        $restored = unserialize(serialize($uri), ['allowed_classes' => [HttpUri::class]]);
        self::assertInstanceOf(HttpUri::class, $restored);
        self::assertTrue($uri->equalsIncludingPolicies($restored));

        $raw = 'https://example.com//a///?#';
        $versionOne = [
            'version'  => 1,
            'raw'      => $raw,
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsoluteRemovingDots',
                'SchemeAndHostCase'        => 'LowerCase',
            ],
        ];

        foreach ([['raw' => $raw], $versionOne] as $data) {
            $historical = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();
            $historical->__unserialize($data);

            self::assertSame($raw, $historical->value());
            self::assertSame(RepeatedPathSlashes::Preserve, $historical->policy(RepeatedPathSlashes::class));
            self::assertSame(2, $historical->__serialize()['version']);
        }
    }

    #[DataProvider('invalidWireProvider')]
    public function testRejectsInvalidWireState(array $data): void {
        $uri = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $uri->__unserialize($data);
    }

    public static function invalidWireProvider(): iterable {
        $data = [
            'version'  => 2,
            'raw'      => 'https://example.com/a/',
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Collapse',
            ],
        ];

        yield 'noncollapsed raw path' => [array_replace($data, ['raw' => 'https://example.com//a/'])];
        yield 'missing policy' => [array_replace($data, ['policies' => array_diff_key($data['policies'], ['RepeatedPathSlashes' => true])])];
        yield 'unknown policy' => [array_replace($data, ['policies' => array_replace($data['policies'], ['RepeatedPathSlashes' => 'Merge'])])];
        yield 'non-string policy' => [array_replace($data, ['policies' => array_replace($data['policies'], ['RepeatedPathSlashes' => RepeatedPathSlashes::Collapse])])];
        yield 'extra policy' => [array_replace($data, ['policies' => $data['policies'] + ['Extra' => 'Preserve']])];
        yield 'v1 with v2 policies' => [array_replace($data, ['version' => 1])];
        yield 'string v2' => [array_replace($data, ['version' => '2'])];
    }
}
