## The envelope

Every response is a JSON object with `success`. Successful responses carry `data`, and sometimes `message` or `pagination`:

```json response 200 Success
{
  "success": true,
  "data": { "id": "c0b1...", "name": "GTBank" },
  "message": "Optional text for the user"
}
```

Errors carry `message`, and `errors` when particular fields were wrong:

```json response 422 Error
{
  "success": false,
  "message": "The amount field must be at least 0.01.",
  "errors": {
    "amount": ["The amount field must be at least 0.01."],
    "accountId": ["The selected account id is invalid."]
  }
}
```

Field names in `errors` match the request's camelCase names, so they can be shown next to the right input.

## Status codes

| Code | Meaning |
|---|---|
| `200` | OK |
| `201` | Created |
| `202` | Accepted: work started in the background (AI insights) |
| `401` | No token, or it expired. Refresh, or sign in again |
| `403` | Not allowed, or the email isn't verified yet. `message` says which |
| `404` | Doesn't exist, **or belongs to another user**. The API never says which |
| `422` | Validation failed. See `errors` |
| `429` | Too many requests, or a plan limit was reached. See `Retry-After` and `message` |
| `500` | Something broke on our side. `message` is generic |

## Pagination

Long lists (transactions, notifications) come a page at a time. Ask with `page` and `perPage` (at most 100, default 20):

```bash request
curl "https://penniepal.com/api/v1/transactions?page=2&perPage=50" \
  -H "Authorization: Bearer $TOKEN"
```

```json response 200
{
  "success": true,
  "data": [ "…50 transactions…" ],
  "pagination": {
    "currentPage": 2,
    "perPage": 50,
    "total": 312,
    "lastPage": 7
  }
}
```

## Rate limits

Signed-in requests are limited to 120 a minute per user. Sign-in endpoints have [their own limits](/docs/api/authentication#rate-limits). Over a limit the API answers `429` with a `Retry-After` header.

## Updating records

`PUT` replaces the record: send every required field, as when creating it. Accounts are the exception: `PATCH /accounts/{id}` changes only the fields you send.
