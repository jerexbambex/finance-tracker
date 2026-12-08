# Mobile API (v1)

JSON API for the mobile app, served under `/api/v1`. Routes: `routes/api.php`; controllers: `app/Http/Controllers/Api/`.

## Conventions

- **Envelope.** Every response, errors included:
  `{ "success": true, "data": ..., "message"?: "...", "pagination"?: {...} }` or
  `{ "success": false, "message": "...", "errors"?: { "field": ["..."] } }`.
- **Keys are camelCase**, in requests and responses.
- **Money** is a decimal number in the account's currency (stored as cents server-side).
- **Dates** are `YYYY-MM-DD`; timestamps ISO 8601.
- **Status codes:** 401 signed out or token expired, 403 not allowed / email not verified, 404 missing *or another user's*, 422 validation (`errors` keyed by field), 429 rate limited (`Retry-After` header).
- **Pagination** (transactions): `?page=&perPage=` (max 100) → `pagination: { currentPage, perPage, total, lastPage }`.
- **Rate limits:** 120 requests/minute per user; sign-in endpoints 5/minute per email+IP.

## Authentication

Send `Authorization: Bearer <accessToken>`. Access tokens last 15 minutes; trade the refresh token (30 days) for a new pair before then. Each refresh token works once: a used one coming back ends that sign-in on every copy.

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/auth/register` | `name, email, password, passwordConfirmation, deviceName?` | 201 with tokens; sends the verification email |
| POST | `/auth/login` | `email, password, deviceName?` | Tokens, or `{ twoFactorRequired, challengeToken, expiresIn }` |
| POST | `/auth/two-factor-challenge` | `challengeToken, code` or `challengeToken, recoveryCode` | Tokens. Challenge lasts 5 minutes |
| POST | `/auth/refresh` | `refreshToken` | New pair |
| POST | `/auth/logout` | | Ends this device's sign-in only |
| GET | `/auth/me` | | Current user, incl. `emailVerified`, `plan` |
| POST | `/auth/email/verification-notification` | | Resends the verification email |

Token responses: `{ accessToken, refreshToken, tokenType: "Bearer", expiresIn (seconds), user }`.

Everything below needs a **verified email**; until then it answers 403.

## Finance data

| Resource | Endpoints |
|---|---|
| Accounts | `GET/POST /accounts`, `GET/PATCH/DELETE /accounts/{id}`. Create takes `openingBalance`; balance is never editable. Show adds `thisMonth: { in, out }`. `?activeOnly=1` |
| Categories | `GET/POST /categories` (`?type=income\|expense`), `PUT/DELETE /categories/{id}`. System categories (`isSystem`) are read-only; delete hides |
| Transactions | `GET/POST /transactions`, `GET/PUT/DELETE /transactions/{id}`, `POST /transactions/bulk-delete {ids}`, `GET /transactions/suggest-category?description&type` |
| Transfers | `POST /transfers {fromAccountId, toAccountId, amount, date, description?}` → both legs. Same currency only |
| Budgets | `GET /budgets` (`?year&month`, default this month; `?all=1`), `POST /budgets`, `GET/PUT/DELETE /budgets/{id}`, `POST /budgets/copy {fromYear, fromMonth?, toYear, toMonth?}` |
| Goals | `GET/POST /goals` (`startingAmount` on create), `GET/PUT/DELETE /goals/{id}`, `POST /goals/{id}/contributions {amount, date, note?}` |
| Recurring | `GET/POST /recurring-transactions`, `GET/PUT/DELETE /recurring-transactions/{id}`, `POST /recurring-transactions/{id}/toggle` |

| Dashboard | `GET /dashboard?range=this-month\|last-30\|6-months`. Money maps keyed by currency code; `income`/`expenses` have `current` and `previous` |
| Insights | `GET /insights`; `POST /insights/ai` (202, then poll) and `GET /insights/ai` (`idle\|processing\|completed\|failed`). 429 at 5/day or when the plan's AI allowance is used |
| Plan | `GET /plan`: current plan, this month's usage, plans on offer. Read-only; purchases happen on the web |
| Notifications | `GET /notifications` (`?unreadOnly=1`, `pagination.unreadCount`), `POST /notifications/{id}/read`, `POST /notifications/read-all` |

### Transactions

Filters on `GET /transactions`: `accountId, categoryId, type (income|expense|transfer|opening), currency, dateFrom, dateTo, search, amountMin, amountMax, sort (date_desc|date_asc|amount_desc|amount_asc)`.

Create/update body: `accountId, categoryId?, type (income|expense), amount, description, date, notes?, tags? [names], splits? [{categoryId, amount, description?}], receipt?` (file: send as multipart). On update, leaving out `tags` or `splits` keeps them; an empty list removes them. Transfers can't be edited here (403); deleting either leg deletes both.

## Shared logic

Web and API write through the same actions in `app/Actions/` (accounts, transactions, transfers, budgets, goals), so their rules can't drift. Add new behaviour there, not in a controller.
