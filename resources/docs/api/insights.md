Two kinds of insight: quick rule-based ones worked out from the user's transactions, and a written AI summary that runs in the background.

### GET /insights

```json response 200
{
  "success": true,
  "data": {
    "unusualSpending": [
      {
        "category": "Eating out",
        "current": 62000,
        "average": 31000,
        "increasePercent": 100,
        "type": "warning",
        "message": "Your Eating out spending is 100% higher than usual",
        "currency": "NGN"
      }
    ],
    "categoryTrends": [ "…" ],
    "recurringExpenses": [ "…" ],
    "spendingPatterns": [ "…" ],
    "savingsOpportunities": [ "…" ],
    "primaryCurrency": "NGN"
  }
}
```

| List | What it holds |
|---|---|
| `unusualSpending` | Categories this month at least 50% above their 3-month average |
| `categoryTrends` | Month-by-month spending per category |
| `recurringExpenses` | Payments that look regular but aren't scheduled yet |
| `spendingPatterns` | Weekend vs weekday spending, average transaction size |
| `savingsOpportunities` | Ideas such as many small purchases adding up |

Each item has a `message` ready to show.

## AI insights

AI insights take a few seconds, so they run in the background: start them, then poll.

### POST /insights/ai

Starts a run. Answers `202`:

```json response 202
{ "success": true, "data": { "status": "processing" } }
```

It answers `429` instead when a limit is reached. `data.status` says which:

| `status` | Why |
|---|---|
| `rate_limited` | 5 runs in the last 24 hours. `Retry-After` says when to try again |
| `limit_reached` | The plan's monthly AI allowance is used up. `message` explains, with an upgrade hint |

### GET /insights/ai

The latest run:

```json response 200
{
  "success": true,
  "data": {
    "status": "completed",
    "insights": "You spent 18% less on groceries than last month…",
    "generatedAt": "2026-12-08T15:10:44+00:00"
  }
}
```

`status` is `idle` (never run), `processing`, `completed` or `failed`. Poll every 2–3 seconds while it's `processing`. A result is kept for a day.
