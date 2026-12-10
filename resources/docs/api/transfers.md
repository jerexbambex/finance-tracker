A transfer moves money between two of the user's accounts. It is stored as two linked transactions with the same `transferGroupId`: an `out` side on the source account and an `in` side on the destination. Both balances change together.

### POST /transfers

| Body field | Type | |
|---|---|---|
| `fromAccountId` | uuid | Required. One of the user's accounts |
| `toAccountId` | uuid | Required. Another of the user's accounts |
| `amount` | number | Required. At least `0.01` |
| `date` | date | Required |
| `description` | string | Optional. Defaults to "Transfer to …" / "Transfer from …" |

```json request
{
  "fromAccountId": "c0b1…",
  "toAccountId": "e7d9…",
  "amount": 50000,
  "date": "2026-12-08"
}
```

Answers `201` with both sides, the outgoing one first:

```json response 201
{
  "success": true,
  "data": {
    "transferGroupId": "5a7c…",
    "legs": [
      { "id": "…", "type": "transfer", "transferDirection": "out", "accountId": "c0b1…", "amount": 50000, "description": "Transfer to Savings", "…": "…" },
      { "id": "…", "type": "transfer", "transferDirection": "in", "accountId": "e7d9…", "amount": 50000, "description": "Transfer from Current", "…": "…" }
    ]
  }
}
```

> **Note** Both accounts must use the same currency. A transfer between, say, an NGN and a USD account answers `422` on `toAccountId`.

Transfers appear in [transaction lists](/docs/api/transactions#get-transactions) with `type: "transfer"`. They can't be edited; delete either side to delete both, then create a new one.
