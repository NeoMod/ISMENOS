# ISMENOS

Self-hosted, Android-friendly, NFC-first water intake tracker.

## Stack

- CodeIgniter 4, PHP 8.3+, Composer
- MariaDB
- Vue 3, TypeScript, Tailwind CSS, ECharts in `frontend/`
- Docker Compose
- Apprise notifications

## Quick Start

Production deploy uses [`docker-compose.yml`](docker-compose.yml).

1. Copy `.env.example` to `.env`.
2. Set required values before startup:
   - `ISMENOS_IMAGE=git.example.com/example/ismenos:v0.2.0-alpha.1` or your pinned release image
   - `APP_BASE_URL=https://water.example.com`
   - `MARIADB_ROOT_PASSWORD`
   - `MARIADB_PASSWORD`
   - `CI_ENCRYPTION_KEY`
   - `ISMENOS_ADMIN_USERNAME`
   - `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`
3. If browser push is enabled, also set:
   - `PUSH_VAPID_SUBJECT`
   - `PUSH_VAPID_PUBLIC_KEY`
   - `PUSH_VAPID_PRIVATE_KEY`
4. Pull and start stack:
   ```sh
   docker compose pull
   docker compose up -d db apprise
   docker compose run --rm app php spark migrate --all
   docker compose up -d
   ```
5. Open `APP_BASE_URL/login` and sign in.

Production compose deploys prebuilt image only. It does not build source locally. Missing required secrets still stop startup early.

Production stack contains:

- `app`: Apache + PHP CodeIgniter app, public entrypoint kept at `public/index.php`
- `db`: MariaDB 11.4
- `apprise`: Apprise API for outbound notification targets

Frontend is built into `public/app` in container, then served through CodeIgniter app shell at `/app/`.

## Environment

| Variable | Purpose |
| --- | --- |
| `APP_BASE_URL` | Canonical public URL for generated links, including NFC links. |
| `ISMENOS_HTTP_PORT` | Host HTTP port exposed by Compose. Default `8080`. |
| `ISMENOS_FRONTEND_PORT` | Optional Vite dev server port for dev override profile. Default `5173`. |
| `ISMENOS_IMAGE` | Required production image reference used by `docker-compose.yml`. Pin release tag or digest. |
| `MARIADB_DATABASE` | Database name. Default `ismenos`. |
| `MARIADB_USER` | Database user. Default `ismenos`. |
| `MARIADB_PASSWORD` | Required secret. Compose fails if missing or empty. |
| `MARIADB_ROOT_PASSWORD` | Required secret. Compose fails if missing or empty. |
| `CI_ENCRYPTION_KEY` | Required secret. Generate with `php spark key:generate --show`. Compose fails if missing or empty. |
| `ISMENOS_ADMIN_USERNAME` | Required bootstrap admin username. Container fails if missing or empty. |
| `ISMENOS_ADMIN_PASSWORD` | Required bootstrap admin password unless hash env is set. Must change from placeholder. |
| `ISMENOS_ADMIN_PASSWORD_HASH` | Optional pre-hashed bootstrap password. Preferred over plain password env. |
| `NFC_TOKEN_BYTES` | Random bytes used for NFC tokens. Default `12`. |
| `NOTIFICATIONS_ENABLED` | Enables Apprise transport when `true`. Does not enable browser push. |
| `APPRISE_API_URL` | Apprise API base URL used only for Apprise notifications. Default `http://apprise:8000`. |
| `PUSH_NOTIFICATIONS_ENABLED` | Enables browser push delivery when `true` and VAPID keys are set. |
| `PUSH_VAPID_SUBJECT` | Required when push is enabled. Use `mailto:...` or public `https://...` app URL. |
| `PUSH_VAPID_PUBLIC_KEY` | Required when push is enabled. Public key used by browser subscription flow. |
| `PUSH_VAPID_PRIVATE_KEY` | Required secret when push is enabled. Private key used only server-side for push delivery. |
| `PUSH_DEFAULT_ICON_PATH` | Default push icon path. Default `/favicon.ico`. |
| `PUSH_DEFAULT_BADGE_PATH` | Default push badge path. Default `/favicon.ico`. |
| `PUSH_DEFAULT_CLICK_PATH` | Default push click target path. Default `/app/`. |
| `PUSH_TTL` | Push TTL in seconds. Default `300`. |
| `PUSH_URGENCY` | Push urgency. One of `very-low`, `low`, `normal`, `high`. |

Do not hard-code domains. Generate URLs from `APP_BASE_URL`.

## Admin Auth And Security

ISMENOS now protects admin surface with single-admin session auth.

Setup:

```env
ISMENOS_ADMIN_USERNAME=admin
ISMENOS_ADMIN_PASSWORD=replace-with-long-admin-password
```

First successful login bootstraps admin from env only when database has no admin yet. No default password exists.
Container startup fails if `ISMENOS_ADMIN_USERNAME` is empty or both admin password env vars are empty.

Security model:

- Public routes: `/health`, `/s/{token}`
- Protected routes: `/app`, `/api/*`
- API write routes use CSRF protection
- API writes and NFC scans use rate limiting

Reverse proxy in front of app still recommended for HTTPS, secure cookies, and optional outer access control. App no longer depends on proxy-only protection for admin UI or API.

Example Nginx proxy:

```nginx
server {
    listen 443 ssl http2;
    server_name water.example.com;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
    }
}
```

## NFC Tags

NFC URLs stay short:

```text
/s/{token}
```

Create tags from authenticated admin UI. Returned `short_url` is shown once at creation and should be written to NFC tag.

Runtime rules:

- `/s/{token}` stays public for low-friction scans
- Database stores only `sha256` token hashes, never raw tokens
- Intake events remain immutable source of truth
- Undo uses soft undo events, not destructive deletion

Supported NFC modes:

- `silent_log`
- `confirmation_page`
- `dashboard_redirect`
- `custom_url_redirect`

Use `action_type=undo_last` for dedicated undo tag.

## Notifications

Apprise and browser push are separate transports.

### Apprise

Enable Apprise transport:

```env
NOTIFICATIONS_ENABLED=true
APPRISE_API_URL=http://apprise:8000
```

`NOTIFICATIONS_ENABLED` controls only Apprise sends. It does not subscribe browsers and does not turn on web push.

Example target URLs stored in `notification_targets.service_url`:

```text
tgram://BOT_TOKEN/CHAT_ID
ntfy://ntfy.sh/my-topic
gotify://gotify.example.com/TOKEN
mailto://user:pass@mail.example.com?smtp=mail.example.com&to=me@example.com
```

Run daily summary worker from cron or host scheduler every 5 or 15 minutes:

```sh
docker compose exec app php spark ismenos:daily-summary
```

Optional real Apprise smoke test:

```env
APPRISE_INTEGRATION_TESTS=true
APPRISE_TEST_TARGET=ntfy://ntfy.example.com/your-placeholder-topic
```

Then run:

```sh
composer test:apprise-smoke
```

### Browser Push

Enable backend push delivery:

```env
PUSH_NOTIFICATIONS_ENABLED=true
PUSH_VAPID_SUBJECT=https://water.example.com
PUSH_VAPID_PUBLIC_KEY=...
PUSH_VAPID_PRIVATE_KEY=...
```

If push is enabled without complete VAPID config, container startup fails early.

Browser push flow:

1. Sign in to `/app`.
2. Open Settings.
3. Subscribe browser when push status shows configured.
4. Test delivery:
   ```sh
   docker compose exec app php spark ismenos:test-push
   ```

Optional explicit user id:

```sh
docker compose exec app php spark ismenos:test-push 1
```

Push API routes used by frontend:

- `GET /api/push/config`
- `GET /api/push-subscriptions`
- `POST /api/push-subscriptions`
- `DELETE /api/push-subscriptions/{id}`

Daily summary delivery fans out across enabled Apprise targets and active browser push subscriptions. Browser push requires both server VAPID config and at least one saved subscription from Settings.

## Development

Development uses layered Compose files:

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d
```

`docker-compose.dev.yml` is dev-only override. It keeps auth, CSRF, and route protection enabled. It adds:

- local source build from `docker/php/Dockerfile` with `target: dev`
- bind mounts for live code editing
- `dev` PHP image target with Node/npm tooling inside `app`
- separate dev volumes for MariaDB, writable data, and Apprise config
- optional Vite hot-reload profile

Common dev start:

```sh
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.dev.yml build app
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d db apprise
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app composer install --no-interaction --prefer-dist
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app npm --prefix frontend install
docker compose -f docker-compose.yml -f docker-compose.dev.yml run --rm app php spark migrate --all
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d app
```

Production deploy and development build are intentionally separate:

- `docker-compose.yml`: deploy prebuilt `ISMENOS_IMAGE`
- `docker-compose.dev.yml`: local build override for coding, tests, hot reload

Optional Vite hot reload:

```sh
docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile frontend up frontend
```

Then open `http://localhost:5173/app/`. Vite proxies `/login`, `/logout`, `/api/*`, `/s/*`, and `/health` back to app container, so session auth and CSRF-aware API writes still use backend rules.

## Dev Container

Use VS Code Dev Containers for local work when preferred:

```sh
cp .env.example .env
```

Then run `Dev Containers: Reopen in Container`.

See [docs/DEVCONTAINER.md](docs/DEVCONTAINER.md).

## Container Test Commands

See [docs/CONTAINER_COMMANDS.md](docs/CONTAINER_COMMANDS.md) for container-only install, lint, test, build, migration, Apprise smoke, and push test commands.

## Forgejo Actions

Workflow lives at `.forgejo/workflows/alpha-ci.yml`.

- Builds production and dev images
- Runs backend and frontend checks inside containers
- Runs migrations against MariaDB
- Publishes image only for `main` and semver tags
- `main` publishes `edge` and `sha-<shortsha>`
- Semver tags promote existing `sha-<shortsha>` image instead of rebuilding
- Stable semver tags publish `latest`; alpha/beta/rc tags do not

Required Forgejo Actions variables:

- `CI_DOCKER_HOST`: remote DinD endpoint, for example `tcp://172.23.0.2:2375`
- `REGISTRY_PUSH_HOST`: LAN registry endpoint used for `docker login` and `docker push`
- `REGISTRY_PUBLIC_HOST`: public Forgejo registry hostname used by deployment tools
- `IMAGE_PATH`: optional full image path after host, for example `example/ismenos`
- `IMAGE_NAMESPACE`: optional namespace fallback when `IMAGE_PATH` is not set

Required Forgejo Actions secrets:

- `REGISTRY_USERNAME`
- `REGISTRY_TOKEN`

## Backups

Create backup:

```sh
scripts/backup-db.sh
```

Restore backup:

```sh
scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql
```

Keep off-host copies of SQL dumps and `.env`.

## Updates

```sh
scripts/backup-db.sh
git pull
docker compose pull
docker compose run --rm app php spark migrate --all
docker compose up -d
```

## License

This project is licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
