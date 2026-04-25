# ISMENOS Deployment

## Docker Compose

Set environment:

```env
APP_BASE_URL=https://water.example.com
MARIADB_ROOT_PASSWORD=change-me
MARIADB_PASSWORD=change-me
CI_ENCRYPTION_KEY=replace-with-random-key
```

Start:

```sh
docker compose build
docker compose up -d db
docker compose run --rm app php spark migrate --all
docker compose up -d
```

Open `APP_BASE_URL`.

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
docker compose build
docker compose run --rm app php spark migrate --all
docker compose up -d
```

## Image Tags

Forgejo Actions publishes container images only on `main` and semver tags.

- `main` publishes `latest` and `sha-<shortsha>`.
- `v1.2.3` publishes `v1.2.3`, `1.2.3`, and `sha-<shortsha>`.
- Non-main branches run checks but do not publish.

The Dockerfile includes OCI labels for title, description, license, version, revision, creation time, and source URL.

## Daily Summary Cron

Run once per evening from the host:

```cron
0 21 * * * cd /opt/ismenos && docker compose exec -T app php spark ismenos:daily-summary
```

## Security Notes

- Use HTTPS at the reverse proxy.
- Keep session cookies secure.
- Set strong database passwords and encryption key.
- API writes and NFC scans use rate limit filters.
- Add authentication before exposing to untrusted users.
