<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SensitiveParameterValue;
use TypeError;

final class HttpUriOverlayTest extends TestCase {

    #[DataProvider('overlayProvider')]
    public function testOverlay(string $receiver, string $donor, string $expected): void {
        $base  = HttpUri::parse($receiver);
        $patch = HttpUri::parse($donor);

        self::assertSame($expected, $base->overlay($patch)->value());
        self::assertSame($expected, $base->overlayOnly($patch, Component::ALL)->value());
        self::assertSame($expected, $base->overlayExcept($patch)->value());
        self::assertSame($receiver, $base->value());
        self::assertSame($donor, $patch->value());
    }

    public static function overlayProvider(): iterable {
        yield 'query only' => ['/orders?old#top', '?new', '/orders?new#top'];
        yield 'empty query' => ['/orders?old#top', '?', '/orders?#top'];
        yield 'empty fragment' => ['/orders?old#top', '#', '/orders?old#'];
        yield 'empty donor' => ['/orders?old#top', '', '/orders?old#top'];
        yield 'root path' => ['/orders?old#top', '/', '/?old#top'];
        yield 'zero path' => ['/orders', '0', '0'];
        yield 'zero query and fragment' => ['/orders?old#top', '?0#0', '/orders?0#0'];
        yield 'empty optional authority fields' => ['https://user@example.com:00443/orders?old#top', '//@example.com:?#', 'https://@example.com:/orders?#'];
        yield 'zero raw port' => ['https://example.com:00443/orders', '//example.com:0', 'https://example.com:0/orders'];
        yield 'raw port spelling' => ['https://example.com/orders', '//example.com:00080', 'https://example.com:00080/orders'];
        yield 'retained userinfo and port' => ['https://user@example.com:8443/orders', 'http://preview.example.com', 'http://user@preview.example.com:8443/orders'];
        yield 'donor raw spelling' => ['https://example.com/orders', 'HTTPS://EXAMPLE.COM/a//%2f/?#', 'HTTPS://EXAMPLE.COM/a//%2f/?#'];
        yield 'rootless path rooted by receiver' => ['https://example.com/old', 'a/../b', 'https://example.com/a/../b'];
        yield 'host applied to rootless receiver' => ['orders?old', '//example.com', '//example.com/orders?old'];
        yield 'scheme and host applied atomically' => ['/orders', 'https://example.com', 'https://example.com/orders'];
        yield 'query replaces whole field' => ['/orders?a=1&b=2', '?a=3&a=4', '/orders?a=3&a=4'];
    }

    public function testEveryMaskAgainstExpectedRawTuple(): void {
        $base = HttpUri::parse('HTTP://user@example.com:00443/old?old#top');
        $before = $base->components();
        $fixtures = [
            [HttpUri::parse('HTTPS://@preview.example.com:0/new?#'), [
                'scheme' => 'HTTPS', 'userInfo' => '', 'host' => 'preview.example.com',
                'port' => '0', 'path' => '/new', 'query' => '', 'fragment' => '',
            ]],
            [HttpUri::parse('?0'), ['query' => '0']],
            [HttpUri::parse('//preview.example.com:'), ['host' => 'preview.example.com', 'port' => '']],
            [HttpUri::parse(''), []],
        ];

        foreach ($fixtures as [$donor, $present]) {
            $donorBefore = $donor->__serialize();

            for ($mask = 0; $mask <= Component::ALL; $mask++) {
                $only   = $before;
                $except = $before;
                $bit    = 1;

                foreach ($before as $key => $value) {
                    if (array_key_exists($key, $present)) {
                        if (($mask & $bit) !== 0) {
                            $only[$key] = $present[$key];
                        } else {
                            $except[$key] = $present[$key];
                        }
                    }
                    $bit *= 2;
                }

                $onlyResult   = $base->overlayOnly($donor, $mask);
                $exceptResult = $base->overlayExcept($donor, $mask);

                self::assertSame($only, $onlyResult->components());
                self::assertSame($except, $exceptResult->components());
                self::assertTrue($exceptResult->equalsIncludingPolicies($base->overlayOnly($donor, Component::ALL & ~$mask)));
                self::assertSame($base->policies(), $onlyResult->policies());
            }

            self::assertSame($donorBefore, $donor->__serialize());
        }

        self::assertSame($before, $base->components());
    }

    public function testEmptyAndNamedScopes(): void {
        $base  = HttpUri::parse('https://example.com/orders?old#top');
        $donor = HttpUri::parse('http://preview.example.com/items?new#bottom');

        self::assertTrue($base->equalsIncludingPolicies($base->overlayOnly($donor)));
        self::assertTrue($base->equalsIncludingPolicies($base->overlayOnly($donor, Component::NONE)));
        self::assertTrue($base->equalsIncludingPolicies($base->overlayExcept($donor, Component::ALL)));
        self::assertTrue($base->overlay($donor)->equalsIncludingPolicies($base->overlayExcept($donor, Component::NONE)));
        self::assertSame('https://preview.example.com/orders?new#top', $base->overlayOnly(
            $donor, query: Component::Query, host: Component::Host, duplicate: Component::Query,
        )->value());
        self::assertSame('http://preview.example.com/items?old#top', $base->overlayExcept(
            $donor, Component::Query, Component::Fragment, Component::Query,
        )->value());
    }

    public function testOverlayIsDistinctFromReplacementAndResolution(): void {
        $base  = HttpUri::parse('https://example.com/orders?old#top');
        $donor = HttpUri::parse('?new');

        self::assertSame('?new', $base->replaceFrom($donor, Component::ALL)->value());
        self::assertSame('https://example.com/orders?new#top', $base->overlay($donor)->value());
        self::assertSame('https://example.com/orders?new', $base->resolve($donor)->value());
        self::assertSame('https://example.com?old#top', $base->withPath('')->value());
        self::assertSame('https://example.com/orders#top', $base->withQuery(null)->value());
    }

    public function testReceiverPoliciesAndDonorCompletedState(): void {
        $base = HttpUri::parse(
            'HTTPS://EXAMPLE.COM/old',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
            SchemeAndHostCase::LowerCase,
        );
        $donor = HttpUri::parse('a//../b?');
        $before = $base->__serialize();

        $result = $base->overlay($donor);
        self::assertSame('https://example.com/a/b?', $result->value());
        self::assertSame($base->policies(), $result->policies());
        self::assertSame('a//../b?', $donor->value());
        self::assertSame($before, $base->__serialize());
        self::assertTrue($result->equalsIncludingPolicies(unserialize(serialize($result))));

        $donor = HttpUri::parse('HTTPS://EXAMPLE.COM/a//b', SchemeAndHostCase::LowerCase, RepeatedPathSlashes::Collapse);
        $preserve = HttpUri::parse('/old');
        $result = $preserve->overlay($donor);
        self::assertSame('https://example.com/a/b', $result->value());
        self::assertSame($preserve->policies(), $result->policies());
    }

    public function testRepeatedOverlaysUseLatestPresentValue(): void {
        $base = HttpUri::parse('/orders?old#top');
        $one  = HttpUri::parse('?new');
        $two  = HttpUri::parse('#');

        self::assertSame('/orders?new#', $base->overlay($one)->overlay($two)->value());
        self::assertSame('/orders?old#', $base->overlay($two)->value());
        self::assertTrue($base->overlay($one)->equalsIncludingPolicies($base->overlay($one)->overlay($one)));
    }

    #[DataProvider('invalidStructures')]
    public function testIncompatibleFinalStructuresAreRejected(string $receiver, string $donor, int $mask): void {
        $base  = HttpUri::parse($receiver);
        $patch = HttpUri::parse($donor);

        $this->expectException(InvalidArgumentException::class);

        $base->overlayOnly($patch, $mask);
    }

    public static function invalidStructures(): iterable {
        yield 'scheme without host' => ['/orders', 'https://example.com', Component::Scheme->value];
        yield 'userinfo without host' => ['/orders', '//user@example.com', Component::UserInfo->value];
        yield 'port without host' => ['/orders', '//example.com:0', Component::Port->value];
        yield 'authority-shaped path' => ['/orders', '//example.com//items', Component::Path->value];
    }

    public function testAuthorityShapedPathIsRejectedBeforeSlashCollapse(): void {
        $base  = HttpUri::parse('/orders', RepeatedPathSlashes::Collapse);
        $donor = HttpUri::parse('//example.com//items');

        $this->expectException(InvalidArgumentException::class);

        $base->overlayOnly($donor, Component::Path);
    }

    public function testAuthorityAndPathCanBeOverlaidTogetherBeforeSlashCollapse(): void {
        $base  = HttpUri::parse('/orders', RepeatedPathSlashes::Collapse);
        $donor = HttpUri::parse('//example.com//items');

        $result = $base->overlayOnly($donor, Component::Host, Component::Path);

        self::assertSame('//example.com/items', $result->value());
        self::assertSame($base->policies(), $result->policies());
        self::assertSame('/orders', $base->value());
        self::assertSame('//example.com//items', $donor->value());
    }

    #[DataProvider('retainedRootlessPathPolicies')]
    public function testHostOnlyOverlayAppliesPoliciesToRetainedPath(
        WhenRelativePathWithHost $relativePath,
        RepeatedPathSlashes      $slashes,
        ?string                  $expectedPath,
    ): void {
        $base  = HttpUri::parse('a//../b?old#top', $relativePath, $slashes);
        $donor = HttpUri::parse('//example.com/items?new#bottom');

        if ($expectedPath === null) {
            $this->expectException(InvalidArgumentException::class);

            $base->overlayOnly($donor, Component::Host);

            return;
        }

        $before = $base->__serialize();
        $result = $base->overlayOnly($donor, Component::Host);

        self::assertSame('//example.com' . $expectedPath . '?old#top', $result->value());
        self::assertSame($expectedPath, $result->path());
        self::assertSame($base->policies(), $result->policies());
        self::assertSame($before, $base->__serialize());
        self::assertSame('//example.com/items?new#bottom', $donor->value());
    }

    public static function retainedRootlessPathPolicies(): iterable {
        yield 'throw with preserve' => [WhenRelativePathWithHost::Throw, RepeatedPathSlashes::Preserve, null];
        yield 'throw with collapse' => [WhenRelativePathWithHost::Throw, RepeatedPathSlashes::Collapse, null];
        yield 'preserve dots with preserve' => [WhenRelativePathWithHost::ToAbsolutePreservingDots, RepeatedPathSlashes::Preserve, '/a//../b'];
        yield 'preserve dots with collapse' => [WhenRelativePathWithHost::ToAbsolutePreservingDots, RepeatedPathSlashes::Collapse, '/a/../b'];
        yield 'remove dots with preserve' => [WhenRelativePathWithHost::ToAbsoluteRemovingDots, RepeatedPathSlashes::Preserve, '/a/b'];
        yield 'remove dots with collapse' => [WhenRelativePathWithHost::ToAbsoluteRemovingDots, RepeatedPathSlashes::Collapse, '/b'];
    }

    public function testThrowPolicyRejectsRootlessPath(): void {
        $base = HttpUri::parse('//example.com', WhenRelativePathWithHost::Throw);
        $this->expectException(InvalidArgumentException::class);

        $base->overlay(HttpUri::parse('orders'));
    }

    #[DataProvider('invalidMasks')]
    public function testEveryMaskIsValidated(bool $only, int $mask): void {
        $base  = HttpUri::parse('/orders');
        $donor = HttpUri::parse('');

        $this->expectException(InvalidArgumentException::class);

        if ($only) {
            $base->overlayOnly($donor, Component::ALL, $mask);
        } else {
            $base->overlayExcept($donor, Component::ALL, $mask);
        }
    }

    public static function invalidMasks(): iterable {
        foreach ([true, false] as $only) {
            foreach ([-1, 128, 255, PHP_INT_MAX, PHP_INT_MIN] as $mask) {
                yield [$only, $mask];
            }
        }
    }

    public function testStrictScalarSelectorIsRejected(): void {
        $base = HttpUri::parse('/orders');
        $this->expectException(TypeError::class);

        $base->overlayExcept($base, false);
    }

    public function testOverlayExceptionRedactsDonor(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $base  = HttpUri::parse('/orders');
            $donor = HttpUri::parse('https://fixture-secret@example.com');

            $operations = [
                static fn() => $base->overlayOnly($donor, Component::UserInfo),
                static fn() => $base->overlayExcept($donor, -1),
            ];

            foreach ($operations as $operation) {
                try {
                    $operation();
                    self::fail('Expected InvalidArgumentException.');
                } catch (InvalidArgumentException $exception) {
                    self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
                    self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());

                    $redacted = 0;
                    foreach ($exception->getTrace() as $frame) {
                        if (($frame['class'] ?? null) === HttpUri::class && str_starts_with($frame['function'], 'overlay')) {
                            self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0]);
                            $redacted++;
                        }
                    }
                    self::assertGreaterThan(0, $redacted);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
}
