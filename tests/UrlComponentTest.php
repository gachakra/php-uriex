<?php

declare(strict_types=1);

namespace Tests;

use Notonza\PhpUriEx\UrlComponent;
use PHPUnit\Framework\TestCase;

final class UrlComponentTest extends TestCase {

    public function testComponentBitAssignmentsAndOrder(): void {
        self::assertSame([
            UrlComponent::SCHEME,
            UrlComponent::USER_INFO,
            UrlComponent::HOST,
            UrlComponent::PORT,
            UrlComponent::PATH,
            UrlComponent::QUERY,
            UrlComponent::FRAGMENT,
        ], UrlComponent::cases());

        self::assertSame(0b0000001, UrlComponent::SCHEME->value);
        self::assertSame(0b0000010, UrlComponent::USER_INFO->value);
        self::assertSame(0b0000100, UrlComponent::HOST->value);
        self::assertSame(0b0001000, UrlComponent::PORT->value);
        self::assertSame(0b0010000, UrlComponent::PATH->value);
        self::assertSame(0b0100000, UrlComponent::QUERY->value);
        self::assertSame(0b1000000, UrlComponent::FRAGMENT->value);
    }

    public function testCompositeMasks(): void {
        self::assertSame(0, UrlComponent::NONE);
        self::assertSame(
            UrlComponent::USER_INFO->value | UrlComponent::HOST->value | UrlComponent::PORT->value,
            UrlComponent::AUTHORITY,
        );
        self::assertSame(
            UrlComponent::SCHEME->value | UrlComponent::HOST->value | UrlComponent::PORT->value,
            UrlComponent::ORIGIN,
        );

        $mask = UrlComponent::NONE;

        foreach (UrlComponent::cases() as $component) {
            self::assertSame(0, $mask & $component->value);

            $mask |= $component->value;
        }

        self::assertSame($mask, UrlComponent::ALL);
        self::assertSame(
            UrlComponent::HOST->value | UrlComponent::PORT->value,
            UrlComponent::AUTHORITY & ~UrlComponent::USER_INFO->value,
        );
    }
}
