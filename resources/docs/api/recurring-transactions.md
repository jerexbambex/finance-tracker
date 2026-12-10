A recurring transaction is a schedule, like rent or a subscription. Each morning, every active schedule that is due creates a real transaction (its description ends in "(Auto)") and moves `nextDueDate` on by its frequency.

## The recurring transaction object

```json object
{
  "id": "2e8f…",
  "type": "expense",
  "amount": 4400,
  "description": "Netflix",
  "frequency": "monthly",
  "nextDueDate": "2026-12-20",
  "isActive": true,
  "monthlyEquivalent": 4400,
  "accountId": "c0b1…",
  "account": { "id": "c0b1…", "name": "GTBank Savings", "currency": "NGN" },
  "categoryId": "77aa…",
  "category": { "id": "77aa…", "name": "Subscriptions", "type": "expense", "color": "#6366f1", "icon": null, "parentId": null, "isSystem": false },
  "createdAt": "2026-11-20T10:00:00+00:00",
  "updatedAt": "2026-11-20T10:00:00+00:00"
}
```

`frequency` is one of `daily`, `weekly`, `biweekly`, `monthly`, `quarterly`, `yearly`. `monthlyEquivalent` converts any frequency to a monthly figure, so schedules can be totalled. The currency is the account's.

### GET /recurring-transactions

Active schedules first, then by next due date.

### POST /recurring-transactions

| Body field | Type | |
|---|---|---|
| `accountId` | uuid | Required |
| `type` | string | Required. `income` or `expense` |
| `amount` | number | Required |
| `description` | string | Required |
| `frequency` | string | Required. See above |
| `nextDueDate` | date | Required |
| `categoryId` | uuid | Optional |
| `isActive` | boolean | Optional. Defaults to `true` |

### GET /recurring-transactions/{id}

One schedule.

### PUT /recurring-transactions/{id}

Same fields as creating.

### POST /recurring-transactions/{id}/toggle

Pauses an active schedule or resumes a paused one. Answers with the schedule.

### DELETE /recurring-transactions/{id}

Deletes the schedule. Transactions it already created stay.
