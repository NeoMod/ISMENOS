# Container Test Commands

All commands run through Docker containers. Host PHP, Composer, Node, npm, and database clients are not required.

## Prepare

```sh
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.dev.yml build app
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d db
```

## Backend Dependencies

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app composer install --no-interaction --prefer-dist
```

CodeIgniter itself is the `codeigniter4/framework` Composer package (not vendored). To pick up framework patch releases, run `composer update codeigniter4/framework` the same way and commit `composer.lock`. Check the CodeIgniter upgrade guide for changes to files under `app/Config` on minor releases.

## Frontend Dependencies

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend ci
```

`npm ci` installs exactly what `frontend/package-lock.json` lists. To add or upgrade a package, run `npm --prefix frontend install <package>` the same way and commit both `package.json` and `package-lock.json`.

Container frontend packages live in a Docker volume, separate from any host `frontend/node_modules`.

## PHP Syntax/Lint

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app bash -lc 'find app public tests -name "*.php" -print0 | xargs -0 -n1 php -l'
```

## CodeIgniter Tests

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app ./vendor/bin/phpunit
```

Normal CI and local default test runs do not send real Apprise notifications.

## Frontend Typecheck

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend run typecheck
```

## Frontend Build

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend run build
```

## Optional Vite Hot Reload

Starts dev-only frontend profile on port `5173`:

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile frontend up frontend
```

## Frontend Smoke Tests

Install Chromium and run the Playwright smoke suite in one container (`--rm` discards the browser afterwards):

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app bash -lc 'cd frontend && npx playwright install --with-deps chromium && npm run test:smoke'
```

## Docker Image Build Test

```sh
docker build \
  --target app \
  --build-arg VERSION=validation-test \
  --build-arg REVISION=local \
  --build-arg CREATED="$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
  -t ismenos:validation-test \
  -f docker/php/Dockerfile .
```

## Migration Test Against MariaDB

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d db
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark migrate --all
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark migrate:status
```

## Optional Apprise Smoke Test

Skipped by default. Runs only when `APPRISE_INTEGRATION_TESTS=true`.

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d apprise
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm \
  -e NOTIFICATIONS_ENABLED=true \
  -e APPRISE_INTEGRATION_TESTS=true \
  -e APPRISE_API_URL=http://apprise:8000 \
  -e APPRISE_TEST_TARGET='ntfy://ntfy.example.com/your-placeholder-topic' \
  app composer test:apprise-smoke
```

If not enabled, command prints `Apprise smoke test skipped` and exits 0.

## Manual Push Smoke Test

After browser subscribes, send one real web push through backend:

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark ismenos:test-push
```

Optional explicit user:

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark ismenos:test-push 1
```

Command prints clear status for:
- success
- missing or disabled push config
- no active subscriptions
- send failure

Manual migrations remain the default flow for validation and local runs.
Production compose can opt into startup migrations with `AUTO_MIGRATE=true`, but that is not enabled by default.

## Full Validation Gate

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app composer install --no-interaction --prefer-dist
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend ci
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app bash -lc 'find app public tests -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app ./vendor/bin/phpunit
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend run typecheck
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm --no-deps app npm --prefix frontend run build
docker build --target app -t ismenos:validation-test -f docker/php/Dockerfile .
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark migrate --all
```
