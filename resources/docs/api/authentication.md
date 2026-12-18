The API signs users in with their email (or a [phone number](/docs/api/account#phone-number) they added) and password, and hands out two tokens:

| Token | Lives | Used for |
|---|---|---|
| Access token | 15 minutes | Every request, as `Authorization: Bearer <token>` |
| Refresh token | 30 days | Getting a new pair when the access token expires |

Each device gets its own pair. Store both in the platform's secure storage (Keychain on iOS, Keystore on Android), never in plain preferences.

## Token response

Registering, signing in, finishing a two-factor challenge and refreshing all answer with the same shape:

```json response 200
{
  "success": true,
  "data": {
    "accessToken": "12|kQd8Vb3...",
    "refreshToken": "9b1c3c1e-7a0e-4b8e-9d0f-2f5e8c1a4d77|Yx81...",
    "tokenType": "Bearer",
    "expiresIn": 900,
    "user": {
      "id": "01a2564b-b28d-7f3b-aa1b-fa74179fa04d",
      "name": "Ada Obi",
      "email": "ada@example.com",
      "emailVerified": true,
      "phone": "+2348031234567",
      "canAddPhone": true,
      "twoFactorEnabled": false,
      "baseCurrency": "NGN",
      "timezone": "Africa/Lagos",
      "plan": { "name": "Free", "slug": "free" },
      "createdAt": "2026-12-01T09:30:00+00:00"
    }
  }
}
```

`expiresIn` is in seconds. Refresh a little before it runs out, or when a request answers `401`.

`phone` is the user's verified phone number in E.164, or `null` until they add one; it logs in like the email. `canAddPhone` says whether this server can text the code that adds a number: when it's `false`, don't offer to add one. See [Phone number](/docs/api/account#phone-number).

### POST /auth/register

Creates an account with the same rules as the web sign-up and signs the user in. A verification email is sent straight away. Its link can be finished in the app: see [`POST /auth/email/verify`](#post-auth-email-verify).

| Body field | Type | |
|---|---|---|
| `name` | string | Required. Letters, spaces, hyphens, apostrophes and periods |
| `email` | string | Required. Unique |
| `password` | string | Required. Must meet the password rules |
| `passwordConfirmation` | string | Required. Same as `password` |
| `deviceName` | string | Optional, e.g. `"Pixel 9"`. Shown when listing sign-ins |

Answers `201` with a [token response](#token-response).

### POST /auth/login

```json request
{
  "email": "ada@example.com",
  "password": "correct horse battery staple",
  "deviceName": "iPhone 16"
}
```

| Body field | Type | |
|---|---|---|
| `email` | string | The account's email. Required without `phone` |
| `phone` | string | Or the account's verified phone number, as the user typed it: `0803 123 4567`, `2348031234567` and `+2348031234567` all work. Numbers without a country code are taken to be Nigerian |
| `password` | string | Required |
| `deviceName` | string | Optional. Shown when listing sign-ins |

Answers with a [token response](#token-response), unless the account has two-factor authentication on. Then it answers:

```json response 200 Two-factor required
{
  "success": true,
  "data": {
    "twoFactorRequired": true,
    "challengeToken": "pX0q...",
    "expiresIn": 300
  }
}
```

A wrong email or password answers `422` with the error on `email` (on `phone` when signing in with a number; a number that isn't a valid phone number says so there):

```json response 422
{
  "success": false,
  "message": "These credentials do not match our records.",
  "errors": {
    "email": ["These credentials do not match our records."]
  }
}
```

### POST /auth/two-factor-challenge

Finishes a sign-in for an account with two-factor authentication. Send the `challengeToken` from the login response and either the 6-digit `code` from the authenticator app or one of the user's `recoveryCode`s.

| Body field | Type | |
|---|---|---|
| `challengeToken` | string | Required. From the login response |
| `code` | string | The 6-digit code from the authenticator app. Required without `recoveryCode` |
| `recoveryCode` | string | One of the user's recovery codes, if they've lost their phone. Required without `code` |

```json request With an authenticator code
{
  "challengeToken": "pX0q...",
  "code": "482913"
}
```

```json request With a recovery code
{
  "challengeToken": "pX0q...",
  "recoveryCode": "Xq3hT9wB2k-p7LmA4cZr"
}
```

Answers with a [token response](#token-response). A wrong code answers `422`, on `code` or `recoveryCode`, and the challenge can be tried again, up to 5 wrong codes; after that, or after 5 minutes, it answers `401`: start again from `/auth/login`. A recovery code works only once.

```json response 401 Challenge expired
{
  "success": false,
  "message": "This sign-in has expired. Please sign in again."
}
```

An account takes at most 10 wrong codes an hour, across all its sign-ins. Past that the challenge answers `429` with a `Retry-After` header, even for a right code. If two requests for the same account arrive at once, the second waits for the first and may answer `429`: try again.

### POST /auth/refresh

```json request
{
  "refreshToken": "9b1c3c1e-7a0e-4b8e-9d0f-2f5e8c1a4d77|Yx81..."
}
```

Answers with a new [token response](#token-response). An unknown, expired or already used refresh token answers `401`: sign in again.

```json response 401
{
  "success": false,
  "message": "Invalid or expired refresh token."
}
```

The old refresh token and its access token stop working at once, so always save the new pair.

> **Warning** A refresh token works once. If a used one is sent again, the API assumes it was copied and ends that sign-in everywhere: every token from it stops working and the user has to sign in again. Refresh from one place in the app, so two requests never refresh at the same time.

If the same token does arrive twice within 10 seconds (two requests hit `401` together and both refreshed), the second answers `409` and the sign-in carries on. Don't sign the user out: wait for the first refresh and use the pair it returned.

```json response 409 Refreshed twice at once
{
  "success": false,
  "message": "This refresh token was just used. Use the pair that refresh returned."
}
```

> **Note** Changing or resetting the password, on the website or in the app, signs the app out on every device (except the one that changed it in the app). Their refresh tokens answer `401`: send the user to sign in again.

### POST /auth/logout

Ends the sign-in on this device only: its access and refresh tokens stop working. Other devices stay signed in. No body.

```json response 200
{ "success": true, "data": null, "message": "Signed out." }
```

### GET /auth/me

The signed-in user, in the `user` shape of the [token response](#token-response), as `data`. Works before the email is verified.

### POST /auth/email/verification-notification

Sends a new verification email. Limited to 6 a minute.

### POST /auth/email/verify

Verifies the email with the link from the verification email, so the user can finish in the app instead of on the website. Works before the email is verified.

```json request
{ "url": "https://penniepal.com/email/verify/9b1d…/5f8e…?expires=1765900000&signature=3c7a…" }
```

| Body field | Type | |
|---|---|---|
| `url` | string | Required. The whole link, as the app opened it |

The link looks like `https://penniepal.com/email/verify/{id}/{hash}?expires=…&signature=…` and works for 60 minutes. It must be for the signed-in user and their current email address. Answers with the user, in the `user` shape of the [token response](#token-response), with `emailVerified` set to `true`; the finance endpoints work from then on.

An expired or changed link, or one for another account, answers `422` with an error on `url`. Offer to [send a new link](#post-auth-email-verification-notification). Limited to 6 a minute.

> **Tip** If the user opens the link in the app while signed out, have them sign in first, then send the link. Without the app installed, the link opens the website, which asks them to sign in there.

## Rate limits

Register, login, two-factor, refresh, forgot-password and reset-password allow 5 attempts a minute per email, phone number (however it's typed) or token and IP address, 10 a minute per email, phone number or token from any address, and 30 a minute per IP. Over the limit they answer `429` with a `Retry-After` header in seconds. Two-factor codes also have a limit per account; see [`POST /auth/two-factor-challenge`](#post-auth-two-factor-challenge).
