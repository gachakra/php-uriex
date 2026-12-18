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

$origin   = 'HTTPS://LIBRARY.EXAMPLE.COM:8443'; // From the CAPS LOCK era
$imported = HttpUri::parse('../Catalog//Books/?lang=ja#results'); // Old-school PATH

$fields = [Component::Path, Component::Query, Component::Fragment];

$preserved = HttpUri::parse($origin)
    ->replaceFrom($imported, ...$fields);

$published = HttpUri::parse(
    $origin,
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
assert($published->policy(SchemeAndHostCase::class) === SchemeAndHostCase::LowerCase);
