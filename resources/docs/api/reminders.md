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
  "paymentId": null,
  "categoryId": "9b1e…",
  "category": { "id": "9b1e…", "name": "Bills", "…": "…" },
  "createdAt": "2026-12-08T12:00:00+00:00",
  "updatedAt": "2026-12-08T12:00:00+00:00"
}
```

`paymentId` is the transaction recorded as its payment, or `null`. See [Paying a bill](#paying-a-bill).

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

### GET /reminders/{id}/matches

Expenses that may already be this bill's payment: from a statement import, say. At most 3 [transactions](/docs/api/transactions), closest to the due date first, from a week before it to 30 days after. Only expenses not yet recorded as a bill's payment are offered. They match like [bill matches](/docs/api/transactions#get-transactionsbill-matches): a shared word in the name with the amount within a quarter, or the same amount within 3 days.

## Paying a bill

Marking a bill paid can record the payment as well, once:

1. Ask `GET /reminders/{id}/matches`. If the user picks one, record it with [`POST /transactions/{id}/bill`](/docs/api/transactions#post-transactionsidbill) and `reminderId`.
2. Otherwise add the expense with [`POST /transactions`](/docs/api/transactions#post-transactions) and `reminderId`.
3. Or, paid without recording anything, `POST /reminders/{id}/complete`.

Steps 1 and 2 mark the reminder done too, in the same request. A second payment for the same reminder answers `409` with the first in `data`, so sending a request again after a timeout never records it twice.
