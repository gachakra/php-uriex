<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\HttpUriComponent as Component;
use Notonza\PhpUriEx\HttpUriComposition as Composition;
use Notonza\PhpUriEx\RepeatedPathSlashes;
use Notonza\PhpUriEx\SchemeAndHostCase;
use Notonza\PhpUriEx\UriSlash;
use Notonza\PhpUriEx\WhenRelativePathWithHost;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$endpoint = HttpUri::parse('HTTPS://LIBRARY.EXAMPLE.COM:8443');
$imported = HttpUri::parse('../Catalog//Books/?lang=ja#results');

$fields = [Component::Path, Component::Query, Component::Fragment];

$preserved = $endpoint->replaceFrom($imported, ...$fields);

$published = $endpoint->withPolicies(
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
    RepeatedPathSlashes::Collapse,
)->replaceFrom($imported, ...$fields);

assert($preserved->value() === 'HTTPS://LIBRARY.EXAMPLE.COM:8443/../Catalog//Books/?lang=ja#results');
assert($published->value() === 'https://library.example.com:8443/Catalog/Books/?lang=ja#results');
assert($published->as(Composition::Path_Query_Fragment)->value() === '/Catalog/Books/?lang=ja#results');
assert($published->as(Composition::Origin_Path_Query)->value(without: UriSlash::Trailing)
    === 'https://library.example.com:8443/Catalog/Books?lang=ja');
assert($preserved->equalsOnly($published, Component::Query, Component::Fragment));

assert($imported->value() === '../Catalog//Books/?lang=ja#results');
assert($endpoint->value() === 'HTTPS://LIBRARY.EXAMPLE.COM:8443');
assert($published->policy(SchemeAndHostCase::class) === SchemeAndHostCase::LowerCase);
