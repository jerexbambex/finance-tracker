The signed-in user's own account. These endpoints don't need a verified email, so someone who mistyped their address can still fix it.

### PATCH /auth/profile

Send only what changes.

| Field | Type | |
|---|---|---|
| `name` | string | Letters, spaces, hyphens, apostrophes and periods |
| `email` | string | Must not belong to another account |
| `baseCurrency` | string | A supported currency code, such as `NGN`. Totals and net worth are shown in it |
| `timezone` | string | An IANA name such as `Africa/Lagos`. Decides when "today" starts for reminders and budgets |

Answers with the [user](/docs/api/authentication#token-response). Changing the email sets `emailVerified` to `false` and sends a verification link to the new address. Until the user opens it, the finance endpoints answer `403`.

> **Tip** Send the phone's timezone after each sign-in. The website picks it up from the browser, but the app has to send it.

### PUT /auth/password

```json
{ "currentPassword": "…", "password": "…", "passwordConfirmation": "…" }
```

Changes the password and signs out every other device. This device stays signed in.

### POST /auth/forgot-password

```json
{ "email": "ada@example.com" }
```

Emails a link to reset the password on the website. It answers the same way whether or not the address has an account, so it can't be used to find out who uses Penniepal. Rate limited like sign-in.

### GET /auth/devices

Every device signed in to the app. Each sign-in is one device, and stays one while its refresh token is renewed.

```json
{
  "success": true,
  "data": [
    { "id": "5f0e…", "name": "Pixel 9", "signedInAt": "2026-12-01T09:12:00+00:00", "lastActiveAt": "2026-12-08T11:40:00+00:00", "current": true },
    { "id": "a19b…", "name": "iPad", "signedInAt": "2026-11-20T18:02:00+00:00", "lastActiveAt": "2026-12-07T21:15:00+00:00", "current": false }
  ]
}
```

`lastActiveAt` is when the device last got a new access token. Only app sign-ins are listed; website sessions aren't.

### DELETE /auth/devices/{id}

Signs that device out: its access and refresh tokens stop working at once. To sign out this device, use [`POST /auth/logout`](/docs/api/authentication).

### DELETE /auth/account

```json
{ "password": "…" }
```

Deletes the account and everything in it, at once and for good. Suggest a [backup](/docs/api/reports#get-exports-all-data) first.

## Two-factor authentication

With two-factor on, signing in also asks for a code from an authenticator app (see [`POST /auth/two-factor-challenge`](/docs/api/authentication)). Each step that changes it asks for the password again.

### POST /auth/two-factor

```json
{ "password": "…" }
```

Starts setup. Show the QR code, or the secret for typing in by hand, and ask for the first code from the app. Two-factor isn't on until that code is confirmed.

```json
{
  "success": true,
  "data": {
    "secret": "JBSWY3DPEHPK3PXP",
    "otpauthUrl": "otpauth://totp/Penniepal:ada%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=Penniepal",
    "qrCodeSvg": "<svg …>"
  }
}
```

On a phone, open `otpauthUrl` to hand the secret straight to an authenticator app on the same device. Answers `409` if two-factor is already on.

### POST /auth/two-factor/confirm

```json
{ "code": "123456" }
```

Turns two-factor on and returns 8 recovery codes. Ask the user to keep them somewhere safe: each one signs in once if the phone is lost. A wrong code answers `422` on `code`. Answers `409` if setup wasn't started or two-factor is already on.

### POST /auth/two-factor/recovery-codes

```json
{ "password": "…" }
```

Shows the current recovery codes again. Answers `409` if two-factor is off.

### POST /auth/two-factor/recovery-codes/regenerate

```json
{ "password": "…" }
```

Replaces the recovery codes; the old ones stop working. Answers `409` if two-factor is off.

### DELETE /auth/two-factor

```json
{ "password": "…" }
```

Turns two-factor off.

> **Note** Endpoints that check the password allow 10 tries a minute.

## Testimonials

The user's reviews of Penniepal. Each is checked by the team before it's shown anywhere.

### GET /testimonials

The user's own testimonials, newest first, each with `id`, `content`, `rating`, `approved` and `createdAt`.

### POST /testimonials

```json
{ "content": "Finally I know where my money goes.", "rating": 5 }
```

`content` is up to 500 characters; `rating` is 1 to 5. Answers `201`.

### DELETE /testimonials/{id}

Deletes one of the user's testimonials.
