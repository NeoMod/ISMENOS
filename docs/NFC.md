# ISMENOS NFC

NFC tags should contain only short public URLs:

```text
https://your-domain.example/s/{token}
```

Never encode user id, volume, drink type, or action metadata into URL. Server resolves token hash to stored NFC record.

## Token Storage

- raw token is generated once
- API returns raw token and `short_url` only when a tag is created or given a new address
- database stores only `sha256(token)` in `nfc_tags.token_hash`
- later API list responses do not expose raw token

## Why An Address Cannot Be Shown Again

A tag's address works like a password: whoever has it can run the tag's action without signing in. That is what makes a tap instant, so ISMENOS protects the address the way passwords are protected.

- **Random:** each address holds at least 64 bits of secure randomness (96 by default, `NFC_TOKEN_BYTES`), and scans are rate limited, so guessing is not practical.
- **Stored only as a hash:** a leaked database or backup contains no working tag addresses. Because the secret is long and random, a plain SHA-256 cannot be reversed by trying likely values, as it could be for a human password.
- **Shown once:** nobody can look up an existing address later, including the server's admin or someone who gets into a signed-in session.
- **Replaceable:** Settings → NFC → **New address** issues a new secret and disables the old one at once. Use it when a tag is lost, copied, or its address was shared by mistake. The tag keeps its settings and history.
- **Limited:** an address can only run its own tag's action. It gives no access to the account, history or settings.

A "Show address" button would need the address stored in readable form, which would give up the second and third points for a small convenience. That is why ISMENOS offers a replacement instead.

What this does not cover: anyone who can scan the tag can read its address, and web server or proxy access logs contain the addresses that were opened. Treat those logs as private.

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

If the URL is lost, hold **New address** on the tag in Settings → NFC and rewrite the tag. The previous URL stops working.
