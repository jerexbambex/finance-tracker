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

```bash
curl https://penniepal.com/api/v1/statements \
  -H "Authorization: Bearer $TOKEN" \
  -F "file=@gtbank-november.csv"
```

```json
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

| Field | Type | |
|---|---|---|
| `accountId` | uuid | Marks rows already in this account as duplicates |
| `hasHeader` | boolean | Whether the first row holds column names |
| `mapping` | object | Column index (from 0) for each of `date`, `description`, `amount`, `debit`, `credit`, `type`, `category`. `null` for none |
| `dateOrder` | string | `ymd`, `dmy` or `mdy`, for dates like `03/11/2026` |
| `positiveIsExpense` | boolean | For files where spending is positive (some card statements) |
| `autoCategorize` | boolean | Suggest categories from the user's history. Default `true` |
| `password` | string | For password-protected PDFs |
| `retry` | boolean | Read a PDF again after a failed read |

While a PDF is being read it answers `202` with `{ "status": "processing" }`. When ready:

```json
{
  "success": true,
  "data": {
    "status": "ready",
    "source": "csv",
    "reconciles": null,
    "statementCurrency": null,
    "columns": ["Date", "Description", "Amount", "Category"],
    "guess": { "hasHeader": true, "mapping": { "date": 0, "description": 1, "amount": 2, "debit": null, "credit": null, "type": null, "category": 3 }, "dateOrder": "ymd" },
    "settings": { "hasHeader": true, "mapping": { "date": 0, "description": 1, "amount": 2, "debit": null, "credit": null, "type": null, "category": 3 }, "dateOrder": "ymd", "positiveIsExpense": false },
    "rows": [
      { "line": 2, "ok": true, "date": "2026-11-03", "description": "Shoprite Lekki", "amount": 4500, "type": "expense", "category": "Groceries", "categorySource": "file", "duplicate": false },
      { "line": 4, "ok": false, "error": "Unrecognised date \"not a date\"" }
    ],
    "summary": { "total": 3, "valid": 2, "invalid": 1, "duplicates": 0 }
  }
}
```

- **`rows`** shows the first 15 rows as they will be saved. `line` is the line in the file.
- **`categorySource`** says where a category came from: `file`, or a suggestion (`history`, `statement`, `keyword`).
- **`reconciles`** (PDFs only) is `true` when the rows add up to the statement's printed opening and closing balances. When it's `false`, ask the user to check the rows.
- **`statementCurrency`** (PDFs only) is the currency printed on the statement, to warn when it doesn't match the account.

### POST /statements/{id}/import

Takes the same fields as preview, with `accountId` **required**. Rows already in the account are skipped, so importing an overlapping statement is safe.

```json
{
  "success": true,
  "data": {
    "status": "imported",
    "imported": 42,
    "skipped": 3,
    "categorized": 37,
    "errors": ["Row 4: Unrecognised date \"not a date\""],
    "errorCount": 1
  }
}
```

`errors` lists at most 50 unreadable rows; `errorCount` has the total. Budgets the new transactions go over send their alerts as usual. The upload is deleted afterwards.

### DELETE /statements/{id}

Deletes an upload you no longer need.

## Errors

A file that can't be read answers `422` with the reason on `file`. Two extra keys tell the app what to do next:

| `errors` key | Value | What to do |
|---|---|---|
| `password` | `password_required` or `password_incorrect` | Ask for the PDF's password and preview again with `password` |
| `plan` | `plan_reads`, `plan_pages` or `plan_budget` | The plan's limit is reached: show [the plans](/docs/api/plan) |

> **Note** If `mapping` is sent without a date, a description, and an amount (or debit/credit) column, preview answers `422` on `mapping`.
