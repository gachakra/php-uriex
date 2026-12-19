<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use InvalidArgumentException;
use Notonza\PhpUriEx\Component\HttpUriComponent;
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\Internal\HttpUriPolicies;
use Notonza\PhpUriEx\Internal\RawComponents;
use Notonza\PhpUriEx\Option\TrailingSlashComparison;
use Notonza\PhpUriEx\Option\UriSlash;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;
use Stringable;
use Uri\Rfc3986\Uri;

/**
 * Immutable HTTP(S) URI or relative URI reference in an HTTP context.
 * Wrap PHP's native RFC 3986 URI together with exact raw port spelling and
 * effective behavioral policies. Checked construction preserves raw component
 * roles; representation, normalization and resolution are distinct operations.
 *
 * URI syntax and structural validity do not establish network safety,
 * authorization or resource identity.
 */
final readonly class HttpUri implements Stringable {

    /**
     * Store an already validated native URI, its matching raw port spelling and policies.
     * Factories and checked reconstruction establish this invariant before construction.
     */
    private function __construct(
        #[\SensitiveParameter]
        private Uri             $uri,
        #[\SensitiveParameter]
        private ?string         $rawPort,
        private HttpUriPolicies $effectivePolicies,
    ) {}

    /**
     * Parse an HTTP(S) URL or a relative URI reference for use in an HTTP context.
     * The supplied policies replace their defaults; maintained invariants apply immediately.
     * URI arguments are redacted in this library's exception trace frames, not in caller-owned frames.
     *
     * Example:
     * HttpUri::parse('https://example.com/orders'); // HttpUri
     * HttpUri::parse('/orders'); // HttpUri
     * HttpUri::parse('HTTPS://Example.COM', SchemeAndHostCase::LowerCase)->value();
     * // 'https://example.com'
     * HttpUri::parse('ftp://example.com'); // throws InvalidArgumentException
     *
     * @throws InvalidArgumentException If the reference is malformed or unsupported.
     */
    public static function parse(
        #[\SensitiveParameter] string          $value,
        #[\SensitiveParameter] HttpUriPolicy ...$policies,
    ): self {
        $effective = (new HttpUriPolicies())->with($policies);

        [$uri, $raw] = self::parseReference($value);

        return self::finish($uri, $raw, $raw, $effective);
    }

    /**
     * Start a mutable builder with empty raw components and the supplied policy overrides.
     * URI validation and policy conversions are deferred until build().
     *
     * Example:
     * HttpUri::builder()->scheme('https')->host('example.com')->path('orders')->build()->value();
     * // 'https://example.com/orders'
     *
     * @throws InvalidArgumentException If a policy type is unsupported or duplicated.
     */
    public static function builder(#[\SensitiveParameter] HttpUriPolicy ...$policies): HttpUriBuilder {
        return new HttpUriBuilder(
            new RawComponents(null, null, null, null, '', null, null),
            (new HttpUriPolicies())->with($policies),
        );
    }

    /**
     * Validate the exact supplied reference, before any policy can alter its spelling.
     * Reject native acceptance failures, unsupported schemes, empty authorities,
     * and raw representation mismatches; return the native object and its matching tuple.
     *
     * @return array{Uri, RawComponents}
     * @throws InvalidArgumentException If the reference cannot be represented faithfully.
     */
    private static function parseReference(#[\SensitiveParameter] string $value): array {
        // PHP 8.5.0 throws ValueError for a raw NUL byte before native parsing (GH-20366).
        // Reject it here so neither the native trace nor the original input escapes.
        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException('Invalid URI reference.');
        }

        $uri = Uri::parse($value);

        if ($uri === null) {
            throw new InvalidArgumentException('Invalid URI reference.');
        }

        $scheme = $uri->getScheme();
        $host   = $uri->getRawHost();

        if ($scheme !== null && !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only HTTP and HTTPS schemes are supported.');
        }

        if (($scheme !== null || str_starts_with($value, '//')) && ($host === null || $host === '')) {
            throw new InvalidArgumentException('An HTTP URL authority requires a non-empty host.');
        }

        $rawPort = self::extractRawPort($value);

        if (!self::portMatches($rawPort, $uri->getPort())) {
            throw new InvalidArgumentException('URI port representation mismatch.');
        }

        $raw = RawComponents::fromNative($uri, $rawPort);

        if ($raw->render() !== $value) {
            throw new InvalidArgumentException('URI component representation mismatch.');
        }

        return [$uri, $raw];
    }

    /**
     * Render the current raw components, applying only structurally applicable slash options.
     * Without options, return the exact current reference. The receiver is unchanged.
     * The result is a string projection, not necessarily a valid or equivalent HTTP URI.
     *
     * Example:
     * HttpUri::parse('//example.com/orders///?')->value(
     *     without: [UriSlash::AuthorityPrefix, UriSlash::Trailing],
     * ); // 'example.com/orders?'
     *
     * @param UriSlash|list<UriSlash> $with
     * @param UriSlash|list<UriSlash> $without
     * @throws InvalidArgumentException If an option list is invalid or a case occurs in both arguments.
     */
    public function value(
        #[\SensitiveParameter] UriSlash|array $with    = [],
        #[\SensitiveParameter] UriSlash|array $without = [],
    ): string {
        return $this->rawComponents()->represent($with, $without);
    }

    /**
     * Return the raw scheme, or null if absent.
     *
     * Example:
     * HttpUri::parse('HTTPS://example.com')->scheme(); // 'HTTPS'
     * HttpUri::parse('/orders')->scheme(); // null
     */
    public function scheme(): ?string {
        return $this->uri->getRawScheme();
    }

    /**
     * Return the raw userinfo without its delimiter, or null if absent.
     *
     * The returned value may contain sensitive information.
     *
     * Example:
     * HttpUri::parse('https://user:password@example.com')->userInfo(); // 'user:password'
     * HttpUri::parse('https://@example.com')->userInfo(); // ''
     * HttpUri::parse('https://example.com')->userInfo(); // null
     */
    public function userInfo(): ?string {
        return $this->uri->getRawUserInfo();
    }

    /**
     * Return the raw host, or null if absent.
     *
     * Example:
     * HttpUri::parse('https://Example.COM:8443')->host(); // 'Example.COM'
     * HttpUri::parse('https://[2001:DB8::1]/')->host(); // '[2001:DB8::1]'
     * HttpUri::parse('/orders')->host(); // null
     */
    public function host(): ?string {
        return $this->uri->getRawHost();
    }

    /**
     * Return the raw port spelling, or null if absent.
     *
     * Example:
     * HttpUri::parse('https://example.com:00443')->rawPort(); // '00443'
     * HttpUri::parse('https://example.com:')->rawPort(); // ''
     * HttpUri::parse('https://example.com')->rawPort(); // null
     */
    public function rawPort(): ?string {
        return $this->rawPort;
    }

    /**
     * Return the explicit port as an integer, or null if absent or empty.
     * The original port spelling, including leading zeros, is preserved in value().
     *
     * Example:
     * HttpUri::parse('https://example.com:8443')->port(); // 8443
     * HttpUri::parse('https://example.com:00443')->port(); // 443
     * HttpUri::parse('https://example.com:0')->port(); // 0
     * HttpUri::parse('https://example.com:')->port(); // null
     * HttpUri::parse('https://example.com')->port(); // null
     */
    public function port(): ?int {
        return $this->uri->getPort();
    }

    /**
     * Return the explicit numeric port, or the default for an explicit HTTP(S) scheme.
     * An absent scheme does not imply a default port. An explicit zero is retained.
     * This is not a network-port range or destination validity check.
     *
     * Example:
     * HttpUri::parse('https://example.com:')->effectivePort(); // 443
     * HttpUri::parse('http://example.com:0')->effectivePort(); // 0
     * HttpUri::parse('//example.com')->effectivePort(); // null
     */
    public function effectivePort(): ?int {
        return $this->port() ?? match ($this->uri->getScheme()) {
            'http'  => 80,
            'https' => 443,
            default => null,
        };
    }

    /**
     * Return the raw path, including any trailing slash.
     *
     * Example:
     * HttpUri::parse('https://example.com/orders/')->path(); // '/orders/'
     * HttpUri::parse('/a//b/%7e')->path(); // '/a//b/%7e'
     * HttpUri::parse('https://example.com')->path(); // ''
     */
    public function path(): string {
        return $this->uri->getRawPath();
    }

    /**
     * Return the current raw path as an independent immutable component value.
     * No receiver policy or pre-policy history is transferred.
     *
     * Example:
     * HttpUri::parse('/a//b/')->uriPath()->segments(); // ['a', '', 'b', '']
     */
    public function uriPath(): UriPath {
        return UriPath::parse($this->path());
    }

    /**
     * Return the raw query without its delimiter, or null if absent.
     *
     * Example:
     * HttpUri::parse('/orders?page=2&page=3')->query(); // 'page=2&page=3'
     * HttpUri::parse('/orders?')->query(); // ''
     * HttpUri::parse('/orders')->query(); // null
     */
    public function query(): ?string {
        return $this->uri->getRawQuery();
    }

    /**
     * Return the current raw query as an independent immutable component value.
     * Return null when the query is absent, not when it is present and empty.
     *
     * Example:
     * HttpUri::parse('/orders?flag')->uriQuery()?->pairs(); // [['key' => 'flag', 'value' => null]]
     * HttpUri::parse('/orders')->uriQuery(); // null
     */
    public function uriQuery(): ?UriQuery {
        $query = $this->query();

        return $query === null ? null : UriQuery::parse($query);
    }

    /**
     * Return the raw fragment without its delimiter, or null if absent.
     *
     * Example:
     * HttpUri::parse('/orders#top')->fragment(); // 'top'
     * HttpUri::parse('/orders#')->fragment(); // ''
     * HttpUri::parse('/orders')->fragment(); // null
     */
    public function fragment(): ?string {
        return $this->uri->getRawFragment();
    }

    /**
     * Return one raw component, without structural delimiters.
     * An absent optional component is null; Path is always a string.
     *
     * Example:
     * HttpUri::parse('https://example.com:00443')->component(HttpUriComponent::Port); // '00443'
     */
    public function component(HttpUriComponent $component): ?string {
        return $this->rawComponents()->component($component);
    }

    /**
     * Return all raw component values in declaration order, including absent values.
     *
     * Example:
     * HttpUri::parse('/orders?')->components();
     * // ['scheme' => null, 'userInfo' => null, 'host' => null, 'port' => null,
     * //  'path' => '/orders', 'query' => '', 'fragment' => null]
     *
     * @return array{scheme: ?string, userInfo: ?string, host: ?string, port: ?string, path: string, query: ?string, fragment: ?string}
     */
    public function components(): array {
        return $this->rawComponents()->all();
    }

    /**
     * Select the union of the supplied component cases and masks.
     * Unselected keys are omitted. No arguments select nothing.
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     *
     * Example:
     * HttpUri::parse('/orders?')->componentsOnly(HttpUriComponent::Path, HttpUriComponent::Query);
     * // ['path' => '/orders', 'query' => '']
     *
     * @return array<string, ?string>
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function componentsOnly(HttpUriComponent|int ...$components): array {
        return $this->rawComponents()->select(self::componentMask(...$components));
    }

    /**
     * Select all components except the union of the supplied cases and masks.
     * No arguments select all components.
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     *
     * Example:
     * HttpUri::parse('/orders?')->componentsExcept(HttpUriComponent::ALL); // []
     *
     * @return array<string, ?string>
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function componentsExcept(HttpUriComponent|int ...$components): array {
        return $this->rawComponents()->select(HttpUriComponent::ALL & ~self::componentMask(...$components));
    }

    /**
     * Combine the supplied single-bit cases and integer masks into one validated mask.
     * An empty selection is zero; duplicate or overlapping selections are harmless.
     * Reject each negative mask or mask containing unknown component bits.
     *
     * @throws InvalidArgumentException If a supplied mask is invalid.
     */
    private static function componentMask(HttpUriComponent|int ...$components): int {
        $mask = HttpUriComponent::NONE;

        foreach ($components as $component) {
            $bits = $component instanceof HttpUriComponent ? $component->value : $component;

            if ($bits < 0 || ($bits & ~HttpUriComponent::ALL) !== 0) {
                throw new InvalidArgumentException('Invalid HTTP URI component mask.');
            }

            $mask |= $bits;
        }

        return $mask;
    }

    /**
     * Return a snapshot of the effective policies, including defaults, keyed by concrete enum type.
     *
     * Example:
     * HttpUri::parse('/orders')->policies()[SchemeAndHostCase::class]; // SchemeAndHostCase::Preserve
     *
     * @return array<class-string<HttpUriPolicy>, HttpUriPolicy>
     */
    public function policies(): array {
        return $this->effectivePolicies->all();
    }

    /**
     * Return the effective setting of a supported concrete policy type.
     *
     * Example:
     * HttpUri::parse('/orders')->policy(WhenRelativePathWithHost::class);
     * // WhenRelativePathWithHost::ToAbsolutePreservingDots
     *
     * @template T of HttpUriPolicy
     * @param class-string<T> $type
     * @return T
     * @throws InvalidArgumentException If the policy type is unsupported.
     */
    public function policy(#[\SensitiveParameter] string $type): HttpUriPolicy {
        return $this->effectivePolicies->get($type);
    }

    /**
     * Start an independent mutable builder from the current raw components and effective policies.
     * No representation conversion or policy application occurs when creating the builder.
     *
     * Example:
     * HttpUri::parse('https://example.com:00443/orders?')->toBuilder()
     *     ->host('preview.example.com')->build()->value(); // 'https://preview.example.com:00443/orders?'
     */
    public function toBuilder(): HttpUriBuilder {
        return new HttpUriBuilder($this->rawComponents(), $this->effectivePolicies);
    }

    /**
     * Replace only the supplied policy types; apply maintained invariants immediately.
     * The receiver and its current spelling are not changed.
     *
     * Example:
     * HttpUri::parse('HTTPS://Example.COM')->withPolicies(SchemeAndHostCase::LowerCase)->value();
     * // 'https://example.com'
     *
     * @throws InvalidArgumentException If a type is unsupported, duplicated, or its invariant cannot be met.
     */
    public function withPolicies(#[\SensitiveParameter] HttpUriPolicy ...$policies): self {
        $effective = $this->effectivePolicies->with($policies);
        $raw       = $this->rawComponents();

        return self::finish($this->uri, $raw, $raw, $effective);
    }

    /**
     * Replace the raw scheme, or remove it with null.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('//example.com')->withScheme('https')->value(); // 'https://example.com'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withScheme(#[\SensitiveParameter] ?string $scheme): self {
        return $this->replace(HttpUriComponent::Scheme, $scheme);
    }

    /**
     * Replace raw userinfo, preserving the distinction between null and an empty string.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('//example.com')->withUserInfo('')->value(); // '//@example.com'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withUserInfo(#[\SensitiveParameter] ?string $userInfo): self {
        return $this->replace(HttpUriComponent::UserInfo, $userInfo);
    }

    /**
     * Replace the raw host, or remove it with null, using the receiver's policies.
     * Other components are retained; incompatible final structures are rejected.
     *
     * Example:
     * HttpUri::parse('../Orders')->withHost('example.com')->value();
     * // '//example.com/../Orders'
     *
     * @throws InvalidArgumentException If the candidate host or resulting URI is invalid.
     */
    public function withHost(#[\SensitiveParameter] ?string $host): self {
        return $this->replace(HttpUriComponent::Host, $host);
    }

    /**
     * Replace the explicit numeric port using its decimal spelling, or remove it with null.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('//example.com:00443')->withPort(443)->value(); // '//example.com:443'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withPort(#[\SensitiveParameter] ?int $port): self {
        return $this->replace(HttpUriComponent::Port, $port === null ? null : (string) $port);
    }

    /**
     * Replace the raw port spelling, including an empty string or leading zeros; null removes it.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('//example.com')->withRawPort('00443')->value(); // '//example.com:00443'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withRawPort(#[\SensitiveParameter] ?string $port): self {
        return $this->replace(HttpUriComponent::Port, $port);
    }

    /**
     * Replace the raw path from a string or UriPath using the receiver's policies.
     * Empty and already rooted paths do not trigger relative-path conversion.
     *
     * Example:
     * HttpUri::parse('//example.com', WhenRelativePathWithHost::ToAbsoluteRemovingDots)
     *     ->withPath(UriPath::parse('../Orders'))->value(); // '//example.com/Orders'
     *
     * @throws InvalidArgumentException If the candidate path or resulting URI is invalid.
     */
    public function withPath(#[\SensitiveParameter] string|UriPath $path): self {
        return $this->replace(HttpUriComponent::Path, $path instanceof UriPath ? $path->value() : $path);
    }

    /**
     * Replace the raw query from a string or UriQuery; null removes it and an empty value retains the delimiter.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('/orders')->withQuery(UriQuery::parse(''))->value(); // '/orders?'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withQuery(#[\SensitiveParameter] string|UriQuery|null $query): self {
        return $this->replace(HttpUriComponent::Query, $query instanceof UriQuery ? $query->value() : $query);
    }

    /**
     * Replace the raw fragment; null removes it and an empty string retains the delimiter.
     * The receiver's policies apply; other raw components are retained subject to those policies.
     *
     * Example:
     * HttpUri::parse('/orders')->withFragment('')->value(); // '/orders#'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function withFragment(#[\SensitiveParameter] ?string $fragment): self {
        return $this->replace(HttpUriComponent::Fragment, $fragment);
    }

    /**
     * Replace one raw component. Null removes an optional component; Path requires a string.
     * The candidate is validated before any applicable policy conversion.
     *
     * Example:
     * HttpUri::parse('/orders?old')->replace(HttpUriComponent::Query, '')->value(); // '/orders?'
     *
     * @throws InvalidArgumentException If the candidate or resulting URI is invalid.
     */
    public function replace(
        HttpUriComponent $component,
        #[\SensitiveParameter] ?string $value,
    ): self {
        if ($component === HttpUriComponent::Path && $value === null) {
            throw new InvalidArgumentException('URI path requires a string.');
        }

        $raw = $this->rawComponents()->withComponents([lcfirst($component->name) => $value]);

        return self::fromComponents($raw, $this->effectivePolicies);
    }

    /**
     * Copy the donor's selected raw components atomically, including absence and empty values.
     * Unselected components are retained; the receiver's policies apply, not the donor's.
     * No arguments select nothing. Invalid masks or incompatible final structures are rejected.
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     *
     * Example:
     * HttpUri::parse('http://example.com:8080/orders?')->replaceFrom(
     *     HttpUri::parse('https://preview.example.com'), HttpUriComponent::ORIGIN,
     * )->value(); // 'https://preview.example.com/orders?'
     *
     * @throws InvalidArgumentException If a mask or resulting URI is invalid.
     */
    public function replaceFrom(
        #[\SensitiveParameter] self $donor,
        HttpUriComponent|int ...$components,
    ): self {
        $mask = self::componentMask(...$components);
        $raw  = $this->rawComponents()->withComponents($donor->rawComponents()->select($mask));

        return self::fromComponents($raw, $this->effectivePolicies);
    }

    /**
     * Copy all donor components except the selected cases and masks, atomically.
     * No arguments copy all raw components; the receiver's policies still apply.
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     * A coerced zero mask excludes nothing and therefore selects every donor component.
     *
     * Example:
     * HttpUri::parse('//example.com:8080/a')->replaceFromExcept(
     *     HttpUri::parse('//preview.example.com/b'), HttpUriComponent::Port,
     * )->value(); // '//preview.example.com:8080/b'
     *
     * @throws InvalidArgumentException If a mask or resulting URI is invalid.
     */
    public function replaceFromExcept(
        #[\SensitiveParameter] self $donor,
        HttpUriComponent|int ...$components,
    ): self {
        return $this->replaceFrom($donor, HttpUriComponent::ALL & ~self::componentMask(...$components));
    }

    /**
     * Overlay all present donor components atomically, retaining the receiver's other fields.
     * Null optional fields and an empty donor path are skipped. Explicit empty optional fields are copied.
     * The receiver's policies apply; donor policies are not transferred.
     *
     * Example:
     * HttpUri::parse('/orders?old#top')->overlay(HttpUri::parse('?new'))->value(); // '/orders?new#top'
     *
     * @throws InvalidArgumentException If the resulting URI is invalid.
     */
    public function overlay(#[\SensitiveParameter] self $donor): self {
        return $this->overlayOnly($donor, HttpUriComponent::ALL);
    }

    /**
     * Overlay only the selected present donor components.
     * No arguments select nothing. Non-strict callers may coerce scalars to integer masks.
     * Unselected fields are retained subject to the receiver's construction and maintained policies.
     *
     * Example:
     * HttpUri::parse('/orders?old')->overlayOnly(
     *     HttpUri::parse('/items?new'), HttpUriComponent::Query,
     * )->value(); // '/orders?new'
     *
     * @throws InvalidArgumentException If a mask or resulting URI is invalid.
     */
    public function overlayOnly(
        #[\SensitiveParameter] self $donor,
        HttpUriComponent|int ...$components,
    ): self {
        $mask = self::componentMask(...$components);
        $raw  = $this->rawComponents()->withComponents($donor->rawComponents()->selectPresent($mask));

        return self::fromComponents($raw, $this->effectivePolicies);
    }

    /**
     * Overlay all present donor components except the selected cases and masks.
     * No exclusions select all components. Non-strict callers may coerce scalars to integer masks.
     * Excluded fields are retained, not removed, subject to the receiver's policies.
     *
     * Example:
     * HttpUri::parse('/orders?old')->overlayExcept(
     *     HttpUri::parse('/items?new'), HttpUriComponent::Query,
     * )->value(); // '/items?old'
     *
     * @throws InvalidArgumentException If a mask or resulting URI is invalid.
     */
    public function overlayExcept(
        #[\SensitiveParameter] self $donor,
        HttpUriComponent|int ...$components,
    ): self {
        return $this->overlayOnly($donor, HttpUriComponent::ALL & ~self::componentMask(...$components));
    }

    /**
     * Invoke a callable once with the current raw component and replace it with the result.
     * Absent optional components are passed as null; Path is always a string.
     * Port is passed as its raw spelling. Results must be strings or null for optional components.
     * Exceptions from the callback propagate; callback-owned frames and diagnostics are not redacted by this library.
     *
     * Example:
     * HttpUri::parse('/ORDERS')->transform(HttpUriComponent::Path, strtolower(...))->value(); // '/orders'
     *
     * @param callable $transformer Receives a string for Path and present components, otherwise null.
     * @throws InvalidArgumentException If the result or resulting URI is invalid.
     */
    public function transform(
        HttpUriComponent $component,
        #[\SensitiveParameter] callable $transformer,
    ): self {
        $value = $transformer($this->component($component));

        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException('URI transformation must return a string or null.');
        }

        return $this->replace($component, $value);
    }

    /**
     * Retain exactly the components of a named composition, with the receiver's policies.
     * Unselected optional components become absent and an unselected path becomes empty.
     * No rooting, normalization or other policy conversion is performed.
     *
     * Example:
     * HttpUri::parse('https://user@example.com:00443/orders?')->as(HttpUriComposition::Host_Port_Path)->value();
     * // '//example.com:00443/orders'
     *
     * @throws InvalidArgumentException If the exact composition cannot form a valid HttpUri.
     */
    public function as(HttpUriComposition $composition): self {
        $intended = $this->rawComponents()->project($composition->mask());
        $uri      = self::validateComponents($intended);

        if (!$intended->equals(self::applyMaintainedPolicies($intended, $this->effectivePolicies))) {
            throw new InvalidArgumentException('URI composition does not satisfy its retained policies.');
        }

        return new self($uri, $intended->port, $this->effectivePolicies);
    }

    /**
     * Explicitly normalize the current URI using RFC 3986 and HTTP-specific rules.
     * Preserve rootless dot segments, empty query/fragment presence and retained policies.
     * This operation is not reference resolution or an HTTP request suitability check.
     *
     * Example:
     * HttpUri::parse('HTTPS://Example.COM:00443/a/../%7euser')->normalize()->value();
     * // 'https://example.com/~user'
     *
     * @throws InvalidArgumentException If the normalized tuple cannot retain valid HTTP URI roles.
     */
    public function normalize(): self {
        $scheme = $this->uri->getScheme();
        $host   = $this->host();
        $port   = $this->port();
        $path   = self::normalizePercentEncoding($this->path());

        if ($host !== null) {
            // Normalize spelling without changing the representation of an IP literal.
            $host = self::lowerHost(self::normalizePercentEncoding($host));
        }

        // A complete literal dot segment in a rooted path must start with '/.'.
        // Check after percent normalization, which can expose encoded dots.
        if (str_starts_with($path, '/') && str_contains($path, '/.')) {
            $path = UriPath::parse($path)->removeDotSegments()->value();
        } elseif ($path === '' && $scheme !== null) {
            // Ordinary HTTP URI normalization, not an OPTIONS request-target operation.
            $path = '/';
        }

        $defaultPort = match ($scheme) {
            'http'  => 80,
            'https' => 443,
            default => null,
        };

        $intended = new RawComponents(
            $scheme,
            $this->uri->getUserInfo(),
            $host,
            $port === null || $port === $defaultPort ? null : (string) $port,
            $path,
            $this->uri->getQuery(),
            $this->uri->getFragment(),
        );

        // Check exact normalized roles before applying maintained policies.
        // Never use conditional rooting to repair a normalization result.
        $validated = self::validateComponents($intended);

        return self::finish($validated, $intended, $intended, $this->effectivePolicies);
    }

    /**
     * Normalize percent triplets without changing the structure of raw fields.
     * Decode only ASCII unreserved bytes; uppercase the hexadecimal spelling of
     * every other complete triplet, leaving those bytes encoded.
     */
    private static function normalizePercentEncoding(#[\SensitiveParameter] string $value): string {
        return preg_replace_callback(
            '~%[0-9A-Fa-f]{2}~',
            static function (#[\SensitiveParameter] array $match): string {
                $character = chr(hexdec(substr($match[0], 1)));

                return preg_match('~^[A-Za-z0-9._\x7e-]$~D', $character) === 1
                    ? $character
                    : strtoupper($match[0]);
            },
            $value,
        ) ?? throw new InvalidArgumentException('Unable to normalize URI percent encoding.');
    }

    /**
     * Resolve a reference against this absolute HTTP(S) URI using RFC 3986.
     * The receiver's policies govern the result, after native reference resolution.
     *
     * Example:
     * HttpUri::parse('https://example.com/shop/items/')
     *     ->resolve(HttpUri::parse('../orders'))->value(); // 'https://example.com/shop/orders'
     *
     * @throws InvalidArgumentException If the base or resolved URI is invalid.
     */
    public function resolve(#[\SensitiveParameter] self $reference): self {
        return self::resolveReference($this, $reference, $this->effectivePolicies);
    }

    /**
     * Resolve this reference against an absolute HTTP(S) base.
     * Retain this reference's policies, not the base's policies.
     *
     * Example:
     * HttpUri::parse('../orders')
     *     ->resolveAgainst(HttpUri::parse('https://example.com/shop/items/'))->value();
     * // 'https://example.com/shop/orders'
     *
     * @throws InvalidArgumentException If the base or resolved URI is invalid.
     */
    public function resolveAgainst(#[\SensitiveParameter] self $base): self {
        return self::resolveReference($base, $this, $this->effectivePolicies);
    }

    /**
     * Resolve using the native RFC 3986 implementation against an absolute HTTP(S) base.
     * Check the expected inherited authority, path, query and fragment roles and
     * validate the resolved raw tuple before applying the supplied retained policies.
     * Do not use conditional rooting to repair a resolution result.
     *
     * @throws InvalidArgumentException If the base, native result or retained roles are invalid.
     */
    private static function resolveReference(
        #[\SensitiveParameter] self $base,
        #[\SensitiveParameter] self $reference,
        HttpUriPolicies $policies,
    ): self {
        if (!$base->isAbsolute()) {
            throw new InvalidArgumentException('URI resolution requires an absolute HTTP URI base.');
        }

        try {
            $native = $base->uri->resolve($reference->value());
        } catch (\Uri\InvalidUriException) {
            // Native exception frames may contain the reference; do not chain them.
            throw new InvalidArgumentException('Invalid resolved HTTP URI.');
        }

        $port = self::extractRawPort($native->toRawString());

        if (!self::portMatches($port, $native->getPort())) {
            throw new InvalidArgumentException('Resolved URI port representation mismatch.');
        }

        $raw = RawComponents::fromNative($native, $port);

        // Resolution chooses an entire authority, not independently mixed fields.
        // Compare inherited raw fields as well as checking the native-derived port.
        $authority    = $reference->host() !== null ? $reference : $base;
        $inheritsPath = $reference->scheme() === null && $reference->host() === null
            && $reference->path() === '';
        $query        = $inheritsPath && $reference->query() === null
            ? $base->query()
            : $reference->query();

        if ($raw->scheme !== ($reference->scheme() ?? $base->scheme())
            || $raw->userInfo !== $authority->userInfo()
            || $raw->host !== $authority->host()
            || $raw->port !== $authority->rawPort()
            || ($inheritsPath && $raw->path !== $base->path())
            || $raw->query !== $query
            || $raw->fragment !== $reference->fragment()) {
            throw new InvalidArgumentException('Resolved URI component representation mismatch.');
        }

        // The native algorithm owns path merging and literal dot removal.
        // Validate its exact raw tuple before applying any maintained policies.
        $validated = self::validateComponents($raw);

        return self::finish($validated, $raw, $raw, $policies);
    }

    /**
     * Extract the current raw tuple, preserving the separately retained port spelling.
     */
    private function rawComponents(): RawComponents {
        return RawComponents::fromNative($this->uri, $this->rawPort);
    }

    /**
     * Shared checked construction boundary for replacement and the builder.
     * Validate lexical roles before a conversion can erase malformed data.
     * The temporary rooted candidate makes the sole supported host/path
     * conflict representable for validation without a completed HttpUri.
     * Conditional rooting and dot removal precede maintained policy conversion.
     *
     * Example:
     * $raw = new RawComponents('https', null, 'example.com', null, '../orders', '', null);
     * $policies = new HttpUriPolicies(WhenRelativePathWithHost::ToAbsoluteRemovingDots);
     * HttpUri::fromComponents($raw, $policies)->value(); // 'https://example.com/orders?'
     *
     * @internal
     * @throws InvalidArgumentException If the intended tuple cannot form a valid HTTP URI.
     */
    public static function fromComponents(
        #[\SensitiveParameter]
        RawComponents   $raw,
        HttpUriPolicies $policies,
    ): self {
        $needsRoot = $raw->host !== null && $raw->host !== ''
            && $raw->path !== '' && !str_starts_with($raw->path, '/');

        $candidate = $needsRoot ? $raw->withPath('/' . $raw->path) : $raw;
        $uri       = self::validateComponents($candidate);

        $intended = $candidate;

        if ($needsRoot) {
            $intended = match ($policies->whenRelativePathWithHost) {
                WhenRelativePathWithHost::Throw                    => throw new InvalidArgumentException('A host requires an empty or rooted URI path.'),
                WhenRelativePathWithHost::ToAbsolutePreservingDots => $candidate,
                WhenRelativePathWithHost::ToAbsoluteRemovingDots   => str_contains($candidate->path, '/.')
                    ? $candidate->withPath(UriPath::parse($candidate->path)->removeDotSegments()->value())
                    : $candidate,
            };
        }

        return self::finish($uri, $candidate, $intended, $policies);
    }

    /**
     * Apply maintained policies and construct the completed immutable value.
     * The validated tuple belongs to the supplied native object. Reuse that object
     * only when the final raw tuple is identical; otherwise revalidate the final roles.
     */
    private static function finish(
        #[\SensitiveParameter]
        Uri             $uri,
        #[\SensitiveParameter]
        RawComponents   $validated,
        #[\SensitiveParameter]
        RawComponents   $intended,
        HttpUriPolicies $policies,
    ): self {
        $final = self::applyMaintainedPolicies($intended, $policies);

        if (!$validated->equals($final)) {
            $uri = self::validateComponents($final);
        }

        return new self($uri, $final->port, $policies);
    }

    /**
     * Render the intended tuple, parse it and compare every raw component exactly.
     * Reject results that parse successfully but reinterpret structural roles.
     *
     * @throws InvalidArgumentException If parsing fails or the reparsed tuple differs.
     */
    private static function validateComponents(#[\SensitiveParameter] RawComponents $intended): Uri {
        [$uri, $actual] = self::parseReference($intended->render());

        if (!$intended->equals($actual)) {
            throw new InvalidArgumentException('URI component roles or values do not match the intended components.');
        }

        return $uri;
    }

    /**
     * Apply maintained scheme/host case and repeated path slash settings.
     * The enclosing candidate has been validated; any conditional rooting and
     * literal dot removal have already run. Skip slash collapse on unchanged paths.
     * The caller validates final URI roles if the tuple changes.
     */
    private static function applyMaintainedPolicies(
        #[\SensitiveParameter]
        RawComponents   $raw,
        HttpUriPolicies $policies,
    ): RawComponents {
        $raw = self::applyCase($raw, $policies->schemeAndHostCase);

        // The enclosing candidate has already been checked. No repeated
        // literal slash means Collapse cannot change its path.
        if ($policies->repeatedPathSlashes === RepeatedPathSlashes::Collapse
            && str_contains($raw->path, '//')) {
            $raw = $raw->withPath(UriPath::parse($raw->path, RepeatedPathSlashes::Collapse)->value());
        }

        return $raw;
    }

    /**
     * Apply the chosen spelling policy only to the raw scheme and host.
     * Preserve leaves the candidate unchanged; LowerCase retains percent triplets.
     */
    private static function applyCase(
        #[\SensitiveParameter]
        RawComponents     $raw,
        SchemeAndHostCase $policy,
    ): RawComponents {
        if ($policy === SchemeAndHostCase::Preserve) {
            return $raw;
        }

        return $raw->withSchemeAndHost(
            $raw->scheme === null ? null : strtolower($raw->scheme),
            $raw->host === null ? null : self::lowerHost($raw->host),
        );
    }

    /**
     * Lowercase literal ASCII letters in the raw host without changing percent triplets.
     * This is a spelling operation, not IP normalization or host equivalence.
     */
    private static function lowerHost(#[\SensitiveParameter] string $host): string {
        // Percent triplets retain their exact spelling; only literal ASCII letters change.
        return preg_replace_callback(
            '~%[0-9A-Fa-f]{2}|[A-Z]+~',
            static fn(#[\SensitiveParameter] array $match): string =>
                $match[0][0] === '%' ? $match[0] : strtolower($match[0]),
            $host,
        ) ?? throw new InvalidArgumentException('Unable to apply URI host case policy.');
    }

    /**
     * Extract the raw port from a reference already accepted by the native parser.
     * Preserve absent, empty and zero-padded port fields distinctly. Isolate
     * authority, userinfo and bracketed IP literals before locating the port.
     *
     * @throws InvalidArgumentException If the authority representation is inconsistent.
     */
    private static function extractRawPort(#[\SensitiveParameter] string $value): ?string {
        if (preg_match('~\A(?:[A-Za-z][A-Za-z0-9+.-]*:)?//([^/?#]*)~', $value, $authority) !== 1) {
            return null;
        }

        $hostPort = $authority[1];
        $at       = strrpos($hostPort, '@');

        if ($at !== false) {
            $hostPort = substr($hostPort, $at + 1);
        }

        if (preg_match('~\A(?:\[[^\]]*\]|[^:]*)(?::([0-9]*))?\z~', $hostPort, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new InvalidArgumentException('Invalid URI authority representation.');
        }

        return $parts[1] ?? null;
    }

    /**
     * Check that a raw port agrees with the native numeric port.
     * Treat absent and empty fields as no numeric port, and compare nonempty
     * decimal spellings without an integer cast that could overflow.
     */
    private static function portMatches(#[\SensitiveParameter] ?string $rawPort, #[\SensitiveParameter] ?int $numericPort): bool {
        if ($rawPort === null || $rawPort === '') {
            return $numericPort === null;
        }

        // Compare decimal spellings rather than casting potentially overflowing input.
        $digits = ltrim($rawPort, '0');

        return $numericPort !== null && ($digits === '' ? '0' : $digits) === (string) $numericPort;
    }

    /**
     * Return whether an explicit scheme is present.
     *
     * Example:
     * HttpUri::parse('//example.com')->hasScheme(); // false
     */
    public function hasScheme(): bool {
        return $this->scheme() !== null;
    }

    /**
     * Return whether userinfo is present, including an empty userinfo.
     *
     * Example:
     * HttpUri::parse('https://@example.com')->hasUserInfo(); // true
     */
    public function hasUserInfo(): bool {
        return $this->userInfo() !== null;
    }

    /**
     * Return whether an authority host is present.
     *
     * Example:
     * HttpUri::parse('//example.com')->hasHost(); // true
     */
    public function hasHost(): bool {
        return $this->host() !== null;
    }

    /**
     * Return whether an explicit port field is present, including an empty port.
     * Use port() !== null to test for an explicit numeric port.
     *
     * Example:
     * HttpUri::parse('https://example.com:')->hasPort(); // true
     */
    public function hasPort(): bool {
        return $this->rawPort() !== null;
    }

    /**
     * Return whether the raw path is nonempty. The root path counts as nonempty.
     *
     * Example:
     * HttpUri::parse('https://example.com/')->hasPath(); // true
     */
    public function hasPath(): bool {
        return $this->path() !== '';
    }

    /**
     * Return whether a query is present, including an empty query.
     *
     * Example:
     * HttpUri::parse('/items?')->hasQuery(); // true
     */
    public function hasQuery(): bool {
        return $this->query() !== null;
    }

    /**
     * Return whether a fragment is present, including an empty fragment.
     *
     * Example:
     * HttpUri::parse('/items#')->hasFragment(); // true
     */
    public function hasFragment(): bool {
        return $this->fragment() !== null;
    }

    /**
     * Return whether the raw path starts with a literal slash, including the root.
     *
     * Example:
     * HttpUri::parse('/')->hasLeadingSlash(); // true
     */
    public function hasLeadingSlash(): bool {
        return str_starts_with($this->path(), '/');
    }

    /**
     * Return whether the raw path ends with a literal slash, including the root.
     *
     * Example:
     * HttpUri::parse('/items/?page=2')->hasTrailingSlash(); // true
     */
    public function hasTrailingSlash(): bool {
        return str_ends_with($this->path(), '/');
    }

    /**
     * Return whether this is the empty URI reference, independently of policies.
     * An explicit empty query or fragment is not an empty reference.
     *
     * Example:
     * HttpUri::parse('')->isEmpty(); // true
     */
    public function isEmpty(): bool {
        return !$this->hasHost() && !$this->hasPath() && !$this->hasQuery() && !$this->hasFragment();
    }

    /**
     * Return whether the explicit scheme is HTTP, ignoring ASCII letter case.
     * This does not assess HTTP request suitability.
     *
     * Example:
     * HttpUri::parse('HTTP://example.com')->isHttp(); // true
     */
    public function isHttp(): bool {
        return $this->uri->getScheme() === 'http';
    }

    /**
     * Return whether the explicit scheme is HTTPS, ignoring ASCII letter case.
     * This does not assess transport security or request suitability.
     *
     * Example:
     * HttpUri::parse('HTTPS://example.com')->isHttps(); // true
     */
    public function isHttps(): bool {
        return $this->uri->getScheme() === 'https';
    }

    /**
     * Return whether an HTTP(S) scheme is explicitly present.
     *
     * Example:
     * HttpUri::parse('https://example.com')->isAbsolute(); // true
     * HttpUri::parse('//example.com')->isAbsolute(); // false
     * HttpUri::parse('/orders')->isAbsolute(); // false
     */
    public function isAbsolute(): bool {
        return $this->scheme() !== null;
    }

    /**
     * Compare exact current raw component values and presence, independent of policies.
     *
     * Example:
     * HttpUri::parse('/orders')->equals(HttpUri::parse('/orders', WhenRelativePathWithHost::Throw)); // true
     */
    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->rawComponents()->equals($other->rawComponents());
    }

    /**
     * Compare exactly the raw components selected by the supplied cases and masks.
     * Policies are not compared. An empty comparison scope is true.
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     *
     * Example:
     * HttpUri::parse('/orders?x=1')->equalsOnly(HttpUri::parse('/orders?x=2'), HttpUriComponent::Path); // true
     *
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function equalsOnly(
        #[\SensitiveParameter]
        self                    $other,
        HttpUriComponent|int ...$components,
    ): bool {
        $mask = self::componentMask(...$components);

        return $this->rawComponents()->select($mask) === $other->rawComponents()->select($mask);
    }

    /**
     * Compare all raw components except the supplied cases and masks.
     * Policies are not compared. With no exclusions, this agrees with equals().
     * Non-strict PHP callers may coerce scalar arguments to integer masks before validation.
     *
     * Example:
     * HttpUri::parse('/orders?x=1')->equalsExcept(HttpUri::parse('/orders?x=2'), HttpUriComponent::Query); // true
     *
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function equalsExcept(
        #[\SensitiveParameter] self                 $other,
        HttpUriComponent|int ...$components,
    ): bool {
        $mask = HttpUriComponent::ALL & ~self::componentMask(...$components);

        return $this->rawComponents()->select($mask) === $other->rawComponents()->select($mask);
    }

    /**
     * Compare all raw components under the supplied trailing-slash condition.
     * Only the path comparison can differ from equals(); policies are not compared.
     *
     * Example:
     * HttpUri::parse('/orders')->equalsWith(HttpUri::parse('/orders/'), TrailingSlashComparison::Ignore); // true
     */
    public function equalsWith(
        #[\SensitiveParameter]
        self                    $other,
        TrailingSlashComparison $comparison,
    ): bool {
        return $this->rawComponents()->equalsWith($other->rawComponents(), $comparison, HttpUriComponent::ALL);
    }

    /**
     * Compare only the selected raw components under the supplied trailing-slash condition.
     * An empty scope is true. Non-strict callers may coerce scalars to integer masks.
     *
     * Example:
     * HttpUri::parse('/orders?x=1')->equalsOnlyWith(HttpUri::parse('/orders/?x=2'), TrailingSlashComparison::Ignore, HttpUriComponent::Path); // true
     *
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function equalsOnlyWith(
        #[\SensitiveParameter]
        self                     $other,
        TrailingSlashComparison  $comparison,
        HttpUriComponent|int  ...$components,
    ): bool {
        $mask = self::componentMask(...$components);

        return $this->rawComponents()->equalsWith($other->rawComponents(), $comparison, $mask);
    }

    /**
     * Compare all raw components except the supplied cases and masks under the supplied trailing-slash condition.
     * With no exclusions, this agrees with equalsWith(). Non-strict callers may coerce scalars to integer masks.
     *
     * Example:
     * HttpUri::parse('/orders?x=1')->equalsExceptWith(HttpUri::parse('/orders/?x=2'), TrailingSlashComparison::Ignore, HttpUriComponent::Query); // true
     *
     * @throws InvalidArgumentException If any mask is negative or contains undefined bits.
     */
    public function equalsExceptWith(
        #[\SensitiveParameter]
        self                     $other,
        TrailingSlashComparison  $comparison,
        HttpUriComponent|int  ...$components,
    ): bool {
        $mask = HttpUriComponent::ALL & ~self::componentMask(...$components);

        return $this->rawComponents()->equalsWith($other->rawComponents(), $comparison, $mask);
    }

    /**
     * Compare exact raw components and all effective policy settings.
     *
     * Example:
     * HttpUri::parse('/orders')->equalsIncludingPolicies(HttpUri::parse('/orders', WhenRelativePathWithHost::Throw)); // false
     */
    public function equalsIncludingPolicies(#[\SensitiveParameter] self $other): bool {
        return $this->equals($other) && $this->effectivePolicies->equals($other->effectivePolicies);
    }

    /**
     * Return the current raw URI reference as a string.
     *
     * Example:
     * (string) HttpUri::parse('https://example.com/orders?'); // 'https://example.com/orders?'
     */
    public function __toString(): string {
        return $this->value();
    }

    /**
     * Serialize the current raw reference and all effective policies as versioned scalar data.
     * The serialized value may contain sensitive information and is not redacted.
     *
     * Example:
     * $uri = HttpUri::parse('https://[2001:DB8::1]/');
     * $uri->__serialize()['raw']; // 'https://[2001:DB8::1]/'
     * $uri->__serialize()['version']; // 2
     *
     * @return array{version: int, raw: string, policies: array{WhenRelativePathWithHost: string, SchemeAndHostCase: string, RepeatedPathSlashes: string}}
     */
    public function __serialize(): array {
        return [
            'version'  => 2,
            'raw'      => $this->value(),
            'policies' => $this->effectivePolicies->toVersionTwo(),
        ];
    }

    /**
     * Restore a validated completed state without applying conversions.
     * Version 1 retains its serialized policies and uses RepeatedPathSlashes::Preserve.
     * Legacy unversioned references use fixed historical defaults.
     * Redaction applies to this method's arguments, not to PHP's unserialize() caller frame.
     *
     * Example:
     * $uri = HttpUri::parse('https://[2001:DB8::1]/', SchemeAndHostCase::LowerCase);
     * $restored = unserialize(serialize($uri));
     * $restored->equalsIncludingPolicies($uri); // true
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the serialized URI or policy state is invalid.
     */
    public function __unserialize(#[\SensitiveParameter] array $data): void {
        if (!is_string($data['raw'] ?? null)) {
            throw new InvalidArgumentException('Invalid serialized HTTP URL.');
        }

        if (array_key_exists('version', $data)) {
            if (count($data) !== 3 || !is_array($data['policies'] ?? null)) {
                throw new InvalidArgumentException('Invalid serialized HTTP URI schema.');
            }

            $policies = match ($data['version']) {
                1       => HttpUriPolicies::fromVersionOne($data['policies']),
                2       => HttpUriPolicies::fromVersionTwo($data['policies']),
                default => throw new InvalidArgumentException('Invalid serialized HTTP URI schema.'),
            };
        } else {
            $policies = HttpUriPolicies::legacy();
        }

        [$uri, $raw] = self::parseReference($data['raw']);

        if (!$raw->equals(self::applyMaintainedPolicies($raw, $policies))) {
            throw new InvalidArgumentException('Serialized URI does not satisfy its retained policies.');
        }

        $this->uri               = $uri;
        $this->rawPort           = $raw->port;
        $this->effectivePolicies = $policies;
    }
}
