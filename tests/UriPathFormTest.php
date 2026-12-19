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

final class UriPathFormTest extends TestCase {

    #[DataProvider('forms')]
    public function testExplicitFormAndSlashOperations(
        string $raw,
        string $absolute,
        string $relative,
        string $trailing,
        string $withoutTrailing,
        string $collapsed,
    ): void {
        $path = UriPath::parse($raw);
        $expected = [
            'toAbsolute'           => $absolute,
            'toRelative'           => $relative,
            'withTrailingSlash'    => $trailing,
            'withoutTrailingSlash' => $withoutTrailing,
            'collapseSlashes'      => $collapsed,
        ];

        foreach ($expected as $method => $value) {
            $result = $path->$method();

            self::assertSame($value, $result->value());
            self::assertTrue($result->equals($result->$method()));
            self::assertTrue($result->equals(unserialize(serialize($result))));
            self::assertSame($raw, $path->value());
        }
    }

    public static function forms(): iterable {
        yield 'empty' => ['', '/', '', '/', '', ''];
        yield 'root' => ['/', '/', '', '/', '/', '/'];
        yield 'double root' => ['//', '//', '', '//', '/', '/'];
        yield 'slash only' => ['////', '////', '', '////', '/', '/'];
        yield 'rootless' => ['a', '/a', 'a', 'a/', 'a', 'a'];
        yield 'rooted' => ['/a', '/a', 'a', '/a/', '/a', '/a'];
        yield 'trailing' => ['a/', '/a/', 'a/', 'a/', 'a', 'a/'];
        yield 'repeated leading' => ['//a', '//a', 'a', '//a/', '//a', '/a'];
        yield 'repeated trailing' => ['/a///', '/a///', 'a///', '/a///', '/a', '/a/'];
        yield 'repeated interior' => ['//a///b//', '//a///b//', 'a///b//', '//a///b//', '//a///b', '/a/b/'];
        yield 'dots' => ['../a/./b', '/../a/./b', '../a/./b', '../a/./b/', '../a/./b', '../a/./b'];
        yield 'encoded slash' => ['%2f/a%2F', '/%2f/a%2F', '%2f/a%2F', '%2f/a%2F/', '%2f/a%2F', '%2f/a%2F'];
        yield 'colon' => ['/a:b', '/a:b', 'a:b', '/a:b/', '/a:b', '/a:b'];
        yield 'zero' => ['0', '/0', '0', '0/', '0', '0'];
    }

    #[DataProvider('rootedDots')]
    public function testLiteralDotRemoval(string $raw, string $expected): void {
        $path   = UriPath::parse($raw);
        $result = $path->removeDotSegments();

        self::assertSame($expected, $result->value());
        self::assertTrue($result->equals($result->removeDotSegments()));
        self::assertTrue($result->equals(unserialize(serialize($result))));
        self::assertSame($raw, $path->value());
    }

    public static function rootedDots(): iterable {
        yield 'empty' => ['', ''];
        yield 'root' => ['/', '/'];
        yield 'slash only' => ['///', '///'];
        yield 'no dots' => ['/a//b/', '/a//b/'];
        yield 'dot' => ['/./a', '/a'];
        yield 'parent' => ['/a/../b', '/b'];
        yield 'leading parent' => ['/../../a', '/a'];
        yield 'terminal dot' => ['/a/.', '/a/'];
        yield 'terminal parent' => ['/a/..', '/'];
        yield 'terminal parent with empties' => ['/a//..', '/a/'];
        yield 'interior empty consumed' => ['/a//../b', '/a/b'];
        yield 'authority shaped result' => ['/a/..//b', '//b'];
        yield 'encoded dots' => ['/%2e/%2E%2E/a', '/%2e/%2E%2E/a'];
        yield 'dot-like names' => ['/.../.a/a../%2f', '/.../.a/a../%2f'];
        yield 'encoded segment consumed' => ['/a%2fb/../c', '/c'];
    }

    #[DataProvider('rootlessPaths')]
    public function testRootlessDotRemovalRequiresExplicitFormChoice(string $raw): void {
        $this->expectException(InvalidArgumentException::class);

        UriPath::parse($raw)->removeDotSegments();
    }

    public static function rootlessPaths(): iterable {
        yield ['a'];
        yield ['../a'];
        yield ['./a'];
        yield ['a/../b'];
        yield ['%2e'];
        yield ['a:b'];
    }

    public function testUnchangedTransformationsReuseValidatedPath(): void {
        foreach (['', '/', '/orders/123', '/.hidden/a../%2e/%2F'] as $raw) {
            $path = UriPath::parse($raw);

            self::assertSame($path, $path->withoutTrailingSlash());
            self::assertSame($path, $path->collapseSlashes());
            self::assertSame($path, $path->removeDotSegments());
        }

        $path = UriPath::parse('/a//../b/');

        self::assertSame('/a//../b', $path->withoutTrailingSlash()->value());
        self::assertSame('/a/../b/', $path->collapseSlashes()->value());
        self::assertSame('/a/b/', $path->removeDotSegments()->value());
        self::assertSame('/a//../b/', $path->value());
    }

    public function testDelegationGuardsPreserveCleanAndDotLikePaths(): void {
        $base = HttpUri::parse(
            'https://example.com:00443/old?#',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
        );

        foreach (['orders/123', '.hidden/a../.../%2f', '%2e/%2E%2E/b', '0'] as $raw) {
            $uri = $base->withPath($raw);

            self::assertSame('/' . $raw, $uri->path());
            self::assertTrue($uri->equalsIncludingPolicies(unserialize(serialize($uri))));
        }

        self::assertSame('/orders/123', $base->withPath('orders/123')->normalize()->path());
        self::assertSame('/.hidden/a../.../%2F', $base->withPath('.hidden/a../.../%2f')->normalize()->path());
        self::assertSame('/b', $base->withPath('%2e/%2E%2E/b')->normalize()->path());
        self::assertSame('/b', $base->withPath('a/../b')->path());
        self::assertSame('/a/b', $base->withPath('a//../b')->path());
        self::assertSame('/a/b', $base->withPath('/a//b')->path());
        self::assertSame('', $base->withPath('')->path());
        self::assertSame('/', $base->withPath('/')->path());
    }

    public function testExistingPolicyOrderAndExplicitComposition(): void {
        $path = UriPath::parse('a//../b');
        $base = HttpUri::parse('https://example.com:00443/old?#', WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse);

        $explicit = $path->toAbsolute()->removeDotSegments()->collapseSlashes();

        self::assertSame('/a/b', $explicit->value());
        self::assertSame('/b', $path->toAbsolute()->collapseSlashes()->removeDotSegments()->value());
        self::assertSame('https://example.com:00443/a/b?#', $base->withPath($path->value())->value());
        self::assertTrue($base->withPath($explicit->value())->equalsIncludingPolicies($base->withPath($path->value())));
        self::assertSame('a//../b', $path->value());
        self::assertSame('https://example.com:00443/old?#', $base->value());
        self::assertSame('/a/../b', $base->withPath('/a//../b')->path());
        self::assertSame('/%2e/%2E%2E/b', $base->withPath('%2e/%2E%2E/b')->path());
        self::assertSame('', $base->withPath('')->path());
    }

    public function testExplicitConversionCanSatisfyThrowPolicy(): void {
        $base = HttpUri::parse('https://example.com', WhenRelativePathWithHost::Throw);
        $path = UriPath::parse('a:b');

        self::assertSame('/a:b', $base->withPath($path->toAbsolute()->value())->path());
        self::assertSame('a:b', $path->value());

        $this->expectException(InvalidArgumentException::class);

        $base->withPath($path->value());
    }

    public function testNormalizationStillDecodesUnreservedBeforeDotRemoval(): void {
        $uri = HttpUri::parse('HTTPS://Example.COM:00443/a/%2e%2E/b//%2f?x=1#top');

        self::assertSame('https://example.com/b//%2F?x=1#top', $uri->normalize()->value());
        self::assertSame('a/../b', HttpUri::parse('a/../b')->normalize()->path());
        self::assertSame('/a/%2e%2E/b', UriPath::parse('/a/%2e%2E/b')->removeDotSegments()->value());
    }

    public function testValidationStillPrecedesLossyPolicyConversion(): void {
        $base = HttpUri::parse('/old', RepeatedPathSlashes::Collapse);

        $this->expectException(InvalidArgumentException::class);

        $base->withPath('//a');
    }

    public function testStandaloneConversionDoesNotGuaranteeReferenceRoles(): void {
        $path = UriPath::parse('/a:b')->toRelative();

        self::assertSame('a:b', $path->value());
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/old')->withPath($path->value());
    }

    public function testNormalizationStillRejectsIncompatibleHostlessRoles(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/a/..//b')->normalize();
    }
}
