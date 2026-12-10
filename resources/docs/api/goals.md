A goal is an amount the user is saving towards. Its progress (`currentAmount`) is the sum of its entries: deposits (contributions) add to it and withdrawals take from it. It can't be edited directly: add a contribution, record a withdrawal, or correct an entry instead. No change may take the goal below zero at any point in its history, with entries taken in date order: a withdrawal can't be dated before the deposits that cover it. A change that would answers `422`.

## The goal object

```json object
{
  "id": "6c1d…",
  "name": "Emergency fund",
  "description": null,
  "targetAmount": 1500000,
  "currentAmount": 420000,
  "currency": "NGN",
  "targetDate": "2027-06-30",
  "category": "Safety net",
  "isCompleted": false,
  "percentage": 28,
  "suggestedMonthly": 154285.71,
  "createdAt": "2026-10-01T12:00:00+00:00",
  "updatedAt": "2026-12-01T12:00:00+00:00"
}
```

`suggestedMonthly` is what to save each month to reach the target by `targetDate`, or `null` with no target date or nothing left to save. `category` is a free-text label, not a transaction category.

### GET /goals

The user's active goals.

### POST /goals

| Body field | Type | |
|---|---|---|
| `name` | string | Required |
| `targetAmount` | number | Required. At least `0.01` |
| `currency` | string | Required |
| `targetDate` | date | Optional |
| `category` | string | Optional label |
| `description` | string | Optional |
| `startingAmount` | number | Optional. Saved as the first contribution |

### GET /goals/{id}

The goal with its `contributions` (every entry, deposits and withdrawals), newest first:

```json response 200 Excerpt: data.contributions
"contributions": [
  { "id": "…", "type": "withdrawal", "amount": -50000, "date": "2026-12-05", "note": "Car repair" },
  { "id": "…", "type": "deposit", "amount": 70000, "date": "2026-12-01", "note": "December" },
  { "id": "…", "type": "deposit", "amount": 350000, "date": "2026-10-01", "note": "Starting amount" }
]
```

`amount` is signed: negative for a withdrawal.

### PUT /goals/{id}

Same fields as creating, except `startingAmount`, which is refused. Lowering the target can complete the goal.

### DELETE /goals/{id}

Deletes the goal and its contributions.

### POST /goals/{id}/contributions

| Body field | Type | |
|---|---|---|
| `amount` | number | Required. At least `0.01` |
| `date` | date | Required |
| `note` | string | Optional |

Answers `201` with the goal and its contributions. Passing 25%, 50%, 75% and 100% sends the user a notification.

### POST /goals/{id}/withdrawals

Takes money out of the goal. Same fields as a contribution; `amount` is positive and at most `currentAmount`, or the request answers `422`.

Answers `201` with the goal and its contributions. A withdrawal can un-complete the goal; crossing a milestone again later notifies again.

### PUT /goals/{id}/contributions/{contributionId}

Corrects an entry. Same fields as a contribution. `amount` is positive: a deposit stays a deposit and a withdrawal stays a withdrawal. Answers `422` if the change would take the goal below zero at any point in its history, for example moving a deposit after a withdrawal it paid for.

Answers with the goal and its contributions.

### DELETE /goals/{id}/contributions/{contributionId}

Removes an entry. Answers `422` (error on `contribution`) if removing a deposit would take the goal below zero at any point, because later withdrawals depend on it.

Answers with the goal and its contributions.
