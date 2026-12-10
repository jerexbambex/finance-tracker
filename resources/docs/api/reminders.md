Reminders are bills to pay by a date: rent, school fees, a subscription renewal. Unlike [recurring transactions](/docs/api/recurring-transactions), they record nothing by themselves. The user marks them done.

## The reminder object

```json object
{
  "id": "3d0c…",
  "title": "DSTV",
  "description": null,
  "amount": 24500.5,
  "dueDate": "2026-12-10",
  "isRecurring": true,
  "frequency": "monthly",
  "isCompleted": false,
  "completedAt": null,
  "status": "soon",
  "categoryId": "9b1e…",
  "category": { "id": "9b1e…", "name": "Bills", "…": "…" },
  "createdAt": "2026-12-08T12:00:00+00:00",
  "updatedAt": "2026-12-08T12:00:00+00:00"
}
```

**`status`** is worked out from the user's own calendar day, in their `timezone`:

| Status | Meaning |
|---|---|
| `overdue` | Past its due date and not done |
| `today` | Due today |
| `soon` | Due in the next 7 days |
| `upcoming` | Due later |
| `completed` | Done |

### GET /reminders

Every reminder, soonest due first.

| Query parameter | |
|---|---|
| `status` | Only reminders with this status |
| `completed` | `true` or `false` |

### POST /reminders

| Body field | Type | |
|---|---|---|
| `title` | string | Required |
| `dueDate` | date | Required |
| `amount` | number | Optional |
| `categoryId` | uuid | Optional |
| `description` | string | Optional |
| `isRecurring` | boolean | Default `false` |
| `frequency` | string | `monthly` or `yearly`. Required when `isRecurring` is `true` |

### GET /reminders/{id}

One reminder.

### PUT /reminders/{id}

Same fields as creating.

### DELETE /reminders/{id}

Deletes the reminder.

### POST /reminders/{id}/complete

Marks the reminder done. For a recurring one, the next reminder is created and returned as `next`. It falls on the same day of the month, or the month's last day when that month is shorter: a reminder on the 31st goes Jan 31, Feb 28, Mar 31.

```json response 200
{
  "success": true,
  "data": {
    "reminder": { "id": "3d0c…", "isCompleted": true, "status": "completed", "…": "…" },
    "next": { "id": "77ab…", "dueDate": "2027-01-10", "status": "upcoming", "…": "…" }
  }
}
```

Completing a reminder that's already done changes nothing, and `next` is `null`.
