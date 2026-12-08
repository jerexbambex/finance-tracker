The API signs users in with their email and password and hands out two tokens:

| Token | Lives | Used for |
|---|---|---|
| Access token | 15 minutes | Every request, as `Authorization: Bearer <token>` |
| Refresh token | 30 days | Getting a new pair when the access token expires |

Each device gets its own pair. Store both in the platform's secure storage (Keychain on iOS, Keystore on Android), never in plain preferences.

## Token response

Registering, signing in, finishing a two-factor challenge and refreshing all answer with the same shape:

```json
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

### POST /auth/register

Creates an account with the same rules as the web sign-up and signs the user in. A verification email is sent straight away.

| Field | Type | |
|---|---|---|
| `name` | string | Required. Letters, spaces, hyphens, apostrophes and periods |
| `email` | string | Required. Unique |
| `password` | string | Required. Must meet the password rules |
| `passwordConfirmation` | string | Required. Same as `password` |
| `deviceName` | string | Optional, e.g. `"Pixel 9"`. Shown when listing sign-ins |

Answers `201` with a [token response](#token-response).

### POST /auth/login

```json
{
  "email": "ada@example.com",
  "password": "correct horse battery staple",
  "deviceName": "iPhone 16"
}
```

Answers with a [token response](#token-response), unless the account has two-factor authentication on. Then it answers:

```json
{
  "success": true,
  "data": {
    "twoFactorRequired": true,
    "challengeToken": "pX0q...",
    "expiresIn": 300
  }
}
```

A wrong email or password answers `422` with the error on `email`.

### POST /auth/two-factor-challenge

Finishes a sign-in for an account with two-factor authentication. Send the `challengeToken` from the login response and either the 6-digit `code` from the authenticator app or one of the user's `recoveryCode`s.

```json
{
  "challengeToken": "pX0q...",
  "code": "482913"
}
```

Answers with a [token response](#token-response). A wrong code answers `422` and the challenge can be tried again, up to 5 wrong codes; after that, or after 5 minutes, it answers `401`: start again from `/auth/login`. A recovery code works only once.

An account takes at most 10 wrong codes an hour, across all its sign-ins. Past that the challenge answers `429` with a `Retry-After` header, even for a right code. If two requests for the same account arrive at once, the second waits for the first and may answer `429`: try again.

### POST /auth/refresh

```json
{
  "refreshToken": "9b1c3c1e-7a0e-4b8e-9d0f-2f5e8c1a4d77|Yx81..."
}
```

Answers with a new [token response](#token-response). The old refresh token and its access token stop working at once, so always save the new pair.

> **Warning** A refresh token works once. If a used one is sent again, the API assumes it was copied and ends that sign-in everywhere: every token from it stops working and the user has to sign in again. Make sure two requests never refresh at the same time.

### POST /auth/logout

Ends the sign-in on this device only. Other devices stay signed in.

### GET /auth/me

The signed-in user, in the `user` shape above. Works before the email is verified.

### POST /auth/email/verification-notification

Sends a new verification email. Limited to 6 a minute.

## Rate limits

Register, login, two-factor and refresh allow 5 attempts a minute per email (or token) and IP address, and 30 a minute per IP. Over the limit they answer `429` with a `Retry-After` header in seconds. Two-factor codes also have a limit per account; see [`POST /auth/two-factor-challenge`](#post-auth-two-factor-challenge).
