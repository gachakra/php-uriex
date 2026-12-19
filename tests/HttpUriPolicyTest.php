<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class HttpUriPolicyTest extends TestCase {

    public function testDefaultsAndImmutablePartialPolicyChanges(): void {
        $original = HttpUri::parse('HTTPS://Example.COM/a/../Orders?');

        self::assertSame([
            WhenRelativePathWithHost::class => WhenRelativePathWithHost::ToAbsolutePreservingDots,
            SchemeAndHostCase::class        => SchemeAndHostCase::Preserve,
            RepeatedPathSlashes::class      => RepeatedPathSlashes::Preserve,
        ], $original->policies());
        self::assertSame(SchemeAndHostCase::Preserve, $original->policy(SchemeAndHostCase::class));

        $snapshot = $original->policies();
        $snapshot[SchemeAndHostCase::class] = SchemeAndHostCase::LowerCase;

        self::assertSame(SchemeAndHostCase::Preserve, $original->policy(SchemeAndHostCase::class));

        $lower = $original->withPolicies(SchemeAndHostCase::LowerCase);

        self::assertNotSame($original, $lower);
        self::assertSame('HTTPS://Example.COM/a/../Orders?', $original->value());
        self::assertSame('https://example.com/a/../Orders?', $lower->value());
        self::assertSame(WhenRelativePathWithHost::ToAbsolutePreservingDots, $lower->policy(WhenRelativePathWithHost::class));

        $changed = $lower->withPolicies(WhenRelativePathWithHost::Throw);

        self::assertSame($lower->value(), $changed->value());
        self::assertSame(SchemeAndHostCase::LowerCase, $changed->policy(SchemeAndHostCase::class));
        self::assertSame(WhenRelativePathWithHost::Throw, $changed->policy(WhenRelativePathWithHost::class));

        $preserve = $changed->withPolicies(SchemeAndHostCase::Preserve);

        self::assertSame($changed->value(), $preserve->value());
        self::assertSame('https://UPPER.EXAMPLE/a/../Orders?', $preserve->withHost('UPPER.EXAMPLE')->value());
        self::assertSame('https://upper.example/a/../Orders?', $changed->withHost('UPPER.EXAMPLE')->value());
        self::assertTrue($changed->equalsIncludingPolicies($changed->withPolicies()));
    }

    public function testPolicyArgumentOrderAndRawEquality(): void {
        $a = HttpUri::parse('HTTPS://Example.COM:00443/a?', SchemeAndHostCase::LowerCase, WhenRelativePathWithHost::Throw);
        $b = HttpUri::parse('HTTPS://Example.COM:00443/a?', WhenRelativePathWithHost::Throw, SchemeAndHostCase::LowerCase);
        $c = HttpUri::parse('https://example.com:00443/a?');

        self::assertTrue($a->equalsIncludingPolicies($b));
        self::assertTrue($a->equals($c));
        self::assertFalse($a->equalsIncludingPolicies($c));
        self::assertSame($a->policies(), $b->policies());
        self::assertSame($a->__serialize(), $b->__serialize());
        self::assertFalse($a->equals(HttpUri::parse('https://example.com:443/a?')));
        self::assertFalse($a->equals(HttpUri::parse('https://example.com:00443/a')));
        self::assertFalse(HttpUri::parse('//example.com:')->equals(HttpUri::parse('//example.com')));
        self::assertFalse(HttpUri::parse('/a#x')->equals(HttpUri::parse('/a#y')));
        self::assertFalse(HttpUri::parse('HTTPS://example.com')->equals(HttpUri::parse('https://example.com')));
        self::assertFalse(HttpUri::parse('/a%2f')->equals(HttpUri::parse('/a%2F')));
    }

    #[DataProvider('duplicatePolicyProvider')]
    public function testParseRejectsDuplicatePolicies(HttpUriPolicy $first, HttpUriPolicy $second): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/orders', $first, $second);
    }

    #[DataProvider('duplicatePolicyProvider')]
    public function testWithPoliciesRejectsDuplicatePolicies(HttpUriPolicy $first, HttpUriPolicy $second): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/orders')->withPolicies($first, $second);
    }

    public static function duplicatePolicyProvider(): iterable {
        yield 'identical relative-path policy' => [WhenRelativePathWithHost::Throw, WhenRelativePathWithHost::Throw];
        yield 'different relative-path policies' => [WhenRelativePathWithHost::Throw, WhenRelativePathWithHost::ToAbsoluteRemovingDots];
        yield 'identical case policy' => [SchemeAndHostCase::LowerCase, SchemeAndHostCase::LowerCase];
        yield 'different case policies' => [SchemeAndHostCase::Preserve, SchemeAndHostCase::LowerCase];
        yield 'identical slash policies' => [RepeatedPathSlashes::Collapse, RepeatedPathSlashes::Collapse];
        yield 'different slash policies' => [RepeatedPathSlashes::Preserve, RepeatedPathSlashes::Collapse];
    }

    public function testRejectsUnsupportedPolicyOnParse(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/orders', new class implements HttpUriPolicy {});
    }

    public function testRejectsUnsupportedPolicyOnUpdate(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/orders')->withPolicies(new class implements HttpUriPolicy {});
    }

    public function testRejectsUnsupportedPolicyLookup(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/orders')->policy(HttpUriPolicy::class);
    }

    #[DataProvider('caseProvider')]
    public function testCasePolicyPreservesOtherRawValues(string $input, string $expected): void {
        $uri = HttpUri::parse($input, SchemeAndHostCase::LowerCase);

        self::assertSame($expected, $uri->value());
        self::assertSame($expected, HttpUri::parse($input)->withPolicies(SchemeAndHostCase::LowerCase)->value());
        self::assertSame($expected, $uri->withPolicies(SchemeAndHostCase::Preserve)->value());
        self::assertSame(SchemeAndHostCase::LowerCase, $uri->policy(SchemeAndHostCase::class));
    }

    public static function caseProvider(): iterable {
        yield 'mixed percent triplets' => [
            'HTTPS://u%40ser:Pass@%4AEXAMPLE%4a.COM:00443/A%2F?Q=%2f#Part',
            'https://u%40ser:Pass@%4Aexample%4a.com:00443/A%2F?Q=%2f#Part',
        ];
        yield 'IPv6' => ['HTTPS://[2001:DB8::AB]:00443/Orders', 'https://[2001:db8::ab]:00443/Orders'];
        yield 'mapped IPv6' => ['HTTPS://[::FFFF:192.0.2.1]:?#', 'https://[::ffff:192.0.2.1]:?#'];
        yield 'network reference' => ['//EXAMPLE.COM/A?', '//example.com/A?'];
        yield 'relative reference' => ['../Orders?Q=Value#Part', '../Orders?Q=Value#Part'];
        yield 'empty reference' => ['', ''];
    }

    #[DataProvider('pathPolicyProvider')]
    public function testAddingHostUsesRelativePathPolicy(
        WhenRelativePathWithHost $policy,
        string                   $path,
        ?string                  $expected,
    ): void {
        $reference = HttpUri::parse($path, $policy);

        self::assertSame($path, $reference->value());

        if ($expected === null) {
            $this->expectException(InvalidArgumentException::class);
            $reference->withHost('example.com');
            return;
        }

        $result = $reference->withHost('example.com');

        self::assertSame('//example.com' . $expected, $result->value());
        self::assertSame($expected, $result->path());
        self::assertSame($reference->policies(), $result->policies());
        self::assertSame($path, $reference->value());
    }

    #[DataProvider('pathPolicyProvider')]
    public function testReplacingPathUsesRelativePathPolicy(
        WhenRelativePathWithHost $policy,
        string                   $path,
        ?string                  $expected,
    ): void {
        $uri = HttpUri::parse('HTTPS://user:fixture@[2001:DB8::1]:00443/Old?#', $policy);

        if ($expected === null) {
            $this->expectException(InvalidArgumentException::class);
            $uri->withPath($path);
            return;
        }

        $result = $uri->withPath($path);

        self::assertSame('HTTPS://user:fixture@[2001:DB8::1]:00443' . $expected . '?#', $result->value());
        self::assertSame($expected, $result->path());
        self::assertSame('00443', $result->rawPort());
        self::assertSame(443, $result->port());
        self::assertSame($uri->policies(), $result->policies());
        self::assertSame('HTTPS://user:fixture@[2001:DB8::1]:00443/Old?#', $uri->value());
    }

    public static function pathPolicyProvider(): iterable {
        $paths = [
            ['', '', '', ''],
            ['/', '/', '/', '/'],
            ['/a/../Orders', '/a/../Orders', '/a/../Orders', '/a/../Orders'],
            ['Orders', null, '/Orders', '/Orders'],
            ['./Orders', null, '/./Orders', '/Orders'],
            ['../Orders', null, '/../Orders', '/Orders'],
            ['a/../Orders', null, '/a/../Orders', '/Orders'],
            ['.', null, '/.', '/'],
            ['..', null, '/..', '/'],
            ['Orders/.', null, '/Orders/.', '/Orders/'],
            ['Orders/..', null, '/Orders/..', '/'],
            ['%2E%2e/Orders', null, '/%2E%2e/Orders', '/%2E%2e/Orders'],
            ['a//b', null, '/a//b', '/a//b'],
            ['a//../b', null, '/a//../b', '/a/b'],
            ['a/.//b', null, '/a/.//b', '/a//b'],
            ['a/../../Orders', null, '/a/../../Orders', '/Orders'],
        ];

        foreach ($paths as [$path, $reject, $preserve, $remove]) {
            yield 'Throw: ' . $path => [WhenRelativePathWithHost::Throw, $path, $reject];
            yield 'Preserve dots: ' . $path => [WhenRelativePathWithHost::ToAbsolutePreservingDots, $path, $preserve];
            yield 'Remove dots: ' . $path => [WhenRelativePathWithHost::ToAbsoluteRemovingDots, $path, $remove];
        }
    }

    public function testCombinedPoliciesAndUnrelatedRawComponents(): void {
        $reference = HttpUri::parse('../Orders?#', SchemeAndHostCase::LowerCase, WhenRelativePathWithHost::ToAbsoluteRemovingDots);
        $result    = $reference->withHost('%4AEXAMPLE%4a.COM');

        self::assertSame('//%4Aexample%4a.com/Orders?#', $result->value());
        self::assertSame($reference->policies(), $result->policies());
        self::assertSame('../Orders?#', $reference->value());
        self::assertSame('//example.com/a:b?#', $result->withHost('EXAMPLE.COM')->withPath('a:b')->value());
        self::assertSame('/Orders?#', $result->withHost(null)->value());
        self::assertSame('a/../Orders?#', HttpUri::parse('?#', WhenRelativePathWithHost::Throw)->withPath('a/../Orders')->value());
    }

    #[DataProvider('invalidComponentProvider')]
    public function testRejectsMalformedOrReinterpretedComponents(string $value, string $component, ?string $replacement): void {
        $uri = HttpUri::parse($value, SchemeAndHostCase::LowerCase, WhenRelativePathWithHost::ToAbsoluteRemovingDots);

        $this->expectException(InvalidArgumentException::class);

        if ($component === 'host') {
            $uri->withHost($replacement);
        } else {
            $uri->withPath($replacement ?? '');
        }
    }

    public static function invalidComponentProvider(): iterable {
        yield 'host containing port' => ['/Orders', 'host', 'example.com:443'];
        yield 'host containing userinfo' => ['/Orders', 'host', 'user@example.com'];
        yield 'host containing path' => ['/Orders', 'host', 'example.com/path'];
        yield 'host containing query' => ['/Orders', 'host', 'example.com?x'];
        yield 'host containing fragment' => ['/Orders', 'host', 'example.com#x'];
        yield 'empty host' => ['Orders', 'host', ''];
        yield 'malformed host escape' => ['/Orders', 'host', 'example%zz.com'];
        yield 'raw host NUL' => ['/Orders', 'host', "example.com\0"];
        yield 'scheme without host' => ['https://example.com/Orders', 'host', null];
        yield 'port without host' => ['//example.com:00443/Orders', 'host', null];
        yield 'userinfo without host' => ['//user@example.com/Orders', 'host', null];
        yield 'path would become host' => ['//example.com//Orders', 'host', null];
        yield 'hostless authority path' => ['/Orders', 'path', '//example.com/Orders'];
        yield 'hostless scheme-like path' => ['/Orders', 'path', 'foo:bar'];
        yield 'malformed percent before dot removal' => ['//example.com', 'path', 'bad%zz/../Orders'];
        yield 'raw NUL before dot removal' => ['//example.com', 'path', "bad\0/../Orders"];
        yield 'space before dot removal' => ['//example.com', 'path', 'bad path/../Orders'];
        yield 'query delimiter before dot removal' => ['//example.com', 'path', 'bad?x/../Orders'];
        yield 'fragment delimiter before dot removal' => ['//example.com', 'path', 'bad#x/../Orders'];
    }

    #[DataProvider('serializationPolicyProvider')]
    public function testVersionedSerializationRetainsEveryEffectiveSetting(
        WhenRelativePathWithHost $relativePath,
        string                   $relativeWire,
        SchemeAndHostCase        $case,
        string                   $caseWire,
    ): void {
        $uri = HttpUri::parse('HTTPS://[2001:DB8::1]:00443/Orders?#', $relativePath, $case);
        $raw = $case === SchemeAndHostCase::LowerCase
            ? 'https://[2001:db8::1]:00443/Orders?#'
            : 'HTTPS://[2001:DB8::1]:00443/Orders?#';

        self::assertSame([
            'version'  => 2,
            'raw'      => $raw,
            'policies' => [
                'WhenRelativePathWithHost' => $relativeWire,
                'SchemeAndHostCase'        => $caseWire,
                'RepeatedPathSlashes'      => 'Preserve',
            ],
        ], $uri->__serialize());

        $restored = unserialize(serialize($uri), ['allowed_classes' => [HttpUri::class]]);

        self::assertInstanceOf(HttpUri::class, $restored);
        self::assertTrue($uri->equalsIncludingPolicies($restored));
        self::assertSame($uri->__serialize(), $restored->__serialize());

        $reordered = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();
        $data      = $uri->__serialize();

        $reordered->__unserialize([
            'policies' => array_reverse($data['policies'], true),
            'raw'      => $data['raw'],
            'version'  => $data['version'],
        ]);

        self::assertTrue($uri->equalsIncludingPolicies($reordered));
    }

    public static function serializationPolicyProvider(): iterable {
        $relativePaths = [
            [WhenRelativePathWithHost::Throw, 'Throw'],
            [WhenRelativePathWithHost::ToAbsolutePreservingDots, 'ToAbsolutePreservingDots'],
            [WhenRelativePathWithHost::ToAbsoluteRemovingDots, 'ToAbsoluteRemovingDots'],
        ];

        foreach ($relativePaths as [$relativePath, $wire]) {
            yield $wire . ' preserve' => [$relativePath, $wire, SchemeAndHostCase::Preserve, 'Preserve'];
            yield $wire . ' lowercase' => [$relativePath, $wire, SchemeAndHostCase::LowerCase, 'LowerCase'];
        }
    }

    public function testLegacyRestorationUsesFixedDefaults(): void {
        foreach (['HTTPS://[2001:DB8::1]:00443/Orders?#', '../Orders?#'] as $value) {
            $uri = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

            $uri->__unserialize([
                'raw'      => $value,
                'policies' => ['SchemeAndHostCase' => 'LowerCase'],
                'extra'    => 'ignored',
            ]);

            self::assertSame($value, $uri->value());
            self::assertSame(WhenRelativePathWithHost::ToAbsolutePreservingDots, $uri->policy(WhenRelativePathWithHost::class));
            self::assertSame(SchemeAndHostCase::Preserve, $uri->policy(SchemeAndHostCase::class));
            self::assertSame(RepeatedPathSlashes::Preserve, $uri->policy(RepeatedPathSlashes::class));
        }
    }

    #[DataProvider('invalidVersionedDataProvider')]
    public function testRejectsInvalidVersionedData(array $data): void {
        $uri = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $uri->__unserialize($data);
    }

    public static function invalidVersionedDataProvider(): iterable {
        $data = [
            'version'  => 1,
            'raw'      => 'https://example.com/Orders',
            'policies' => [
                'WhenRelativePathWithHost' => 'Throw',
                'SchemeAndHostCase'        => 'LowerCase',
            ],
        ];

        yield 'null version' => [array_replace($data, ['version' => null])];
        yield 'unknown version' => [array_replace($data, ['version' => 3])];
        yield 'string version' => [array_replace($data, ['version' => '1'])];
        yield 'boolean version' => [array_replace($data, ['version' => true])];
        yield 'extra key' => [$data + ['extra' => true]];
        yield 'missing raw' => [array_diff_key($data, ['raw' => true])];
        yield 'missing policies' => [array_diff_key($data, ['policies' => true])];
        yield 'non-string raw' => [array_replace($data, ['raw' => 42])];
        yield 'non-array policies' => [array_replace($data, ['policies' => 'invalid'])];
        yield 'empty policies' => [array_replace($data, ['policies' => []])];
        yield 'missing policy type' => [array_replace($data, ['policies' => ['SchemeAndHostCase' => 'LowerCase']])];
        yield 'unknown policy type' => [array_replace($data, ['policies' => $data['policies'] + ['Other' => 'Other']])];
        yield 'unknown policy value' => [array_replace($data, ['policies' => array_replace($data['policies'], ['SchemeAndHostCase' => 'Other'])])];
        yield 'non-string policy value' => [array_replace($data, ['policies' => array_replace($data['policies'], ['SchemeAndHostCase' => 1])])];
        yield 'enum object instead of wire value' => [array_replace($data, ['policies' => array_replace($data['policies'], ['SchemeAndHostCase' => SchemeAndHostCase::LowerCase])])];
        yield 'uppercase host under lowercase invariant' => [array_replace($data, ['raw' => 'https://EXAMPLE.COM/Orders'])];
        yield 'uppercase scheme under lowercase invariant' => [array_replace($data, ['raw' => 'HTTPS://example.com/Orders'])];
        yield 'malformed reference' => [array_replace($data, ['raw' => '/bad%zz'])];
        yield 'unsupported URI' => [array_replace($data, ['raw' => 'ftp://example.com'])];
        yield 'empty host' => [array_replace($data, ['raw' => 'https:///Orders'])];
    }
}
