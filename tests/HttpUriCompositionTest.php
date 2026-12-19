<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use LogicException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\Composition\UriComposition;
use Notonza\PhpUriEx\Composition\UriCompositionTrait;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class HttpUriCompositionTest extends TestCase {

    #[DataProvider('compositionProvider')]
    public function testCompositionVocabularyAndExactProjection(HttpUriComposition $composition, int $mask, string $expected): void {
        $uri = HttpUri::parse(
            'HTTPS://user:fixture@Example.COM:00443/Orders/?page=2#top',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
        );

        self::assertInstanceOf(UriComposition::class, $composition);
        self::assertSame($mask, $composition->value);
        self::assertSame($mask, $composition->mask());

        $cases = [];

        foreach ([1, 2, 4, 8, 16, 32, 64] as $bit) {
            if (($mask & $bit) !== 0) {
                $cases[] = HttpUriComponent::from($bit);
            }
        }

        self::assertSame($cases, $composition->components());

        $result = $uri->as($composition);

        self::assertSame($expected, $result->value());
        self::assertSame($uri->policies(), $result->policies());
        self::assertSame($uri->componentsOnly($mask), $result->componentsOnly($mask));
        self::assertTrue($result->equalsIncludingPolicies($result->as($composition)));
        self::assertSame('HTTPS://user:fixture@Example.COM:00443/Orders/?page=2#top', $uri->value());
    }

    public static function compositionProvider(): iterable {
        yield 'Full' => [HttpUriComposition::Full, 127, 'HTTPS://user:fixture@Example.COM:00443/Orders/?page=2#top'];
        yield 'Origin' => [HttpUriComposition::Origin, 13, 'HTTPS://Example.COM:00443'];
        yield 'Origin_Path' => [HttpUriComposition::Origin_Path, 29, 'HTTPS://Example.COM:00443/Orders/'];
        yield 'Origin_Path_Query' => [HttpUriComposition::Origin_Path_Query, 61, 'HTTPS://Example.COM:00443/Orders/?page=2'];
        yield 'Authority' => [HttpUriComposition::Authority, 14, '//user:fixture@Example.COM:00443'];
        yield 'Authority_Path' => [HttpUriComposition::Authority_Path, 30, '//user:fixture@Example.COM:00443/Orders/'];
        yield 'Authority_Path_Query' => [HttpUriComposition::Authority_Path_Query, 62, '//user:fixture@Example.COM:00443/Orders/?page=2'];
        yield 'Host_Port' => [HttpUriComposition::Host_Port, 12, '//Example.COM:00443'];
        yield 'Host_Port_Path' => [HttpUriComposition::Host_Port_Path, 28, '//Example.COM:00443/Orders/'];
        yield 'Host_Port_Path_Query' => [HttpUriComposition::Host_Port_Path_Query, 60, '//Example.COM:00443/Orders/?page=2'];
        yield 'Path' => [HttpUriComposition::Path, 16, '/Orders/'];
        yield 'Path_Query' => [HttpUriComposition::Path_Query, 48, '/Orders/?page=2'];
        yield 'Path_Fragment' => [HttpUriComposition::Path_Fragment, 80, '/Orders/#top'];
        yield 'Path_Query_Fragment' => [HttpUriComposition::Path_Query_Fragment, 112, '/Orders/?page=2#top'];
        yield 'WithoutQuery' => [HttpUriComposition::WithoutQuery, 95, 'HTTPS://user:fixture@Example.COM:00443/Orders/#top'];
        yield 'WithoutFragment' => [HttpUriComposition::WithoutFragment, 63, 'HTTPS://user:fixture@Example.COM:00443/Orders/?page=2'];
    }

    public function testCompositionCaseSetMatchesContract(): void {
        self::assertSame(array_keys(iterator_to_array(self::compositionProvider())), array_column(HttpUriComposition::cases(), 'name'));
    }

    #[DataProvider('presenceProvider')]
    public function testCompositionPreservesPresence(string $input, HttpUriComposition $composition, string $expected): void {
        $uri    = HttpUri::parse($input);
        $result = $uri->as($composition);

        self::assertSame($expected, $result->value());
        self::assertSame($uri->componentsOnly($composition->mask()), $result->componentsOnly($composition->mask()));
        self::assertSame($uri->policies(), $result->policies());
    }

    public static function presenceProvider(): iterable {
        yield 'missing authority' => ['../Orders?#', HttpUriComposition::Origin, ''];
        yield 'missing authority retaining relative path' => ['../Orders?#', HttpUriComposition::Authority_Path, '../Orders'];
        yield 'relative path and empty query' => ['../Orders?#', HttpUriComposition::Path_Query, '../Orders?'];
        yield 'empty path query and fragment' => ['?#', HttpUriComposition::Path_Query_Fragment, '?#'];
        yield 'empty reference' => ['', HttpUriComposition::Full, ''];
        yield 'empty path' => ['https://example.com?#', HttpUriComposition::Path, ''];
        yield 'root path' => ['https://example.com/?#', HttpUriComposition::Path, '/'];
        yield 'missing scheme' => ['//Example.COM:0/Orders', HttpUriComposition::Origin, '//Example.COM:0'];
        yield 'absent port' => ['https://example.com/Orders', HttpUriComposition::Origin, 'https://example.com'];
        yield 'empty port' => ['https://example.com:/Orders', HttpUriComposition::Origin, 'https://example.com:'];
        yield 'empty userinfo and port' => ['HTTPS://@Example.COM:?#', HttpUriComposition::Authority, '//@Example.COM:'];
        yield 'IPv6 spelling' => ['HTTPS://[2001:DB8::1]:00443/Orders?#', HttpUriComposition::Host_Port_Path, '//[2001:DB8::1]:00443/Orders'];
        yield 'encoded delimiters' => ['https://example.com/a%2f%3F?x=%23#%2F', HttpUriComposition::Path_Query_Fragment, '/a%2f%3F?x=%23#%2F'];
        yield 'encoded host' => ['https://%45xample.COM/Orders', HttpUriComposition::Origin, 'https://%45xample.COM'];
        yield 'repeated slash with authority' => ['https://example.com//Orders?#', HttpUriComposition::Authority_Path, '//example.com//Orders'];
    }

    public function testPoliciesAreRetainedWithoutConversion(): void {
        $uri = HttpUri::parse(
            'HTTPS://[2001:DB8::1]:00443/a/../Orders?#',
            SchemeAndHostCase::LowerCase,
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
        );

        $result = $uri->as(HttpUriComposition::Origin_Path);

        self::assertSame('https://[2001:db8::1]:00443/a/../Orders', $result->value());
        self::assertSame($uri->policies(), $result->policies());
        self::assertSame('00443', $result->rawPort());
        self::assertSame(443, $result->port());
        self::assertTrue($uri->equalsIncludingPolicies($uri->as(HttpUriComposition::Full)));

        $relative = HttpUri::parse('../Orders?#', WhenRelativePathWithHost::Throw);
        self::assertSame('../Orders', $relative->as(HttpUriComposition::Path)->value());
        self::assertSame(WhenRelativePathWithHost::Throw, $relative->as(HttpUriComposition::Path)->policy(WhenRelativePathWithHost::class));
    }

    #[DataProvider('invalidCompositionProvider')]
    public function testRejectsReinterpretedPaths(HttpUriComposition $composition, WhenRelativePathWithHost $policy): void {
        $uri = HttpUri::parse('https://example.com//Orders?#', $policy);

        self::assertSame(['path' => '//Orders'], $uri->componentsOnly(HttpUriComponent::Path));

        $this->expectException(InvalidArgumentException::class);

        $uri->as($composition);
    }

    public static function invalidCompositionProvider(): iterable {
        foreach ([HttpUriComposition::Path, HttpUriComposition::Path_Query, HttpUriComposition::Path_Fragment, HttpUriComposition::Path_Query_Fragment] as $composition) {
            foreach (WhenRelativePathWithHost::cases() as $policy) {
                yield $composition->name . ': ' . $policy->name => [$composition, $policy];
            }
        }
    }

    public function testCompositionRejectsArbitraryMask(): void {
        $this->expectException(TypeError::class);

        HttpUri::parse('/Orders')->as(HttpUriComponent::ALL);
    }

    public function testCompositionRejectsOtherImplementation(): void {
        $composition = new class implements UriComposition {
            public function mask(): int {
                return 16;
            }

            public function components(): array {
                return [HttpUriComponent::Path];
            }
        };

        $this->expectException(TypeError::class);

        HttpUri::parse('/Orders')->as($composition);
    }

    public function testTraitRejectsNonEnumComposition(): void {
        $composition = new class {
            use UriCompositionTrait;

            protected static function componentCases(): array {
                return HttpUriComponent::cases();
            }
        };

        $this->expectException(LogicException::class);

        $composition->mask();
    }

    #[DataProvider('invalidTraitVocabularyProvider')]
    public function testTraitRejectsInvalidVocabulary(int $mask, array $cases): void {
        $composition = new class($mask, $cases) {
            use UriCompositionTrait;

            private static array $cases;

            public function __construct(private int $bits, array $cases) {
                self::$cases = $cases;
            }

            public function mask(): int {
                return $this->bits;
            }

            protected static function componentCases(): array {
                return self::$cases;
            }
        };

        $this->expectException(LogicException::class);

        $composition->components();
    }

    public static function invalidTraitVocabularyProvider(): iterable {
        yield 'unknown mask bit' => [128, HttpUriComponent::cases()];
        yield 'duplicate bit' => [1, [HttpUriComponent::Scheme, HttpUriComponent::Scheme]];
        yield 'composite component bit' => [13, [HttpUriComposition::Origin]];
        yield 'mixed component enum types' => [17, [HttpUriComponent::Scheme, HttpUriComposition::Path]];
        yield 'non-backed component' => [1, [SchemeAndHostCase::Preserve]];
    }
}
