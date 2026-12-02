# PHP UriEx

UriEx stands for URI Extension.

This project is under initial development. The library API is not yet implemented.

The original `Url`, `UrlEntity`, and `UrlObject` class skeletons from January 31, 2022 are preserved in `src/` as historical records. They are not part of the current API and are excluded from Composer classmaps, PHPUnit's source scope, and distribution archives.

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
