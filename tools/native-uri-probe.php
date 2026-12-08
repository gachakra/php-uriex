<?php

declare(strict_types=1);

use Uri\InvalidUriException;
use Uri\Rfc3986\Uri;

// Standalone RFC 3986 observation probe. Only synthetic data; no network access.
if (PHP_VERSION_ID < 80500 || !class_exists(Uri::class)) {
    fwrite(STDERR, "PHP 8.5+ with ext-uri is required.\n");
    exit(2);
}

$expectedVersion = getenv('PROBE_EXPECTED_PHP');
if ($expectedVersion !== false && PHP_VERSION !== $expectedVersion) {
    fwrite(STDERR, "Unexpected PHP patch version.\n");
    exit(2);
}

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'Probe infrastructure failure: ' . $error::class . PHP_EOL);
    exit(1);
});

function emit(array $record): void {
    echo json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
}

// Only for text already accepted by the native parser or emitted by a native
// URI. This is an extraction experiment, not a general URI parser/validator.
function rawPort(string $validatedText): ?string {
    if (preg_match('~^(?:[A-Za-z][A-Za-z0-9+.-]*:)?//([^/?#]*)~D', $validatedText, $authority) !== 1) {
        return null;
    }

    $hostPort = $authority[1];
    $at = strrpos($hostPort, '@');
    if ($at !== false) {
        $hostPort = substr($hostPort, $at + 1);
    }

    if (preg_match('~^(?:\[[^\]]*\]|[^:]*)(?::([0-9]*))?$~D', $hostPort, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
        throw new LogicException('Unexpected authority in validated text.');
    }

    return $parts[1] ?? null;
}

function rawTuple(Uri $uri, ?string $validatedText = null): array {
    return [
        'scheme'   => $uri->getRawScheme(),
        'userInfo' => $uri->getRawUserInfo(),
        'host'     => $uri->getRawHost(),
        'port'     => rawPort($validatedText ?? $uri->toRawString()),
        'path'     => $uri->getRawPath(),
        'query'    => $uri->getRawQuery(),
        'fragment' => $uri->getRawFragment(),
    ];
}

// Recomposition of the current raw tuple, not native stringification.
// Only compose structurally representable candidates; native validation
// and an expected-tuple comparison remain necessary.
function renderTuple(array $raw): string {
    $text = $raw['scheme'] === null ? '' : $raw['scheme'] . ':';

    if ($raw['host'] !== null) {
        $text .= '//';
        if ($raw['userInfo'] !== null) {
            $text .= $raw['userInfo'] . '@';
        }
        $text .= $raw['host'];
        if ($raw['port'] !== null) {
            $text .= ':' . $raw['port'];
        }
    } elseif ($raw['port'] !== null || $raw['userInfo'] !== null) {
        throw new LogicException('Tuple has authority constituents without a host.');
    }

    $text .= $raw['path'];
    if ($raw['query'] !== null) {
        $text .= '?' . $raw['query'];
    }
    if ($raw['fragment'] !== null) {
        $text .= '#' . $raw['fragment'];
    }

    return $text;
}

function supportedHttpTuple(array $raw): bool {
    $scheme = $raw['scheme'];
    $host   = $raw['host'];
    $path   = $raw['path'];

    if ($scheme !== null && !in_array(strtolower($scheme), ['http', 'https'], true)) {
        return false;
    }
    if ($host === '') {
        return false;
    }
    if ($host !== null) {
        return $path === '' || str_starts_with($path, '/');
    }
    if ($scheme !== null || $raw['userInfo'] !== null || $raw['port'] !== null) {
        return false;
    }
    if (str_starts_with($path, '//')) {
        return false;
    }

    return str_starts_with($path, '/') || !str_contains(explode('/', $path, 2)[0], ':');
}

function snapshot(Uri $uri): array {
    $rawString = $uri->toRawString();
    $raw       = rawTuple($uri, $rawString);
    $rendered  = renderTuple($raw);

    return [
        'rawString'        => $rawString,
        'componentString'  => $rendered,
        'raw'              => $raw,
        'numericPort'      => $uri->getPort(),
        'httpTupleShape'   => supportedHttpTuple($raw),
    ];
}

function normalized(Uri $uri): array {
    return [
        'string'   => $uri->toString(),
        'scheme'   => $uri->getScheme(),
        'userInfo' => $uri->getUserInfo(),
        'host'     => $uri->getHost(),
        'path'     => $uri->getPath(),
        'query'    => $uri->getQuery(),
        'fragment' => $uri->getFragment(),
    ];
}

// Keep successful intermediate stages even when a later native operation
// rejects. Unexpected errors outside native-operation boundaries fail the job.
function stage(array &$record, string $name, Closure $action): mixed {
    $record['stage'] = $name;
    $result = $action();
    $record['result'][$name] = $result;

    return $result;
}

function nativeCall(Closure $action): array {
    try {
        return ['value' => $action()];
    } catch (InvalidUriException|ValueError $error) {
        return ['exception' => $error::class];
    }
}

function observe(array &$counts, string $group, string $case, Closure $action): void {
    $record = ['group' => $group, 'case' => $case, 'result' => []];
    try {
        $action($record);
    } catch (Throwable $error) {
        $record['infrastructureError'] = $error::class;
        emit($record);
        throw $error;
    }

    unset($record['stage']);
    emit($record);
    $counts[$group] = ($counts[$group] ?? 0) + 1;
}

function replay(array &$record, string $label, string $text, array $expected): void {
    $record['stage'] = $label . 'Parse';
    $parsed = nativeCall(static fn() => Uri::parse($text));
    $uri = $parsed['value'] ?? null;
    $record['result'][$label . 'Parse'] = isset($parsed['exception'])
        ? ['exception' => $parsed['exception']]
        : ['accepted' => $uri instanceof Uri];
    if ($uri instanceof Uri) {
        stage($record, $label . 'Comparison', static fn(): array => [
            'tupleMatches' => rawTuple($uri, $text) === $expected,
            'rawRenderingMatchesText' => $uri->toRawString() === $text,
            'componentRenderingMatchesText' => renderTuple(rawTuple($uri, $text)) === $text,
        ]);
    }
}

emit([
    'php'           => PHP_VERSION,
    'intSize'       => PHP_INT_SIZE,
    'uriExtension'  => phpversion('uri'),
    'rawPortGetter' => method_exists(Uri::class, 'getRawPort'),
    'scope'         => 'RFC3986; WHATWG comparison deferred',
]);

$counts = [];

$inputs = [
    'https://example.com', 'https://example.com/',
    'https://example.com:', 'https://example.com:0',
    'https://example.com:00443', 'https://example.com:65535',
    'https://example.com:65536', 'https://example.com:00000000000000000000443',
    'https://example.com:999999999999999999999999',
    'HTTPS://Example.COM:00443/a/../%7euser%2fitems?x=A+B&x=%2b&flag&empty=#',
    'https://@example.com/?', 'https://example.com/#',
    'https://[2001:DB8::1]:00443/', 'https://[::ffff:192.0.2.1]/',
    'https://%45xample.com/%2E%2E/orders',
    'https://example.com//orders///',
    '', '/', 'orders', './orders', '../orders', '../../orders', './foo:bar',
    './', '..', 'a/../orders', 'a//b/', '?', '#', '?q=1#',
    '//example.com', '//example.com//orders', 'https:80', 'https:///orders',
    '/a/%2f/%2F/%7e/%2E%2E/%00', '/bad%2', "/bad\0path", '/日本語',
];


$inputs = array_merge($inputs, [
    'HTTPS://user:info:more@[2001:DB8::1]:00443/a?x=:42#f:9',
    'https://user:info@example.com:/a?x=:443#f:80',
    'https://user:info@example.com/a?x=:443#f:80',
    '//user:info@[::ffff:192.0.2.1]:0/?#',
    '//[2001:DB8::1]:/?#',
    '//example.com:00443/a',
    '//example.com/a?port=:443#part:443',
    'https://%45XAMPLE.com:00443/a/%2e%2e/b',
    'https://example.com/a/./b/../c',
    'https://example.com:443',
    'http://example.com:80',
    '//example.com:',
    'file:///orders',
    'ftp://example.com/orders',
    '//',
]);

foreach ($inputs as $input) {
    observe($counts, 'parse', $input, static function (array &$record) use ($input): void {
        $parsed = nativeCall(static fn() => Uri::parse($input));
        $uri = $parsed['value'] ?? null;
        $record['result']['parse'] = isset($parsed['exception'])
            ? ['exception' => $parsed['exception']]
            : ['accepted' => $uri instanceof Uri];

        if (!$uri instanceof Uri) {
            return;
        }

        $before = stage($record, 'snapshot', static fn(): array => snapshot($uri));
        $original = stage($record, 'inputTuple', static fn(): array => rawTuple($uri, $input));
        stage($record, 'inputComparison', static fn(): array => [
            'rawStringMatchesInput'       => $before['rawString'] === $input,
            'componentStringMatchesInput' => $before['componentString'] === $input,
            'rawPortMatchesInput'         => $before['raw']['port'] === $original['port'],
            'inputTupleRendersExactly'    => renderTuple($original) === $input,
        ]);
        replay($record, 'nativeReplay', $before['rawString'], $original);
        replay($record, 'componentReplay', $before['componentString'], $original);

        $restoredResult = nativeCall(static fn() => unserialize(serialize($uri), ['allowed_classes' => [Uri::class]]));
        $restored = $restoredResult['value'] ?? null;
        $record['result']['serialization'] = isset($restoredResult['exception'])
            ? ['exception' => $restoredResult['exception']]
            : ['restored' => $restored instanceof Uri];
        if ($restored instanceof Uri) {
            stage($record, 'serializedComparison', static fn(): array => [
                'tupleMatchesInput'           => rawTuple($restored) === $original,
                'nativeStringMatchesInput'    => $restored->toRawString() === $input,
                'componentStringMatchesInput' => renderTuple(rawTuple($restored)) === $input,
                'nativeString'                => $restored->toRawString(),
            ]);
        }
        stage($record, 'normalization', static fn(): array => normalized($uri));
    });
}

$mutations = [
    ['orders', 'withHost', 'example.com'],
    ['../orders', 'withHost', 'example.com'],
    ['', 'withHost', 'example.com'],
    ['https://example.com/', 'withPath', 'orders'],
    ['https://example.com/', 'withPath', '../orders'],
    ['//example.com//orders', 'withHost', null],
    ['https://example.com/orders', 'withHost', null],
    ['https://example.com:00443/orders', 'withHost', null],
    ['https://@example.com/orders', 'withHost', null],
    ['//example.com/orders', 'withHost', ''],
    ['/orders', 'withPath', '//orders'],
    ['/orders', 'withPath', 'foo:bar'],
    ['/orders', 'withScheme', 'https'],
    ['/orders', 'withPort', 80],
    ['/orders', 'withUserInfo', 'user'],
    ['https://example.com:00443/orders', 'withQuery', 'x=1'],
    ['https://example.com:00443/orders', 'withPort', 443],
    ['https://example.com:00443/orders', 'withPort', null],
    ['https://example.com/orders', 'withPort', 65536],
    ['https://example.com/orders?', 'withQuery', null],
    ['https://example.com/orders', 'withQuery', ''],
    ['https://example.com/orders', 'withFragment', ''],
    ['https://[2001:DB8::1]/', 'withPath', '/orders'],
];

$mutations = array_merge($mutations, [
    ['https://user:info@[2001:DB8::1]:/a?#', 'withPath', '/b'],
    ['https://user:info@[2001:DB8::1]:00443/a?#', 'withQuery', 'x=%2f'],
    ['//[2001:DB8::1]:0/a', 'withFragment', ''],
    ['https://example.com:/a', 'withQuery', 'q=1'],
    ['https://example.com/a', 'withHost', 'other.example.com:443'],
    ['https://example.com/a', 'withHost', 'other.example.com/path'],
    ['https://example.com/a', 'withUserInfo', 'user@other.example.com'],
    ['https://example.com/a', 'withPath', '/a?x=1'],
    ['https://example.com/a', 'withQuery', 'q=1#part'],
    ['https://example.com/a', 'withFragment', 'one#two'],
    ['https://example.com/a', 'withScheme', 'ftp'],
    ['https://example.com/a', 'withHost', ''],
    ['https://example.com/a', 'withPath', '/%2E%2E/b'],
    ['https://example.com/a', 'withPath', '/a/../b'],
    ['https://%45XAMPLE.com/a', 'withHost', '%45xample.com'],
]);

$fields = [
    'withScheme'   => 'scheme',
    'withUserInfo' => 'userInfo',
    'withHost'     => 'host',
    'withPort'     => 'port',
    'withPath'     => 'path',
    'withQuery'    => 'query',
    'withFragment' => 'fragment',
];

foreach ($mutations as [$input, $method, $argument]) {
    $label = $input . ' ' . $method . ' ' . var_export($argument, true);
    observe($counts, 'mutation', $label, static function (array &$record) use ($input, $method, $argument, $fields): void {
        $uri = new Uri($input);
        $before = stage($record, 'before', static fn(): array => snapshot($uri));

        $intended = rawTuple($uri, $input);
        $intended[$fields[$method]] = $method === 'withPort' && $argument !== null ? (string) $argument : $argument;
        $record['result']['intendedRawTuple'] = $intended;
        $record['result']['intendedHttpTupleShape'] = supportedHttpTuple($intended);

        // The intended tuple is deliberately pre-policy. Observe native repair,
        // not a speculative UriEx policy implementation.
        $result = nativeCall(static fn() => $uri->$method($argument));
        $changed = $result['value'] ?? null;
        $record['result']['mutation'] = isset($result['exception'])
            ? ['exception' => $result['exception']]
            : ['accepted' => $changed instanceof Uri];

        $record['result']['originalUnchanged'] = snapshot($uri) === $before;
        if (!$changed instanceof Uri) {
            return;
        }

        $after = stage($record, 'after', static fn(): array => snapshot($changed));
        $record['result']['matchesRequestedTuple'] = $after['raw'] === $intended;
        replay($record, 'nativeReplay', $after['rawString'], $after['raw']);
        replay($record, 'componentReplay', $after['componentString'], $after['raw']);
        stage($record, 'normalization', static fn(): array => normalized($changed));
    });
}

$bases = ['https://example.com/shop/items/', 'https://example.com/shop/items', '/shop/items/'];
$references = ['orders', '../orders', '/orders', '//other.example.com/orders', '?q=1', '#top', '', './foo:bar', 'https:80'];

$resolutions = [];
foreach ($bases as $base) {
    foreach ($references as $reference) {
        $resolutions[] = [$base, $reference, null];
    }
}

// Explicit fixture expectations for raw RFC resolution, not assertions.
// Compare against an independently supplied expected reference.
$resolutions = array_merge($resolutions, [
    ['HTTPS://user:info@[2001:DB8::1]:00443/a/b?old=1#old', '../c%2f', 'HTTPS://user:info@[2001:DB8::1]:00443/c%2f'],
    ['HTTPS://user:info@[2001:DB8::1]:/a/b?old=1#old', '', 'HTTPS://user:info@[2001:DB8::1]:/a/b?old=1'],
    ['https://[2001:DB8::1]:00443/a?old=1#old', '?', 'https://[2001:DB8::1]:00443/a?'],
    ['https://[2001:DB8::1]:/a?#old', '#', 'https://[2001:DB8::1]:/a?#'],
    ['https://example.com:00443/a?old=1#old', '//user:info@[2001:DB8::1]:/b?#', 'https://user:info@[2001:DB8::1]:/b?#'],
    ['https://example.com/a/b', '/a/%2E%2E/c%2f', 'https://example.com/a/%2E%2E/c%2f'],
    ['https://example.com/a/b', '/a/../c%2f', 'https://example.com/c%2f'],
    ['https://example.com/a/b', './%2e%2e/c', 'https://example.com/a/%2e%2e/c'],
    ['https://%45XAMPLE.com:00443/a/b?x=%2b', '#part', 'https://%45XAMPLE.com:00443/a/b?x=%2b#part'],
    ['https://example.com/a', 'https:///b', 'https:///b'],
    ['https://example.com/a', 'ftp://example.com/b', 'ftp://example.com/b'],
]);

foreach ($resolutions as [$base, $reference, $expected]) {
    observe($counts, 'resolve', $base . ' + ' . $reference, static function (array &$record) use ($base, $reference, $expected): void {
        $uri = new Uri($base);
        $result = nativeCall(static fn() => $uri->resolve($reference));
        $resolved = $result['value'] ?? null;
        $record['result']['resolution'] = isset($result['exception'])
            ? ['exception' => $result['exception']]
            : ['accepted' => $resolved instanceof Uri];

        if (!$resolved instanceof Uri) {
            return;
        }

        $after = stage($record, 'snapshot', static fn(): array => snapshot($resolved));
        if ($expected !== null) {
            $expectedUri = new Uri($expected);
            $record['result']['expectedRawTuple'] = rawTuple($expectedUri, $expected);
            $record['result']['matchesExpectedTuple'] = $after['raw'] === $record['result']['expectedRawTuple'];
            $record['result']['componentStringMatchesExpected'] = $after['componentString'] === $expected;
            $record['result']['nativeStringMatchesExpected'] = $after['rawString'] === $expected;
        }
        replay($record, 'componentReplay', $after['componentString'], $after['raw']);
        stage($record, 'normalization', static fn(): array => normalized($resolved));
    });
}

$comparisons = [
    ['https://example.com/a#one', 'https://example.com/a#two'],
    ['HTTPS://EXAMPLE.COM/a', 'https://example.com/a'],
    ['https://example.com:443/a', 'https://example.com/a'],
    ['https://example.com/a%2fb', 'https://example.com/a/b'],
    ['https://example.com:/a', 'https://example.com/a'],
    ['https://example.com:00443/a', 'https://example.com:443/a'],
    ['https://example.com', 'https://example.com/'],
    ['https://example.com/a?', 'https://example.com/a'],
    ['https://[2001:DB8::1]/', 'https://[2001:db8:0:0:0:0:0:1]/'],
];

foreach ($comparisons as [$a, $b]) {
    observe($counts, 'equals', $a . ' vs ' . $b, static function (array &$record) use ($a, $b): void {
        $left = new Uri($a);
        $right = new Uri($b);
        $record['result']['nativeEquals'] = $left->equals($right);
        $record['result']['rawTupleEquals'] = rawTuple($left, $a) === rawTuple($right, $b);
    });
}

// Structural finalization experiment: compose an intended tuple, then check
// whether native parsing returns that tuple. No policy is applied here.
$finalizations = [
    ['https://example.com:00443/a?old=1#', ['scheme' => 'https', 'host' => 'preview.example.com', 'port' => null]],
    ['https://[2001:DB8::1]:00443/a?#', ['port' => '']],
    ['https://[2001:DB8::1]:00443/a?#', ['port' => '0']],
    ['https://[2001:DB8::1]:00443/a?#', ['query' => 'x=%2f']],
    ['https://example.com/a', ['path' => '/a?injected=1']],
    ['https://example.com/a', ['query' => 'q=1#part']],
    ['https://example.com/a', ['host' => 'other.example.com:443']],
    ['https://example.com/a', ['userInfo' => 'user@other.example.com']],
    ['https://example.com/a', ['host' => null]],
    ['//example.com//orders', ['host' => null]],
    ['/orders', ['path' => 'foo:bar']],
    ['orders', ['host' => 'example.com']],
    ['https://example.com/a', ['scheme' => 'ftp']],
];

foreach ($finalizations as [$input, $changes]) {
    $label = $input . ' + ' . json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    observe($counts, 'finalization', $label, static function (array &$record) use ($input, $changes): void {
        $intended = array_replace(rawTuple(new Uri($input), $input), $changes);
        $record['result']['intendedRawTuple'] = $intended;
        $record['result']['intendedHttpTupleShape'] = supportedHttpTuple($intended);

        if (!$record['result']['intendedHttpTupleShape']) {
            return;
        }

        $text = stage($record, 'rendered', static fn(): string => renderTuple($intended));
        replay($record, 'intendedReplay', $text, $intended);
    });
}

$expectedCounts = [
    'parse'        => count($inputs),
    'mutation'     => count($mutations),
    'resolve'      => count($resolutions),
    'equals'       => count($comparisons),
    'finalization' => count($finalizations),
];

emit(['coverage' => $counts, 'expected' => $expectedCounts, 'complete' => $counts === $expectedCounts]);
if ($counts !== $expectedCounts) {
    exit(1);
}
