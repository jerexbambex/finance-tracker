Money in an account isn't always income: it can be a loan paid back, or someone else's. This is what the user says they earn, and which of the money that came in is income. Account balances never play a part.

## The income object

```json object
{
  "month": "2026-12",
  "currency": "NGN",
  "declared": 2000000,
  "confirmed": 1800000,
  "unconfirmed": { "count": 1, "total": 500000 },
  "basis": { "amount": 2000000, "source": "declared" }
}
```

- **`declared`** is what the user says they earn a month, or `null`. It starts from `monthlyIncome` in the [first-run questions](/docs/api/dashboard).
- **`confirmed`** is the month's `income` transactions, in `currency`.
- **`unconfirmed`** is money in from statements that the user hasn't answered for. It isn't in any income figure.
- **`basis`** is the income to measure the month against: ₦200,000 saved on a basis of ₦2,000,000 is 10%. Until the month ends it is the declared income, since the salary may not have landed yet; after that it is what was confirmed. With no declared income it is always what was confirmed. When `amount` is `0`, show no percentage.

### GET /income

| Query | |
|---|---|
| `month` | `YYYY-MM`. Default: this month, in the user's timezone |

Answers with the income object.

### PUT /income

| Body field | Type | |
|---|---|---|
| `amount` | number | Required. What the user earns a month, or `null` to clear it |
| `currency` | string | Optional. Default: the user's main currency |

Answers with this month's income object.

### POST /income/confirm

Says what recorded money in is. Use it for `unconfirmed` credits (list them with [`GET /transactions?type=neutral&neutralKind=unconfirmed`](/docs/api/transactions)), and to put right credits already counted as income.

| Body field | Type | |
|---|---|---|
| `answers` | object[] | Required. 1 to 200 of `{ id, answer }`: a transaction, and `income`, `loan`, `held` or `own_transfer` |

```json response 200
{
  "success": true,
  "data": { "updated": 3, "skipped": 0 }
}
```

`income` gets a suggested category; the others become [neutral money](/docs/api/transactions#neutral-money) and lose their category. Balances don't change. Each answer is remembered for that sender in the next statement. `skipped` counts transactions that aren't the user's, aren't money in, or were recorded by a recurring transaction.
