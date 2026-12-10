A budget caps spending in one expense category for a month or a year. Each budget reports what has been spent against it so far, counting split transactions under each split's category.

## The budget object

```json object
{
  "id": "b7e1…",
  "categoryId": "4f6c…",
  "category": { "id": "4f6c…", "name": "Food & groceries", "type": "expense", "color": "#22c55e", "icon": null, "parentId": null, "isSystem": false },
  "amount": 120000,
  "currency": "NGN",
  "periodType": "monthly",
  "periodYear": 2026,
  "periodMonth": 12,
  "autoRollover": true,
  "spent": 84500,
  "remaining": 35500,
  "percentage": 70.4,
  "createdAt": "2026-12-01T00:05:00+00:00",
  "updatedAt": "2026-12-01T00:05:00+00:00"
}
```

Only spending in the budget's `currency` counts towards it. Yearly budgets have `periodMonth: null`. The user is notified, once per level each period, when spending is on pace to go over, passes 80%, and goes over.

### GET /budgets

Budgets for one month: that month's monthly budgets plus the year's yearly ones. Defaults to this month.

| Query parameter | |
|---|---|
| `year`, `month` | The month to show |
| `all` | `1` to list every budget in every period instead |

### POST /budgets

| Body field | Type | |
|---|---|---|
| `categoryId` | uuid | Required. The user's own or a system category |
| `amount` | number | Required. At least `0.01` |
| `currency` | string | Required |
| `periodType` | string | Required. `monthly` or `yearly` |
| `periodYear` | integer | Optional. Defaults to this year |
| `periodMonth` | integer | Optional, 1–12. Defaults to this month for monthly budgets |
| `autoRollover` | boolean | Optional. Carry this budget into the next period automatically when it starts |

A category can have one budget per period: a second one answers `422` on `categoryId`.

### GET /budgets/{id}

One budget.

### PUT /budgets/{id}

Same fields as creating.

### DELETE /budgets/{id}

Deletes the budget. Transactions aren't affected.

### POST /budgets/copy

Copies every budget from one period into another, so a new month doesn't start empty. Categories that already have a budget in the target period are skipped.

```json request
{ "fromYear": 2026, "fromMonth": 11, "toYear": 2026, "toMonth": 12 }
```

Leave out both months to copy yearly budgets. Answers with `{ "created": 6 }`.

## Recommendations

### GET /budgets/recommendations

A suggested monthly budget for each expense category the user spent in over the last three full months but hasn't budgeted this month. The current month is left out because it isn't over yet.

```json response 200
{
  "success": true,
  "data": [
    {
      "categoryId": "9b1e…",
      "categoryName": "Food",
      "categoryColor": "#f97316",
      "avgSpending": 60000,
      "recommendedAmount": 66000,
      "currency": "NGN",
      "monthly": [
        { "month": "Sep", "amount": 30000 },
        { "month": "Oct", "amount": 60000 },
        { "month": "Nov", "amount": 90000 }
      ],
      "hasBudget": false
    }
  ]
}
```

`recommendedAmount` is the average plus 10%. Each category's recommendation is in the currency it's mostly spent in.

### POST /budgets/recommendations/apply

Creates this month's budget for a category. Send the amount the user settled on, which doesn't have to be the recommended one.

```json request
{ "categoryId": "9b1e…", "amount": 66000, "currency": "NGN" }
```

Answers `201` with the [budget](#the-budget-object). If the category already has a budget this month, it answers `409` with the existing budget in `data`.
