<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Internal\HttpUriPolicies;
use Notonza\PhpUriEx\Internal\RawComponents;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SensitiveParameterValue;
use Uri\Rfc3986\Uri;

final class HttpUriExceptionTest extends TestCase {

    private string $originalIgnoreArgs;

    protected function setUp(): void {
        $this->originalIgnoreArgs = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        self::assertSame('0', ini_get('zend.exception_ignore_args'));
    }

    protected function tearDown(): void {
        ini_set('zend.exception_ignore_args', $this->originalIgnoreArgs);
    }

    public function testInvalidReferencesRedactExceptionArguments(): void {
        $references = [
            ['https://fixture-user:fixture-pass@example.com/fixture-path?key=fixture-query#fixture-fragment%zz', 'Invalid URI reference.'],
            ['ftp://fixture-user:fixture-pass@example.com/fixture-path?key=fixture-query#fixture-fragment', 'Only HTTP and HTTPS schemes are supported.'],
            ['https:/fixture-path?key=fixture-query#fixture-fragment', 'An HTTP URL authority requires a non-empty host.'],
            ["\0/fixture-path", 'Invalid URI reference.'],
            ["https://fixture-user:fixture-pass@example.com/fixture-path?key=fixture-query\0#fixture-fragment", 'Invalid URI reference.'],
            ["/fixture-path\0", 'Invalid URI reference.'],
        ];

        foreach ($references as [$value, $message]) {
            try {
                HttpUri::parse($value);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
                $this->assertRedactedTrace($exception, ['parseReference', 'parse']);
            }
        }
    }

    public function testInvalidDeserializationRedactsExceptionArguments(): void {
        $inputs = [
            [['raw' => ['fixture-query']], ['__unserialize']],
            [['raw' => 'https://example.com/fixture-path?key=fixture-query%zz'], ['parseReference', '__unserialize']],
            [['raw' => "https://fixture-user:fixture-pass@example.com/?key=fixture-query\0"], ['parseReference', '__unserialize']],
        ];

        foreach ($inputs as [$data, $expectedFrames]) {
            $uri = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

            try {
                $uri->__unserialize($data);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertRedactedTrace($exception, $expectedFrames);
            }
        }
    }

    public function testNativeUnserializeRedactsLibraryFrames(): void {
        $class   = HttpUri::class;
        $value   = "https://fixture-user:fixture-pass@example.com/?key=fixture-query\0";
        $payload = sprintf('O:%d:"%s":1:{s:3:"raw";%s}', strlen($class), $class, serialize($value));

        try {
            unserialize($payload, ['allowed_classes' => [HttpUri::class]]);
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Invalid URI reference.', $exception->getMessage());
            $this->assertRedactedTrace($exception, ['parseReference', '__unserialize'], checkRenderedTrace: false);

            // PHP owns the outer unserialize() frame; the library cannot redact its arguments.
            self::assertContains('unserialize', array_column($exception->getTrace(), 'function'));
        }
    }

    public function testEncodedNulAndOriginalRepresentationRemainUnchanged(): void {
        $value = 'HTTPS://fixture-user:fixture-pass@Example.COM:00443/fixture-path%00?key=fixture-query%00#fixture-fragment%00';
        $uri   = HttpUri::parse($value);

        self::assertSame($value, $uri->value());
        self::assertSame($value, (string) $uri);
        self::assertSame('fixture-user:fixture-pass', $uri->userInfo());
        self::assertSame('/fixture-path%00', $uri->path());
        self::assertSame('key=fixture-query%00', $uri->query());
        self::assertSame('fixture-fragment%00', $uri->fragment());
        self::assertSame([
            'version'  => 2,
            'raw'      => $value,
            'policies' => [
                'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
                'SchemeAndHostCase'        => 'Preserve',
                'RepeatedPathSlashes'      => 'Preserve',
            ],
        ], $uri->__serialize());

        $restored = unserialize(serialize($uri));

        self::assertInstanceOf(HttpUri::class, $restored);
        self::assertSame($value, $restored->value());
        self::assertSame($uri->__serialize(), $restored->__serialize());
    }

    public function testPolicyOperationsRedactMalformedCandidates(): void {
        $uri = HttpUri::parse(
            'HTTPS://fixture-user:fixture-pass@example.com:00443/?key=fixture-query#fixture-fragment',
            WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            SchemeAndHostCase::LowerCase,
        );

        $unsupported = new class implements HttpUriPolicy {
            public string $value = 'fixture-query';
        };

        $operations = [
            static fn() => $uri->withPath("fixture-path\0/../Orders"),
            static fn() => $uri->withPath('fixture-path%zz/../Orders'),
            static fn() => $uri->withPath('fixture-path?injected/../Orders'),
            static fn() => $uri->withHost('fixture-user@example.com'),
            static fn() => $uri->withHost('example.com:80'),
            static fn() => $uri->withPolicies($unsupported),
            static fn() => HttpUri::parse('/fixture-path', $unsupported),
            static fn() => $uri->policy('fixture-query'),
        ];

        foreach ($operations as $operation) {
            try {
                $operation();
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertPolicyTraceRedacted($exception);
            }
        }
    }

    public function testVersionedRestorationRedactsInvalidState(): void {
        $policies = [
            'WhenRelativePathWithHost' => 'ToAbsoluteRemovingDots',
            'SchemeAndHostCase'        => 'LowerCase',
        ];
        $inputs = [
            [
                'version'  => 1,
                'raw'      => 'HTTPS://fixture-user:fixture-pass@EXAMPLE.COM/fixture-path?key=fixture-query#fixture-fragment',
                'policies' => $policies,
            ],
            [
                'version'  => 1,
                'raw'      => '/fixture-path',
                'policies' => array_replace($policies, ['SchemeAndHostCase' => 'fixture-query']),
            ],
            [
                'version'  => 1,
                'raw'      => "/fixture-path\0",
                'policies' => $policies,
            ],
        ];

        foreach ($inputs as $data) {
            $uri = (new ReflectionClass(HttpUri::class))->newInstanceWithoutConstructor();

            try {
                $uri->__unserialize($data);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertPolicyTraceRedacted($exception);
            }
        }
    }

    private function assertPolicyTraceRedacted(InvalidArgumentException $exception): void {
        self::assertNull($exception->getPrevious());

        $redacted = 0;

        foreach ($exception->getTrace() as $frame) {
            self::assertNotSame(Uri::class, $frame['class'] ?? null);

            if (!in_array($frame['class'] ?? null, [HttpUri::class, RawComponents::class, HttpUriPolicies::class], true)) {
                continue;
            }

            foreach ($frame['args'] ?? [] as $argument) {
                if ($argument instanceof SensitiveParameterValue) {
                    $redacted++;
                    continue;
                }

                // Only closed component selectors and already validated settings may be visible.
                self::assertTrue(
                    $argument instanceof HttpUriPolicies
                        || $argument instanceof SchemeAndHostCase
                        || $argument instanceof WhenRelativePathWithHost
                        || $argument instanceof HttpUriComponent,
                    'Unexpected unredacted library argument.',
                );
            }
        }

        self::assertGreaterThan(0, $redacted);

        foreach (['fixture-user', 'fixture-pass', 'fixture-path', 'fixture-query', 'fixture-fragment'] as $marker) {
            self::assertStringNotContainsString($marker, $exception->getMessage());
            self::assertStringNotContainsString($marker, $exception->getTraceAsString());
        }
    }

    /**
     * @param list<string> $expectedFrames
     */
    private function assertRedactedTrace(InvalidArgumentException $exception, array $expectedFrames, bool $checkRenderedTrace = true): void {
        self::assertNull($exception->getPrevious());

        $frames = [];

        foreach ($exception->getTrace() as $frame) {
            // The native parser is not annotated as sensitive; its frame must not escape.
            self::assertNotSame(Uri::class, $frame['class'] ?? null);

            if (($frame['class'] ?? null) !== HttpUri::class) {
                continue;
            }

            $frames[] = $frame['function'];

            self::assertArrayHasKey('args', $frame);
            self::assertCount(1, $frame['args']);
            self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0]);
        }

        self::assertSame($expectedFrames, $frames);

        // Check the message and the rendered trace as well as the structured arguments.
        foreach (['fixture-user', 'fixture-pass', 'fixture-path', 'fixture-query', 'fixture-fragment'] as $marker) {
            self::assertStringNotContainsString($marker, $exception->getMessage());
            if ($checkRenderedTrace) {
                self::assertStringNotContainsString($marker, $exception->getTraceAsString());
            }
        }
    }
}
