<?php

declare(strict_types=1);

use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Resolve a document-relative image and an anchor against the document reference.
$document = HttpUri::parse('https://docs.example.com/manual/chapter/');

$image = $document->resolve(HttpUri::parse('../images/diagram.svg'));
$anchor = HttpUri::parse('#summary')->resolveAgainst($document);

assert($image->value() === 'https://docs.example.com/manual/images/diagram.svg');
assert($anchor->value() === 'https://docs.example.com/manual/chapter/#summary');

// Absolute or network-path references may change the destination.
// Applications must separately authorize any actual network request.
assert($document->resolve(HttpUri::parse('//assets.example.com/logo.svg'))->host() === 'assets.example.com');
