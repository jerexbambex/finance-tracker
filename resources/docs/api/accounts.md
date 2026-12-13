An account is somewhere money lives: a bank account, a card, cash. Its **balance is never set directly**: it is the sum of its transactions, kept up to date as they are added, edited and deleted.

## The account object

```json object
{
  "id": "c0b1f6c2-3a64-4f0e-9b7e-0a6f2d1c8e55",
  "name": "GTBank Savings",
  "type": "savings",
  "balance": 254300.5,
  "currency": "NGN",
  "description": null,
  "isActive": true,
  "transactionsCount": 128,
  "createdAt": "2026-11-02T08:15:00+00:00",
  "updatedAt": "2026-12-08T10:00:00+00:00"
}
```

`type` is one of `checking`, `savings`, `credit_card`, `investment`, `cash`. `currency` is one of `USD`, `EUR`, `GBP`, `CAD`, `AUD`, `JPY`, `CNY`, `INR`, `NGN`, `CHF`, `SAR`, `AED`, `ZAR`.

### GET /accounts

The user's accounts, oldest first, each with `transactionsCount`. Add `?activeOnly=1` to leave out closed ones.

### POST /accounts

| Body field | Type | |
|---|---|---|
| `name` | string | Required |
| `type` | string | Required. See above |
| `currency` | string | Required. See above |
| `openingBalance` | number | Optional. Below zero for an overdraft, or what is owed on a card |
| `description` | string | Optional |

An opening balance is recorded as an `opening` transaction dated today, so the balance always adds up from the transaction history. Answers `201` with the account. Change it later with [`PUT /accounts/{id}/opening-balance`](#put-accounts-id-opening-balance).

### GET /accounts/{id}

The account, plus money in and out this month:

```json response 200
{
  "success": true,
  "data": {
    "id": "c0b1f6c2-…",
    "name": "GTBank Savings",
    "balance": 254300.5,
    "…": "…",
    "thisMonth": { "in": 350000, "out": 95699.5 },
    "openingBalance": { "amount": 120000, "date": "2026-10-31" }
  }
}
```

Incoming transfers count as money in, outgoing ones as money out. `openingBalance` is signed (`{ amount, date }`), or `null` when the account has none.

### PATCH /accounts/{id}

Changes only the fields sent: `name`, `type`, `currency`, `description`, `isActive`. The balance can't be changed here; add or correct transactions instead.

### PUT /accounts/{id}/opening-balance

Sets where the account starts: what it held before its first transaction. The balance follows from it and the transactions.

| Body field | Type | |
|---|---|---|
| `amount` | number | Required, at most 2 decimals. Below zero for an overdraft, or what is owed on a card. `0` removes the opening balance |
| `date` | date | Required. `YYYY-MM-DD`, no later than the account's first other transaction (else `422` on `date`) |

Answers with the account and its `openingBalance`, as `GET /accounts/{id}` does. This is the only way to change an opening balance: `PUT /transactions/{id}` answers `403` for one.

### DELETE /accounts/{id}

Deletes the account **and all its transactions**.

> **Warning** This can't be undone. To stop using an account but keep its history, send `PATCH /accounts/{id}` with `{ "isActive": false }`.
