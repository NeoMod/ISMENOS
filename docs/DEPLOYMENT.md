# ISMENOS Deployment

Detailed production operations guide for Docker Compose deploys.

## Deployment Model

- `docker-compose.yml` deploys prebuilt image only
- `docker-compose.dev.yml` is dev-only and builds source locally
- the app lives at `/app`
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
ISMENOS_IMAGE=ghcr.io/neomod/ismenos:edge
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

The command asks for the new password twice (at least 12 characters) and signs the admin out everywhere. For scripts, pipe the password on stdin with `docker compose exec -T app ...`; it is not accepted as an argument.

### Add People

The admin adds accounts in Settings > People, resets forgotten passwords, and turns accounts off. Turning someone off keeps their data but ends their sessions and stops their NFC tags and summaries.

Anyone with an account can add Apprise targets, which make the server send requests to an address they choose. Only add people you trust.

### Check Which Build Is Running

`edge` is a moving tag. Docker keeps using the copy it already has until you pull again, so run `docker compose pull app` before `docker compose up -d app`, or turn on "Re-pull image" in Portainer. To see the commit of the running image:

```sh
docker inspect --format '{{ index .Config.Labels "org.opencontainers.image.revision" }}' "$(docker compose ps -q app)"
```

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

Nothing to set up: the app container runs `ismenos:notify` every minute and sends reminders and daily summaries that are due.

- each notification is claimed in the database before it is sent, so overlapping runs do not send duplicates
- a failed delivery is logged, shown in Settings, and retried after 15 minutes
- an old host job for `ismenos:daily-summary` is no longer needed; it still works and is harmless
- problems show up in `docker compose logs app` as `ISMENOS scheduler` and in `writable/logs`

To run it by hand:

```sh
docker compose exec -T -u www-data app php spark ismenos:notify
```

Timezone fallback order:

- `notification_rules.timezone`
- user profile timezone
- app timezone from `Config\App`

## Notifications

Apprise and browser push are separate:

- `NOTIFICATIONS_ENABLED` and `APPRISE_API_URL` affect only Apprise transport
- browser push additionally needs VAPID env plus subscription created in Settings
- in Settings each person manages their own devices, Apprise targets, reminders, and daily summaries
- rules can deliver through Browser Push (`target_id=null`) or Apprise (`target_id=<enabled target>`)
- Browser Push rule delivery works only when at least one browser/device subscription exists
- a Browser Push message, including **Send test**, goes to every subscribed device of that person

If a computer gets nothing while a phone does, press **Send test** on the computer and read the message:

- "not subscribed": subscribe that browser under Settings > Notifications > Devices
- "has not arrived": in Brave, turn on "Use Google services for push messaging" in `brave://settings/privacy` and restart Brave
- "arrived on this device" but nothing was visible: allow the browser in the system's notification settings and turn off Do Not Disturb
- Apprise rule delivery works only when `NOTIFICATIONS_ENABLED=true` and target URL is valid
- Settings supports current-device unsubscribe and remove-all-device cleanup for current user

Useful commands:

```sh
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
- Send test in Settings > Notifications arrives

## Rollback

Rollback is image-pin plus database discipline.

1. Keep previous known-good `ISMENOS_IMAGE` tag or digest.
2. Take backup before upgrade.
3. If rollback needed, set `.env` back to previous image.
4. `docker compose pull && docker compose up -d`
5. If schema or data changed incompatibly, restore DB backup taken before upgrade.

Do not assume image rollback alone is safe after schema changes. Validate restore path during beta.

## Image Tags

Images are published to `ghcr.io/neomod/ismenos`:

- `edge` follows `main`
- each version tag, such as `v1.2.3` or `v1.2.3-alpha.1`, publishes an image with the same name
- `latest` is the newest stable version; prereleases never update it

## Security Notes

- use HTTPS at reverse proxy
- keep session cookies secure
- "Remember me" tokens last 30 days and are stored only as hashes; run the database migrations when upgrading, or logging in with it ticked fails
- keep `APP_FORCE_GLOBAL_SECURE_REQUESTS=true` when HTTPS terminates at proxy
- keep `APP_PROXY_IPS` limited to real proxy IPs/subnets
- keep `.env` secret
- startup fails if required secrets are missing
- `/app` and `/api/*` require login; `/api/users` requires the admin
- `/health` and `/s/{token}` stay public
- API writes require CSRF protection
- login allows 10 attempts per client IP, then one more every 30 seconds; behind a proxy, set `APP_PROXY_IPS` or all clients share one limit
- API writes and NFC scans are rate-limited
- public NFC pages are intentionally minimal and do not expose admin controls
