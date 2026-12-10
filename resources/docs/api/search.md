### GET /search

Finds the user's transactions, accounts, budgets, goals and categories whose name or description contains `q`. Returns up to 5 of each kind. With fewer than 2 characters in `q`, every list is empty.

```json response 200
{
  "success": true,
  "data": {
    "transactions": [
      { "id": "8c2f…", "label": "Shoprite Lekki", "meta": "Dec 3, 2026", "amount": 4500, "currency": "NGN", "type": "expense", "outgoing": true }
    ],
    "accounts": [
      { "id": "c0b1…", "label": "GTBank Savings", "meta": "Savings", "amount": 254300.5, "currency": "NGN" }
    ],
    "budgets": [],
    "goals": [],
    "categories": [
      { "id": "9b1e…", "label": "Shopping", "meta": "Expense" }
    ]
  }
}
```

`label` is the thing's name and `meta` is a short line to show under it. A transaction's `amount` is never negative; `outgoing` says whether it took money out of its account (spending, a transfer out, a downward balance adjustment). Open the result with the matching endpoint, for example [`GET /transactions/{id}`](/docs/api/transactions).

## Saved filters

Named transaction filters the user can come back to. The app chooses what goes in `filters` and gets it back unchanged. Use the [transaction list](/docs/api/transactions)'s query names so a filter can be sent straight back to it.

### GET /saved-filters

```json response 200
{
  "success": true,
  "data": [
    { "id": "e41d…", "name": "Food this year", "filters": { "categoryId": "9b1e…", "dateFrom": "2026-01-01" }, "createdAt": "2026-12-08T12:00:00+00:00" }
  ]
}
```

### POST /saved-filters

```json request
{ "name": "Food this year", "filters": { "categoryId": "9b1e…", "dateFrom": "2026-01-01" } }
```

### DELETE /saved-filters/{id}

Deletes the filter.
