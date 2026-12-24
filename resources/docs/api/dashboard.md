Everything on the web dashboard, in one request.

### GET /dashboard

| Query parameter | |
|---|---|
| `range` | `this-month` (default), `last-30` or `6-months`. Sets the period for `income`, `expenses` and `categorySpending` |

```json response 200
{
  "success": true,
  "data": {
    "range": "this-month",
    "accounts": [ "…account objects…" ],
    "balancesByCurrency": { "NGN": 254300.5, "USD": 120 },
    "netWorth": { "total": 434300.5, "baseCurrency": "NGN", "excludedCurrencies": [], "showConverted": true },
    "safeToSpend": {
      "currency": "NGN", "budget": 300000, "spent": 98000, "left": 202000,
      "billsTotal": 124400, "setAside": 124400, "available": 77600,
      "perDay": 3373.91, "daysLeft": 23, "periodEnd": "2026-12-31",
      "bills": [
        { "name": "Netflix", "amount": 4400, "setAside": 4400, "dueDate": "2026-12-20", "overdue": false },
        { "name": "Rent", "amount": 120000, "setAside": 120000, "dueDate": "2026-12-28", "overdue": false }
      ]
    },
    "onboarding": null,
    "income": { "current": { "NGN": 350000 }, "previous": { "NGN": 320000 } },
    "expenses": { "current": { "NGN": 95699.5 }, "previous": { "NGN": 141200 } },
    "categorySpending": [ { "name": "Food & groceries", "amount": 84500, "currency": "NGN", "color": "#22c55e" } ],
    "monthlyTrend": [ { "month": "Jul", "income": { "NGN": 300000 }, "expense": { "NGN": 180000 }, "scheduled": {}, "future": false } ],
    "budgets": [ { "id": "b7e1…", "category": "Food & groceries", "amount": 120000, "spent": 84500, "percentage": 70.4, "status": "ok", "currency": "NGN" } ],
    "goals": [ { "name": "Emergency fund", "percentage": 28, "currentAmount": 420000, "targetAmount": 1500000, "currency": "NGN" } ],
    "subscriptions": [ { "id": "2e8f…", "description": "Netflix", "amount": 4400, "currency": "NGN", "frequency": "monthly", "nextDueDate": "2026-12-20", "category": { "name": "Subscriptions", "color": "#6366f1" }, "status": "active" } ],
    "subscriptionsMonthly": { "NGN": 12900 },
    "recentTransactions": [ "…10 transaction objects…" ],
    "upcomingReminders": [ { "id": "…", "title": "Pay electricity", "amount": 15000, "dueDate": "2026-12-10", "isRecurring": true, "category": null } ]
  }
}
```

## What the fields mean

- **`income` / `expenses`** compare the period with the one before it, of the same length (1–8 December against 1–8 November).
- **`netWorth.total`** converts every balance into the user's base currency. Currencies with no exchange rate are left out and listed in `excludedCurrencies`.
- **`incomeBasis`** is this month's [income](/docs/api/income): what to measure spending and saving against.
- **`safeToSpend`** is what can still be spent this month without going over the budget or missing a bill, in the main currency. Bills are part of the budget, so it all comes from the budget:
  - `budget` is this month's monthly budgets added together, and `spent` everything spent this month (expenses less refunds, on every account in the main currency; transfers, opening balances and adjustments aren't spending). `left` is `budget` less `spent`, the same as the Budgets page.
  - `billsTotal` is the bills due by month end: unpaid reminders and recurring expenses from those accounts, overdue ones too. A due date already paid isn't one (it's in `spent` once recorded), and the same bill as a reminder and a schedule counts once.
  - `setAside` is the part of `left` held back for those bills. A bill in a category with a budget is held from what that category has left, and a category's bills together hold no more than that, the earliest due first: past that, the bill was recorded in the category already (paid by hand without marking it paid) or will take the category over its budget. A bill with no category, or in one without a budget, is held in full. Each bill in `bills` has its own `setAside`.
  - `available` is `left` less `setAside`: safe to spend. `perDay` spreads it over `daysLeft`, today included.

  Income and account balances play no part. `available` is below zero when the spending and the bills come to more than the budget; `perDay` is then 0. Without a budget for the month, `budget`, `left`, `available` and `perDay` are `null` and `setAside` is 0, but the bills are still listed. `safeToSpend` is `null` without an account in the main currency.
- **`onboarding`** lists the setup steps (`steps`, `completed`, `total`) for new users, and is `null` once they're done.
- **`monthlyTrend`** has 8 months: the last 6 (`future: false`) and the next 2 (`future: true`). `scheduled` holds recurring expenses still to come in the current and future months.
- **`budgets`** are this month's, with `status` `ok`, `warning` (80%+) or `exceeded`.
- **`subscriptions`** are the next 5 recurring expenses, with `status` `active`, `due_soon` (within 7 days), `overdue` or `paused`. `subscriptionsMonthly` totals the active ones per month.
- **`upcomingReminders`** are bill reminders due in the next 7 days.

## Getting started checklist

### GET /onboarding

The same checklist as the dashboard's `onboarding` field: the steps a new user hasn't done yet, or `null` once they're done or dismissed. The currency step is completed by choosing a currency with [`PATCH /auth/profile`](/docs/api/account).

### POST /onboarding/dismiss

Hides the checklist for good. Answers with `null`.


## First-run questions

The Margin app asks a few questions the first time it opens, and the answers are saved to the account so another device doesn't ask again. The website doesn't ask them. This is separate from the getting-started checklist above.

```json object
{
  "status": "completed",
  "answeredAt": "2026-12-13T09:30:00+00:00",
  "currency": "NGN",
  "monthlyIncome": 450000,
  "topExpense": "Food & groceries",
  "goal": "Emergency fund",
  "goalAmount": 1000000,
  "notifications": true
}
```

`status` is `notStarted` (nothing saved yet: every other field is `null`), `completed` or `skipped` (the user chose not to answer; some answers may still be there). Both `completed` and `skipped` mean the questions have been dealt with. Money is in `currency`'s major units.

### GET /onboarding/answers

The saved answers, or `status: "notStarted"` with every other field `null`.

### PUT /onboarding/answers

Saves the answers and sets `answeredAt` to now. It replaces what was saved: a field left out becomes `null`. Answers with the saved object.

| Body field | Type | |
|---|---|---|
| `status` | string | Required. `completed` or `skipped` |
| `currency` | string | Optional. A supported currency code, such as `NGN` |
| `monthlyIncome` | number | Optional. 0 or more |
| `topExpense` | string | Optional. Up to 100 characters |
| `goal` | string | Optional. The savings goal's name, up to 100 characters |
| `goalAmount` | number | Optional. 0 or more |
| `notifications` | boolean | Optional. Whether the user turned on reminders |
