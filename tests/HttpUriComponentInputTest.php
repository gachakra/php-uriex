<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use Notonza\PhpUriEx\UriPath;
use Notonza\PhpUriEx\UriQuery;
use PHPUnit\Framework\TestCase;
use TypeError;

final class HttpUriComponentInputTest extends TestCase {

    public function testImmutableReplacementAcceptsComponentValues(): void {
        $uri   = HttpUri::parse('https://example.com/old?before#top');
        $path  = UriPath::parse('/a%2Fb//');
        $query = UriQuery::parse('tag=php&tag=uri&flag&empty=');

        $result = $uri->withPath(path: $path)->withQuery(query: $query);

        self::assertSame('https://example.com/a%2Fb//?tag=php&tag=uri&flag&empty=#top', $result->value());
        self::assertTrue($uri->withPath($path->value())->withQuery($query->value())->equalsIncludingPolicies($result));
        self::assertSame('https://example.com/old?before#top', $uri->value());
        self::assertSame('/a%2Fb//', $path->value());
        self::assertSame('tag=php&tag=uri&flag&empty=', $query->value());
        self::assertSame('https://example.com?before#top', $uri->withPath(UriPath::parse(''))->value());
        self::assertSame('https://example.com/old?#top', $uri->withQuery(UriQuery::parse(''))->value());
        self::assertSame('https://example.com/old#top', $uri->withQuery(null)->value());
    }

    public function testReceiverPoliciesApplyToRawComponentValue(): void {
        $uri = HttpUri::parse(
            'https://example.com/old',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
        );
        $path = UriPath::parse('a//../b');

        $result = $uri->withPath($path);

        self::assertSame('https://example.com/a/b', $result->value());
        self::assertTrue($uri->withPath($path->value())->equalsIncludingPolicies($result));
        self::assertSame('a//../b', $path->value());
    }

    public function testStandalonePathDoesNotBypassEnclosingUriValidation(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/old')->withPath(UriPath::parse('//orders'));
    }

    public function testBuilderStoresRawCandidateAndDefersPolicies(): void {
        $path    = UriPath::parse('a//../b');
        $query   = UriQuery::parse('q=a%2Fb&flag');
        $builder = HttpUri::builder(
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            RepeatedPathSlashes::Collapse,
        );

        self::assertSame($builder, $builder->path(path: $path));
        self::assertSame($builder, $builder->query(query: $query));
        $first = $builder->host('example.com')->build();
        $next  = $builder->clone()
            ->withPolicies(WhenRelativePathWithHost::ToAbsolutePreservingDots, RepeatedPathSlashes::Preserve)
            ->build();

        self::assertSame('//example.com/a/b?q=a%2Fb&flag', $first->value());
        self::assertSame('//example.com/a//../b?q=a%2Fb&flag', $next->value());
        self::assertSame($first->value(), $builder->build()->value());
        self::assertSame('//example.com/a/b?', $builder->clone()->query(UriQuery::parse(''))->build()->value());
        self::assertSame('//example.com/a/b', $builder->clone()->query(null)->build()->value());
        self::assertSame('//example.com?q=a%2Fb&flag', $builder->clone()->path(UriPath::parse(''))->build()->value());
    }

    public function testBuilderCanRepairStandalonePathRoleBeforeBuilding(): void {
        $builder = HttpUri::builder()->path(UriPath::parse('//orders'));
        try {
            $builder->build();
            self::fail('Expected incompatible hostless path to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertSame('//example.com//orders', $builder->host('example.com')->build()->value());
        }
    }

    public function testDedicatedPathSetterRejectsQueryValue(): void {
        $this->expectException(TypeError::class);

        HttpUri::parse('/old')->withPath(UriQuery::parse('flag'));
    }

    public function testGenericReplacementRemainsScalar(): void {
        $this->expectException(TypeError::class);

        HttpUri::parse('/old')->replace(HttpUriComponent::Path, UriPath::parse('/new'));
    }

    public function testGenericTransformationDoesNotAcceptObjectResult(): void {
        $this->expectException(InvalidArgumentException::class);

        HttpUri::parse('/old')->transform(HttpUriComponent::Path, static fn(string $path): UriPath => UriPath::parse('/new'));
    }
}
