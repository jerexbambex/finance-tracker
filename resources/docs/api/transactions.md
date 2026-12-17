A transaction is money in (`income`) or out (`expense`) of one account, or a `refund`: money back on spending. A refund adds to the account's balance like income, but it is filed under the spending category it came from and comes off that category's spending in budgets, reports and insights; it never counts as income. A refund can't be split, and its category, if it has one, must be a spending (`expense`) category; one with no category comes off uncategorized spending. Deleting a refund puts its spending back, so budget alerts are re-checked. Three other types appear in lists but are made elsewhere: `transfer` (see [Transfers](/docs/api/transfers)), `opening` (an account's opening balance) and `adjustment` (a correction booked when a statement is imported, see [Statements](/docs/api/statements)).

`amount` is never negative. For `transfer`, `opening` and `adjustment`, `transferDirection` gives the sign: a transfer leg adds to the balance when it is `in`; an opening balance or adjustment adds unless it is `out` (an overdrawn opening balance, a downward correction). `opening` and `adjustment` only set the balance: they never count as income or spending.

Adding, editing or deleting a transaction updates the account's balance straight away, and checks the user's budgets: going over one sends the same alert as on the web.

## The transaction object

```json object
{
  "id": "8d2e…",
  "type": "expense",
  "amount": 4500,
  "currency": "NGN",
  "description": "Shoprite Lekki",
  "notes": null,
  "date": "2026-12-03",
  "accountId": "c0b1…",
  "account": { "id": "c0b1…", "name": "GTBank Savings", "currency": "NGN" },
  "categoryId": "4f6c…",
  "category": { "id": "4f6c…", "name": "Food & groceries", "type": "expense", "color": "#22c55e", "icon": null, "parentId": null, "isSystem": false },
  "transferGroupId": null,
  "transferDirection": null,
  "isRecurring": false,
  "refundOfId": null,
  "refundedAmount": 0,
  "splits": [],
  "tags": ["groceries"],
  "receipt": {
    "url": "https://penniepal.com/storage/…/receipt.jpg",
    "name": "receipt.jpg",
    "mimeType": "image/jpeg",
    "size": 84211
  },
  "createdAt": "2026-12-03T18:22:10+00:00",
  "updatedAt": "2026-12-03T18:22:10+00:00"
}
```

`currency` always comes from the account. `receipt` is `null` when there isn't one.

`refundOfId` is the purchase a refund gives money back on, or `null`. On an expense, `refundedAmount` is how much its linked refunds have given back (in the list and when fetching one). Fetching one transaction also gives `refundOf` (on a refund: the purchase's `id`, `description`, `amount` and `date`) and `refunds` (on a purchase: each linked refund's `id`, `description`, `amount` and `date`).

#### Refunds of a purchase

Send `refundOfId` with a `refund` to link it to the purchase it gives money back on. The purchase must be one of the user's expenses, in the same currency as the refund's account, and dated no later than the refund. A purchase's linked refunds can't add up to more than it cost: an over-refund answers `422` on `amount` with what's left. A linked refund with no `categoryId` takes the purchase's category (unless the purchase is split). The refund still counts against spending on its own date.

While refunds are linked to a purchase, the purchase must stay an expense, in their currency, dated no later than the first of them, and cost at least what they give back; changing it otherwise answers `422`. Deleting the purchase keeps its refunds and drops the link.

### GET /transactions

A page of the user's transactions, newest first. See [Pagination](/docs/api/responses#pagination).

| Query parameter | |
|---|---|
| `accountId`, `categoryId` | Only this account or category |
| `type` | `income`, `expense`, `refund`, `transfer`, `opening` or `adjustment` |
| `currency` | 3-letter code |
| `dateFrom`, `dateTo` | Inclusive, `YYYY-MM-DD` |
| `range` | A preset start date in the user's timezone: `28d` (today and the 27 days before), `month` (since the 1st), `3m` (the last 3 months) or `all`. No end date, so future-dated transactions are included. Not with `dateFrom`; without either, all time |
| `search` | Part of the description. On a history of 10,000 or more transactions, each word must match a word of the description or the start of one (`coff` finds "Coffee", `offee` doesn't) |
| `amountMin`, `amountMax` | In major units |
| `sort` | `date_desc` (default), `date_asc`, `amount_desc`, `amount_asc` |
| `page`, `perPage` | `perPage` at most 100 |
| `cursor` | Page by cursor instead of `page`: send it empty for the first page, then each response's `nextCursor`. Not with `page` |

#### Paging by cursor

For a feed that loads older transactions as the user scrolls, page by cursor. Each page continues after the last transaction of the one before, so a page deep into a long history costs the same as the first, and nothing is skipped or repeated when new transactions arrive meanwhile. There's no `total`: count the matches separately if you need one.

```json response 200 Excerpt: pagination
"pagination": {
  "perPage": 20,
  "nextCursor": "eyJ0cmFuc2FjdGlvbl9kYXRlIjoi…",
  "hasMore": true
}
```

`nextCursor` is `null` on the last page. Keep the other query parameters the same while following it.

### POST /transactions

| Body field | Type | |
|---|---|---|
| `accountId` | uuid | Required. One of the user's accounts |
| `type` | string | Required. `income`, `expense` or `refund` |
| `amount` | number | Required. At least `0.01` |
| `description` | string | Required |
| `date` | date | Required |
| `categoryId` | uuid | Optional. The user's own or a system category. For a refund, a spending (`expense`) category |
| `notes` | string | Optional |
| `tags` | string[] | Optional. Names; new ones are created |
| `splits` | object[] | Optional. `{ categoryId, amount, description? }` each. Not allowed on a refund |
| `refundOfId` | uuid | Optional, refunds only. The purchase this refunds; see [Refunds of a purchase](#refunds-of-a-purchase) |
| `receipt` | file | Optional. JPG, PNG or PDF, up to 5 MB |

```json request
{
  "accountId": "c0b1f6c2-3a64-4f0e-9b7e-0a6f2d1c8e55",
  "type": "expense",
  "amount": 12000,
  "description": "Weekend shopping",
  "date": "2026-12-06",
  "tags": ["family"],
  "splits": [
    { "categoryId": "4f6c…", "amount": 8000 },
    { "categoryId": "a1b2…", "amount": 4000, "description": "Toiletries" }
  ]
}
```

Splits share one payment between categories, and each split counts towards its own category's budget.

> **Tip** To attach a receipt, send the same fields as `multipart/form-data` with the file in `receipt`. Arrays go as `tags[]=family` and `splits[0][categoryId]=…`.

Answers `201` with the transaction.

### GET /transactions/{id}

One transaction.

### PUT /transactions/{id}

Same fields as creating. Leaving out `tags` or `splits` keeps the ones it has; sending an empty list removes them. Leaving out `refundOfId` keeps a refund's link; sending `null` removes it. A new `receipt` replaces the old one.

Moving a transaction to another account moves its effect on the balances too. Transfers, opening balances and balance adjustments can't be edited here and answer `403`. Set an opening balance with [`PUT /accounts/{id}/opening-balance`](/docs/api/accounts); delete an adjustment instead.

### POST /transactions/{id}/receipt

Puts a receipt on a transaction that's already recorded, replacing any it had: use it when a [scanned receipt](/docs/api/receipts) matches a transaction from a statement import, say. Nothing else about the transaction changes.

| Body field | Type | |
|---|---|---|
| `receipt` | file | Required. JPG, PNG or PDF, up to 5 MB, as `multipart/form-data` |

Answers `200` with the transaction. Only income, expenses and refunds take a receipt: others answer `422`.

### DELETE /transactions/{id}

Deletes the transaction and reverses its effect on the balance. Deleting either side of a transfer deletes both.

### POST /transactions/bulk-delete

```json request
{ "ids": ["8d2e…", "9f3a…"] }
```

Deletes up to 200 at once. IDs that aren't the user's are ignored. Answers with `{ "deleted": 2 }`.

### POST /transactions/bulk-categorize

Moves up to 200 transactions into one category.

```json request
{ "ids": ["8c2f…", "51aa…"], "categoryId": "9b1e…" }
```

Answers `{ "updated": 2, "skipped": 0 }`. Split transactions are skipped because their categories are on the splits, and refunds are skipped when the category isn't a spending (`expense`) one. Budgets that go over send their alerts as usual.

### GET /transactions/suggest-category

Suggests a category from what the user picked for similar descriptions before, to pre-fill quick entry. Query: `description`, `type` (`income`, `expense` or `refund`; a refund is suggested a spending category).

```json response 200
{
  "success": true,
  "data": {
    "suggestion": { "categoryId": "4f6c…", "matched": "Shoprite Ikeja" }
  }
}
```

`suggestion` is `null` when nothing similar has been categorised yet.
