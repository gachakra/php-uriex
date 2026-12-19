<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpUriComparisonTest extends TestCase {

    #[DataProvider('comparisonProvider')]
    public function testTrailingSlashComparison(string $left, string $right, bool $expected): void {
        $a = HttpUri::parse($left);
        $b = HttpUri::parse($right);

        self::assertSame($expected, $a->equalsWith($b, TrailingSlashComparison::Ignore));
        self::assertSame($expected, $b->equalsWith($a, TrailingSlashComparison::Ignore));
        self::assertSame($a->equals($b), $a->equalsWith($b, TrailingSlashComparison::Exact));
        self::assertTrue($a->equalsWith($a, TrailingSlashComparison::Ignore));
        self::assertTrue($b->equalsWith($b, TrailingSlashComparison::Ignore));
    }

    public static function comparisonProvider(): iterable {
        yield 'rooted path' => ['/orders', '/orders/', true];
        yield 'rootless path' => ['orders', 'orders///', true];
        yield 'trailing run' => ['/orders/', '/orders///', true];
        yield 'leading slash' => ['orders/', '/orders/', false];
        yield 'empty versus root' => ['', '/', false];
        yield 'authority empty versus root' => ['https://example.com', 'https://example.com/', false];
        yield 'network path empty versus root' => ['//example.com', '//example.com/', false];
        yield 'authority slash-only path' => ['https://example.com/', 'https://example.com///', true];
        yield 'network path slash-only path' => ['//example.com/', '//example.com///', true];
        yield 'interior slash' => ['/a//b/', '/a/b', false];
        yield 'repeated leading slash' => ['https://example.com//a/', 'https://example.com/a', false];
        yield 'encoded slash' => ['/orders%2F', '/orders/', false];
        yield 'encoded slash with trailing literal' => ['/orders%2F/', '/orders%2F', true];
        yield 'encoded spelling' => ['/orders%2f/', '/orders%2F', false];
        yield 'path case' => ['/Orders/', '/orders', false];
        yield 'literal dot segments' => ['/a/../orders/', '/orders', false];
        yield 'query slash' => ['/orders/?q=/', '/orders?q=', false];
        yield 'fragment slash' => ['/orders/#part/', '/orders#part', false];
        yield 'empty query' => ['/orders/?', '/orders', false];
        yield 'empty fragment' => ['/orders/#', '/orders', false];
        yield 'raw port spelling' => ['https://example.com:00443/orders/', 'https://example.com:443/orders', false];
        yield 'scheme case' => ['HTTPS://example.com/orders/', 'https://example.com/orders', false];
        yield 'host case' => ['https://Example.COM/orders/', 'https://example.com/orders', false];
        yield 'userinfo presence' => ['https://@example.com/orders/', 'https://example.com/orders', false];
        yield 'same query and fragment' => ['/orders/?q=/#part/', '/orders?q=/#part/', true];
    }

    public function testScopedComparisonAcrossEveryMask(): void {
        $a = HttpUri::parse('HTTPS://user@example.com:00443/Orders/?#');
        $b = HttpUri::parse('https://example.com:443/Orders#part');

        // Host and path are the only equal fields when trailing slashes are ignored.
        $different = HttpUriComponent::ALL & ~(HttpUriComponent::Host->value | HttpUriComponent::Path->value);

        for ($mask = 0; $mask <= HttpUriComponent::ALL; $mask++) {
            $complement = HttpUriComponent::ALL & ~$mask;

            self::assertSame(($mask & $different) === 0, $a->equalsOnlyWith($b, TrailingSlashComparison::Ignore, $mask));
            self::assertSame(($complement & $different) === 0, $a->equalsExceptWith($b, TrailingSlashComparison::Ignore, $mask));
            self::assertSame($a->equalsOnly($b, $mask), $a->equalsOnlyWith($b, TrailingSlashComparison::Exact, $mask));
            self::assertSame($a->equalsExcept($b, $mask), $a->equalsExceptWith($b, TrailingSlashComparison::Exact, $mask));
            self::assertSame($a->equalsOnlyWith($b, TrailingSlashComparison::Ignore, $mask), $b->equalsOnlyWith($a, TrailingSlashComparison::Ignore, $mask));
            self::assertSame($a->equalsExceptWith($b, TrailingSlashComparison::Ignore, $mask), $a->equalsOnlyWith($b, TrailingSlashComparison::Ignore, $complement));
        }

        self::assertTrue($a->equalsOnlyWith($b, TrailingSlashComparison::Ignore));
        self::assertTrue($a->equalsExceptWith($b, TrailingSlashComparison::Ignore, HttpUriComponent::ALL));
        self::assertSame($a->equalsWith($b, TrailingSlashComparison::Ignore), $a->equalsExceptWith($b, TrailingSlashComparison::Ignore));
        self::assertTrue($a->equalsOnlyWith($b, TrailingSlashComparison::Ignore, host: HttpUriComponent::Host, path: HttpUriComponent::Path, duplicate: HttpUriComponent::Host, none: HttpUriComponent::NONE));
    }

    public function testPathComparisonDoesNotDependOnAuthorityOrPolicy(): void {
        $a = HttpUri::parse('/', WhenRelativePathWithHost::Throw);
        $b = HttpUri::parse('https://example.com///');
        $c = HttpUri::parse('//example.com/', RepeatedPathSlashes::Collapse);
        $empty = HttpUri::parse('https://example.com');

        foreach ([$a, $b, $c] as $left) {
            foreach ([$a, $b, $c] as $right) {
                self::assertTrue($left->equalsOnlyWith($right, TrailingSlashComparison::Ignore, HttpUriComponent::Path));
            }
            self::assertFalse($left->equalsOnlyWith($empty, TrailingSlashComparison::Ignore, HttpUriComponent::Path));
        }

        $left  = HttpUri::parse('https://example.com/orders///');
        $right = HttpUri::parse('https://example.com/orders/', RepeatedPathSlashes::Collapse);
        $beforeLeft  = $left->__serialize();
        $beforeRight = $right->__serialize();

        self::assertTrue($left->equalsWith($right, TrailingSlashComparison::Ignore));
        self::assertFalse($left->equals($right));
        self::assertFalse($left->equalsIncludingPolicies($right));
        self::assertSame($beforeLeft, $left->__serialize());
        self::assertSame($beforeRight, $right->__serialize());
    }

    public function testEquivalenceRelation(): void {
        $groups = [
            ['', 'https://example.com'],
            ['/', 'https://example.com/', 'https://example.com///'],
            ['/orders', '/orders/', '/orders///'],
            ['orders', 'orders/', 'orders///'],
            ['/orders%2F', '/orders%2F/'],
            ['/a//b', '/a//b/'],
            ['/a/b', '/a/b/'],
        ];

        $values = [];
        foreach ($groups as $index => $references) {
            foreach ($references as $reference) {
                $values[] = [$index, HttpUri::parse($reference)];
            }
        }

        // Equality of the independently specified class IDs establishes the partition,
        // including reflexivity, symmetry and transitivity across these fixtures.
        foreach ($values as [$leftGroup, $left]) {
            foreach ($values as [$rightGroup, $right]) {
                self::assertSame(
                    $leftGroup === $rightGroup,
                    $left->equalsOnlyWith($right, TrailingSlashComparison::Ignore, HttpUriComponent::Path),
                );
            }
        }
    }

    #[DataProvider('invalidMaskProvider')]
    public function testInvalidMasksAreRejected(bool $only, TrailingSlashComparison $comparison, int $mask): void {
        $a = HttpUri::parse('/orders');
        $b = HttpUri::parse('/orders/');

        $this->expectException(InvalidArgumentException::class);

        if ($only) {
            $a->equalsOnlyWith($b, $comparison, HttpUriComponent::ALL, $mask);
        } else {
            $a->equalsExceptWith($b, $comparison, HttpUriComponent::ALL, $mask);
        }
    }

    public static function invalidMaskProvider(): iterable {
        foreach ([true, false] as $only) {
            foreach (TrailingSlashComparison::cases() as $comparison) {
                foreach ([-1, 128, 255] as $mask) {
                    yield [$only, $comparison, $mask];
                }
            }
        }
    }
}
