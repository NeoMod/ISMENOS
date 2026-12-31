# ISMENOS

Self-hosted, Android-friendly, NFC-first water intake tracker.

ISMENOS serves:

- app with a login for each person at `/app`
- protected API at `/api/*`
- short public NFC routes at `/s/{token}`

## Quick Start

Production deploy uses prebuilt image with [`docker-compose.yml`](docker-compose.yml). It does not build source locally.

1. Copy `.env.example` to `.env`.
2. Set required values:
   - `ISMENOS_IMAGE=ghcr.io/neomod/ismenos:edge`, or preferably a pinned release tag
   - `APP_BASE_URL=https://water.example.com`
   - `MARIADB_ROOT_PASSWORD`
   - `MARIADB_PASSWORD`
   - `CI_ENCRYPTION_KEY`
   - `ISMENOS_ADMIN_USERNAME`
   - `ISMENOS_ADMIN_PASSWORD` or `ISMENOS_ADMIN_PASSWORD_HASH`
3. If HTTPS terminates at reverse proxy, also set:
   - `APP_FORCE_GLOBAL_SECURE_REQUESTS=true`
   - `APP_PROXY_IPS=proxy-ip-or-subnet`
   - leave `APP_INDEX_PAGE` empty
   - proxy must send `Host` and `X-Forwarded-Proto=https`
4. If browser push is enabled, also set:
   - `PUSH_VAPID_SUBJECT`
   - `PUSH_VAPID_PUBLIC_KEY`
   - `PUSH_VAPID_PRIVATE_KEY`
5. Pull, migrate, start:
   ```sh
   docker compose pull
   docker compose up -d db apprise
   docker compose run --rm app php spark migrate --all
   docker compose up -d
   ```
   Optional: set `AUTO_MIGRATE=true` to let app container run migrations during startup instead of running the manual migrate command.
6. Open `APP_BASE_URL/login` and sign in.

Missing required secrets stop startup early.
`AUTO_MIGRATE` exists for opt-in container startup migrations, but defaults to `false`. Manual migrate remains recommended path. If enabled, container waits for DB, runs `php spark migrate --all`, and exits on failure. Use it only with backups in place.

## Accounts

The admin signs in first and adds everyone else in Settings > People. Each person has their own drinks, targets, NFC tags and notifications, and nobody, the admin included, can see another person's data in the app. Whoever runs the server can still read the database.

- `/app` and `/api/*` require login
- **Remember me** on the login page keeps that browser signed in for 30 days; logging out or changing the password elsewhere ends it
- `/health` and `/s/{token}` stay public
- `/health` stays cookie-free so internal container healthchecks can use it
- first admin bootstraps from env only when database has no admin yet

Example:

```env
ISMENOS_ADMIN_USERNAME=admin
ISMENOS_ADMIN_PASSWORD=replace-with-long-admin-password
```

## NFC

Public NFC URLs stay short:

```text
/s/{token}
```

Rules:

- NFC pages are intentionally minimal and public
- database stores only token hashes, never raw tokens
- a tag's address is a secret, so it is shown only once and can be replaced but never looked up; a leaked database contains no working addresses ([why](docs/NFC.md#why-an-address-cannot-be-shown-again))
- intake events remain immutable; undo uses compensating events

Current public NFC behavior:

- `silent_log`: minimal confirmation, then dashboard redirect
- `confirmation_page`: logged amount plus dashboard link
- `dashboard_redirect`: runs the action, then opens the dashboard straight away
- `custom_url_redirect`: direct redirect to configured URL

Undo is not offered as public confirmation-page button. Use admin dashboard undo or dedicated NFC tag with `action_type=undo_last`.

## Notifications

Apprise and browser push are separate transports.

- `NOTIFICATIONS_ENABLED=true` with `APPRISE_API_URL` enables Apprise sends
- `PUSH_NOTIFICATIONS_ENABLED=true` plus VAPID keys enables browser push subscriptions in Settings
- Settings manages push subscriptions, Apprise targets, reminders, and daily summaries
- Settings are grouped into Profile, Drinks, NFC, and Notifications
- Tap the profile button at the top to open your profile, or hold it to log out
- Deleting in Settings needs a press and hold with a mouse or keyboard, or a long swipe left on a touch screen; releasing early cancels
- Quick actions can be Direct or Container-based
- Direct Quick Actions log fixed `ml`
- Container Quick Actions log saved container capacity
- Quick Action form uses one source of truth at a time, not both volume and container together
- Reminders arrive only when you are behind an even pace towards your target and have not logged a drink for the chosen time, and only between the hours you set, which may run past midnight for night shifts
- Undo on Today needs a press and hold; quick log tiles can be rearranged by holding and dragging, or with Alt and the arrow keys
- A new NFC tag's address floats above the page with a Copy button and closes by itself; **New address** on a tag replaces a lost one
- Quiet hours hold back every reminder; daily summaries still arrive at their own time
- Reminders and daily summaries can deliver through Browser Push or an Apprise target
- Each one has a Send test button and shows why it cannot be delivered; for browser push the app also confirms when the test arrives on the device you are using
- Browser Push rules require at least one subscribed device on the account
- Apprise rules require `NOTIFICATIONS_ENABLED=true` and valid target URL
- Settings can remove current device subscription or remove all device subscriptions for current user
- test browser push with `docker compose exec app php spark ismenos:test-push`

The app container checks every minute what is due, so no cron job is needed. An existing `ismenos:daily-summary` job can be removed; leaving it in place does not send anything twice.

## Reverse Proxy

Behind HTTPS reverse proxy:

- set `APP_BASE_URL` to final `https://` URL
- set `APP_FORCE_GLOBAL_SECURE_REQUESTS=true`
- set `APP_PROXY_IPS` to proxy IP or subnet list
- keep `APP_INDEX_PAGE` empty so generated URLs stay clean
- proxy must send `Host` and `X-Forwarded-Proto=https`

## Docs

Public / operator docs:

- [Deployment Guide](docs/DEPLOYMENT.md)
- [NFC Guide](docs/NFC.md)
- [Container Commands](docs/CONTAINER_COMMANDS.md)
- [Beta Test Checklist](docs/BETA_TEST.md)

Developer docs:

- [Roadmap](ROADMAP.md)
- [Contributing](CONTRIBUTING.md)
- [Security Policy](SECURITY.md)

## License

ISMENOS is licensed under the GNU Affero General Public License v3.0 or later ([AGPL-3.0-or-later](LICENSE)). Bundled third-party code is listed in [Third-Party Notices](THIRD_PARTY_NOTICES.md).
