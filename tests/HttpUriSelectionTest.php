<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Component\UriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class HttpUriSelectionTest extends TestCase {

    public function testComponentVocabulary(): void {
        $names = ['Scheme', 'UserInfo', 'Host', 'Port', 'Path', 'Query', 'Fragment'];
        $bits  = [1, 2, 4, 8, 16, 32, 64];

        self::assertSame($names, array_column(UriComponent::cases(), 'name'));
        self::assertSame($names, array_column(HttpUriComponent::cases(), 'name'));
        self::assertSame($bits, array_column(UriComponent::cases(), 'value'));
        self::assertSame($bits, array_column(HttpUriComponent::cases(), 'value'));

        foreach (HttpUriComponent::cases() as $component) {
            self::assertNotSame(UriComponent::from($component->value), $component);
        }

        self::assertSame(0, UriComponent::NONE);
        self::assertSame(14, UriComponent::AUTHORITY);
        self::assertSame(127, UriComponent::ALL);
        self::assertSame(0, HttpUriComponent::NONE);
        self::assertSame(14, HttpUriComponent::AUTHORITY);
        self::assertSame(13, HttpUriComponent::ORIGIN);
        self::assertSame(127, HttpUriComponent::ALL);
    }

    public function testRawAccessAndSnapshot(): void {
        $uri = HttpUri::parse('HTTPS://@Example.COM:00443/Orders/?#');

        $expected = [
            'scheme'   => 'HTTPS',
            'userInfo' => '',
            'host'     => 'Example.COM',
            'port'     => '00443',
            'path'     => '/Orders/',
            'query'    => '',
            'fragment' => '',
        ];

        self::assertSame($expected, $uri->components());

        foreach (HttpUriComponent::cases() as $index => $component) {
            self::assertSame(array_values($expected)[$index], $uri->component($component));
        }

        $snapshot = $uri->components();
        $snapshot['host'] = 'other.example';

        self::assertSame($expected, $uri->components());
        self::assertSame(443, $uri->port());
        self::assertSame(443, $uri->effectivePort());
    }

    public function testEveryMaskAndScopedEquality(): void {
        $left = HttpUri::parse('HTTPS://user:fixture@Example.COM:00443/Orders/?#');
        $right = HttpUri::parse('https://Example.COM:443/Orders/?#part', WhenRelativePathWithHost::Throw);
        $leftValues = [
            'scheme'   => 'HTTPS',
            'userInfo' => 'user:fixture',
            'host'     => 'Example.COM',
            'port'     => '00443',
            'path'     => '/Orders/',
            'query'    => '',
            'fragment' => '',
        ];
        $rightValues = [
            'scheme'   => 'https',
            'userInfo' => null,
            'host'     => 'Example.COM',
            'port'     => '443',
            'path'     => '/Orders/',
            'query'    => '',
            'fragment' => 'part',
        ];

        for ($mask = 0; $mask <= 127; $mask++) {
            $only       = [];
            $except     = [];
            $rightOnly  = [];
            $rightExcept = [];
            $bit        = 1;

            foreach ($leftValues as $key => $value) {
                if (($mask & $bit) !== 0) {
                    $only[$key]      = $value;
                    $rightOnly[$key] = $rightValues[$key];
                } else {
                    $except[$key]      = $value;
                    $rightExcept[$key] = $rightValues[$key];
                }

                $bit *= 2;
            }

            self::assertSame($only, $left->componentsOnly($mask));
            self::assertSame($except, $left->componentsExcept($mask));
            self::assertSame($only === $rightOnly, $left->equalsOnly($right, $mask));
            self::assertSame($except === $rightExcept, $left->equalsExcept($right, $mask));
            self::assertSame($left->equalsOnly($right, $mask), $right->equalsOnly($left, $mask));
            self::assertSame($left->equalsExcept($right, $mask), $right->equalsExcept($left, $mask));
        }

        self::assertSame($left->equals($right), $left->equalsOnly($right, HttpUriComponent::ALL));
        self::assertSame($left->equals($right), $left->equalsExcept($right));
        self::assertTrue($left->equalsOnly($right));
        self::assertTrue($left->equalsExcept($right, HttpUriComponent::ALL));
    }

    public function testMixedMasksAndCasesAreOrderIndependent(): void {
        $uri = HttpUri::parse('HTTPS://user@example.com:00443/Orders/?page=2#top');

        self::assertSame([
            'scheme' => 'HTTPS',
            'host'   => 'example.com',
            'port'   => '00443',
            'path'   => '/Orders/',
        ], $uri->componentsOnly(HttpUriComponent::Path, HttpUriComponent::ORIGIN, HttpUriComponent::Host, HttpUriComponent::NONE));

        self::assertSame([
            'userInfo' => 'user',
            'query'    => 'page=2',
            'fragment' => 'top',
        ], $uri->componentsExcept(HttpUriComponent::ORIGIN, HttpUriComponent::Path, HttpUriComponent::Path));

        self::assertSame([], $uri->componentsOnly());
        self::assertSame([], $uri->componentsOnly(HttpUriComponent::NONE));
        self::assertSame($uri->components(), $uri->componentsOnly(HttpUriComponent::ALL, HttpUriComponent::Path));
        self::assertSame($uri->components(), $uri->componentsExcept());
        self::assertSame($uri->components(), $uri->componentsExcept(HttpUriComponent::NONE));
        self::assertSame([], $uri->componentsExcept(HttpUriComponent::ALL));

        self::assertSame(
            $uri->componentsOnly(HttpUriComponent::Path, HttpUriComponent::Query),
            $uri->componentsOnly(query: HttpUriComponent::Query, path: HttpUriComponent::Path),
        );
    }

    public function testAbsentEmptyAndUnselectedRemainDistinct(): void {
        $absent = HttpUri::parse('//example.com');
        $empty  = HttpUri::parse('//@example.com:?#');

        self::assertSame([
            'userInfo' => null,
            'port'     => null,
            'path'     => '',
            'query'    => null,
            'fragment' => null,
        ], $absent->componentsExcept(HttpUriComponent::Scheme, HttpUriComponent::Host));

        self::assertSame([
            'userInfo' => '',
            'port'     => '',
            'path'     => '',
            'query'    => '',
            'fragment' => '',
        ], $empty->componentsExcept(HttpUriComponent::Scheme, HttpUriComponent::Host));

        self::assertSame(['host' => 'example.com'], $empty->componentsOnly(HttpUriComponent::Host));
        self::assertSame(['scheme' => null], $empty->componentsOnly(HttpUriComponent::Scheme));
        self::assertSame(['path' => ''], HttpUri::parse('')->componentsOnly(HttpUriComponent::Path));
        self::assertFalse($absent->equalsOnly($empty, HttpUriComponent::Port));
        self::assertFalse($absent->equalsOnly($empty, HttpUriComponent::Query));
        self::assertTrue($absent->equalsOnly($empty, HttpUriComponent::Host, HttpUriComponent::Path));
        self::assertFalse(HttpUri::parse('https://example.com')->equalsOnly(HttpUri::parse('https://example.com:443'), HttpUriComponent::ORIGIN));
        self::assertFalse(HttpUri::parse('/Orders')->equalsOnly(HttpUri::parse('/Orders/'), HttpUriComponent::Path));
    }

    public function testScopedEqualityDoesNotApplyPolicies(): void {
        $a = HttpUri::parse('https://example.com/Orders?', SchemeAndHostCase::LowerCase);
        $b = HttpUri::parse('https://example.com/Orders?', WhenRelativePathWithHost::Throw);
        $c = HttpUri::parse('https://example.com/Orders?#');

        self::assertTrue($a->equalsOnly($b, HttpUriComponent::ALL));
        self::assertTrue($a->equalsExcept($b));
        self::assertFalse($a->equalsIncludingPolicies($b));
        self::assertFalse($a->equalsOnly($c, HttpUriComponent::Fragment));
        self::assertTrue($a->equalsExcept($c, HttpUriComponent::Fragment));
    }

    #[DataProvider('invalidMaskProvider')]
    public function testRejectsInvalidMasks(string $operation, int $mask): void {
        $uri = HttpUri::parse('/Orders');

        $this->expectException(InvalidArgumentException::class);

        match ($operation) {
            'only'         => $uri->componentsOnly(HttpUriComponent::ALL, $mask),
            'except'       => $uri->componentsExcept(HttpUriComponent::ALL, $mask),
            'equalsOnly'   => $uri->equalsOnly($uri, HttpUriComponent::ALL, $mask),
            'equalsExcept' => $uri->equalsExcept($uri, HttpUriComponent::ALL, $mask),
        };
    }

    public static function invalidMaskProvider(): iterable {
        foreach (['only', 'except', 'equalsOnly', 'equalsExcept'] as $operation) {
            foreach ([-1, PHP_INT_MIN, 128, 129, 255, PHP_INT_MAX] as $mask) {
                yield $operation . ': ' . $mask => [$operation, $mask];
            }
        }
    }

    public function testSingleAccessorRejectsMask(): void {
        $this->expectException(TypeError::class);

        HttpUri::parse('/Orders')->component(HttpUriComponent::ALL);
    }

    public function testSelectionRejectsOtherEnumIdentity(): void {
        $this->expectException(TypeError::class);

        HttpUri::parse('/Orders')->componentsOnly(UriComponent::Path);
    }
}
