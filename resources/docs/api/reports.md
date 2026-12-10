Reports, and files to download: PDFs, a CSV of transactions, and a full backup. The files are made by the same code as the website's, so they match what the user would download there.

> **Note** The download endpoints answer with the file itself, not JSON. Errors are still JSON. Send the bearer token as usual and save the response body.

### GET /reports

The reports page's figures for a date range.

| Query parameter | |
|---|---|
| `startDate` | Default: the first day of this month |
| `endDate` | Default: the last day of this month |

```json response 200
{
  "success": true,
  "data": {
    "startDate": "2026-12-01",
    "endDate": "2026-12-31",
    "totalIncomeByCurrency": { "NGN": 350000 },
    "totalExpenseByCurrency": { "NGN": 4500 },
    "avgDailySpendingByCurrency": { "NGN": 145.16 },
    "categorySpending": [
      { "category": "Food", "amount": 4500, "count": 1, "percentage": 100, "currency": "NGN" }
    ],
    "accountSpending": [
      { "account": "GTBank", "amount": 4500, "currency": "NGN" }
    ],
    "monthlyTrends": [
      { "month": "Jan 2026", "income": { "NGN": 350000 }, "expense": { "NGN": 120000 }, "net": { "NGN": 230000 } }
    ],
    "yoyComparison": [
      { "month": "Jan", "currentYear": { "NGN": 120000 }, "previousYear": { "NGN": 98000 }, "change": { "NGN": 22.4 } }
    ]
  }
}
```

- The totals, average and category and account spending cover the date range. **`monthlyTrends`** always covers the last 12 months, and **`yoyComparison`** compares each month of this year with the same month last year.
- Every amount is keyed by currency; currencies are never added together. `change` is a percentage.

### GET /reports/pdf

The same report as a PDF, with the same `startDate` and `endDate`.

## Downloads

### GET /exports/transactions

Transactions as a CSV file, newest first, with the columns Date, Type, Account, Category, Description and Amount. It takes the same filters as the [transaction list](/docs/api/transactions): `accountId`, `categoryId`, `type` (`income`, `expense`, `refund`, `transfer`, `opening` or `adjustment`), `currency`, `dateFrom`, `dateTo` and `search`. With no filters it holds every transaction.

### GET /exports/statement

A printable statement as a PDF, oldest first, with income and spending totals per currency. Takes the same filters as the CSV. It lists at most 500 transactions, but the totals cover all of them.

### GET /exports/all-data

A full backup as one JSON file: accounts, categories, budgets, goals, recurring transactions, reminders and every transaction. Limited to 6 a minute.

### POST /backups/restore

Restores a backup from `GET /exports/all-data`. Send it as `multipart/form-data` in `file` (JSON, up to 7.5 MB).

Only what isn't already in the account is added, so restoring the same file twice changes nothing. Answers with what was added in each section:

```json response 200
{ "success": true, "data": { "restored": { "accounts": 1, "transactions": 42 } } }
```

`restored` is empty when there was nothing new. A file that isn't a Penniepal backup answers `422` on `file`.
