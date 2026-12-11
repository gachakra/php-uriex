<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use Notonza\PhpUriEx\UriPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SensitiveParameterValue;

final class UriPathHierarchyTest extends TestCase {

    #[DataProvider('parents')]
    public function testParent(string $raw, ?string $expected): void {
        $path = UriPath::parse($raw);

        self::assertSame($expected, $path->parent()?->value());
        self::assertSame($raw, $path->value());

        if ($expected !== null) {
            $parent = UriPath::parse($expected);

            self::assertTrue($parent->isParentOf($path));
            self::assertTrue($path->isChildOf($parent));
            self::assertTrue($parent->isAncestorOf($path));
            self::assertTrue($path->isDescendantOf($parent));
        }
    }

    public static function parents(): iterable {
        yield 'empty' => ['', null];
        yield 'root' => ['/', null];
        yield 'single relative' => ['a', null];
        yield 'first rooted' => ['/a', '/'];
        yield 'relative child' => ['a/b', 'a'];
        yield 'rooted child' => ['/a/b', '/a'];
        yield 'trailing empty' => ['/a/', '/a'];
        yield 'relative trailing empty' => ['a/', 'a'];
        yield 'interior empty' => ['/a//b', '/a/'];
        yield 'double root' => ['//', '/'];
        yield 'leading empty' => ['//a', '/'];
        yield 'triple root' => ['///', '//'];
        yield 'two leading empties' => ['///a', '//'];
        yield 'encoded separator' => ['/a%2Fb', '/'];
        yield 'relative encoded separator' => ['a%2Fb', null];
        yield 'literal dot' => ['/a/.', '/a'];
        yield 'literal parent dot' => ['/a/..', '/a'];
        yield 'relative dots' => ['../a', '..'];
        yield 'encoded dot' => ['/a/%2e', '/a'];
        yield 'colon' => ['a:b/c', 'a:b'];
        yield 'zero' => ['0', null];
    }

    #[DataProvider('relationships')]
    public function testRelationships(string $ancestor, string $descendant, bool $parent, bool $related): void {
        $a = UriPath::parse($ancestor);
        $b = UriPath::parse($descendant);

        self::assertSame($parent, $a->isParentOf($b));
        self::assertSame($parent, $a->isParentOf($descendant));
        self::assertSame($parent, $b->isChildOf($a));
        self::assertSame($parent, $b->isChildOf($ancestor));
        self::assertSame($related, $a->isAncestorOf($b));
        self::assertSame($related, $a->isAncestorOf($descendant));
        self::assertSame($related, $b->isDescendantOf($a));
        self::assertSame($related, $b->isDescendantOf($ancestor));
    }

    public static function relationships(): iterable {
        yield 'immediate' => ['/a', '/a/b', true, true];
        yield 'deeper' => ['/a', '/a/b/c', false, true];
        yield 'not character prefix' => ['/a', '/ab/c', false, false];
        yield 'strict self' => ['/a', '/a', false, false];
        yield 'root self' => ['/', '/', false, false];
        yield 'root direct' => ['/', '/a', true, true];
        yield 'root deep' => ['/', '/a/b', false, true];
        yield 'root leading empty' => ['/', '//a', true, true];
        yield 'root double root' => ['/', '//', true, true];
        yield 'root triple root' => ['/', '///', false, true];
        yield 'rootless not rooted' => ['a', '/a/b', false, false];
        yield 'rooted not rootless' => ['/a', 'a/b', false, false];
        yield 'root not relative' => ['/', 'a', false, false];
        yield 'empty not root' => ['', '/', false, false];
        yield 'empty not relative' => ['', 'a', false, false];
        yield 'empty self' => ['', '', false, false];
        yield 'root not empty' => ['/', '', false, false];
        yield 'relative' => ['a', 'a/b', true, true];
        yield 'trailing empty is child' => ['/a', '/a/', true, true];
        yield 'trailing empty not ordinary parent' => ['/a/', '/a/b', false, false];
        yield 'trailing empty matches empty segment' => ['/a/', '/a//b', true, true];
        yield 'repeated boundary' => ['//', '///a', true, true];
        yield 'encoded slash not separator' => ['/a', '/a%2Fb', false, false];
        yield 'encoded slash as data' => ['/a%2Fb', '/a%2Fb/c', true, true];
        yield 'percent spelling' => ['/a%2f', '/a%2F/b', false, false];
        yield 'case' => ['/A', '/a/b', false, false];
        yield 'literal dot' => ['/a', '/a/../b', false, true];
        yield 'encoded dot' => ['/a/%2e', '/a/./b', false, false];
        yield 'colon' => ['a:b', 'a:b/c', true, true];
        yield 'zero' => ['0', '0/a', true, true];
    }

    public function testAncestryMatchesIndependentParentChain(): void {
        // Construct paths from raw segments, including empty segments and dots.
        $paths    = ['', '/'];
        $segments = ['', 'a', 'ab', '.', '..', '%2F', '%2f', '0'];

        foreach ($segments as $a) {
            foreach ($segments as $b) {
                foreach ([$a, $a . '/' . $b, '/' . $a, '/' . $a . '/' . $b,
                    '/' . $a . '/' . $b . '/'] as $raw) {
                    $paths[] = $raw;
                }
            }
        }

        $values = array_map(UriPath::parse(...), array_values(array_unique($paths)));

        foreach ($values as $child) {
            $raw   = $child->value();
            $chain = self::ancestorChain($raw);

            self::assertSame($chain[0] ?? null, $child->parent()?->value());

            foreach ($values as $candidate) {
                $parent   = ($chain[0] ?? null) === $candidate->value();
                $ancestor = in_array($candidate->value(), $chain, true);

                self::assertSame($parent, $candidate->isParentOf($child));
                self::assertSame($parent, $child->isChildOf($candidate));
                self::assertSame($ancestor, $candidate->isAncestorOf($child));
                self::assertSame($ancestor, $child->isDescendantOf($candidate));
            }
        }
    }

    /** @return list<string> */
    private static function ancestorChain(#[\SensitiveParameter] string $raw): array {
        if ($raw === '' || $raw === '/') {
            return [];
        }

        $rooted   = str_starts_with($raw, '/');
        $segments = explode('/', $rooted ? substr($raw, 1) : $raw);
        $chain    = [];

        array_pop($segments);

        while ($segments !== []) {
            $parent  = ($rooted ? '/' : '') . implode('/', $segments);
            $chain[] = $parent;

            if ($parent === '/') {
                return $chain;
            }

            array_pop($segments);
        }

        if ($rooted) {
            $chain[] = '/';
        }

        return $chain;
    }

    #[DataProvider('predicates')]
    public function testInvalidStringOperandIsRejectedAndRedacted(string $method): void {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            // Even empty receivers must validate string operands.
            try {
                UriPath::parse('')->$method('/bad%ZZ');
                self::fail('Expected invalid path rejection.');
            } catch (InvalidArgumentException $exception) {
                $found = false;

                foreach ($exception->getTrace() as $frame) {
                    if (($frame['class'] ?? null) === UriPath::class && $frame['function'] === $method) {
                        self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0] ?? null);
                        $found = true;
                    }
                }

                self::assertTrue($found);
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    public static function predicates(): iterable {
        yield ['isParentOf'];
        yield ['isChildOf'];
        yield ['isAncestorOf'];
        yield ['isDescendantOf'];
    }
}
