# ISMENOS API

All API responses use JSON. Normal API responses use:

```json
{ "ok": true, "data": {} }
```

Errors use:

```json
{ "ok": false, "error": { "code": "validation_error", "message": "..." } }
```

Error codes: `validation_error` (422, bad input such as malformed dates), `not_found` (404, resource missing or not owned by the user), `server_error` (500).

All `/api/*` routes require a signed-in session and return only that user's data. `/api/users` is for the admin; others get `forbidden` (403).
All `POST`, `PATCH`, and `DELETE` routes require a valid CSRF token.

## Users (admin only)

- `GET /api/users`
- `POST /api/users`: `login_name` (2 to 64 letters, digits, or `. _ @ -`), `password` (at least 12 characters), optional `display_name`
- `PATCH /api/users/{id}`: `is_enabled` and/or `password`

User objects contain only `id`, `login_name`, `display_name`, `is_admin`, and `is_enabled`. A new user starts with the default drink types, containers, and quick actions. Turning a user off ends their sessions and stops their NFC tags and summaries; their data is kept. Setting a password signs that user out everywhere. The admin account cannot be changed here.

## Profile

- `GET /api/me`: also returns `account` with `login_name` and `is_admin`
- `PATCH /api/me`
- `POST /api/me/password`: `current_password`, `new_password`; signs out the user's other sessions and remembered browsers
- `GET /api/push/config`
- `GET /api/notification-targets`
- `POST /api/notification-targets`
- `PATCH /api/notification-targets/{id}`
- `DELETE /api/notification-targets/{id}`
- `GET /api/notification-rules`
- `POST /api/notification-rules`
- `PATCH /api/notification-rules/{id}`
- `DELETE /api/notification-rules/{id}`
- `POST /api/notification-rules/{id}/test`
- `GET /api/push-subscriptions`
- `POST /api/push-subscriptions`
- `DELETE /api/push-subscriptions`
- `DELETE /api/push-subscriptions/{id}`

Profile fields:

- `display_name`
- `timezone`
- `daily_target_ml`
- `preferred_unit`: `ml` or `oz`
- `theme`: `light`, `dark`, or `system`
- `quiet_start`, `quiet_end`: `HH:MM` in the profile timezone, sent together, or both `null` to turn quiet hours off; an end before the start runs past midnight. Reminders are held back during these hours, daily summaries are not.

Profile objects (also embedded in stats and JSON export responses) contain only `id` and the fields above.

Push config response includes:

- `enabled`
- `public_key`
- `default_icon_url`
- `default_badge_url`
- `default_click_url`

Create push subscription with browser Push API payload:

```json
{
  "endpoint": "https://fcm.googleapis.com/fcm/send/...",
  "keys": {
    "p256dh": "...",
    "auth": "..."
  }
}
```

`DELETE /api/push-subscriptions` deletes all push subscriptions for current authenticated user.

Notification target payload:

```json
{
  "label": "Phone",
  "service_url": "mailto://alerts@example.test",
  "enabled": true,
  "type": "apprise"
}
```

Notification rule payload:

```json
{
  "type": "daily_summary",
  "enabled": true,
  "send_time": "21:00",
  "timezone": "Europe/Rome",
  "target_id": 1
}
```

Rules:

- `type` must be `daily_summary` or `behind_goal`
- `send_time` must be `HH:MM` or `HH:MM:SS`; for `behind_goal` it is the start of the active window
- `behind_goal` also takes `end_time` (must differ from `send_time`, default `21:00`; earlier than `send_time` means the next day) and `interval_minutes` (30 to 720, default 120); both are `null` for `daily_summary`
- `timezone` must be valid IANA timezone or `null`
- `target_id` may be `null` for Browser Push delivery, or enabled target id for Apprise delivery
- `last_sent_at`, `last_failed_at` and `problem` are read-only
- `problem` says why the rule cannot be delivered now: `no_devices`, `push_not_configured`, `apprise_disabled`, `target_disabled`, or `null`

A `behind_goal` rule sends when intake is at least 5% of the target behind an even pace through the window, and for `interval_minutes` there was neither a drink nor a reminder. A window past midnight counts only drinks since its start; any other window counts the whole day.

`POST /api/notification-rules/{id}/test` sends a test now without changing the schedule and returns `sent` and `problem` (also `delivery_failed`).

List responses omit stored key material and return subscription metadata only.

## Intake

- `GET /api/today`
- `GET /api/history?start=YYYY-MM-DD&end=YYYY-MM-DD` — both optional (default: last 31 days ending today); `start` must not be after `end`, and the span is limited to 366 days.
- `POST /api/intake`
- `POST /api/intake/{id}/undo`
- `DELETE /api/intake/{id}`

`POST /api/intake` accepts:

```json
{
  "timestamp": "2026-04-25T08:30:00",
  "volume_ml": 250,
  "drink_type_id": 1,
  "container_id": null,
  "quick_action_id": null,
  "note": "Morning glass"
}
```

Dashboard totals are derived from `intake_events`. Undo creates a linked negative event and keeps the original row. Totals exclude both events, so an undo corrects the day the drink was logged, whenever the undo happens.
Undo is idempotent and DB-guarded: repeated or concurrent undo requests return existing linked undo event instead of double-subtracting totals.
Intake events are append-only. Wrong event: undo it, then create correct event. Historical rows are not patched in place.

Legacy `PATCH /api/intake/{id}` remains reserved for backward compatibility and returns `410 Gone` with an immutable-event message.

## Stats

- `GET /api/stats/weekly`
- `GET /api/stats/monthly?month=YYYY-MM`

## Resources

- `GET /api/quick-actions`
- `POST /api/quick-actions`
- `PATCH /api/quick-actions/{id}`
- `PATCH /api/quick-actions/order` with `{"ids": [3, 1, 2]}`: every quick action once, in the new order
- `DELETE /api/quick-actions/{id}`
- `GET /api/containers`
- `POST /api/containers`
- `PATCH /api/containers/{id}`
- `DELETE /api/containers/{id}`
- `GET /api/drink-types`
- `POST /api/drink-types`
- `PATCH /api/drink-types/{id}`
- `DELETE /api/drink-types/{id}`

Quick Action payload semantics:

- Direct mode:
  - `volume_ml` required
  - `container_id` must be `null`
- Container mode:
  - `container_id` required
  - `volume_ml` must be `null` or omitted
  - logged volume is derived from container `capacity_ml`
  - effective volume is derived from container capacity plus drink type hydration factor
- Clients should not send conflicting `volume_ml` and `container_id` together

Containers cannot be used for intake until `capacity_ml` is set and `is_enabled=1`.

## NFC

- `GET /api/nfc-tags`
- `POST /api/nfc-tags`
- `PATCH /api/nfc-tags/{id}`
- `POST /api/nfc-tags/{id}/address` (replaces the tag's secret address)
- `DELETE /api/nfc-tags/{id}`
- `GET /s/{token}`
- `GET /s/{token}/{eventId}` (read-only scan result)

Create NFC tag:

```json
{
  "label": "Desk glass",
  "mode": "confirmation_page",
  "action_type": "log_intake",
  "quick_action_id": 2
}
```

The create and address responses include raw `token` and `short_url` once. A new address makes the previous one return `404` at once; the tag keeps its id, settings and history. See [why addresses cannot be shown again](NFC.md#why-an-address-cannot-be-shown-again). Later list responses omit token material.

Modes:

- `silent_log`
- `confirmation_page`
- `dashboard_redirect`
- `custom_url_redirect`

Actions:

- `log_intake`
- `undo_last`
- `custom_url`

## Export

- `GET /api/export.csv`
- `GET /api/export.json`

CSV includes event rows with timestamp, volume, effective volume, drink type, hydration factor, source, container, quick action, NFC tag id, undo link, and note.
