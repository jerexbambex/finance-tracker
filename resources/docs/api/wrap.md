The user's year in money: what came in, what was spent and on what, and the habits behind it. The app shows it as a story, one figure at a time.

### GET /wrap

| Query | |
|---|---|
| `year` | Default: this year, in the user's timezone. A year that hasn't started answers `422` |
| `currency` | Default: the user's main currency |

```json response 200
{
  "success": true,
  "data": {
    "year": 2026,
    "currency": "NGN",
    "isComplete": false,
    "from": "2026-01-01",
    "to": "2026-12-26",
    "transactionCount": 842,
    "income": 24000000,
    "spent": 18600000,
    "kept": 5400000,
    "keptPercentage": 22.5,
    "months": [{ "month": "2026-01", "income": 2000000, "spent": 1450000 }],
    "biggestMonth": { "month": "2026-12", "spent": 2350000 },
    "quietestMonth": { "month": "2026-02", "spent": 980000 },
    "topCategories": [{ "name": "Groceries", "amount": 4200000, "count": 118, "percentage": 22.6 }],
    "biggestPurchase": { "description": "Annual rent", "amount": 3500000, "date": "2026-03-02", "category": "Housing" },
    "favouritePlace": { "name": "Shoprite Lekki", "count": 41, "total": 1120000 },
    "busiestWeekday": { "weekday": 6, "spent": 5100000, "count": 210 },
    "noSpendDays": 74,
    "goals": { "saved": 1500000, "reached": ["Emergency fund"] },
    "previousYear": { "spent": 16900000, "changePercentage": 10.1 },
    "unconfirmed": { "count": 2, "total": 350000 },
    "otherCurrencies": ["USD"]
  }
}
```

One currency at a time: `otherCurrencies` lists the ones that are left out, to ask for with `currency`.

- **`isComplete`** is `false` until the year ends in the user's timezone. Until then everything is up to `to`, so say "so far".
- **`income`** is confirmed [income](/docs/api/income) only. Transfers and neutral money never count. `unconfirmed` is money in the user hasn't answered for, which could still change it.
- **`spent`** is expenses less refunds. `kept` is `income` less `spent`, and can be negative. `keptPercentage` is `null` with no income.
- **`months`** always has all twelve.
- **`biggestMonth`**, **`quietestMonth`**, **`biggestPurchase`**, **`favouritePlace`**, **`busiestWeekday`** and **`previousYear`** are `null` when there isn't enough to say. Leave that part out.
- **`quietestMonth`** is only ever a whole month.
- **`topCategories`** has up to five. `percentage` is of everything spent.
- **`biggestPurchase`** is less anything refunded on it.
- **`favouritePlace`** is where the user spent most often, at least three times. Bills and bank fees don't count.
- **`busiestWeekday`** is the weekday most was spent on: `1` is Monday, `7` Sunday.
- **`noSpendDays`** counts from the user's first transaction, not from before they started.
- **`goals`** is what was added to goals over the year, less withdrawals, and the names of the ones it finished.
- **`previousYear`** compares the same days a year earlier, and needs records from that January.
