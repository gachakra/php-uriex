# PHP UriEx

**One URI, multiple compositions.**

UriEx stands for **URI Extension**, enabling flexible, explicit, and expressive URI manipulation in PHP.
<br><sup>pronounced: [ "URI-E-X" | "U-ri-ex" | "yuriex" | whatever ]</sup>
<br>

Immutable URI objects, component-level operations, and structured composition for PHP >= 8.5.

This project is under active development and has not yet been released. The initial `HttpUri` API is available; component selection, comparison, and composition are not yet implemented.

## HttpUri

An immutable value object for HTTP and HTTPS URLs and relative URI references in an HTTP context. It composes PHP's native `Uri\Rfc3986\Uri` parser without resolving relative references or normalizing the original string.

```php
use Notonza\PhpUriEx\HttpUri;

$uri = HttpUri::parse('https://example.com/orders/?page=2#top');

$uri->value();      // 'https://example.com/orders/?page=2#top'
(string) $uri;      // 'https://example.com/orders/?page=2#top'
$uri->scheme();     // 'https'
$uri->userInfo();   // null
$uri->host();       // 'example.com'
$uri->port();       // null
$uri->path();       // '/orders/'
$uri->query();      // 'page=2'
$uri->fragment();   // 'top'
$uri->isAbsolute(); // true

$reference = HttpUri::parse('/orders?');
$reference->isAbsolute(); // false
$reference->query();      // ''
```

Textual accessors return raw components without delimiters; absent optional components return null. The path is a string, including an empty path. The port is an explicitly supplied numeric port, not an inferred default. Both an absent port and an empty port (a colon without digits) return null; `value()` preserves the distinction and any leading zeros. Empty userinfo, queries, and fragments differ from absent ones.

The factory rejects malformed URI references, non-HTTP(S) schemes, and empty hosts in authorities with `InvalidArgumentException`. Relative paths, network-path references, query-only references, fragment-only references, and the empty reference are supported. This is not a network destination, redirect, or security-policy validator.

### Behavioral Policies

HttpUri separates what a URI represents from how it behaves.

Policies are retained by each immutable URI instance and govern how subsequent operations are performed.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\WhenRelativePathWithHost;
use Notonza\PhpUriEx\SchemeAndHostCase;

$reference = HttpUri::parse('../Orders');

$reference->withHost('Example.COM')->value();
// '//Example.COM/../Orders'

$uri = $reference->withPolicies(
    WhenRelativePathWithHost::ToAbsoluteRemovingDots,
    SchemeAndHostCase::LowerCase,
);

$uri->withHost('Example.COM')->value();
// '//example.com/Orders'

$reference->value();
// '../Orders'
```

The same component operation can produce different results according to the retained policies, without changing the original URI.

**WhenRelativePathWithHost**

Controls how a nonempty rootless path is handled when combined with a nonempty host. Empty paths and already rooted paths are unaffected.

| Policy | Resulting path for `../Orders` |
| --- | --- |
| `Throw` | `InvalidArgumentException` |
| `ToAbsolutePreservingDots` (default) | `/../Orders` |
| `ToAbsoluteRemovingDots` | `/Orders` |

**SchemeAndHostCase**

Controls the actual spelling of the scheme and host.

| Policy | Result for `HTTPS://Example.COM` |
| --- | --- |
| `Preserve` (default) | `HTTPS://Example.COM` |
| `LowerCase` | `https://example.com` |

Policies do not imply general normalization or reference resolution. Case conversion preserves percent-triplet spelling and leaves unrelated components unchanged. Dot removal handles only literal dot segments when rooting a path.

See [Behavioral Policies](https://github.com/gachakra/php-uriex/blob/develop/docs/http-uri-policies.md) for detailed contracts.

### Equality

URI values and behavioral policies have distinct equality semantics.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\WhenRelativePathWithHost;

$a = HttpUri::parse('../Orders');

$b = $a->withPolicies(
    WhenRelativePathWithHost::Throw,
);

$a->equals($b);                  // true
$a->equalsIncludingPolicies($b); // false
```

`equals()` compares raw component values and presence, including raw port spelling, independently of policies.

`equalsIncludingPolicies()` additionally compares the effective policy settings.

Neither operation implies normalized resource identity.

### Serialization

PHP serialization preserves the current raw URI reference and all effective behavioral policies, including defaults, in a versioned scalar payload.

```php
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\SchemeAndHostCase;

HttpUri::parse('https://example.com:00443/Orders', SchemeAndHostCase::LowerCase)
    ->__serialize();

// [
//     'version'  => 1,
//     'raw'      => 'https://example.com:00443/Orders',
//     'policies' => [
//         'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
//         'SchemeAndHostCase'        => 'LowerCase',
//     ],
// ]
```

The schema version is independent of the package version.

Unserialization validates the stored URI and policy settings without applying conversions. Invalid schemas, unsupported versions, and inconsistent policy states are rejected.

Legacy unversioned raw-only payloads remain readable, preserving their exact raw component representations and restoring the fixed historical defaults (`ToAbsolutePreservingDots` and `Preserve`). Unrelated legacy fields are ignored and cannot select policies.

### Userinfo

```php
$uri = HttpUri::parse('https://user:password@example.com/orders');

$uri->userInfo(); // 'user:password'
$uri->host();     // 'example.com'
```

Userinfo is preserved as a URI component, not interpreted as authentication credentials. Its presence does not imply that the reference is suitable for an HTTP request. [RFC 9110 §4.2.4](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.4) prohibits generating userinfo in HTTP message target URIs or field values and recommends rejecting userinfo in untrusted HTTP(S) references before use.

**Sensitive information:** `value()`, `__toString()`, and `userInfo()` return unredacted values. Object dumps and serialized data may also expose the current raw reference. Do not log or dump untrusted or sensitive URLs without applying an appropriate redaction policy; other components, including query parameters, can also contain secrets.

## Development requirements

- PHP 8.5 or later with the URI extension
- Composer 2
- PHP extensions required by PHPUnit for development, including DOM, mbstring, XML, and XMLWriter (Composer checks the complete set)
- Docker with Docker Compose 2.39.3 or later (optional)

## Development with Docker

The PHP and Composer services use the same PHP 8.5 image, including the URI extension and Composer itself. Only the Composer service builds the shared image; the PHP service uses the locally built image without pulling it from a registry. The Composer service installs project dependencies and exits. When starting a stopped or new PHP development service with `docker compose up`, PHP starts only after Composer completes successfully.

```sh
docker compose up -d --build --remove-orphans
docker compose ps -a
```

The expected state is `composer` exited with code 0 and `php` running. If installation fails while starting a stopped or new PHP service with `up`, PHP will not start. Inspect the Composer output with:

```sh
docker compose logs composer
```

Do not use `docker compose restart` to revalidate dependencies: it does not enforce the successful-completion condition. To stop PHP and start it again only after a successful Composer installation, use:

```sh
docker compose stop php
docker compose up -d --build
```

Both services bind-mount the project directory, so they share the host's `vendor/` directory with the local IDE. Only the Composer download cache is persisted in a named volume; the Composer home and authentication configuration are not mounted.

Open a shell or run tests:

```sh
docker compose exec php bash
docker compose exec php vendor/bin/phpunit
```

Synchronize dependencies after changing branches or updating the lock file:

```sh
docker compose run --rm composer
```

Use the Composer service for explicit dependency management and other Composer commands:

```sh
docker compose run --rm composer composer update
docker compose run --rm composer composer validate --strict
docker compose run --rm composer composer check-platform-reqs
```

Do not run concurrent dependency installations or run tests while dependencies are being modified. The startup dependency condition does not stop an already-running PHP container during later Composer operations. When the PHP environment changes, rebuild the shared image and apply the new image to the services with `docker compose up -d --build`. To build the image separately, use `docker compose build composer`, followed by `docker compose up -d --no-build` to apply it. The PHP service has no separate build configuration. An actual image change may recreate the PHP container and interrupt active shell sessions.

Build provenance attestations are disabled for this local development image to avoid changes to the OCI index digest caused solely by build metadata during otherwise unchanged cached rebuilds. The explicit `provenance: "disabled=true"` setting also works with the Compose 2.40.3 Bake build path, where `provenance: false` can be omitted from the generated Bake configuration. Docker Compose 2.39.3 or later is required for this workaround: earlier versions such as 2.39.0 accept the provenance setting but do not forward it to Bake. This setting is intended for local development images, not for images published for distribution.

The shared image uses a fixed repository name and includes the Compose project name in its tag (by default, `php-uriex:local-php-uriex`). Compose supplies `COMPOSE_PROJECT_NAME` automatically; no separate environment variable configuration is needed. When working with multiple checkouts or Git worktrees, use a distinct project name for each checkout, for example:

```sh
docker compose -p php-uriex-worktree-a up -d --build
docker compose -p php-uriex-worktree-a exec php vendor/bin/phpunit
```

Use the same project name for all subsequent Compose commands for that checkout. Distinct project names isolate the image tags, containers, networks, and Composer cache volumes. Docker image tags are limited to 128 characters, so the `local-` prefix leaves at most 122 characters for the Compose project name; use `-p` to specify a shorter name if necessary.

On native Linux, files created by the root-running Composer container may be owned by root. If switching to host-side Composer and the generated files are not writable, stop the development service, ensure no Composer operation is running, and restore ownership of the generated files to your local user from the project root:

```sh
if [ -d vendor ] && [ ! -L vendor ]; then
    sudo chown -hR -P "$(id -u):$(id -g)" vendor
fi

# If composer.lock is root-owned:
if [ -f composer.lock ] && [ ! -L composer.lock ]; then
    sudo chown -h "$(id -u):$(id -g)" composer.lock
fi
```

Only adjust ownership of the generated files that require it. Do not apply these commands to a symlinked `vendor` directory or `composer.lock`; inspect their targets separately and manage ownership according to that location's policy. The Linux `chown` options above also prevent following symlinks within the real `vendor` directory. Docker-based installation may recreate root-owned files; do not change permissions or ownership of the entire checkout.

Stop the environment with `docker compose down`. Add `--volumes` only when you also want to discard the Composer download cache. The host's `vendor/` directory is not part of that volume.

## Development without Docker

Install PHP 8.5 with the required extensions and Composer 2 on the host. On macOS with Homebrew, Composer can be installed with `brew install composer`; see the [Composer download page](https://getcomposer.org/download/) for other platforms.

```sh
php -v
php --ri uri
composer --version
composer install
composer check-platform-reqs
vendor/bin/phpunit
```

Use either the host or the container for dependency installation, making sure the PHP version and extensions satisfy the project requirements. The first installation without a lock file generates `composer.lock`; once it is tracked, use `composer install` to reproduce the development dependencies.

## Continuous integration

GitHub Actions runs the main test job directly on PHP 8.5 with Composer 2, including Composer validation, platform and PSR-4 checks, and PHPUnit. A separate Docker job checks successful Composer completion, shared dependencies, project-specific image tags, single-service build responsibility, shared image IDs, stable PHP container identity across unchanged rebuilds and subsequent starts, PHPUnit, and that a failed Composer installation blocks PHP startup until dependencies can be installed successfully again.

I call it ゆりえ
