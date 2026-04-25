# ISMENOS Deployment

## Docker Compose

Set environment:

```env
APP_BASE_URL=https://water.example.com
MARIADB_ROOT_PASSWORD=change-me
MARIADB_PASSWORD=change-me
encryption.key=replace-with-random-key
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

- `nginx`: serves `/app/` frontend and proxies CodeIgniter requests.
- `app`: PHP 8.3 FPM CodeIgniter app.
- `db`: MariaDB 11.4.
- `apprise`: notification backend.

## Reverse Proxy

Put your TLS proxy in front of the Compose Nginx service:

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
}
```

Set `APP_BASE_URL` to the public HTTPS URL.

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
