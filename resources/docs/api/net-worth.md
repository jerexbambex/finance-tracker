Where the user's money has been, and where it's heading.

### GET /net-worth

Net worth over time, in the user's base currency.

| Query parameter | |
|---|---|
| `range` | Days of history: `30`, `90` (default) or `365` |

```json response 200
{
  "success": true,
  "data": {
    "range": 90,
    "baseCurrency": "NGN",
    "currentTotal": 434300.5,
    "currentByCurrency": { "NGN": 254300.5, "USD": 120 },
    "excludedCurrencies": [],
    "changeAmount": 61200,
    "changePercent": 16.4,
    "trend": [
      { "date": "2026-09-09", "netWorth": 373100.5 },
      { "date": "2026-09-10", "netWorth": 375400.5 }
    ],
    "accounts": [
      { "id": "c0b1…", "name": "GTBank Savings", "type": "savings", "currency": "NGN", "balance": 254300.5, "converted": 254300.5 }
    ]
  }
}
```

- **`trend`** has one point per day, from a snapshot taken each night. The first request rebuilds a year of history from the transactions, so it can take a moment.
- Every figure is converted to `baseCurrency`. A currency with no exchange rate is left out of the totals and listed in `excludedCurrencies`; that account's `converted` is `null`.
- **`changePercent`** is `null` when the range started at zero.

### GET /cash-flow

Each currency's balance over the next 90 days, starting from today's balances and adding every active [recurring transaction](/docs/api/recurring-transactions) as it falls due.

```json response 200
{
  "success": true,
  "data": {
    "horizon": 90,
    "milestones": {
      "NGN": { "start": 254300.5, "day30": 210900.5, "day60": 167500.5, "day90": 124100.5 }
    },
    "timelines": {
      "NGN": [
        { "date": "2026-12-08", "label": "Dec 08", "balance": 254300.5 },
        { "date": "2026-12-20", "label": "Dec 20", "balance": 249900.5 }
      ]
    },
    "upcoming": {
      "NGN": [
        { "date": "2026-12-20", "description": "Netflix", "account": "GTBank Savings", "amount": -4400, "balance": 249900.5 }
      ]
    }
  }
}
```

- Everything is keyed by currency; currencies are never mixed.
- **`timelines`** has a point for today, one for each payment, and one at the end of the 90 days, ready for a step chart.
- **`upcoming`** lists the next 30 payments, with the balance after each. Spending is negative.

> **Note** Only scheduled payments are projected. Day-to-day spending that isn't a recurring transaction isn't, so the real balance will usually be lower.
