# PHP UriEx

UriEx stands for URI Extension.

This project is under initial development. The initial `HttpUrl` API is available; component selection, comparison, and composition are not yet implemented.

The original `Url`, `UrlEntity`, and `UrlObject` class skeletons from January 31, 2022 are preserved in `src/` as historical records. They are not part of the current API and are excluded from Composer classmaps, PHPUnit's source scope, and distribution archives.

## HttpUrl

An immutable value object for HTTP and HTTPS URLs and relative URI references in an HTTP context. It composes PHP's native `Uri\Rfc3986\Uri` parser without resolving relative references or normalizing the original string.

```php
use Notonza\PhpUriEx\HttpUrl;

$url = HttpUrl::parse('https://example.com/orders/?page=2#top');

$url->value();      // 'https://example.com/orders/?page=2#top'
(string) $url;      // 'https://example.com/orders/?page=2#top'
$url->scheme();     // 'https'
$url->userInfo();   // null
$url->host();       // 'example.com'
$url->port();       // null
$url->path();       // '/orders/'
$url->query();      // 'page=2'
$url->fragment();   // 'top'
$url->isAbsolute(); // true

$reference = HttpUrl::parse('/orders?');
$reference->isAbsolute(); // false
$reference->query();      // ''
```

Textual accessors return raw components without delimiters; absent optional components return null. The path is a string, including an empty path. The port is an explicitly supplied numeric port, not an inferred default. Both an absent port and an empty port (a colon without digits) return null; `value()` preserves the distinction and any leading zeros. Empty userinfo, queries, and fragments differ from absent ones.

The factory rejects malformed URI references, non-HTTP(S) schemes, and empty hosts in authorities with `InvalidArgumentException`. Relative paths, network-path references, query-only references, fragment-only references, and the empty reference are supported. This is not a network destination, redirect, or security-policy validator.

### Serialization

PHP serialization stores only the original URI reference. Unserialization parses and validates that reference again, preserving the original component representations, including compressed IPv6 hosts.

### Userinfo

```php
$url = HttpUrl::parse('https://user:password@example.com/orders');

$url->userInfo(); // 'user:password'
$url->host();     // 'example.com'
```

Userinfo is preserved as a URI component, not interpreted as authentication credentials. Its presence does not imply that the reference is suitable for an HTTP request. [RFC 9110 §4.2.4](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.4) prohibits generating userinfo in HTTP message target URIs or field values and recommends rejecting userinfo in untrusted HTTP(S) references before use.

**Sensitive information:** `value()`, `__toString()`, and `userInfo()` return unredacted values. Object dumps and serialized data may also expose the original reference. Do not log or dump untrusted or sensitive URLs without applying an appropriate redaction policy; other components, including query parameters, can also contain secrets.

## Development requirements

- PHP 8.5 or later with the URI extension
- Composer 2
- PHP extensions required by PHPUnit for development, including DOM, mbstring, XML, and XMLWriter (Composer checks the complete set)
- Docker with Docker Compose (optional)

## Development with Docker

The Dockerfile prepares PHP, its extensions, and Composer itself. Project dependencies are installed separately, using Docker Compose, so changing dependencies does not require rebuilding the PHP image.

```sh
docker compose build
docker compose run --rm php composer install --no-interaction
docker compose run --rm php vendor/bin/phpunit
```

The project directory is bind-mounted into the container. Composer writes `vendor/` into the local working tree so the host IDE can index dependencies. The Composer download cache is stored in a named volume and reused by subsequent commands; the Composer home and authentication configuration are not mounted.

For an interactive, long-running development container:

```sh
docker compose up -d
docker compose exec php bash
```

Inside the container, use the usual commands:

```sh
composer install
composer check-platform-reqs
vendor/bin/phpunit
```

The service does not install dependencies automatically. Rerun `composer install` when switching to a branch with different dependencies. Use `composer update` when intentionally updating dependency versions. Rebuild the image when the PHP environment changes.

Stop and remove the development container with `docker compose down`. Add `--volumes` only when you also want to discard the Composer download cache. The local `vendor/` directory is not part of that volume.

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

GitHub Actions runs the main test job directly on PHP 8.5 with Composer 2, including Composer validation, platform and PSR-4 checks, and PHPUnit. A separate Docker job checks that the development image and Compose-based installation and tests work as documented.
