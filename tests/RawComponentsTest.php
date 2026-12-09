<?php

declare(strict_types=1);

namespace Tests;

use Notonza\PhpUriEx\Internal\RawComponents;
use PHPUnit\Framework\TestCase;

final class RawComponentsTest extends TestCase {

    public function testAtomicUpdateDistinguishesOmittedNullAndEmptyFields(): void {
        $original = new RawComponents('HTTP', 'fixture', 'example.com', '00443', '/orders//', 'page=2', 'top');
        $updated  = $original->withComponents([
            'scheme'   => null,
            'userInfo' => null,
            'port'     => '',
            'query'    => '',
            'fragment' => null,
        ]);

        self::assertSame([
            'scheme'   => null,
            'userInfo' => null,
            'host'     => 'example.com',
            'port'     => '',
            'path'     => '/orders//',
            'query'    => '',
            'fragment' => null,
        ], $updated->all());
        self::assertSame('//example.com:/orders//?', $updated->render());
        self::assertSame('HTTP://fixture@example.com:00443/orders//?page=2#top', $original->render());
        self::assertTrue($original->equals($original->withComponents([])));
    }

    public function testIntermediateTupleDoesNotApplyPoliciesOrStructuralRepair(): void {
        $original = new RawComponents(null, null, null, null, '', null, null);
        $partial  = $original->withComponents([
            'scheme' => 'HTTPS',
            'path'   => 'a//../b',
            'query'  => '',
        ]);

        self::assertSame('HTTPS', $partial->scheme);
        self::assertNull($partial->host);
        self::assertSame('a//../b', $partial->path);
        self::assertSame('', $partial->query);

        $candidate = $partial->withHost('EXAMPLE.COM');

        self::assertSame('EXAMPLE.COM', $candidate->host);
        self::assertSame('a//../b', $candidate->path);
        self::assertNull($partial->host);
        self::assertSame('', $original->path);
    }

    public function testExistingTupleUpdatesRetainOtherRawFields(): void {
        $original = new RawComponents('HTTP', '', 'EXAMPLE.COM', '00080', '/a//', '', '');

        self::assertTrue($original->withHost('example.org')->equals(
            $original->withComponents(['host' => 'example.org']),
        ));
        self::assertTrue($original->withPath('')->equals(
            $original->withComponents(['path' => '']),
        ));
        self::assertTrue($original->withSchemeAndHost('http', 'example.com')->equals(
            $original->withComponents(['scheme' => 'http', 'host' => 'example.com']),
        ));
        self::assertSame('HTTP://@EXAMPLE.COM:00080/a//?#', $original->render());
    }
}
