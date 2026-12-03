# PHP UriEx

**One URI, multiple compositions.**

UriEx stands for **URI Extension**, enabling flexible, explicit, and expressive URI manipulation in PHP.
<br><sup>pronounced: [ "URI-E-X" | "U-ri-ex" | "yuriex" | whatever ]</sup>
<br>

Immutable URI objects, component-level operations, and structured composition for PHP >= 8.5.

This project is under active development and has not yet been released.

## Development requirements

- PHP 8.5 or later with the URI extension
- Composer 2
- PHP extensions required by PHPUnit for development, including DOM, mbstring, XML, and XMLWriter (Composer checks the complete set)
- Docker with Docker Compose (optional)

## Development with Docker

Build the image and install dependencies before starting the long-running service:

```sh
docker compose run --rm --build php composer install --no-interaction
docker compose up -d
docker compose exec php php -v
docker compose exec php composer check-platform-reqs
docker compose down
```

The service does not install dependencies automatically. Rerun the Composer install command when dependencies need to be installed or synchronized.

## Development without Docker

```sh
composer install
composer check-platform-reqs
```

PHPUnit is configured; tests will be added with the library implementation.

I call it ゆりえ
