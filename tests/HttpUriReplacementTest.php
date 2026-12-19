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
use RuntimeException;
use SensitiveParameterValue;

final class HttpUriReplacementTest extends TestCase {

    public function testIndividualReplacementsPreserveRawValuesAndPresence(): void {
        $uri = HttpUri::parse('HTTP://user@EXAMPLE.COM:00443/a//?old#top');

        self::assertSame('HTTPS://user@EXAMPLE.COM:00443/a//?old#top', $uri->withScheme('HTTPS')->value());
        self::assertSame('HTTP://@EXAMPLE.COM:00443/a//?old#top', $uri->withUserInfo('')->value());
        self::assertSame('HTTP://EXAMPLE.COM:00443/a//?old#top', $uri->withUserInfo(null)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:443/a//?old#top', $uri->withPort(443)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:0/a//?old#top', $uri->withPort(0)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:/a//?old#top', $uri->withRawPort('')->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00080/a//?old#top', $uri->withRawPort('00080')->value());
        self::assertSame('HTTP://user@EXAMPLE.COM/a//?old#top', $uri->withPort(null)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00443/a//?#top', $uri->withQuery('')->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00443/a//#top', $uri->withQuery(null)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00443/a//?old#', $uri->withFragment('')->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00443/a//?old', $uri->withFragment(null)->value());
        self::assertSame('//user@EXAMPLE.COM:00443/a//?old#top', $uri->withScheme(null)->value());
        self::assertSame('HTTP://user@EXAMPLE.COM:00443/a//?old#top', $uri->value());
    }

    public function testDonorSelectionCopiesAbsenceWithoutChangingUnselectedFields(): void {
        $uri   = HttpUri::parse('http://localhost:8080/orders?page=2#');
        $donor = HttpUri::parse('https://example.com');

        self::assertSame('https://example.com/orders?page=2#', $uri->replaceFrom($donor, Component::ORIGIN)->value());
        self::assertSame('https://example.com:8080/orders?page=2#', $uri->replaceFrom($donor, Component::Host, Component::Scheme)->value());
        self::assertSame('https://example.com:8080/orders?page=2#', $uri->replaceFrom($donor, Component::ORIGIN & ~Component::Port->value)->value());
        self::assertSame('https://example.com:8080', $uri->replaceFromExcept($donor, Component::Port)->value());
        self::assertTrue($uri->equalsIncludingPolicies($uri->replaceFrom($donor)));
        self::assertTrue($uri->equalsIncludingPolicies($uri->replaceFromExcept($donor, Component::ALL)));
        self::assertTrue($donor->equals($uri->replaceFromExcept($donor)));

        $empty = HttpUri::parse('//example.com:?#');

        self::assertSame('http://localhost:/orders?#', $uri->replaceFrom($empty, Component::Port, Component::Query, Component::Fragment)->value());
        self::assertSame('http://localhost:8080/orders?page=2#', $uri->value());
    }

    public function testAtomicAuthorityRemoval(): void {
        $uri   = HttpUri::parse('https://user@example.com:8080/orders?');
        $donor = HttpUri::parse('/products');

        self::assertSame('/orders?', $uri->replaceFrom($donor, Component::Scheme, Component::AUTHORITY)->value());

        $this->expectException(InvalidArgumentException::class);

        $uri->replaceFrom($donor, Component::Host);
    }

    public function testDonorReplacementUsesReceiverPoliciesAfterCollectingComponents(): void {
        $receiver = HttpUri::parse(
            'HTTPS://EXAMPLE.COM/old',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
            SchemeAndHostCase::LowerCase,
        );
        $donor = HttpUri::parse('a//../b?');

        $changed = $receiver->replaceFrom($donor, Component::Path, Component::Query, Component::Path);

        self::assertSame('https://example.com/a/b?', $changed->value());
        self::assertSame($receiver->policies(), $changed->policies());
        self::assertSame('a//../b?', $donor->value());
        self::assertSame($changed->value(), $receiver->replaceFrom($donor, Component::Query, Component::Path)->value());
        self::assertSame('/b', HttpUri::parse('a//../b', RepeatedPathSlashes::Collapse, WhenRelativePathWithHost::ToAbsoluteRemovingDots)->withHost('example.com')->path());
    }

    public function testTransformationUsesRawValuesAndReceiverPolicies(): void {
        $uri = HttpUri::parse('HTTPS://Example.COM:00443/ORDERS?', SchemeAndHostCase::LowerCase);
        $seen = [];

        $changed = $uri->transform(Component::Port, static function (?string $value) use (&$seen): string {
            $seen[] = $value;

            return '0' . $value;
        });

        self::assertSame(['00443'], $seen);
        self::assertSame('https://example.com:000443/ORDERS?', $changed->value());
        self::assertSame('/orders', $uri->transform(Component::Path, strtolower(...))->path());
        self::assertSame('example.com', $uri->transform(Component::Host, strtoupper(...))->host());
        self::assertNull($uri->transform(Component::Query, static fn(string $value): ?string => null)->query());
        self::assertSame('', $uri->transform(Component::Fragment, static fn(?string $value): string => $value ?? '')->fragment());
        self::assertSame('', $uri->query());
        self::assertNull($uri->fragment());
    }

    public function testCallbackExceptionPropagatesUnchanged(): void {
        $exception = new RuntimeException('Fixture callback failure.');

        try {
            HttpUri::parse('/orders')->transform(Component::Path, static fn() => throw $exception);
            self::fail('Expected callback exception.');
        } catch (RuntimeException $actual) {
            self::assertSame($exception, $actual);
        }
    }

    #[DataProvider('invalidOperations')]
    public function testInvalidReplacementsAreRejected(callable $operation): void {
        $this->expectException(InvalidArgumentException::class);

        $operation();
    }

    public static function invalidOperations(): iterable {
        $uri = HttpUri::parse('https://example.com/a');
        yield 'scheme without host' => [static fn() => HttpUri::parse('/a')->withScheme('https')];
        yield 'unsupported scheme' => [static fn() => $uri->withScheme('ftp')];
        yield 'userinfo delimiter injection' => [static fn() => $uri->withUserInfo('fixture@other')];
        yield 'negative port' => [static fn() => $uri->withPort(-1)];
        yield 'invalid raw port' => [static fn() => $uri->withRawPort('8?fixture')];
        yield 'raw port overflow' => [static fn() => $uri->withRawPort((string) PHP_INT_MAX . '0')];
        yield 'query delimiter injection' => [static fn() => $uri->withQuery('fixture#other')];
        yield 'fragment syntax' => [static fn() => $uri->withFragment('%zz')];
        yield 'null path' => [static fn() => $uri->replace(Component::Path, null)];
        yield 'null transformed path' => [static fn() => $uri->transform(Component::Path, static fn() => null)];
        yield 'numeric transformed port' => [static fn() => $uri->transform(Component::Port, static fn() => 443)];
        yield 'array transformed query' => [static fn() => $uri->transform(Component::Query, static fn() => ['fixture'])];
        yield 'negative mask' => [static fn() => $uri->replaceFrom($uri, -1)];
        yield 'undefined mask' => [static fn() => $uri->replaceFromExcept($uri, Component::ALL + 1)];
        yield 'authority reinterpretation' => [static fn() => HttpUri::parse('//example.com//orders')->replaceFrom(HttpUri::parse(''), Component::Host)];
        yield 'reject rootless path under Throw' => [static fn() => HttpUri::parse('//example.com', WhenRelativePathWithHost::Throw)->replaceFrom(HttpUri::parse('a'), Component::Path)];
        yield 'invalid path before collapse' => [static fn() => HttpUri::parse('//example.com', RepeatedPathSlashes::Collapse, WhenRelativePathWithHost::ToAbsoluteRemovingDots)->replace(Component::Path, '%zz//../a')];
    }

    public function testReplacementExceptionFramesRedactRawArguments(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $uri = HttpUri::parse('https://example.com/orders');
            $operations = [
                static fn() => $uri->withQuery('fixture-secret#other'),
                static fn() => $uri->replace(Component::UserInfo, 'fixture-secret@other'),
                static fn() => $uri->replaceFrom(HttpUri::parse('https://fixture-secret@example.com'), Component::UserInfo, -1),
                static fn() => $uri->transform(Component::Path, static fn() => ['fixture-secret']),
            ];

            foreach ($operations as $operation) {
                try {
                    $operation();
                    self::fail('Expected InvalidArgumentException.');
                } catch (InvalidArgumentException $exception) {
                    self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
                    self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());

                    foreach ($exception->getTrace() as $frame) {
                        if (($frame['class'] ?? null) !== HttpUri::class) {
                            continue;
                        }

                        foreach ($frame['args'] ?? [] as $argument) {
                            self::assertTrue(
                                $argument instanceof SensitiveParameterValue
                                || $argument instanceof Component
                                || $argument instanceof \Notonza\PhpUriEx\Internal\HttpUriPolicies
                                || is_int($argument),
                            );
                        }
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
}
