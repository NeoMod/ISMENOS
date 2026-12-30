# ISMENOS NFC

NFC tags should contain only short public URLs:

```text
https://your-domain.example/s/{token}
```

Never encode user id, volume, drink type, or action metadata into URL. Server resolves token hash to stored NFC record.

## Token Storage

- raw token is generated once
- API returns raw token and `short_url` only at create time
- database stores only `sha256(token)` in `nfc_tags.token_hash`
- later API list responses do not expose raw token

## Public Route

- route is `GET /s/{token}`
- route stays public for low-friction scans
- each scan acts once, then redirects to read-only `GET /s/{token}/{eventId}`; reloading that page never logs or undoes again
- result page shows only events created by the same tag
- public NFC pages are intentionally minimal
- public NFC pages do not expose admin controls or protected APIs
- error page status: `404` unknown or disabled tag, or nothing to undo; `422` tag set up incorrectly; `500` server fault
- for `422` and `500` the page stays generic; the cause is written to the application log in `writable/logs`

## Scan Modes

`silent_log`

- logs intake
- shows minimal confirmation page
- attempts vibration and beep when supported
- redirects back to dashboard shortly after

`confirmation_page`

- logs intake
- shows logged amount
- shows dashboard link
- does not expose public undo button

`dashboard_redirect`

- runs the tag's action (log or undo)
- redirects straight to `APP_BASE_URL`, without a confirmation page
- for a tag that only opens the dashboard, use `custom_url_redirect` with your app URL

`custom_url_redirect`

- redirects to configured `custom_url`

## Actions

`log_intake`

- logs configured quick action or direct volume

`undo_last`

- creates safe undo event for latest active intake event
- useful for dedicated NFC undo tag

`custom_url`

- redirects to configured custom URL

## Undo Guidance

Undo is handled by compensating event, not destructive delete.

Supported undo paths:

- admin dashboard undo
- dedicated NFC tag using `action_type=undo_last`

Public confirmation pages should be treated as view-only confirmation, not admin control surface.

## Writing Tags

1. Sign in to ISMENOS.
2. Open Settings → NFC.
3. Create NFC tag.
4. Copy returned `short_url`.
5. Write that URL to NFC tag with Android NFC writing app.

If URL is lost, create new tag. Raw token cannot be recovered later.
