# ISMENOS Alpha Test Checklist

Use Docker/Dev Containers only. Do not require host PHP, Composer, Node, npm, or database clients.

## Clean Install

- [ ] Fresh clone works from Forgejo.
- [ ] `.env.example` copies to `.env`.
- [ ] `.env` contains alpha-only secrets, never committed.
- [ ] `docker compose pull` succeeds for pinned `ISMENOS_IMAGE`.
- [ ] `docker compose up -d db` starts MariaDB healthy.
- [ ] `docker compose up -d app apprise` starts app and Apprise.
- [ ] App healthcheck reaches `http://localhost:8080/health`.
- [ ] Existing external reverse proxy reaches app.
- [ ] `APP_BASE_URL` generates correct absolute NFC links.

## Dev Container

- [ ] VS Code `Dev Containers: Reopen in Container` succeeds.
- [ ] `composer install --no-interaction --prefer-dist` runs inside container.
- [ ] `npm --prefix frontend install` runs inside container.
- [ ] Integrated terminal has `php`, `composer`, `node`, `npm`, `mariadb`, `git`, `curl`, `unzip`, `bash`.

## Automated Container Checks

- [ ] PHP lint command from `docs/CONTAINER_COMMANDS.md` passes.
- [ ] `./vendor/bin/phpunit` passes inside container.
- [ ] `npm --prefix frontend run typecheck` passes inside container.
- [ ] `npm --prefix frontend run build` passes inside container.
- [ ] `docker compose -f docker-compose.yml -f docker-compose.dev.yml build app` passes for local dev build path.
- [ ] `docker build --target app -t ismenos:alpha-test -f docker/php/Dockerfile .` passes.

## Migrations

- [ ] `docker compose run --rm app php spark migrate --all` completes on MariaDB.
- [ ] `docker compose run --rm app php spark migrate:status` shows schema applied.
- [ ] Re-running `php spark migrate --all` is idempotent.
- [ ] Migrations are explicit; Compose does not auto-run them.

## Login / Profile Setup

- [ ] External reverse proxy auth, if used, allows alpha tester access.
- [ ] Profile loads from `GET /api/me`.
- [ ] Display name saves.
- [ ] Timezone saves.
- [ ] Daily target saves.
- [ ] Preferred unit saves.
- [ ] Theme saves.

## Quick Actions

- [ ] Default Sip logs expected volume.
- [ ] Default Glass logs expected volume.
- [ ] Default Bottle logs expected volume.
- [ ] Custom logs selected volume.
- [ ] Drink type hydration factor affects effective volume.
- [ ] Container cannot be enabled without `capacity_ml`.
- [ ] Container with `capacity_ml` can be used.
- [ ] Daily total equals event-derived effective sum.

## NFC `/s/{token}`

- [ ] NFC tag creation returns short `/s/{token}` URL.
- [ ] Raw token is shown only once at create time.
- [ ] Database stores token hash, not raw token.
- [ ] `/s/{token}` with `confirmation_page` logs intake and shows undo/dashboard buttons.
- [ ] `/s/{token}` with `silent_log` logs intake and shows minimal confirmation.
- [ ] `/s/{token}` with `dashboard_redirect` redirects without metadata in URL.
- [ ] `/s/{token}` with `custom_url_redirect` redirects to configured URL.
- [ ] `undo_last` NFC action creates undo event.
- [ ] Disabled tag does not log.
- [ ] Rate limit triggers on repeated scans.

## Undo

- [ ] Dashboard undo-last-event works.
- [ ] Confirmation page undo works.
- [ ] Undo creates linked negative event.
- [ ] Original event remains in history.
- [ ] Double undo does not double subtract.

## Export

- [ ] `GET /api/export.csv` downloads CSV.
- [ ] `GET /api/export.json` downloads JSON.
- [ ] Export includes timestamp, volume, effective volume, drink type, factor, source, container, quick action, NFC id, undo link, note.
- [ ] Export totals match dashboard history.

## Apprise

- [ ] `NOTIFICATIONS_ENABLED=false` skips sends safely.
- [ ] `NOTIFICATIONS_ENABLED=true` allows configured Apprise target.
- [ ] ntfy URL target works.
- [ ] Telegram URL target works.
- [ ] `docker compose exec app php spark ismenos:daily-summary` runs.
- [ ] Failed Apprise target does not break intake logging.

## Backup / Restore

- [ ] `scripts/backup-db.sh` creates SQL dump through db container.
- [ ] Restore into clean DB with `scripts/restore-db.sh <dump>` succeeds.
- [ ] Restored app opens.
- [ ] Restored history totals match pre-backup totals.

## Release / CI

- [ ] Forgejo Actions workflow runs on branch push.
- [ ] Workflow builds app image.
- [ ] Workflow runs backend and frontend checks inside containers.
- [ ] Workflow migration test passes against MariaDB.
- [ ] Main branch publishes `edge`.
- [ ] Main branch publishes `sha-<shortsha>`.
- [ ] Stable semver tag publishes `latest`.
- [ ] Pre-release semver tag does not publish `latest`.
- [ ] Semver tag publishes tag image.
- [ ] Non-main branch does not publish image.
