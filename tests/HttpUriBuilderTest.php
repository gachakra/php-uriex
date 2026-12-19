<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\HttpUriBuilder;
use Notonza\PhpUriEx\Internal\HttpUriPolicies;
use Notonza\PhpUriEx\Internal\RawComponents;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SensitiveParameterValue;

final class HttpUriBuilderTest extends TestCase {

    public function testMutableFluentConstruction(): void {
        $builder = HttpUri::builder();

        self::assertInstanceOf(HttpUriBuilder::class, $builder);
        self::assertSame('', $builder->build()->value());
        self::assertSame($builder, $builder->scheme('HTTPS'));
        self::assertSame($builder, $builder->userInfo(''));
        self::assertSame($builder, $builder->port(8443));
        self::assertSame($builder, $builder->path('orders/'));
        self::assertSame($builder, $builder->query(''));
        self::assertSame($builder, $builder->fragment(''));
        self::assertSame($builder, $builder->host('EXAMPLE.COM'));

        $first = $builder->build();

        self::assertSame('HTTPS://@EXAMPLE.COM:8443/orders/?#', $first->value());
        self::assertSame($builder, $builder->rawPort('00443'));
        $second = $builder->userInfo(null)->query(null)->fragment(null)->build();

        self::assertSame('HTTPS://EXAMPLE.COM:00443/orders/', $second->value());
        self::assertSame('HTTPS://@EXAMPLE.COM:8443/orders/?#', $first->value());
        self::assertSame('HTTPS://EXAMPLE.COM:/orders/', $builder->rawPort('')->build()->value());
        self::assertSame('HTTPS://EXAMPLE.COM:0/orders/', $builder->port(0)->build()->value());
        self::assertSame('HTTPS://EXAMPLE.COM/orders/', $builder->port(null)->build()->value());
        self::assertSame('/orders/', $builder->host(null)->scheme(null)->path('/orders/')->build()->value());
    }

    public function testCloneAndNativeCloneBranchIndependently(): void {
        $base = HttpUri::builder()->scheme('https')->path('/Orders?invalid')->query('')->rawPort('00443');
        $first = $base->clone()->host('example.com')->path('/Orders');
        $second = (clone $base)->host('preview.example.com')->path('/Preview')
            ->withPolicies(SchemeAndHostCase::LowerCase);
        $base->host('EXAMPLE.ORG')->path('/Base');

        self::assertNotSame($base, $first);
        self::assertNotSame($base, $second);
        self::assertSame('https://example.com:00443/Orders?', $first->build()->value());
        self::assertSame('https://preview.example.com:00443/Preview?', $second->build()->value());
        self::assertSame('https://EXAMPLE.ORG:00443/Base?', $base->build()->value());

        $first->rawPort(null)->withPolicies(RepeatedPathSlashes::Collapse)->path('/a//b');

        self::assertSame('https://example.com/a/b?', $first->build()->value());
        self::assertSame('https://EXAMPLE.ORG:00443/Base?', $base->build()->value());
        self::assertSame(RepeatedPathSlashes::Preserve, $base->build()->policy(RepeatedPathSlashes::class));
        self::assertSame(SchemeAndHostCase::Preserve, $first->build()->policy(SchemeAndHostCase::class));
        self::assertSame(SchemeAndHostCase::LowerCase, $second->build()->policy(SchemeAndHostCase::class));
    }

    public function testBuildDefersPoliciesAndRetainsOriginalCandidates(): void {
        $builder = HttpUri::builder(
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
            SchemeAndHostCase::LowerCase,
        )->scheme('HTTPS')->path('a//../b')->host('EXAMPLE.COM');

        $first = $builder->build();

        self::assertSame('https://example.com/a/b', $first->value());
        self::assertTrue($first->equalsIncludingPolicies($builder->build()));
        self::assertSame($builder, $builder->withPolicies(
            WhenRelativePathWithHost::ToAbsolutePreservingDots,
            RepeatedPathSlashes::Preserve,
            SchemeAndHostCase::Preserve,
        ));
        self::assertSame('HTTPS://EXAMPLE.COM/a//../b', $builder->build()->value());
        self::assertSame('https://example.com/a/b', $first->value());

        $other = HttpUri::builder(
            RepeatedPathSlashes::Collapse,
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
        )->path('a//../b');

        self::assertSame('a/../b', $other->build()->value());
        self::assertSame('//example.com/a/b', $other->host('example.com')->build()->value());
        self::assertSame('//example.com/b', HttpUri::parse(
            'a//../b',
            RepeatedPathSlashes::Collapse,
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
        )->withHost('example.com')->value());
    }

    public function testBuilderAllowsIncompleteStateAndRecoveryAfterFailedBuild(): void {
        $builder = HttpUri::builder()->scheme('https')->path('/orders');

        try {
            $builder->build();
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            self::assertSame('https://example.com/orders', $builder->host('example.com')->build()->value());
        }

        $uri = HttpUri::parse('https://user@example.com:00443/orders?');
        $derived = $uri->toBuilder()->host(null)->port(null)->userInfo(null)->scheme(null);

        self::assertSame('/orders?', $derived->build()->value());
        self::assertSame('https://user@example.com:00443/orders?', $uri->value());
    }

    #[DataProvider('policyCombinations')]
    public function testDerivedBuilderPreservesRawPresenceAndPolicies(
        WhenRelativePathWithHost $pathPolicy,
        SchemeAndHostCase $casePolicy,
        RepeatedPathSlashes $slashPolicy,
    ): void {
        $uri = HttpUri::parse('HTTPS://@EXAMPLE.COM:00443/a//b?#', $pathPolicy, $casePolicy, $slashPolicy);
        $builder = $uri->toBuilder();

        self::assertTrue($uri->equalsIncludingPolicies($builder->build()));
        self::assertTrue($uri->equalsIncludingPolicies($builder->clone()->build()));
        self::assertSame($uri->rawPort(), $builder->build()->rawPort());
        self::assertSame('', $builder->build()->userInfo());
        self::assertSame('', $builder->build()->query());
        self::assertSame('', $builder->build()->fragment());
        self::assertSame($uri->policies(), $builder->host('example.org')->build()->policies());
        self::assertSame('00443', $uri->rawPort());
    }

    public static function policyCombinations(): iterable {
        foreach (WhenRelativePathWithHost::cases() as $path) {
            foreach (SchemeAndHostCase::cases() as $case) {
                foreach (RepeatedPathSlashes::cases() as $slashes) {
                    yield $path->name . '/' . $case->name . '/' . $slashes->name => [$path, $case, $slashes];
                }
            }
        }
    }

    #[DataProvider('invalidCandidates')]
    public function testRejectsInvalidCompletedCandidates(HttpUriBuilder $builder): void {
        $this->expectException(InvalidArgumentException::class);

        $builder->build();
    }

    public static function invalidCandidates(): iterable {
        yield 'scheme without host' => [HttpUri::builder()->scheme('https')];
        yield 'unsupported scheme' => [HttpUri::builder()->scheme('ftp')->host('example.com')];
        yield 'userinfo without host' => [HttpUri::builder()->userInfo('user')];
        yield 'port without host' => [HttpUri::builder()->port(443)];
        yield 'empty host' => [HttpUri::builder()->host('')];
        yield 'authority injection' => [HttpUri::builder()->path('//example.com/a')];
        yield 'host delimiter injection' => [HttpUri::builder()->host('user@example.com')];
        yield 'query delimiter injection' => [HttpUri::builder()->query('key#fragment')];
        yield 'raw port invalid' => [HttpUri::builder()->host('example.com')->rawPort('-1')];
        yield 'invalid path before conversion' => [HttpUri::builder(
            WhenRelativePathWithHost::ToAbsoluteRemovingDots, RepeatedPathSlashes::Collapse,
        )->host('example.com')->path('%zz//../a')];
        yield 'rootless path under Throw' => [HttpUri::builder(WhenRelativePathWithHost::Throw)->host('example.com')->path('a')];
    }

    public function testPolicyValidationIsImmediateAndFailedUpdateIsAtomic(): void {
        $builder = HttpUri::builder()->path('a//b');

        try {
            $builder->withPolicies(RepeatedPathSlashes::Collapse, RepeatedPathSlashes::Preserve);
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            self::assertSame('a//b', $builder->build()->value());
        }

        $this->expectException(InvalidArgumentException::class);

        HttpUri::builder(new class implements HttpUriPolicy {});
    }

    public function testBuildExceptionsRedactUriBearingLibraryArguments(): void {
        $original = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $builder = HttpUri::builder()->scheme('https')->host('example.com')
                ->userInfo('fixture-secret')->query('fixture-secret#invalid');

            try {
                $builder->build();
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                self::assertNull($exception->getPrevious());
                self::assertStringNotContainsString('fixture-secret', $exception->getMessage());
                self::assertStringNotContainsString('fixture-secret', $exception->getTraceAsString());
                $seen = false;

                foreach ($exception->getTrace() as $frame) {
                    if (!in_array($frame['class'] ?? null, [HttpUri::class, HttpUriBuilder::class, RawComponents::class], true)) {
                        continue;
                    }

                    foreach ($frame['args'] ?? [] as $argument) {
                        self::assertTrue($argument instanceof SensitiveParameterValue || $argument instanceof HttpUriPolicies);
                        $seen = $seen || $argument instanceof SensitiveParameterValue;
                    }
                }

                self::assertTrue($seen);
            }

            self::assertSame('https://fixture-secret@example.com?ok', $builder->query('ok')->build()->value());
        } finally {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
}
