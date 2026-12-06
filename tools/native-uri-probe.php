<?php

declare(strict_types=1);

use Uri\Rfc3986\Uri;

// Standalone observation probe; all data are synthetic. No network access.
if (PHP_VERSION_ID < 80500 || !class_exists(Uri::class)) {
    fwrite(STDERR, "PHP 8.5+ with ext-uri is required; found PHP " . PHP_VERSION . ".\n");
    exit(2);
}

function emit(array $record): void {
    echo json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
}

function snapshot(Uri $uri): array {
    return [
        'rawString' => $uri->toRawString(),
        'normalizedString' => $uri->toString(),
        'raw' => [
            'scheme'   => $uri->getRawScheme(),
            'userInfo' => $uri->getRawUserInfo(),
            'host'     => $uri->getRawHost(),
            'port'     => $uri->getPort(), // Numeric; there is no getRawPort().
            'path'     => $uri->getRawPath(),
            'query'    => $uri->getRawQuery(),
            'fragment' => $uri->getRawFragment(),
        ],
        'normalized' => [
            'scheme'   => $uri->getScheme(),
            'userInfo' => $uri->getUserInfo(),
            'host'     => $uri->getHost(),
            'port'     => $uri->getPort(),
            'path'     => $uri->getPath(),
            'query'    => $uri->getQuery(),
            'fragment' => $uri->getFragment(),
        ],
    ];
}

function observe(string $group, string $case, Closure $action): void {
    try {
        emit(['group' => $group, 'case' => $case, 'result' => $action()]);
    } catch (Throwable $e) {
        // Record the type only, never arguments, trace, or potentially sensitive message.
        emit(['group' => $group, 'case' => $case, 'exception' => $e::class]);
    }
}

emit(['php' => PHP_VERSION, 'intSize' => PHP_INT_SIZE, 'uriExtension' => phpversion('uri'), 'rawPortGetter' => method_exists(Uri::class, 'getRawPort')]);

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

foreach ($inputs as $input) {
    observe('parse', $input, static function () use ($input): ?array {
        $uri = Uri::parse($input);
        if ($uri === null) {
            return null;
        }
        $before = snapshot($uri);
        $reparsed = Uri::parse($before['rawString']);
        $restored = unserialize(serialize($uri), ['allowed_classes' => [Uri::class]]);
        return [
            'snapshot' => $before,
            'rawStringMatchesInput' => $before['rawString'] === $input,
            'rawReparseMatchesComponents' => $reparsed !== null && snapshot($reparsed)['raw'] === $before['raw'],
            'serializedRoundTripMatchesRaw' => $restored instanceof Uri && snapshot($restored)['raw'] === $before['raw'],
            'serializedRoundTripRawString' => $restored instanceof Uri ? $restored->toRawString() : null,
        ];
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
foreach ($mutations as [$input, $method, $argument]) {
    observe('mutation', "$input $method " . var_export($argument, true), static function () use ($input, $method, $argument): array {
        $uri = new Uri($input);
        $before = snapshot($uri);
        $changed = $uri->$method($argument);
        $after = snapshot($changed);
        $reparsed = Uri::parse($after['rawString']);
        return ['before' => $before, 'after' => $after,
            'originalUnchanged' => snapshot($uri) === $before,
            'rawReparseMatchesComponents' => $reparsed !== null && snapshot($reparsed)['raw'] === $after['raw']];
    });
}

foreach (['https://example.com/shop/items/', 'https://example.com/shop/items', '/shop/items/'] as $base) {
    foreach (['orders', '../orders', '/orders', '//other.example.com/orders', '?q=1', '#top', '', './foo:bar', 'https:80'] as $reference) {
        observe('resolve', "$base + $reference", static fn(): array => snapshot((new Uri($base))->resolve($reference)));
    }
}

foreach ([['https://example.com/a#one', 'https://example.com/a#two'], ['HTTPS://EXAMPLE.COM/a', 'https://example.com/a'], ['https://example.com:443/a', 'https://example.com/a'], ['https://example.com/a%2fb', 'https://example.com/a/b']] as [$a, $b]) {
    observe('equals', "$a vs $b", static fn(): bool => (new Uri($a))->equals(new Uri($b)));
}
