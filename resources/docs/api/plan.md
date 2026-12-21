The user's plan decides how many PDF statements they can read, assistant messages they can send and receipts they can scan, and how much AI they can use each month.

### GET /plan

```json response 200
{
  "success": true,
  "data": {
    "plan": { "id": "…", "name": "Free", "slug": "free", "isFree": true, "assignedByAdmin": false },
    "usage": {
      "statementReads": { "used": 1, "limit": 2 },
      "maxPagesPerStatement": 10,
      "chatMessages": { "used": 14, "limit": 30 },
      "receiptScans": { "used": 3, "limit": 10 },
      "aiAllowanceUsed": 0.42,
      "resetsOn": "2027-01-01"
    },
    "subscription": null,
    "currency": "NGN",
    "plans": [
      { "id": "…", "name": "Free", "description": "…", "features": ["…"], "priceMonth": 0, "priceYear": 0, "isFree": true, "isCurrent": true },
      { "id": "…", "name": "Plus", "description": "…", "features": ["…"], "priceMonth": 2500, "priceYear": 25000, "isFree": false, "isCurrent": false }
    ]
  }
}
```

- A `limit` of `null` means unlimited.
- **`features`** are the plan card's bullet points, ready to show as they are. The PDF, page, assistant message and receipt scan limits are written from the plan's real limits, so they always match what the plan allows.
- **`aiAllowanceUsed`** is the share of the month's AI allowance used, from `0` to `1`. It's `null` when the plan has no AI cap. Show it as a percentage or a bar, never as money. PDF reads, receipt scans and AI insights all spend it; it doesn't stop the plan's counted `chatMessages` (see [the assistant](/docs/api/assistant)).
- **`subscription`** is `{ "cancelled": true, "endsAt": "2027-01-15" }` while a paid subscription is active, otherwise `null`.
- Prices are in `currency`, in major units: NGN for users whose base currency is naira, USD for everyone else.
- **`assignedByAdmin`** is `true` when support set the plan; it can't be changed by buying another.

> **Note** This endpoint is read-only. Buying, upgrading and cancelling happen on the web, in Settings → Billing.
