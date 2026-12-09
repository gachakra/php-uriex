# Local development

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

Use either the host or the container for dependency installation, making sure the PHP version and extensions satisfy the project requirements. The repository tracks `composer.lock`; use `composer install` to reproduce the development dependencies. Use `composer update` only for intentional dependency updates.

## Continuous integration

GitHub Actions runs the main test job directly on PHP 8.5 with Composer 2, including Composer validation, platform and PSR-4 checks, PHPUnit, executable examples with assertions enabled, and distribution archive parity. The workflow also runs PHPUnit on the minimum supported PHP patch (8.5.0) and checks query generation under an alternate PHP configuration. A separate Docker job checks successful Composer completion, shared dependencies, project-specific image tags, single-service build responsibility, shared image IDs, stable PHP container identity across unchanged rebuilds and subsequent starts, PHPUnit, and that a failed Composer installation blocks PHP startup until dependencies can be installed successfully again.

See [executable examples](../../examples/README.md) for example commands.
