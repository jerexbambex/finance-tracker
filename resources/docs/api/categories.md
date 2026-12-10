Categories label income and expenses. There are two kinds:

- **System categories** are shared by every user (`isSystem: true`) and can't be changed.
- **The user's own** categories, which they create, rename and delete.

## The category object

```json object
{
  "id": "4f6c2a1e-8b3d-4c5e-9f0a-1b2c3d4e5f60",
  "name": "Food & groceries",
  "type": "expense",
  "color": "#22c55e",
  "icon": null,
  "parentId": null,
  "isSystem": false
}
```

### GET /categories

The user's categories and the system ones, sorted by name. When the user has their own category with the same name and type as a system one, only theirs is listed. Filter with `?type=income` or `?type=expense`.

### POST /categories

| Body field | Type | |
|---|---|---|
| `name` | string | Required |
| `type` | string | Required. `income` or `expense` |
| `color` | string | Optional. Hex, like `#22c55e` |

### PUT /categories/{id}

Same fields as creating. Only the user's own categories; system ones answer `404`.

### DELETE /categories/{id}

Hides the category from lists and pickers. Transactions already in it keep it.
