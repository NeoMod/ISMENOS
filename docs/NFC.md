# ISMENOS NFC

NFC tags contain only short URLs:

```text
https://your-domain.example/s/{token}
```

Never encode user id, volume, drink type, or action metadata into the URL. The server resolves the token hash to `nfc_tags`.

## Token Storage

- Raw token is generated once.
- API returns raw token and `short_url` only on create.
- Database stores `sha256(token)` in `nfc_tags.token_hash`.
- Later API list responses omit token material.

## Scan Modes

`silent_log`

- Logs directly.
- Returns minimal mobile page.
- Attempts vibration and short beep when supported.
- Redirects back to dashboard after a short delay.

`confirmation_page`

- Logs directly.
- Shows logged amount.
- Shows undo button.
- Shows dashboard button.

`dashboard_redirect`

- Redirects to `APP_BASE_URL`.

`custom_url_redirect`

- Redirects to configured `custom_url`.

## Actions

`log_intake`

- Logs configured quick action, direct volume, drink type, and optional container.

`undo_last`

- Creates an undo event for the latest active intake event.
- Useful for a dedicated NFC undo tag.

`custom_url`

- Redirects to configured custom URL.

## Writing Tags

1. Open ISMENOS PWA.
2. Go to Settings.
3. Create NFC tag.
4. Copy the returned `short_url`.
5. Write that URL to the NFC tag with an Android NFC writing app.

If the URL is lost, delete the NFC record and create a new one. Raw token cannot be recovered.
