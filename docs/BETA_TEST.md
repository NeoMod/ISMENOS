# ISMENOS Beta Test Checklist

Use real deploy where possible. Prefer real phones, real browsers, and pinned prebuilt image.

## Deploy

- [ ] Fresh clone works.
- [ ] `.env.example` copies to `.env`.
- [ ] `.env` contains beta-only secrets and pinned `ISMENOS_IMAGE`.
- [ ] `docker compose pull` succeeds.
- [ ] `docker compose up -d db apprise` starts dependencies healthy.
- [ ] `docker compose run --rm app php spark migrate --all` succeeds.
- [ ] `docker compose up -d app` starts healthy app.
- [ ] Reverse proxy reaches `/health`.
- [ ] `APP_BASE_URL` generates correct absolute NFC links.

## Admin Login

- [ ] Login page opens at `/login`.
- [ ] First admin bootstrap works from env when DB has no admin.
- [ ] Existing admin login works after restart.
- [ ] Repeated failed logins show the "Too many login attempts" page.
- [ ] `ismenos:reset-admin-password` changes the password and signs the admin out everywhere.
- [ ] `/app` requires session login.
- [ ] `/api/*` requires session login.

## People

- [ ] Admin adds a second person, who can sign in and starts with default drinks.
- [ ] Neither person sees the other's drinks, tags, or notifications.
- [ ] A second person has no People page.
- [ ] Changing your own password signs out your other devices only.
- [ ] Turning a person off signs them out and stops their NFC tags; turning them on restores both.

## Android NFC

- [ ] NFC tag creation returns short `/s/{token}` URL.
- [ ] Raw token is shown only once at creation.
- [ ] Android-written tag scans reliably.
- [ ] `silent_log` shows minimal page and returns to dashboard.
- [ ] `confirmation_page` shows logged amount and dashboard link.
- [ ] Reloading the confirmation page does not log again; a new tap does.
- [ ] `dashboard_redirect` logs the amount, then opens the dashboard.
- [ ] `custom_url_redirect` redirects correctly.
- [ ] A tag turned off in Settings fails safely and works again once turned on.
- [ ] Turning off or deleting a quick action used by an active tag shows a warning first.
- [ ] Deleting a tag stops its URL and keeps the drinks it logged.
- [ ] Repeated scans hit rate limit when abused.

## Undo

- [ ] Dashboard undo works.
- [ ] Dedicated NFC tag with `action_type=undo_last` works if configured.
- [ ] Undo creates linked negative event.
- [ ] Original event remains in history.
- [ ] Double undo does not double subtract.

## Notifications

- [ ] Browser push subscription works from Settings.
- [ ] Apprise target can be created, edited, and deleted in Settings.
- [ ] Browser Push daily summary rule can be created in Settings.
- [ ] Apprise daily summary rule can be created in Settings.
- [ ] Disabled daily summary rule does not send.
- [ ] `php spark ismenos:test-push` sends test browser notification.
- [ ] Optional Apprise target sends when enabled.
- [ ] Apprise and browser push can both be enabled together.
- [ ] Daily summary command runs manually.
- [ ] Scheduled daily summary remains duplicate-safe across repeated runs.

## Quick Actions

- [ ] Direct Quick Action can be created and logs exact configured `ml`.
- [ ] Container Quick Action can be created and logs selected container capacity.
- [ ] UI prevents mixed volume plus container configuration in one Quick Action.

## Scheduled Jobs

- [ ] Host scheduler exists for `php spark ismenos:daily-summary`.
- [ ] Cron, systemd timer, Unraid script, or equivalent runs every 5 or 15 minutes.
- [ ] App container does not rely on internal cron.

## Backup / Restore

- [ ] `scripts/backup-db.sh` creates usable dump.
- [ ] `scripts/restore-db.sh <dump>` restores clean system.
- [ ] Restored app opens.
- [ ] Restored login works.
- [ ] Restored totals match pre-backup totals.

## Upgrade Path

- [ ] Update to newer pinned image with `docker compose pull`.
- [ ] Migrations run cleanly.
- [ ] Existing login, NFC, and stats still work after upgrade.
- [ ] Rollback image pin is documented and tested.

## Browser / Device Matrix

- [ ] Android Chrome works.
- [ ] At least one non-Chromium desktop browser works for dashboard flows.
- [ ] Push unsupported or denied state fails gracefully.
- [ ] Mobile layout remains usable on common phone viewport.
