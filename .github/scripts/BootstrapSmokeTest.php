<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Uri\Rfc3986\Uri;

final class BootstrapSmokeTest extends TestCase {

    public function testNativeUriIsAvailable(): void {

        self::assertTrue(extension_loaded('uri'));

        $uri = Uri::parse('https://example.invalid/bootstrap');

        self::assertInstanceOf(Uri::class, $uri);
        self::assertSame('https', $uri->getScheme());
    }
}
