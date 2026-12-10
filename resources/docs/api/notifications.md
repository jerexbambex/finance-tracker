Notifications the app has sent the user: budget alerts, goal milestones and bill reminders.

### GET /notifications

A page of notifications, newest first. See [Pagination](/docs/api/responses#pagination).

| Query parameter | |
|---|---|
| `unreadOnly` | `1` for unread only |
| `perPage` | At most 100 |

```json response 200
{
  "success": true,
  "data": [
    {
      "id": "0f4e…",
      "type": "BudgetExceededNotification",
      "data": {
        "budgetId": "b7e1…",
        "category": "Food & groceries",
        "amount": 120000,
        "spent": 124500,
        "percentage": 103.8,
        "level": "exceeded",
        "projected": null,
        "currency": "NGN"
      },
      "readAt": null,
      "createdAt": "2026-12-08T09:00:00+00:00"
    }
  ],
  "pagination": { "currentPage": 1, "perPage": 20, "total": 3, "lastPage": 1, "unreadCount": 2 }
}
```

`type` is one of `BudgetExceededNotification`, `GoalMilestoneNotification`, `GoalAchievedNotification` or `BillReminderNotification`. `data` depends on the type; its keys are camelCase like everything else. `unreadCount` counts every unread notification, not just this page's.

### POST /notifications/{id}/read

Marks one as read.

### POST /notifications/read-all

Marks every unread notification as read.
