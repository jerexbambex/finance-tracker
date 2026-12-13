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
  "icon": "cart",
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
| `icon` | string | Optional. One of the icon keys below, like `fuel-pump` |

System categories come with an icon; a user's own category has one only if it was given one.

#### Icon keys

The icons are the Margin app's drawings (a 24 × 24 grid, 1.5 stroke), and the app and the website show the same one for each key. `icon` is `null` when a category has none; show a dot of its colour instead.

`baby`, `bank`, `bitcoin`, `bolt`, `book`, `book-open`, `books`, `box`, `briefcase`, `bus`, `camera`, `car`, `card`, `cart`, `cash`, `chart-bar`, `church`, `coffee`, `dice`, `dining`, `dress`, `dumbbell`, `elderly`, `face`, `family`, `film`, `flame`, `fuel-pump`, `gamepad`, `generator`, `gift`, `globe`, `graduation-cap`, `hanger`, `headphones`, `heart-hand`, `home`, `hospital`, `id-card`, `laptop`, `laundry-basket`, `lifebuoy`, `lipstick`, `medical-bag`, `megaphone`, `money-bag`, `money-send`, `mosque`, `motorbike`, `music`, `office`, `parking`, `party`, `paw`, `phone`, `piggy-bank`, `pill`, `plane`, `receipt`, `scissors`, `shapes`, `shield`, `shield-plus`, `shirt`, `shopping-bag`, `smartphone`, `spa`, `streaming`, `tag`, `tools`, `trending-up`, `truck`, `tv`, `users`, `washing-machine`, `water-drop`, `wifi`, `wine`, `wrench`

### PUT /categories/{id}

Same fields as creating. Only the user's own categories; system ones answer `404`.

### DELETE /categories/{id}

Hides the category from lists and pickers. Transactions already in it keep it.
