<?php

declare(strict_types=1);

use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\HttpUri;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Publish a report under a new service endpoint without rebuilding its path or query.
$report = HttpUri::parse('http://preview.example.com:8080/reports/monthly?year=2026');
$service = HttpUri::parse('https://reports.example.com');

// Exact origin replacement also removes the receiver's port when the donor has none.
$published = $report->replaceFrom($service, HttpUriComponent::ORIGIN);

assert($published->value() === 'https://reports.example.com/reports/monthly?year=2026');
assert($report->rawPort() === '8080');
assert(!$published->hasPort());

// Keep the explicit port only when that is part of the intended operation.
$alternate = $report->replaceFrom(
    $service,
    HttpUriComponent::Scheme,
    HttpUriComponent::Host,
);

assert($alternate->value() === 'https://reports.example.com:8080/reports/monthly?year=2026');
