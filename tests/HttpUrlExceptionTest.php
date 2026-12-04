<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUrl;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SensitiveParameterValue;
use Uri\Rfc3986\Uri;

final class HttpUrlExceptionTest extends TestCase {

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
                HttpUrl::parse($value);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
                $this->assertRedactedTrace($exception, ['parse']);
            }
        }
    }

    public function testInvalidDeserializationRedactsExceptionArguments(): void {
        $inputs = [
            [['raw' => ['fixture-query']], ['__unserialize']],
            [['raw' => 'https://example.com/fixture-path?key=fixture-query%zz'], ['parse', '__unserialize']],
            [['raw' => "https://fixture-user:fixture-pass@example.com/?key=fixture-query\0"], ['parse', '__unserialize']],
        ];

        foreach ($inputs as [$data, $expectedFrames]) {
            $url = (new ReflectionClass(HttpUrl::class))->newInstanceWithoutConstructor();

            try {
                $url->__unserialize($data);
                self::fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertRedactedTrace($exception, $expectedFrames);
            }
        }
    }

    public function testNativeUnserializeRedactsLibraryFrames(): void {
        $class   = HttpUrl::class;
        $value   = "https://fixture-user:fixture-pass@example.com/?key=fixture-query\0";
        $payload = sprintf('O:%d:"%s":1:{s:3:"raw";%s}', strlen($class), $class, serialize($value));

        try {
            unserialize($payload, ['allowed_classes' => [HttpUrl::class]]);
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Invalid URI reference.', $exception->getMessage());
            $this->assertRedactedTrace($exception, ['parse', '__unserialize'], checkRenderedTrace: false);

            // PHP owns the outer unserialize() frame; the library cannot redact its arguments.
            self::assertContains('unserialize', array_column($exception->getTrace(), 'function'));
        }
    }

    public function testEncodedNulAndOriginalRepresentationRemainUnchanged(): void {
        $value = 'HTTPS://fixture-user:fixture-pass@Example.COM:00443/fixture-path%00?key=fixture-query%00#fixture-fragment%00';
        $url   = HttpUrl::parse($value);

        self::assertSame($value, $url->value());
        self::assertSame($value, (string) $url);
        self::assertSame('fixture-user:fixture-pass', $url->userInfo());
        self::assertSame('/fixture-path%00', $url->path());
        self::assertSame('key=fixture-query%00', $url->query());
        self::assertSame('fixture-fragment%00', $url->fragment());
        self::assertSame(['raw' => $value], $url->__serialize());

        $restored = unserialize(serialize($url));

        self::assertInstanceOf(HttpUrl::class, $restored);
        self::assertSame($value, $restored->value());
        self::assertSame($url->__serialize(), $restored->__serialize());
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

            if (($frame['class'] ?? null) !== HttpUrl::class) {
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
