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
- [ ] With **Remember me** ticked, closing the browser and deleting the session cookie keeps you signed in; logging out does not.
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
- [ ] **New address** gives a working URL, and the old one shows an error and logs nothing.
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

- [ ] Dashboard undo works after a full hold, and releasing early cancels it.
- [ ] Dedicated NFC tag with `action_type=undo_last` works if configured.
- [ ] Undo creates linked negative event.
- [ ] Original event remains in history.
- [ ] Double undo does not double subtract.

## Notifications

- [ ] Browser push subscription works from Settings.
- [ ] Apprise target can be created, edited, and deleted in Settings.
- [ ] A reminder and a daily summary can be added, edited, turned off, and deleted in Settings.
- [ ] Send test reaches a subscribed phone and an Apprise target.
- [ ] A rule with no subscribed device says so and links to device setup.
- [ ] A reminder arrives when behind pace, and not shortly after logging a drink or outside its hours.
- [ ] A reminder from 22:00 to 06:00 still arrives after midnight, and none arrives during quiet hours.
- [ ] **Send test** delivers a browser notification on a phone and on a computer, and the app then says it arrived.
- [ ] A second **Send test** alerts again while the first is still in the notification list.
- [ ] On a phone, holding and dragging a quick log tile moves it without logging, and the order survives a reload.
- [ ] On a phone, the tab bar shrinks and hides while scrolling down and returns when scrolling up.
- [ ] On a phone, a long swipe left deletes a row in Settings; a short one does not, and Custom stays.
- [ ] A turned-off rule does not send.
- [ ] `php spark ismenos:test-push` sends test browser notification.
- [ ] Optional Apprise target sends when enabled.
- [ ] Apprise and browser push can both be enabled together.
- [ ] Daily summary arrives once at its time without a host cron job.

## Quick Actions

- [ ] Direct Quick Action can be created and logs exact configured `ml`.
- [ ] Container Quick Action can be created and logs selected container capacity.
- [ ] UI prevents mixed volume plus container configuration in one Quick Action.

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
