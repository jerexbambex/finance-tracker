Import a bank statement into an account in three steps: upload the file once, preview how it will be read, then import. CSV, Excel (`xlsx`, `xls`, `ods`) and PDF statements work, up to 7.5 MB.

CSV and Excel files are read straight away. **PDFs are read by AI in the background**, take a few seconds to a minute, and count towards the plan's monthly statement reads (see [Plan & usage](/docs/api/plan)). Reading the same PDF again is free.

## The flow

1. `POST /statements` with the file. Keep the `statementId`.
2. `POST /statements/{id}/preview`. For a PDF, repeat every 2–3 seconds while it answers `202`.
3. Show the preview. If the columns were guessed wrong, preview again with your own `mapping`.
4. `POST /statements/{id}/import` with the account and the same choices.

Uploads are kept for 24 hours, or until they are imported.

### POST /statements

Send the file as `multipart/form-data` in `file`.

```request POST /statements
file=@gtbank-november.csv
```

```json response 201
{
  "success": true,
  "data": {
    "statementId": "3f9a1c52-6d0b-4b7e-a1c4-8e2f5b7d9c10",
    "fileName": "gtbank-november.csv",
    "expiresAt": "2026-12-09T15:20:00+00:00"
  }
}
```

### POST /statements/{id}/preview

Every field is optional. Anything left out uses what was guessed from the file.

| Body field | Type | |
|---|---|---|
| `accountId` | uuid | Marks rows already in this account as duplicates |
| `hasHeader` | boolean | Whether the first row holds column names |
| `mapping` | object | Column index (from 0) for each of `date`, `description`, `amount`, `debit`, `credit`, `type`, `category`. `null` for none |
| `dateOrder` | string | `ymd`, `dmy` or `mdy`, for dates like `03/11/2026` |
| `positiveIsExpense` | boolean | For files where spending is positive (some card statements) |
| `autoCategorize` | boolean | Suggest categories from the user's history. Default `true` |
| `addOpeningBalance` | boolean | Import only. Book the statement's opening balance (see below). Default `false` |
| `adjustBalance` | boolean | Import only. Book the gap between the account and the statement (see below). Default `false` |
| `moveOpening` | boolean | Import only. Move the account's opening balance back before the rows (see below). Default `false` |
| `importBillPayments` | boolean | Import rows that look like bill payments already recorded (see below) instead of skipping them. Default `false` |
| `confirmIncome` | boolean | Ask which of the money in is income (see below). Send it with the preview and the import. Default `false` |
| `moneyIn` | object[] | With `confirmIncome`: the user's answers, `{ key, answer }` each (see below) |
| `password` | string | For password-protected PDFs |
| `retry` | boolean | Read a PDF again after a failed read |

While a PDF is being read it answers `202` with `{ "status": "processing" }`. When ready:

```json response 200
{
  "success": true,
  "data": {
    "status": "ready",
    "source": "csv",
    "reconciles": null,
    "openingBalance": null,
    "openingShift": null,
    "statementCurrency": null,
    "columns": ["Date", "Description", "Amount", "Category"],
    "guess": { "hasHeader": true, "mapping": { "date": 0, "description": 1, "amount": 2, "debit": null, "credit": null, "type": null, "category": 3 }, "dateOrder": "ymd" },
    "settings": { "hasHeader": true, "mapping": { "date": 0, "description": 1, "amount": 2, "debit": null, "credit": null, "type": null, "category": 3 }, "dateOrder": "ymd", "positiveIsExpense": false },
    "rows": [
      { "line": 2, "ok": true, "date": "2026-11-03", "description": "Shoprite Lekki", "amount": 4500, "type": "expense", "category": "Groceries", "categorySource": "file", "duplicate": false },
      { "line": 4, "ok": false, "error": "Unrecognised date \"not a date\"" }
    ],
    "summary": { "total": 3, "valid": 2, "invalid": 1, "duplicates": 0, "billPayments": 0 }
  }
}
```

- **`rows`** shows the first 15 rows as they will be saved. `line` is the line in the file.
- **`type`** is `expense` (money out), `income` (money in), or `refund`: money in that is money back on spending. A row is a refund when its type column says so (`refund`, `reversal`, `chargeback`) or, for money in, when its description reads as one ("Refund", "Reversal", "Chargeback"). A refund gets a spending category and comes off that category's spending; it never counts as income. A row already in the account as income is still recognised as a duplicate when it now reads as a refund.
- **`categorySource`** says where a category came from: `file`, or a suggestion (`history`, `statement`, `keyword`).
- **`reconciles`** (PDFs only) is `true` when the rows add up to the statement's printed opening and closing balances. When it's `false`, ask the user to check the rows.
- **`statementCurrency`** (PDFs only) is the currency printed on the statement, to warn when it doesn't match the account.
- **`openingBalance`** (PDFs only) is the balance printed at the start of the statement, checked against the account, or `null` when the statement doesn't print one. See below.
- **`openingShift`** (any file, with `accountId`) is set when rows reach back before the account's opening balance. See below.
- **`billPayment`** (with `accountId`) is set on a row that looks like a bill payment already recorded in the account: one a [recurring transaction](/docs/api/recurring-transactions) recorded ("Netflix (Auto)"), or one recorded as a [bill's payment](/docs/api/transactions#bill-payments), of the same type and amount within 3 days. It gives that payment's `description` and `date`. Bank wording rarely matches the bill's name, so the amount and date decide, and each recorded payment matches one row, the closest. These rows are skipped, like duplicates (`duplicate: true`), since the bank's row and the recorded payment are the same money; send `importBillPayments: true` to import them anyway. **`summary.billPayments`** counts them either way, and `summary.duplicates` counts only rows already imported. Show both, with a way to import the bill payments.

#### Which money in is income

A bank shows every credit the same way, but a friend paying back a loan or money held for someone isn't income. Send `confirmIncome: true` and the preview lists the money in by sender, the largest first, over the whole file (not only the 15 rows shown):

```json response 200 Excerpt: data.moneyIn
"moneyIn": [
  { "key": "acme salary", "description": "ACME LTD SALARY DEC", "count": 1, "total": 2000000, "answer": "income", "source": "remembered", "suggestion": "income", "lines": [4] },
  { "key": "ada okafor", "description": "NIP/OPAY/ADA OKAFOR", "count": 2, "total": 500000, "answer": null, "source": null, "suggestion": null, "lines": [7, 19] }
]
```

- **`answer`** is what the money will be saved as: `income`, or neutral money that never counts as income (`loan`, `held`, `own_transfer`; see [Neutral money](/docs/api/transactions#neutral-money)). `null` means nobody has said: it is saved as neutral, `unconfirmed`, and doesn't count as income until the user answers.
- **`source`** is `sent` (in this request) or `remembered` (the user answered for this sender before).
- **`suggestion`** is a guess from the description ("salary", "loan"). It is never applied: pre-select it and let the user confirm.
- **`key`** goes back with the answer: `"moneyIn": [{ "key": "ada okafor", "answer": "held" }]`. Answers sent with the import are remembered for that sender. A key like `line:12` is a credit that doesn't say who it's from; its answer is for that row only.

Refunds, and rows that will be skipped, aren't listed. Without `confirmIncome`, `moneyIn` is `null` and every credit counts as income.

#### Opening balance and balance check

Imported rows only move the account's balance, so the preview compares the statement's opening balance with the account:

```json response 200 Excerpt: data.openingBalance
"openingBalance": { "amount": 2483.74, "date": "2026-11-11", "canAdd": false, "accountBalance": 2426.21, "difference": 57.53 }
```

- **`date`** is the day before the statement's first transaction.
- **`canAdd`** is `true` when the account has no history (no opening balance, nothing dated before the statement). `amount` can be below zero for an overdrawn account. Offer to start the account from it, and send `addOpeningBalance: true` with the import. It is booked as an `opening` transaction.
- **`accountBalance`** and **`difference`** are set when the account has transactions dated before the statement: its balance on `date`, and the statement minus it. `0` means they match. Otherwise show the gap (a statement that wasn't imported, or a transaction entered by hand and imported again, usually explains it) and offer `adjustBalance: true`. That books an `adjustment` transaction called "Balance adjustment" on `date`, with `transferDirection: "out"` when the gap is below zero. Adjustments correct the balance only and never count as income or spending.
- All three are `null` when no `accountId` was sent. Card accounts get `canAdd: false` and no check, as their statements print what is owed; so does a statement in another currency than the account.

Both are dated on `date`, so previewing the same statement again counts them: neither is offered twice, and sending the flags again does nothing.

#### Rows from before the opening balance

An account opened with the balance it had on a day already counts everything before that day. Importing older rows on top would count them twice. When the rows to import reach back before the opening balance, and nothing else in the account is dated before it, the preview says so:

```json response 200 Excerpt: data.openingShift
"openingShift": { "date": "2026-12-09", "amount": 2483.74, "newDate": "2026-10-12", "newAmount": 998.43, "rows": 2, "matchesStatement": true }
```

Send `moveOpening: true` with the import to move the opening balance to `newDate` (the day before the earliest of those rows) and set it to `newAmount` (the old amount less what those `rows` add up to). The balance on `date`, and so today's, stays the same. `newAmount` can be below zero; at zero the opening balance is removed. `matchesStatement` (PDFs) is `false` when `newAmount` differs from the statement's opening balance, which means rows between the statement and the opening balance haven't been imported yet. Strongly suggest moving: without it, the balance comes out too high or too low by what the rows add up to.

The import checks everything again under a lock on the account, so two imports of the same file at once add each row, opening balance and adjustment once.

### POST /statements/{id}/import

Takes the same fields as preview, with `accountId` **required**. Rows already in the account are skipped, so importing an overlapping statement is safe, and so are rows that look like bill payments already recorded, unless `importBillPayments` is `true`. `skipped` counts both; `billPayments` is how many of them were bill payments.

```json response 200
{
  "success": true,
  "data": {
    "status": "imported",
    "imported": 42,
    "skipped": 3,
    "billPayments": 1,
    "categorized": 37,
    "unconfirmed": 0,
    "openingBalance": null,
    "balanceAdjustment": 57.53,
    "openingMoved": null,
    "errors": ["Row 4: Unrecognised date \"not a date\""],
    "errorCount": 1
  }
}
```

`unconfirmed` is how many credits were saved without counting as income, with `confirmIncome`. `openingBalance` and `balanceAdjustment` are the amounts booked, signed (below zero was booked `out`), or `null` when none was. `openingMoved` is `{ "date", "amount" }` when the opening balance was moved, else `null`. `errors` lists at most 50 unreadable rows; `errorCount` has the total. Budgets the new transactions go over send their alerts as usual. The upload is deleted afterwards.

### DELETE /statements/{id}

Deletes an upload you no longer need.

## Errors

A file that can't be read answers `422` with the reason on `file`. Two extra keys tell the app what to do next:

| `errors` key | Value | What to do |
|---|---|---|
| `password` | `password_required` or `password_incorrect` | Ask for the PDF's password and preview again with `password` |
| `plan` | `plan_reads`, `plan_pages` or `plan_budget` | The plan's limit is reached: show [the plans](/docs/api/plan) |

> **Note** If `mapping` is sent without a date, a description, and an amount (or debit/credit) column, preview answers `422` on `mapping`.
