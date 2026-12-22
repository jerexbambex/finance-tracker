The signed-in user's own account. These endpoints don't need a verified email, so someone who mistyped their address can still fix it.

### PATCH /auth/profile

Send only what changes.

| Body field | Type | |
|---|---|---|
| `name` | string | Letters, spaces, hyphens, apostrophes and periods |
| `email` | string | Must not belong to another account |
| `currentPassword` | string | Required when `email` changes. Not needed for the other fields |
| `baseCurrency` | string | A supported currency code, such as `NGN`. Totals and net worth are shown in it |
| `timezone` | string | An IANA name such as `Africa/Lagos`. Decides when "today" starts for reminders and budgets |

Answers with the [user](/docs/api/authentication#token-response). Changing the email sets `emailVerified` to `false` and sends a verification link to the new address. Until the user opens it, the finance endpoints answer `403`. The old address gets an email saying the address was changed.

A new email can be used to reset the password, so changing it takes the current password: without it, or with a wrong one, the answer is `422` with an error on `currentPassword`.

> **Tip** Send the phone's timezone after each sign-in. The website picks it up from the browser, but the app has to send it.

### PUT /auth/password

```json request
{ "currentPassword": "…", "password": "…", "passwordConfirmation": "…" }
```

Changes the password and signs out every other device. This device stays signed in. The other phones also stop logging in with the PIN alone: they get a code first.

### POST /auth/forgot-password

```json request
{ "email": "ada@example.com" }
```

Emails a link to reset the password. It answers the same way whether or not the address has an account, so it can't be used to find out who uses Penniepal. Rate limited like sign-in.

The link looks like `https://penniepal.com/reset-password/{token}?email=ada%40example.com` and works for 60 minutes. Without the app installed it opens the reset page on the website. To finish the reset in the app instead, have the app open these links (Universal Links on iOS, App Links on Android), read `token` from the path and `email` from the query, and send them to [`POST /auth/reset-password`](#post-auth-reset-password).

> **Tip** Penniepal serves the files that let the app claim its links: `https://penniepal.com/.well-known/apple-app-site-association` and `https://penniepal.com/.well-known/assetlinks.json`. They cover every page the app has a screen for, so a penniepal.com link opens the same place in the app: the password reset links (`/reset-password/…`), the email verification links (`/email/verify/…`, finished with [`POST /auth/email/verify`](/docs/api/authentication#post-auth-email-verify)), `/dashboard`, `/insights`, `/cash-flow`, `/net-worth`, `/reports`, `/search`, `/notifications`, `/transfers/create`, `/import/transactions`, `/login`, `/register` and `/forgot-password`, and each section with the pages under it: `/accounts`, `/transactions`, `/budgets`, `/goals`, `/categories`, `/recurring-transactions`, `/reminders` and `/chat`; and the settings pages `/settings`, `/settings/profile`, `/settings/password`, `/settings/two-factor`, `/settings/appearance` and `/settings/data-management`. Billing (`/settings/billing`), downloads and data, such as `/reports/pdf`, stay on the website. On iOS, add `applinks:penniepal.com` to the app's Associated Domains, and `webcredentials:penniepal.com` so the app offers the passwords saved for the website. On Android, add an `autoVerify` intent filter for each of those paths, and an `asset_statements` entry pointing at the file to share saved sign-ins. If the app isn't installed, the links open the website.

### POST /auth/reset-password

Sets a new password with the token from the reset email. Doesn't need a sign-in.

| Body field | Type | |
|---|---|---|
| `token` | string | Required. From the reset link's path |
| `email` | string | Required. From the reset link's `email` query |
| `password` | string | Required. Must meet the password rules |
| `passwordConfirmation` | string | Required. Same as `password` |

```json request
{
  "token": "8f14e45fceea167a5a36dedd4bea2543…",
  "email": "ada@example.com",
  "password": "N3w-passw0rd!",
  "passwordConfirmation": "N3w-passw0rd!"
}
```

```json response 200
{
  "success": true,
  "data": null,
  "message": "Your password has been reset. Sign in with your new password."
}
```

The reset doesn't sign the user in: go to the sign-in screen, then the [two-factor challenge](/docs/api/authentication#post-auth-two-factor-challenge) if it's on. Every device signed in to the app is signed out.

A token works once. A used, expired or wrong token, or an address with no account, all answer the same `422` on `token`: offer to send a new link.

```json response 422 Link invalid or expired
{
  "success": false,
  "message": "This password reset link is invalid or has expired.",
  "errors": {
    "token": ["This password reset link is invalid or has expired."]
  }
}
```

A password that breaks the rules answers `422` on `password`, and the token still works. Rate limited like sign-in.

### GET /auth/devices

Every device signed in to the app. Each sign-in is one device, and stays one while its refresh token is renewed.

```json response 200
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

Signs that device out: its access and refresh tokens stop working at once, and it can't log back in with the PIN alone. To sign out this device, use [`POST /auth/logout`](/docs/api/authentication).

### DELETE /auth/account

```json request
{ "password": "…" }
```

Deletes the account and everything in it, at once and for good. Suggest a [backup](/docs/api/reports#get-exports-all-data) first.

## PIN

The app logs in with the email or phone number and a 6-digit PIN: see [Logging in with a PIN](/docs/api/authentication#logging-in-with-a-pin). The user's `hasPin` says whether it's set.

### PUT /auth/pin

Sets the PIN, or changes it.

```json request First PIN
{ "pin": "730518" }
```

```json request Changing it
{ "pin": "264809", "currentPin": "730518" }
```

| Body field | Type | |
|---|---|---|
| `pin` | string | Required. 6 digits, and not easy to guess: not one digit repeated, a run like `123456` or `654321`, or a short pattern repeated like `121212` |
| `currentPin` | string | To change a PIN. Required without `currentPassword` |
| `currentPassword` | string | Or the password, which also sets a new PIN over a locked or forgotten one |

Answers with the [user](/docs/api/authentication#token-response). A wrong `currentPin` counts toward the lock, like a wrong PIN when logging in, and answers `422` on `currentPin`; a locked PIN answers `423` on it (change it with `currentPassword`). An easy PIN answers `422` on `pin`. A changed PIN is emailed to the user.

### POST /auth/pin/check

Checks the PIN and changes nothing: the app asks for it before keeping it behind Face ID or a fingerprint.

```json request
{ "pin": "730518" }
```

```json response 200
{
  "success": true,
  "data": { "verified": true }
}
```

A wrong PIN answers `422` on `pin` and counts toward the lock, as when logging in; a locked PIN, or none, answers `423` on `pin`.

## Phone number

A phone number is a second way to log in: [`POST /auth/login`](/docs/api/authentication#post-auth-login) takes it in place of the email. Signing up still takes an email. Adding a number texts a 6-digit code to it, and the number is the account's only once that code comes back, so nobody can claim a number that isn't theirs. The user's `phone` is the verified number, and `canAddPhone` says whether a number can be added: the server can send texts and the email is verified. Adding a number needs a verified email: `POST /auth/phone` and `POST /auth/phone/verify` answer `403` until it is.

### POST /auth/phone

```json request
{ "phone": "0803 123 4567" }
```

| Body field | Type | |
|---|---|---|
| `phone` | string | Required. A mobile number, in any common form; without a country code it's taken to be Nigerian. Only Nigerian numbers can be added for now |
| `currentPassword` | string | Required when the account already has a number (changing it) |

Texts a code to the number. The code works for 10 minutes; sending again replaces it.

```json response 200
{
  "success": true,
  "data": { "phone": "+2348031234567", "expiresIn": 600 },
  "message": "We sent a 6-digit code to +2348031234567."
}
```

A number that isn't a mobile number, is in a country texts don't go to, or is already this account's, answers `422` on `phone`. A missing or wrong password answers `422` on `currentPassword`. Texts are limited to 3 every 10 minutes and 10 a day per account, and 5 an hour to one number from any account: over that, `422` on `phone` says when to try again. When the text can't be sent, or the server can't send texts, it also answers `422` on `phone`, with a message to show.

### POST /auth/phone/verify

```json request
{ "code": "123456" }
```

Checks the code. When it's right, the number becomes the account's and answers with the [user](/docs/api/authentication#token-response). A wrong code answers `422` on `code`; after 5 wrong codes, or 10 minutes, the code is thrown away and the user asks for a new one.

Numbers get recycled, so a number belongs to whoever last proved they have it: if another account had it, it's taken off that account, which is told by email.

### DELETE /auth/phone

```json request
{ "password": "…" }
```

Takes the number off the account; it no longer logs in. Answers with the [user](/docs/api/authentication#token-response). A missing or wrong password answers `422` on `password`.

## Two-factor authentication

With two-factor on, signing in also asks for a code from an authenticator app (see [`POST /auth/two-factor-challenge`](/docs/api/authentication)). Each step that changes it asks for the password again.

### POST /auth/two-factor

```json request
{ "password": "…" }
```

Starts setup. Show the QR code, or the secret for typing in by hand, and ask for the first code from the app. Two-factor isn't on until that code is confirmed.

```json response 200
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

```json request
{ "code": "123456" }
```

Turns two-factor on and returns 8 recovery codes:

```json response 200
{
  "success": true,
  "data": {
    "recoveryCodes": ["Xq3hT9wB2k-p7LmA4cZr", "Lm8vR2pQ6n-a9KdT3sWy", "…"]
  },
  "message": "Two-factor authentication is on."
}
```

Ask the user to keep them somewhere safe: each one signs in once if the phone is lost. A wrong code answers `422` on `code`. Answers `409` if setup wasn't started or two-factor is already on.

Turning it on, here or on the website, stops the user's other phones [logging in with the PIN alone](/docs/api/authentication#logging-in-with-a-pin): they get a code first, then the two-factor challenge. They stay signed in.

### POST /auth/two-factor/recovery-codes

```json request
{ "password": "…" }
```

Shows the current recovery codes again, in the same `recoveryCodes` shape as confirming. Answers `409` if two-factor is off.

### POST /auth/two-factor/recovery-codes/regenerate

```json request
{ "password": "…" }
```

Replaces the recovery codes; the old ones stop working. Answers with the new `recoveryCodes`, or `409` if two-factor is off.

```json response 409
{
  "success": false,
  "message": "Two-factor authentication is not on."
}
```

### DELETE /auth/two-factor

```json request
{ "password": "…" }
```

Turns two-factor off. Signing in asks only for the password again. A wrong password answers `422` on `password`.

> **Note** Endpoints that check the password allow 10 tries a minute.

## Testimonials

The user's reviews of Penniepal. Each is checked by the team before it's shown anywhere.

### GET /testimonials

The user's own testimonials, newest first, each with `id`, `content`, `rating`, `approved` and `createdAt`.

### POST /testimonials

```json request
{ "content": "Finally I know where my money goes.", "rating": 5 }
```

`content` is up to 500 characters; `rating` is 1 to 5. Answers `201`.

### DELETE /testimonials/{id}

Deletes one of the user's testimonials.
