Scan a receipt to fill in a transaction: the app takes a photo (or picks a file), Penniepal reads it with AI and answers a **draft** in the transaction's own fields: type, description, amount, date, category, account and notes. Nothing is saved until the user checks the draft and saves it.

Reading is careful about the numbers: the items, tax, discount and tip are checked against the total, and a receipt whose numbers don't add up, or whose total is hard to read, is read again by a stronger model.

## The flow

1. `POST /receipts/scan` with the photo. Open the camera straight from the add-transaction screen, so a receipt can be logged at the till. Show the draft in that screen for the user to check.
2. Save it with [`POST /transactions`](/docs/api/transactions#post-transactions), sending the same file in `receipt`.
3. Or, when the draft lists `matches` (the purchase is already recorded, from a statement import, say), let the user pick one and send the file to [`POST /transactions/{id}/receipt`](/docs/api/transactions#post-transactions-id-receipt) instead.

Each scan counts once towards the user's plan, even when a stronger model reads a hard receipt again: `receiptScans` in [`GET /plan`](/docs/api/plan) says how many are left this month.

### POST /receipts/scan

| Body field | Type | |
|---|---|---|
| `receipt` | file | Required. JPG, PNG or PDF, up to 5 MB. Send iPhone HEIC photos as JPEG |

Send it as `multipart/form-data`. Reading takes a few seconds. A photo around 2000 pixels on its long side, JPEG quality 85, reads as well as the full-size one and uploads much faster on mobile data.

```json response 200
{
  "success": true,
  "data": {
    "type": "expense",
    "description": "Shoprite Lekki",
    "amount": 18450.5,
    "currency": "NGN",
    "date": "2026-12-12",
    "categoryId": "4f6c…",
    "categorySource": "history",
    "accountId": "c0b1…",
    "notes": "Bread 1,200.00; Milk 1L 2,450.50; Rice 5kg 12,000.00; Eggs (crate) 2,800.00 · Paid by card ••4421",
    "items": [
      { "name": "Bread", "amount": 1200 },
      { "name": "Milk 1L", "amount": 2450.5 },
      { "name": "Rice 5kg", "amount": 12000 },
      { "name": "Eggs (crate)", "amount": 2800 }
    ],
    "tax": null,
    "paymentMethod": "card",
    "legible": true,
    "matches": [
      {
        "id": "8d2e…",
        "description": "POS SHOPRITE LEKKI",
        "amount": 18450.5,
        "currency": "NGN",
        "date": "2026-12-13",
        "accountName": "GTBank Savings",
        "hasReceipt": false
      }
    ]
  }
}
```

- Any field can be `null` when the receipt doesn't show it: leave that field for the user to fill in.
- **`type`** is `expense`, or `refund` for a refund receipt or credit note.
- **`description`** is the shop's short name, as people write it in their budget.
- **`categoryId`** is one of the user's spending categories, or `null` when none clearly fits. **`categorySource`** says where it came from: `history` when the user has filed this shop before (their choice wins), `receipt` when it was chosen from what was bought.
- **`accountId`** is the account it was most likely paid from, or `null` to keep the one on screen: the account whose name or description holds the card's last four digits, the user's only cash account for a cash receipt, the account this shop was paid from last time, or the user's only account in the receipt's currency.
- **`notes`** lists the items, any discount, tax and tip, and how it was paid, ready for the transaction's `notes`. **`items`**, **`tax`** and **`paymentMethod`** (`cash`, `card`, `transfer`, `mobile_money` or `null`) are the same, unformatted.
- **`currency`** is the receipt's. If the chosen account is in another currency, tell the user: a transaction is always in its account's currency.
- **`legible`** is `false` when part of the receipt was hard to read, no total was found, or the items and tax don't add up to the total. Ask the user to check the amount.
- **`matches`** (purchases only; always empty for a refund) are up to 3 of the user's expenses with the same amount, within 3 days of the receipt's date (and in its currency, when known), newest first. `hasReceipt` says whether one already has a receipt, which attaching would replace.

## Errors

| Status | When | |
|---|---|---|
| `422` | The file isn't a receipt, can't be opened or can't be read | The reason is on `receipt` |
| `422` | A plan limit is reached | Also `plan`: `plan_receipts` (no scans left this month), `plan_budget` (the month's AI allowance is used up) or `paused` (scanning is paused for everyone until next month). Show [the plans](/docs/api/plan), and let the user add the transaction by hand |
| `429` | Another scan by the same user is still running, or more than 20 scans a minute | Try again in a moment |

A scan that reached the AI counts towards the plan even if no receipt was found in the photo. A re-read by the stronger model is part of the same scan.
