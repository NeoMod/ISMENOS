# VS Code Dev Containers

Use Dev Containers to avoid host PHP, Composer, Node, npm, or database client installs.

## Open

1. Install Docker Desktop.
2. Install VS Code Dev Containers extension.
3. Copy env sample:
   ```sh
   cp .env.example .env
   ```
4. In VS Code, run `Dev Containers: Reopen in Container`.

VS Code builds the `dev` image from `docker-compose.yml` plus `docker-compose.dev.yml`, starts `app`, `db`, and `apprise`, then runs:

```sh
composer install --no-interaction --prefer-dist
npm --prefix frontend ci
```

App URL:

```text
http://localhost:8080
```

## Common Commands

Run commands inside VS Code terminal after container opens:

```sh
php -v
composer install --no-interaction --prefer-dist
npm --prefix frontend ci
php spark migrate --all
./vendor/bin/phpunit
npm --prefix frontend run typecheck
npm --prefix frontend run build
```

Do not run host PHP/npm commands for validation.
