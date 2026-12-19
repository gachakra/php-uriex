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

final class UriPathConstructionTest extends TestCase {

    #[DataProvider('validPaths')]
    public function testExplicitCollapseAtConstruction(string $raw, string $expected): void {
        $preserved = UriPath::parse($raw);
        $collapsed = UriPath::parse(path: $raw, slashes: RepeatedPathSlashes::Collapse);

        self::assertSame($raw, $preserved->value());
        self::assertSame($raw, UriPath::parse($raw, RepeatedPathSlashes::Preserve)->value());
        self::assertSame($expected, $collapsed->value());
        self::assertTrue($preserved->collapseSlashes()->equals($collapsed));
        self::assertSame($preserved->isAbsolute(), $collapsed->isAbsolute());
        self::assertSame($preserved->isRelative(), $collapsed->isRelative());
        self::assertSame($preserved->isEmpty(), $collapsed->isEmpty());
        self::assertSame($preserved->hasTrailingSlash(), $collapsed->hasTrailingSlash());
        self::assertSame(['version' => 1, 'raw' => $expected], $collapsed->__serialize());
        self::assertTrue($collapsed->equals(unserialize(serialize($collapsed))));
    }

    public static function validPaths(): iterable {
        yield 'empty' => ['', ''];
        yield 'root' => ['/', '/'];
        yield 'slash only' => ['////', '/'];
        yield 'relative' => ['a//b///', 'a/b/'];
        yield 'absolute' => ['//a///b//', '/a/b/'];
        yield 'literal dots' => ['/a//.././b', '/a/.././b'];
        yield 'encoded dots' => ['/%2e//%2E%2E', '/%2e/%2E%2E'];
        yield 'encoded slashes' => ['/%2f//a%2Fb/%252F', '/%2f/a%2Fb/%252F'];
        yield 'encoded bytes' => ['/%00//%FF', '/%00/%FF'];
        yield 'encoded delimiters' => ['/%3F//%23', '/%3F/%23'];
        yield 'colon' => ['a:b//c', 'a:b/c'];
        yield 'URI-shaped component' => ['https://example.com//orders', 'https:/example.com/orders'];
        yield 'zero' => ['0', '0'];
        yield 'long' => [str_repeat('/segment///%2f', 200), str_repeat('/segment/%2f', 200)];
    }

    public function testConstructionChoiceIsNotMaintained(): void {
        $path = UriPath::parse('/a//b', RepeatedPathSlashes::Collapse);

        self::assertSame('/a/b//c', $path->append('//c')->value());
        self::assertSame('/a/b//c', unserialize(serialize($path))->append('//c')->value());
        self::assertSame($path, $path->collapseSlashes());
        self::assertSame('/a//b', UriPath::parse('/a//b')->value());
    }

    public function testCollapsePreservesNativePathAcceptance(): void {
        // Include every byte next to a slash run and inside malformed or valid
        // percent triplets. Compare with ordinary native-backed parsing, not
        // with a second invocation of the new construction mode alone.
        foreach (range(0, 255) as $byte) {
            $c = chr($byte);

            foreach ([$c . '//a', '//a' . $c, '/a//' . $c . '//b',
                '/a//%' . $c . '0//b', '/a//%0' . $c . '//b',
                '/a//%' . $c . '//b'] as $raw) {
                self::assertAcceptancePreserved($raw);
            }
        }

        foreach (range(0, 255) as $byte) {
            $encoded = sprintf('%%%02X', $byte);
            self::assertAcceptancePreserved('/a//' . $encoded . '///b');
            self::assertAcceptancePreserved(strtolower($encoded) . '//a');
        }

        foreach (['', '/', '//', '///', '//a', 'a//', '/a//./../b',
            '/a%//20', '/a%2//F', '/a%///', '/a//b?c', '/a//b#c',
            '/a//bad%ZZ/../b', "a//\0//b", str_repeat('/a//', 1024)] as $raw) {
            self::assertAcceptancePreserved($raw);
        }
    }

    private static function assertAcceptancePreserved(#[\SensitiveParameter] string $raw): void {
        // Independent byte-scanning collapse, not the production regex.
        $collapsed = '';

        for ($i = 0, $length = strlen($raw); $i < $length; $i++) {
            $byte = $raw[$i];

            if ($byte !== '/' || !str_ends_with($collapsed, '/')) {
                $collapsed .= $byte;
            }
        }

        $before = self::parseOrNull($raw, RepeatedPathSlashes::Preserve);
        $after  = self::parseOrNull($collapsed, RepeatedPathSlashes::Preserve);
        $actual = self::parseOrNull($raw, RepeatedPathSlashes::Collapse);
        $label  = 'Synthetic path (hex): ' . bin2hex($raw);

        self::assertSame($before !== null, $after !== null, $label);
        self::assertSame($after?->value(), $actual?->value(), $label);

        if ($before !== null) {
            self::assertSame($collapsed, $actual?->value(), $label);
            self::assertSame($before->collapseSlashes()->value(), $actual?->value(), $label);
        }
    }

    private static function parseOrNull(
        #[\SensitiveParameter] string $raw,
        RepeatedPathSlashes           $slashes,
    ): ?UriPath {
        try {
            return UriPath::parse($raw, $slashes);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function testInvalidCollapseInputIsRedacted(): void {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            try {
                UriPath::parse('/a//bad%ZZ', RepeatedPathSlashes::Collapse);
                self::fail('Expected invalid path rejection.');
            } catch (InvalidArgumentException $exception) {
                $frames = 0;

                foreach ($exception->getTrace() as $frame) {
                    if (($frame['class'] ?? null) === UriPath::class
                        && in_array($frame['function'], ['parse', 'validate'], true)) {
                        self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0] ?? null);
                        $frames++;
                    }
                }

                self::assertSame(2, $frames);
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    public function testUriRoleValidationStillPrecedesCollapse(): void {
        $base = HttpUri::parse('/old', RepeatedPathSlashes::Collapse);

        self::assertSame('/a', UriPath::parse('//a', RepeatedPathSlashes::Collapse)->value());

        $this->expectException(InvalidArgumentException::class);

        $base->withPath('//a');
    }

    public function testUriPolicyStillRejectsMalformedRawCandidate(): void {
        $base = HttpUri::parse('https://example.com', RepeatedPathSlashes::Collapse);

        $this->expectException(InvalidArgumentException::class);

        $base->withPath('/a//bad%ZZ');
    }
}
