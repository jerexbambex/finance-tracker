A goal is an amount the user is saving towards. Its progress (`currentAmount`) is the sum of its contributions, so it can't be edited directly: add a contribution instead.

## The goal object

```json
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

| Field | Type | |
|---|---|---|
| `name` | string | Required |
| `targetAmount` | number | Required. At least `0.01` |
| `currency` | string | Required |
| `targetDate` | date | Optional |
| `category` | string | Optional label |
| `description` | string | Optional |
| `startingAmount` | number | Optional. Saved as the first contribution |

### GET /goals/{id}

The goal with its `contributions`, newest first:

```json
"contributions": [
  { "id": "…", "amount": 70000, "date": "2026-12-01", "note": "December" },
  { "id": "…", "amount": 350000, "date": "2026-10-01", "note": "Starting amount" }
]
```

### PUT /goals/{id}

Same fields as creating, except `startingAmount`, which is refused. Lowering the target can complete the goal.

### DELETE /goals/{id}

Deletes the goal and its contributions.

### POST /goals/{id}/contributions

| Field | Type | |
|---|---|---|
| `amount` | number | Required. At least `0.01` |
| `date` | date | Required |
| `note` | string | Optional |

Answers `201` with the goal and its contributions. Passing 25%, 50%, 75% and 100% sends the user a notification.
