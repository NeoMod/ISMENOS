# ISMENOS

Self-hosted, Android-friendly, NFC-first water intake tracker.

## Stack

- CodeIgniter 4, PHP 8.3+, Composer
- MariaDB
- Vue 3, TypeScript, Tailwind CSS, ECharts in `frontend/`
- Docker Compose
- Apprise notification backend

## Quick Deploy

1. Copy `.env.example` to `.env`.
2. Set strong secrets:
   - `APP_BASE_URL=https://water.example.com`
   - `MARIADB_ROOT_PASSWORD`
   - `MARIADB_PASSWORD`
   - `CI_ENCRYPTION_KEY`
   - `ISMENOS_ADMIN_USERNAME`
   - `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`
3. Build and start:
   ```sh
   docker compose build
   docker compose up -d db
   docker compose run --rm app php spark migrate --all
   docker compose up -d
   ```
4. Open `APP_BASE_URL/login`.

The public entrypoint remains `public/index.php`. The PWA is built into `/public/app` in the container and served at `/app/`.

The production stack uses one Apache/PHP app container plus MariaDB and Apprise. Put your existing external reverse proxy in front of the app port.

## Environment

| Variable | Purpose |
| --- | --- |
| `APP_BASE_URL` | Canonical public URL used for generated links, including NFC links. |
| `ISMENOS_HTTP_PORT` | Host HTTP port exposed by Compose. Default `8080`. |
| `MARIADB_DATABASE` | Database name. Default `ismenos`. |
| `MARIADB_USER` | Database user. Default `ismenos`. |
| `MARIADB_PASSWORD` | Database password. Change before deploy. |
| `MARIADB_ROOT_PASSWORD` | MariaDB root password. Change before deploy. |
| `NFC_TOKEN_BYTES` | Random bytes used for NFC tokens. Default `12`. |
| `NOTIFICATIONS_ENABLED` | Enables Apprise sends when `true`. |
| `APPRISE_API_URL` | Internal Apprise API URL. Default `http://apprise:8000`. |
| `PUSH_NOTIFICATIONS_ENABLED` | Enables browser push delivery when `true` and VAPID keys are configured. |
| `PUSH_VAPID_SUBJECT` | VAPID subject. Use `mailto:...` or your public `https://...` app URL. |
| `PUSH_VAPID_PUBLIC_KEY` | Public VAPID key exposed to browser subscription flow. |
| `PUSH_VAPID_PRIVATE_KEY` | Private VAPID key used only server-side to send push. |
| `PUSH_DEFAULT_ICON_PATH` | Default notification icon path. Default `/favicon.ico`. |
| `PUSH_DEFAULT_BADGE_PATH` | Default notification badge path. Default `/favicon.ico`. |
| `PUSH_DEFAULT_CLICK_PATH` | Default click target path. Default `/app/`. |
| `PUSH_TTL` | Push TTL in seconds. Default `300`. |
| `PUSH_URGENCY` | Push urgency. One of `very-low`, `low`, `normal`, `high`. |
| `CI_ENCRYPTION_KEY` | CodeIgniter encryption key. Change before deploy. |
| `ISMENOS_ADMIN_USERNAME` | Initial single-admin login name used only if no admin exists in database yet. |
| `ISMENOS_ADMIN_PASSWORD` | Initial single-admin password. Do not commit. Optional if password hash is provided instead. |
| `ISMENOS_ADMIN_PASSWORD_HASH` | Optional pre-hashed admin password. Preferred over plain password env. |

Do not hard-code domains in NFC tags or code. Generate links from `APP_BASE_URL`.

## Reverse Proxy

Example Nginx host proxy:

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

Set `APP_BASE_URL=https://water.example.com`.

## Dev Container

Use VS Code Dev Containers for local alpha work. Host PHP, Composer, Node, npm, and database clients are not required.

```sh
cp .env.example .env
```

Then run `Dev Containers: Reopen in Container`.

See [docs/DEVCONTAINER.md](docs/DEVCONTAINER.md).

## Container Test Commands

See [docs/CONTAINER_COMMANDS.md](docs/CONTAINER_COMMANDS.md) for dependency install, PHP lint, PHPUnit, frontend typecheck/build, image build, and MariaDB migration test commands.

## Forgejo Actions

Workflow lives at `.forgejo/workflows/alpha-ci.yml`.

- Builds production and dev images.
- Runs backend/frontend checks inside containers.
- Runs migrations against MariaDB.
- Publishes image only for `main` and semver tags.
- `main` publishes `edge` and `sha-<shortsha>`.
- Semver tags promote existing `sha-<shortsha>` image instead of rebuilding it.
- Stable semver tags publish `latest`; alpha/beta/rc tags do not.
- Pushes image data through `REGISTRY_PUSH_HOST` and keeps `REGISTRY_PUBLIC_HOST` as canonical pull host.

Required Forgejo Actions variables:

- `CI_DOCKER_HOST`: remote DinD endpoint, for example `tcp://172.23.0.2:2375`
- `REGISTRY_PUSH_HOST`: LAN registry endpoint used for `docker login` and `docker push`
- `REGISTRY_PUBLIC_HOST`: public Forgejo registry hostname used by deployment tools, for example Portainer
- `IMAGE_PATH`: optional full image path after host, for example `example/ismenos`
- `IMAGE_NAMESPACE`: optional namespace fallback when `IMAGE_PATH` is not set

Required Forgejo Actions secrets:

- `REGISTRY_USERNAME`
- `REGISTRY_TOKEN`

Image naming rules:

- If `IMAGE_PATH` is set, CI publishes `<host>/<IMAGE_PATH>:<tag>`.
- Otherwise if `IMAGE_NAMESPACE` is set, CI publishes `<host>/<IMAGE_NAMESPACE>/<repo-name>:<tag>`.
- Otherwise CI falls back to `<host>/<GITHUB_REPOSITORY>:<tag>`.

`REGISTRY_PUSH_HOST` and `REGISTRY_PUBLIC_HOST` must front the same Forgejo container registry data. CI uploads through LAN host to avoid Cloudflare upload limits. Deployments keep pulling the public-looking name from `REGISTRY_PUBLIC_HOST`.

## NFC Tags

NFC URLs are always short:

```text
/s/{token}
```

The token maps server-side to an NFC action. The database stores only `sha256` token hashes, never raw tokens. Create tags from logged-in settings UI or another authenticated admin session. Write returned `short_url` to NFC tag. It is shown only at creation.

Supported modes:

- `silent_log`
- `confirmation_page`
- `dashboard_redirect`
- `custom_url_redirect`

Use `action_type=undo_last` for a dedicated undo NFC tag.

`/s/{token}` stays public for frictionless NFC scans. Admin UI, exports, settings, tag management, and `/api/*` require single-admin session login.

## Admin Login

ISMENOS now uses one simple admin session for beta-safe protection.

Setup:

```env
ISMENOS_ADMIN_USERNAME=admin
ISMENOS_ADMIN_PASSWORD=change-me-long-password
```

Then open `/login` and sign in. If no admin exists yet, ISMENOS bootstraps first admin from env without creating any default password. After login, `/app` and `/api/*` are protected. Public routes remain:

- `/health`
- `/s/{token}`

Reverse proxy in front of app is still recommended for TLS and optional outer access control, but app no longer depends on proxy-only protection for admin surface.

## Backups

Create backup:

```sh
scripts/backup-db.sh
```

Restore backup:

```sh
scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql
```

Keep off-host copies of the SQL dumps and `.env` secrets.

## Apprise Notifications

Enable:

```env
NOTIFICATIONS_ENABLED=true
APPRISE_API_URL=http://apprise:8000
```

Compose already wires these env vars into `app`. Turn notifications on with `NOTIFICATIONS_ENABLED=true`. Keep `APPRISE_API_URL=http://apprise:8000` for default in-stack Apprise container, or point it at another reachable Apprise API.

Example target URLs stored in `notification_targets.service_url`:

```text
tgram://BOT_TOKEN/CHAT_ID
ntfy://ntfy.sh/my-topic
gotify://gotify.example.com/TOKEN
mailto://user:pass@mail.example.com?smtp=mail.example.com&to=me@example.com
```

Placeholder example for manual smoke testing only:

```text
ntfy://ntfy.example.com/your-placeholder-topic
```

Daily summary rules live in `notification_rules` and are user-enabled.

Run daily summary from cron or a host scheduler every 5 or 15 minutes. Scheduling is rule-based and duplicate-safe, so repeated runs after `send_time` on same local day will not send another summary.

Timezone fallback order for schedule decisions:

- `notification_rules.timezone`
- user profile timezone
- app timezone from `Config\App`

Run command:

```sh
docker compose exec app php spark ismenos:daily-summary
```

Optional real Apprise smoke test is skipped by default and is not part of normal CI/unit coverage. Enable only when you want one real notification send:

```env
APPRISE_INTEGRATION_TESTS=true
APPRISE_TEST_TARGET=ntfy://ntfy.example.com/your-placeholder-topic
```

Then run:

```sh
composer test:apprise-smoke
```

Behavior:

- `APPRISE_INTEGRATION_TESTS` not true: prints `Apprise smoke test skipped` and exits 0
- enabled but missing `APPRISE_API_URL` or `APPRISE_TEST_TARGET`: fails clearly
- enabled with valid env: sends one real notification through Apprise API

## Browser Push

Enable backend push delivery:

```env
PUSH_NOTIFICATIONS_ENABLED=true
PUSH_VAPID_SUBJECT=https://water.example.com
PUSH_VAPID_PUBLIC_KEY=...
PUSH_VAPID_PRIVATE_KEY=...
```

API routes for PWA subscription flow:

- `GET /api/push/config`
- `GET /api/push-subscriptions`
- `POST /api/push-subscriptions`
- `DELETE /api/push-subscriptions/{id}`

Daily summary now fans out through both enabled Apprise target and registered browser push subscriptions. `notification_rules.last_sent_at` updates only after at least one transport succeeds.

## Updates

```sh
git pull
docker compose build
docker compose run --rm app php spark migrate --all
docker compose up -d
```

Run `scripts/backup-db.sh` before updating.

## License

This project is licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
