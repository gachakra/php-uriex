# PHP UriEx

UriEx stands for URI Extension.

This project is under initial development. The library API is not yet implemented.

## Development requirements

- PHP 8.5 or later with the URI extension
- Composer 2
- Docker with Docker Compose (optional)

## Development with Docker

```sh
docker compose up -d --build
docker compose exec php php -v
docker compose exec php composer check-platform-reqs
docker compose down
```

The container installs Composer dependencies on startup. For a one-off installation without starting the service:

```sh
docker compose run --rm php composer install
```

## Development without Docker

```sh
composer install
composer check-platform-reqs
```

PHPUnit is configured; tests will be added with the library implementation.
