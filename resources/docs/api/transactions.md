A transaction is money in (`income`) or out (`expense`) of one account, or a `refund`: money back on spending. A refund adds to the account's balance like income, but it is filed under the spending category it came from and comes off that category's spending in budgets, reports and insights; it never counts as income. A refund can't be split, and its category, if it has one, must be a spending (`expense`) category; one with no category comes off uncategorized spending. Deleting a refund puts its spending back, so budget alerts are re-checked. The fourth type, `neutral`, is money that is neither income nor spending: see [Neutral money](#neutral-money). Three other types appear in lists but are made elsewhere: `transfer` (see [Transfers](/docs/api/transfers)), `opening` (an account's opening balance) and `adjustment` (a correction booked when a statement is imported, see [Statements](/docs/api/statements)).

`amount` is never negative. For `transfer`, `opening`, `adjustment` and `neutral`, `transferDirection` gives the sign: a transfer leg adds to the balance when it is `in`; the others add unless it is `out` (an overdrawn opening balance, a downward correction, money passed on). `opening` and `adjustment` only set the balance: they never count as income or spending.

Adding, editing or deleting a transaction updates the account's balance straight away, and checks the user's budgets: going over one sends the same alert as on the web.

## Neutral money

A `neutral` transaction moves its account's balance and nothing else: it is never income or spending, in totals, budgets, reports or insights. It has no category and can't be split. `transferDirection` says which way it went (`in` or `out`), and `neutralKind` says why it's neutral:

| `neutralKind` | |
|---|---|
| `loan` | Money lent, borrowed or paid back |
| `held` | Someone else's money: kept for them, or passed on |
| `own_transfer` | The user's own money, from or to an account that isn't in the app |
| `unconfirmed` | Money in from a statement that the user hasn't said is income yet. Set only by the [import](/docs/api/statements); answer with [`POST /income/confirm`](/docs/api/income) |

Money held for someone is `in` when it arrives and `out` when it's passed on, so it never looks earned or spent. Between two accounts in the app, use a [transfer](/docs/api/transfers) instead.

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
  "neutralKind": null,
  "isRecurring": false,
  "refundOfId": null,
  "reminderId": null,
  "recurringTransactionId": null,
  "billDueDate": null,
  "refundedAmount": 0,
  "splits": [],
  "tags": ["groceries"],
  "receipt": {
    "url": "https://penniepal.com/files/receipts/…/receipt.jpg?expires=…&signature=…",
    "name": "receipt.jpg",
    "mimeType": "image/jpeg",
    "size": 84211
  },
  "createdAt": "2026-12-03T18:22:10+00:00",
  "updatedAt": "2026-12-03T18:22:10+00:00"
}
```

`currency` always comes from the account. `receipt` is `null` when there isn't one. Receipts are private: `receipt.url` is a signed link that works for 60 minutes without a sign-in, so it can open in a browser or an image view. Fetch the transaction again for a fresh one; don't store the link.

`refundOfId` is the purchase a refund gives money back on, or `null`. On an expense, `refundedAmount` is how much its linked refunds have given back (in the list and when fetching one). Fetching one transaction also gives `refundOf` (on a refund: the purchase's `id`, `description`, `amount` and `date`) and `refunds` (on a purchase: each linked refund's `id`, `description`, `amount` and `date`).

#### Refunds of a purchase

Send `refundOfId` with a `refund` to link it to the purchase it gives money back on. The purchase must be one of the user's expenses, in the same currency as the refund's account, and dated no later than the refund. A purchase's linked refunds can't add up to more than it cost: an over-refund answers `422` on `amount` with what's left. A linked refund with no `categoryId` takes the purchase's category (unless the purchase is split). The refund still counts against spending on its own date.

While refunds are linked to a purchase, the purchase must stay an expense, in their currency, dated no later than the first of them, and cost at least what they give back; changing it otherwise answers `422`. Deleting the purchase keeps its refunds and drops the link.

#### Bill payments

A transaction can be a bill's payment: `reminderId` names the [reminder](/docs/api/reminders) it paid, or `recurringTransactionId` the [recurring transaction](/docs/api/recurring-transactions) whose due date it paid. `billDueDate` is the due date it paid. Each due date has one payment, so the same bill is never recorded twice: not by the user and the schedule, and not by a request sent twice.

- Recording a reminder's payment marks the reminder done (a recurring reminder gets its next due date). It must be an expense.
- Recording a schedule's payment pays its next due date and moves the schedule on, so the schedule won't record that due date itself. It must be of the schedule's type, and dated at most a week before that due date (3 days for a weekly schedule, none for a daily one). An earlier date answers `422`: the due date before has already been recorded.
- A due date that already has its payment answers `409`, with that payment in `data`. A retried request that went through the first time gets it too, so it can treat that as done.

Ask [`GET /transactions/bill-matches`](#get-transactionsbill-matches) before adding an expense or income, to offer "Is this your DSTV bill?" or "Netflix was already recorded on 20 Dec". Deleting the bill keeps its payments and drops the link.

### GET /transactions

A page of the user's transactions, newest first. See [Pagination](/docs/api/responses#pagination).

| Query parameter | |
|---|---|
| `accountId`, `categoryId` | Only this account or category |
| `type` | `income`, `expense`, `refund`, `transfer`, `opening`, `adjustment` or `neutral` |
| `neutralKind` | `loan`, `held`, `own_transfer` or `unconfirmed` |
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
| `type` | string | Required. `income`, `expense`, `refund` or `neutral` |
| `transferDirection` | string | Neutral only, and required for it. `in` or `out` |
| `neutralKind` | string | Neutral only, and required for it. `loan`, `held` or `own_transfer` |
| `amount` | number | Required. At least `0.01` |
| `description` | string | Required |
| `date` | date | Required |
| `categoryId` | uuid | Optional. The user's own or a system category. For a refund, a spending (`expense`) category |
| `notes` | string | Optional |
| `tags` | string[] | Optional. Names; new ones are created |
| `splits` | object[] | Optional. `{ categoryId, amount, description? }` each. Not allowed on a refund or neutral money |
| `refundOfId` | uuid | Optional, refunds only. The purchase this refunds; see [Refunds of a purchase](#refunds-of-a-purchase) |
| `reminderId` | uuid | Optional. The reminder this pays; see [Bill payments](#bill-payments) |
| `recurringTransactionId` | uuid | Optional, not with `reminderId`. The recurring transaction whose next due date this pays |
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

Answers `201` with the transaction. With `reminderId` or `recurringTransactionId`, a bill already paid answers `409` with its payment in `data`, and nothing is saved.

### GET /transactions/{id}

One transaction.

### PUT /transactions/{id}

Same fields as creating, except `reminderId` and `recurringTransactionId`: a saved transaction is recorded as a bill's payment with [`POST /transactions/{id}/bill`](#post-transactionsidbill), and keeps that link when edited. Leaving out `tags` or `splits` keeps the ones it has; sending an empty list removes them. Leaving out `refundOfId` keeps a refund's link; sending `null` removes it. Neutral money keeps its `transferDirection` and `neutralKind` when they're left out. A new `receipt` replaces the old one.

Moving a transaction to another account moves its effect on the balances too. Transfers, opening balances and balance adjustments can't be edited here and answer `403`. Set an opening balance with [`PUT /accounts/{id}/opening-balance`](/docs/api/accounts); delete an adjustment instead.

### POST /transactions/{id}/receipt

Puts a receipt on a transaction that's already recorded, replacing any it had: use it when a [scanned receipt](/docs/api/receipts) matches a transaction from a statement import, say. Nothing else about the transaction changes.

| Body field | Type | |
|---|---|---|
| `receipt` | file | Required. JPG, PNG or PDF, up to 5 MB, as `multipart/form-data` |

Answers `200` with the transaction. Only income, expenses and refunds take a receipt: others answer `422`. The file's name must end in `.jpg`, `.jpeg`, `.png` or `.pdf`, matching what it contains.

### POST /transactions/{id}/bill

Records a saved income or expense as a bill's payment: when marking a reminder paid finds it [already recorded](/docs/api/reminders#get-remindersidmatches), say. See [Bill payments](#bill-payments).

| Body field | Type | |
|---|---|---|
| `reminderId` | uuid | The reminder it paid. Required without `recurringTransactionId` |
| `recurringTransactionId` | uuid | The recurring transaction whose next due date it paid |

Answers `200` with the transaction. Sending it again changes nothing. A transaction already recorded as another bill's payment answers `422`; a bill already paid answers `409` with its payment in `data`.

### GET /transactions/bill-matches

Bills a transaction about to be added may pay, and bills already recorded around then that it may be a second copy of. Nothing is linked or changed: show them to the user, then send `reminderId` or `recurringTransactionId` when they say which bill it is.

| Query parameter | |
|---|---|
| `type` | Required. `income` or `expense` |
| `amount` | Required |
| `date` | Required |
| `description` | Required |
| `exceptId` | Optional. The transaction itself, when it's already saved |

```json response 200
{
  "success": true,
  "data": [
    {
      "kind": "reminder",
      "id": "3d0c…",
      "title": "DSTV",
      "amount": 24500,
      "dueDate": "2026-12-20",
      "recordedAs": null
    },
    {
      "kind": "recurring",
      "id": "2e8f…",
      "title": "Netflix",
      "amount": 4400,
      "dueDate": "2026-12-20",
      "recordedAs": { "id": "8d2e…", "description": "Netflix (Auto)", "amount": 4400, "currency": "NGN", "date": "2026-12-20" }
    }
  ]
}
```

At most 3, closest to `date` first. `kind` is `reminder` or `recurring`, and `id` is that bill's. With `recordedAs` `null`, the bill's `dueDate` isn't paid yet and this transaction may be its payment ("Is this your DSTV bill?"). With `recordedAs`, that due date's payment is already recorded and this may be the same money again ("Netflix was already recorded on 20 Dec").

A bill matches when the names share a word (shop and bank wording aside: "NETFLIX.COM" matches "Netflix") with amounts within a quarter of each other, or when the amount is the same within 3 days of its due date. Open reminders due from 7 days after `date` to 30 days before it are looked at, and schedules whose next due date the payment can pay.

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
