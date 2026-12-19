<?php

declare(strict_types=1);

namespace Tests;

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUriInspectionTest extends TestCase {

    /**
     * @param list<bool> $expected
     */
    #[DataProvider('references')]
    public function testReferenceInspection(string $reference, array $expected): void {
        $uri = HttpUri::parse($reference);

        self::assertSame($expected, [
            $uri->hasScheme(),
            $uri->hasUserInfo(),
            $uri->hasHost(),
            $uri->hasPort(),
            $uri->hasPath(),
            $uri->hasQuery(),
            $uri->hasFragment(),
            $uri->hasLeadingSlash(),
            $uri->hasTrailingSlash(),
            $uri->isEmpty(),
            $uri->isHttp(),
            $uri->isHttps(),
        ]);
        self::assertSame($uri->hasScheme(), $uri->isAbsolute());
        self::assertSame($reference, $uri->value());
    }

    public static function references(): iterable {
        // Scheme, UserInfo, Host, Port, Path, Query, Fragment, Leading, Trailing, Empty, HTTP, HTTPS.
        yield 'empty reference' => ['', [false, false, false, false, false, false, false, false, false, true, false, false]];
        yield 'root' => ['/', [false, false, false, false, true, false, false, true, true, false, false, false]];
        yield 'query only' => ['?', [false, false, false, false, false, true, false, false, false, false, false, false]];
        yield 'fragment only' => ['#', [false, false, false, false, false, false, true, false, false, false, false, false]];
        yield 'empty query and fragment' => ['?#', [false, false, false, false, false, true, true, false, false, false, false, false]];
        yield 'rootless path zero' => ['0', [false, false, false, false, true, false, false, false, false, false, false, false]];
        yield 'rootless trailing slash' => ['items/', [false, false, false, false, true, false, false, false, true, false, false, false]];
        yield 'encoded slash' => ['%2Fitems%2f', [false, false, false, false, true, false, false, false, false, false, false, false]];
        yield 'network-path reference' => ['//example.com', [false, false, true, false, false, false, false, false, false, false, false, false]];
        yield 'HTTP mixed case' => ['HtTp://Example.COM', [true, false, true, false, false, false, false, false, false, false, true, false]];
        yield 'HTTPS uppercase' => ['HTTPS://example.com/', [true, false, true, false, true, false, false, true, true, false, false, true]];
        yield 'empty userinfo and port' => ['https://@example.com:?#', [true, true, true, true, false, true, true, false, false, false, false, true]];
        yield 'zero port and query' => ['http://example.com:0/?0#0', [true, false, true, true, true, true, true, true, true, false, true, false]];
        yield 'all fields' => ['https://user@example.com:00443/items?q=1#part', [true, true, true, true, true, true, true, true, false, false, false, true]];
    }

    public function testInspectionObservesCompletedStateRatherThanOriginalInput(): void {
        $uri = HttpUri::parse('HTTPS://EXAMPLE.COM:00443//', SchemeAndHostCase::LowerCase, RepeatedPathSlashes::Collapse);

        self::assertTrue($uri->isHttps());
        self::assertTrue($uri->hasLeadingSlash());
        self::assertTrue($uri->hasTrailingSlash());
        self::assertTrue($uri->hasPort());
        self::assertFalse($uri->normalize()->hasPort());

        $reference = HttpUri::parse('?');
        $empty     = $reference->withQuery(null);

        self::assertTrue($reference->hasQuery());
        self::assertFalse($reference->isEmpty());
        self::assertTrue($empty->isEmpty());
        self::assertFalse($empty->hasQuery());
        self::assertTrue($empty->withPolicies(RepeatedPathSlashes::Collapse)->isEmpty());
    }
}
