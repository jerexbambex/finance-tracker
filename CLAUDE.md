# Penniepal

## Web and mobile API parity

Every feature built for the web app must ship with its mobile API (`/api/v1`) in the same change.

- Put the logic in a shared action or service (`app/Actions/`, `app/Services/`). The web controller and the `App\Http\Controllers\Api\` controller both call it; don't duplicate logic.
- Add the route in `routes/api.php`. Finance features go in the `auth:sanctum` + `verified` group.
- Respond with `response()->apiSuccess()` / `response()->apiError()`, with camelCase keys.
- Look records up through the signed-in user's relations, so other users' records answer 404.
- Add a Pest test under `tests/Feature/Api/`.
- Document each route as `### METHOD /path` in `resources/docs/api/*.md` (new pages also go in `App\Support\Docs\ApiDocs::NAV`). `ApiDocsTest` fails on any undocumented route.
- Exceptions: billing stays web-only (app-store payment rules); purely visual changes need no API. If a feature can't sensibly have an API, say so instead of skipping it.
