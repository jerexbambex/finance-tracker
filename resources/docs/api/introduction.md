The Penniepal API gives the mobile app the same data and rules as the web app: accounts, transactions, budgets, goals, insights and more. Accounts are shared, so a user who signs up on the web can sign in on mobile with the same email and password.

## Base URL

Every endpoint lives under one versioned prefix:

```text
https://penniepal.com/api/v1
```

Paths in this reference are relative to it, so `GET /accounts` means `GET https://penniepal.com/api/v1/accounts`.

## A first request

Check the API is up. This endpoint needs no token:

```bash request
curl https://penniepal.com/api/v1/health
```

```json response 200
{
  "success": true,
  "data": {
    "status": "ok",
    "time": "2026-12-08T15:04:05+00:00"
  }
}
```

Then [sign in](/docs/api/authentication) to get an access token, and send it with every other request:

```bash request
curl https://penniepal.com/api/v1/accounts \
  -H "Authorization: Bearer 12|kQd8...access-token" \
  -H "Accept: application/json"
```

## Reading this reference

Every code sample says what it is in its header:

| Label | What it is |
|---|---|
| **Request** | What the app sends. A blue edge. Endpoint requests have a tab per language: HTTP, cURL, JavaScript (`fetch`, also React Native), Swift (`URLSession`), Kotlin (OkHttp) and Dart (`package:http`). The language you pick applies to every request and is remembered. |
| **Response** | What the API answers, with its status code (`200`, `201`, `422`…). A green edge. |
| **Object** | The shape of a record (a transaction, an account…) as it appears inside responses. A purple edge. |

Tables follow the same split: **Body field** tables list what goes in the request body, **Query parameter** tables what goes in the URL (`?page=2&perPage=50`). An endpoint with neither takes no input beyond its path. A path parameter such as `{id}` is a variable in the code tabs (`id`, or `$ID` in cURL), and `accessToken` stands for the access token from [sign-in](/docs/api/authentication). Query parameters aren't in the samples: add them to the URL. A response marked **Excerpt** shows only part of the body; the rest is as described around it.

## Conventions

- **JSON in, JSON out.** Send `Content-Type: application/json`, except when uploading a receipt (`multipart/form-data`).
- **camelCase keys** in requests and responses: `accountId`, `nextDueDate`, `isActive`.
- **Money is a decimal number** in the account's currency, e.g. `1500.25`. Amounts in different currencies are never added together: totals come as maps keyed by currency code, like `{ "NGN": 4200, "USD": 35.5 }`.
- **Dates** are `YYYY-MM-DD`. Timestamps are ISO 8601 with an offset.
- **IDs** are UUID strings.

Every response, including errors, uses the same envelope. See [Responses & errors](/docs/api/responses).

> **Note** Finance endpoints need a verified email address. Until the user clicks the link in their verification email, they answer `403`. Signing in, `GET /auth/me` and resending the email still work.
