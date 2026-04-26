# ISMENOS Deployment

## Docker Compose

Set environment:

```env
ISMENOS_IMAGE=git.example.com/example/ismenos:v0.2.0-alpha.1
APP_BASE_URL=https://water.example.com
MARIADB_ROOT_PASSWORD=replace-with-long-random-root-password
MARIADB_PASSWORD=replace-with-long-random-app-db-password
CI_ENCRYPTION_KEY=replace-with-generated-encryption-key
ISMENOS_ADMIN_USERNAME=admin
ISMENOS_ADMIN_PASSWORD=replace-with-long-admin-password
```

Required before startup:

- `ISMENOS_IMAGE`
- `MARIADB_ROOT_PASSWORD`
- `MARIADB_PASSWORD`
- `CI_ENCRYPTION_KEY`
- `ISMENOS_ADMIN_USERNAME`
- `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`

Also required when browser push is enabled:

- `PUSH_VAPID_SUBJECT`
- `PUSH_VAPID_PUBLIC_KEY`
- `PUSH_VAPID_PRIVATE_KEY`

Compose now fails fast when required secrets are missing. Do not treat placeholder values in `.env.example` as safe.

Pull and start:

```sh
docker compose pull
docker compose up -d db apprise
docker compose run --rm app php spark migrate --all
docker compose up -d
```

`docker-compose.yml` is deploy-from-image only. It does not build source. Use `docker-compose.dev.yml` for local source builds.

Open `APP_BASE_URL`.

Then sign in at `APP_BASE_URL/login`. If no admin exists yet, app bootstraps first single-admin account from env.

Generate encryption key:

```sh
docker compose run --rm app php spark key:generate --show
```

## Services

- `app`: PHP 8.3 Apache CodeIgniter app with document root `/public`.
- `db`: MariaDB 11.4.
- `apprise`: notification backend.

## Reverse Proxy

Put your TLS proxy in front of the Compose app port:

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
}
```

Set `APP_BASE_URL` to the public HTTPS URL.

Reverse proxy is still recommended for TLS and optional outer access control, but admin UI/API no longer rely on proxy-only protection.

## Dev Container

Use VS Code Dev Containers:

```sh
cp .env.example .env
code .
```

Then run `Dev Containers: Reopen in Container`. See `docs/DEVCONTAINER.md`.

## Container Validation

All alpha validation commands are in `docs/CONTAINER_COMMANDS.md`.

## Backups

```sh
scripts/backup-db.sh
```

Restore:

```sh
scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql
```

## Updates

```sh
scripts/backup-db.sh
git pull
docker compose pull
docker compose run --rm app php spark migrate --all
docker compose up -d
```

## Image Tags

Forgejo Actions publishes container images only on `main` and semver tags.

- `main` builds, tests, runs migration checks, then publishes `edge` and `sha-<shortsha>`.
- Semver tags do not rebuild. They promote existing `sha-<shortsha>` image from same commit.
- `v1.2.3` publishes `v1.2.3`, `1.2.3`, and `latest`.
- `v1.2.3-alpha` publishes `v1.2.3-alpha` and `1.2.3-alpha`, but not `latest`.
- Non-main branches run checks but do not publish.

The Dockerfile includes OCI labels for title, description, license, version, revision, creation time, and source URL.

## Forgejo CI Registry Config

Set these Forgejo Actions repository variables:

- `CI_DOCKER_HOST`: remote Docker-in-Docker endpoint used by CI, for example `tcp://172.23.0.2:2375`
- `REGISTRY_PUSH_HOST`: LAN registry endpoint used for `docker login` and `docker push`
- `REGISTRY_PUBLIC_HOST`: canonical public registry hostname used by deployment tools
- `IMAGE_PATH`: optional full image path after host, for example `example/ismenos`
- `IMAGE_NAMESPACE`: optional namespace fallback when `IMAGE_PATH` is not set

Set these Forgejo Actions repository secrets:

- `REGISTRY_USERNAME`
- `REGISTRY_TOKEN`

Resolution order for image path:

- `IMAGE_PATH`
- `IMAGE_NAMESPACE/<repo-name>`
- `GITHUB_REPOSITORY`

Example with current LAN-push/public-pull pattern:

- `REGISTRY_PUSH_HOST=192.0.2.10:3205`
- `REGISTRY_PUBLIC_HOST=git.example.com`
- `IMAGE_PATH=example/ismenos`

CI will push `192.0.2.10:3205/example/ismenos:latest`.
Deployment can pull `git.example.com/example/ismenos:latest`.

This works only when `REGISTRY_PUSH_HOST` and `REGISTRY_PUBLIC_HOST` point at same Forgejo registry backend.

Release tag flow:

- push commit to `main`
- wait for CI to publish `edge` and `sha-<shortsha>`
- push semver tag on same commit
- tag workflow pulls `${PUBLIC_IMAGE}:sha-<shortsha>`, retags locally, then pushes via `${REGISTRY_PUSH_HOST}`

If release tag runs before matching sha image exists, workflow fails with:

`Missing sha image. Push main first, wait for CI to publish sha tag, then push release tag.`

## Runner And DinD Notes

- Keep CI talking to remote DinD through `CI_DOCKER_HOST`. Do not hard-code runner IPs in workflow.
- Keep Docker push on `REGISTRY_PUSH_HOST`. Do not switch image upload back to Cloudflare-proxied public hostname.
- If `REGISTRY_PUSH_HOST` is plain HTTP or self-signed inside LAN, runner DinD must trust it or list it as insecure registry.
- DNS or routing from DinD must reach `REGISTRY_PUSH_HOST` directly over LAN.
- Portainer and other deploy tools should keep using `REGISTRY_PUBLIC_HOST` as pull hostname.

## Daily Summary Cron

Run every 5 or 15 minutes from host scheduler. Command is safe to run frequently: each enabled `daily_summary` rule sends only after its local `send_time`, and only once per local date.

Timezone fallback order for each rule:

- `notification_rules.timezone`
- user profile timezone
- app timezone from `Config\App`

Example every 15 minutes:

```cron
*/15 * * * * cd /opt/ismenos && docker compose exec -T app php spark ismenos:daily-summary
```

## Security Notes

- Use HTTPS at the reverse proxy.
- Keep session cookies secure.
- Set strong database passwords and encryption key.
- Required secrets missing from Compose env now stop container startup early.
- Set `ISMENOS_ADMIN_USERNAME` and `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`.
- `NOTIFICATIONS_ENABLED` and `APPRISE_API_URL` control only Apprise transport.
- Browser push is separate. It also needs VAPID env plus browser subscription from Settings.
- `/app` and `/api/*` require admin login.
- `/health` and `/s/{token}` stay public.
- API writes and NFC scans use rate limit filters.
- API writes also require CSRF protection.
- NFC scan pages stay public and intentionally minimal. They do not expose protected admin APIs.
