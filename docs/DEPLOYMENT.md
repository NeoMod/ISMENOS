# ISMENOS Deployment

Detailed production operations guide for Docker Compose deploys.

## Deployment Model

- `docker-compose.yml` deploys prebuilt image only
- `docker-compose.dev.yml` is dev-only and builds source locally
- admin UI lives at `/app`
- API lives at `/api/*`
- public NFC route lives at `/s/{token}`

Recommended production flow:

1. Pin `ISMENOS_IMAGE` to release tag or digest.
2. Keep `.env` outside version control.
3. Backup database before upgrades or rollbacks.
4. Run migrations explicitly.

## Required Environment

Minimum production `.env`:

```env
ISMENOS_IMAGE=git.example.com/example/ismenos:v0.4.1-alpha
APP_BASE_URL=https://water.example.com
APP_FORCE_GLOBAL_SECURE_REQUESTS=true
APP_PROXY_IPS=127.0.0.1,172.16.0.0/12
APP_INDEX_PAGE=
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

Safe defaults remain only for non-secrets such as `ISMENOS_HTTP_PORT`, `NOTIFICATIONS_ENABLED=false`, `APPRISE_API_URL=http://apprise:8000`, and `TZ=UTC`.

Generate encryption key:

```sh
docker compose run --rm app php spark key:generate --show
```

## First Deploy

Pull and start dependencies:

```sh
docker compose pull
docker compose up -d db apprise
```

Run migrations:

```sh
docker compose run --rm app php spark migrate --all
```

Optional startup migrations:

- `AUTO_MIGRATE=false` by default
- when set to `true`, app container waits for DB, runs `php spark migrate --all`, then starts Apache
- startup exits on migration failure
- use it only with tested backups and rollback plan
- keep manual migrations as default production path until beta confidence is higher

Start app:

```sh
docker compose up -d
```

Open `APP_BASE_URL/login`.

If no admin exists yet, first login bootstraps admin from env. No default password exists.

### Reset Admin Password

`ISMENOS_ADMIN_*` values are used only to create the admin. Changing them later does not change the password. To set a new one:

```sh
docker compose exec app php spark ismenos:reset-admin-password
```

The command asks for the new password twice (at least 12 characters) and signs out all sessions. For scripts, pipe the password on stdin with `docker compose exec -T app ...`; it is not accepted as an argument.

## Reverse Proxy

Put HTTPS reverse proxy in front of ISMENOS app port.

Example Nginx:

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

Required app settings behind HTTPS proxy:

- `APP_BASE_URL=https://water.example.com`
- `APP_FORCE_GLOBAL_SECURE_REQUESTS=true`
- `APP_PROXY_IPS=` proxy IP or subnet list
- `APP_INDEX_PAGE=` empty

Notes:

- compose maps these into CodeIgniter `app.baseURL`, `app.forceGlobalSecureRequests`, `app.proxyIPs`, and `app.indexPage`
- proxy must send `Host` and `X-Forwarded-Proto=https`
- do not disable secure cookies to fix proxy setup
- `/health` does not start CSRF/session cookies, and compose healthcheck sends forwarded HTTPS header for internal checks

## Scheduled Jobs

Daily summaries do not run automatically inside app container.

If daily summaries are used, operator must schedule:

```sh
docker compose exec -T app php spark ismenos:daily-summary
```

Run every 5 or 15 minutes from:

- cron
- systemd timer
- Unraid User Scripts
- another host scheduler

Behavior:

- checks enabled `daily_summary` rules only
- duplicate-safe
- sends only after each enabled rule's local `send_time`
- one summary per rule per local day

Timezone fallback order:

- `notification_rules.timezone`
- user profile timezone
- app timezone from `Config\App`

Example cron:

```cron
*/15 * * * * cd /opt/ismenos && docker compose exec -T app php spark ismenos:daily-summary
```

## Notifications

Apprise and browser push are separate:

- `NOTIFICATIONS_ENABLED` and `APPRISE_API_URL` affect only Apprise transport
- browser push additionally needs VAPID env plus subscription created in Settings
- Settings lets admin manage browser push subscriptions, Apprise targets, and daily summary notification rules
- rules can deliver through Browser Push (`target_id=null`) or Apprise (`target_id=<enabled target>`)
- Browser Push rule delivery works only when at least one browser/device subscription exists
- Apprise rule delivery works only when `NOTIFICATIONS_ENABLED=true` and target URL is valid
- only `daily_summary` rules are supported currently
- reminder rules are not implemented yet
- Settings supports current-device unsubscribe and remove-all-device cleanup for current user

Useful commands:

```sh
docker compose exec app php spark ismenos:daily-summary
docker compose exec app php spark ismenos:test-push
docker compose exec app php spark ismenos:test-push 1
```

## Backup And Restore

Create SQL backup:

```sh
scripts/backup-db.sh
```

Restore backup:

```sh
scripts/restore-db.sh backups/ismenos-YYYYmmdd-HHMMSS.sql
```

Operational rules:

- keep off-host copies of SQL dumps and `.env`
- verify restore on non-production system before relying on it
- take backup before image change, migration, or rollback

## Updates

Standard update:

```sh
scripts/backup-db.sh
git pull
docker compose pull
docker compose run --rm app php spark migrate --all
docker compose up -d
```

Post-update checks:

- `docker compose ps`
- app healthcheck on `/health`
- admin login still works
- login and redirects do not include `/index.php`
- one NFC scan works
- scheduled job still exists on host

## Rollback

Rollback is image-pin plus database discipline.

1. Keep previous known-good `ISMENOS_IMAGE` tag or digest.
2. Take backup before upgrade.
3. If rollback needed, set `.env` back to previous image.
4. `docker compose pull && docker compose up -d`
5. If schema or data changed incompatibly, restore DB backup taken before upgrade.

Do not assume image rollback alone is safe after schema changes. Validate restore path during beta.

## Image Tags

Registry policy:

- `edge` tracks `main`
- `sha-<shortsha>` tracks exact build
- prerelease tags publish prerelease names only
- `latest` should be treated as stable only

Current behavior:

- `main` publishes `edge` and `sha-<shortsha>`
- stable semver tags publish `latest`
- prerelease semver tags such as `v1.2.3-alpha.1` do not publish `latest`

## Forgejo Registry Pattern

ISMENOS CI uses LAN-push / public-pull registry split.

Repository variables:

- `CI_DOCKER_HOST`
- `REGISTRY_PUSH_HOST`
- `REGISTRY_PUBLIC_HOST`
- `IMAGE_PATH`
- `IMAGE_NAMESPACE`

Repository secrets:

- `REGISTRY_USERNAME`
- `REGISTRY_TOKEN`

Pattern:

- CI pushes to LAN-visible `REGISTRY_PUSH_HOST`
- operators and deployment tools pull from `REGISTRY_PUBLIC_HOST`
- both must point to same Forgejo registry backend

Example:

- `REGISTRY_PUSH_HOST=192.0.2.10:3205`
- `REGISTRY_PUBLIC_HOST=git.example.com`
- `IMAGE_PATH=example/ismenos`

CI push name:

```text
192.0.2.10:3205/example/ismenos:<tag>
```

Deployment pull name:

```text
git.example.com/example/ismenos:<tag>
```

## Security Notes

- use HTTPS at reverse proxy
- keep session cookies secure
- keep `APP_FORCE_GLOBAL_SECURE_REQUESTS=true` when HTTPS terminates at proxy
- keep `APP_PROXY_IPS` limited to real proxy IPs/subnets
- keep `.env` secret
- startup fails if required secrets are missing
- `/app` and `/api/*` require admin login
- `/health` and `/s/{token}` stay public
- API writes require CSRF protection
- login allows 10 attempts per client IP, then one more every 30 seconds; behind a proxy, set `APP_PROXY_IPS` or all clients share one limit
- API writes and NFC scans are rate-limited
- public NFC pages are intentionally minimal and do not expose admin controls
