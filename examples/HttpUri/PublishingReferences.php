<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent as Component;
use Notonza\PhpUriEx\Composition\HttpUriComposition as Composition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$origin   = 'HTTPS://LIBRARY.EXAMPLE.COM:8443'; // From the CAPS LOCK era
$imported = HttpUri::parse('../Catalog//Books/?lang=ja#results'); // Old-school PATH

// Transfer the imported route information without adopting its absent authority.
$fields = [Component::Path, Component::Query, Component::Fragment];

// Default construction roots the path for the host but retains dot segments and repeated slashes.
$preserved = HttpUri::parse($origin)
    ->replaceFrom($imported, ...$fields);

// Choose publication conventions at parse time; replacement uses the receiver's policies.
$published = HttpUri::parse(
    $origin,
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
    RepeatedPathSlashes::Collapse,
)->replaceFrom($imported, ...$fields);

assert($preserved->value() === 'HTTPS://LIBRARY.EXAMPLE.COM:8443/../Catalog//Books/?lang=ja#results');
assert($published->value() === 'https://library.example.com:8443/Catalog/Books/?lang=ja#results');
// Derive the published route and a display representation without changing the stored reference.
assert($published->as(Composition::Path_Query_Fragment)->value() === '/Catalog/Books/?lang=ja#results');
assert($published->as(Composition::Origin_Path_Query)->value(without: UriSlash::Trailing)
    === 'https://library.example.com:8443/Catalog/Books?lang=ja');
assert($preserved->equalsOnly($published, Component::Query, Component::Fragment));

assert($imported->value() === '../Catalog//Books/?lang=ja#results');
assert($published->policy(SchemeAndHostCase::class) === SchemeAndHostCase::LowerCase);
