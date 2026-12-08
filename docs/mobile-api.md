# Mobile API (v1)

The full reference is served by the app at **`/docs/api`** (e.g. https://penniepal.com/docs/api). Its pages are the markdown files in `resources/docs/api/`, listed in the sidebar by `App\Support\Docs\ApiDocs::NAV`.

When you add or change an endpoint, update its page there. `tests/Feature/ApiDocsTest.php` fails if any `/api/v1` route has no `### METHOD /path` heading in the docs.

Code: routes in `routes/api.php`, controllers in `app/Http/Controllers/Api/`, form requests in `app/Http/Requests/Api/`, resources in `app/Http/Resources/Api/`. Web and API write through the same actions in `app/Actions/` and services in `app/Services/` (e.g. `DashboardSummary`, `SpendingInsights`), so put new rules there, not in a controller.
