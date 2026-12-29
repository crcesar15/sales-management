# Routes & API Design Rules

## Web Routes (`routes/web.php`)

- All web routes render Inertia pages — no Blade views for application pages
- Use resource-style naming: `users.index`, `users.create`, `users.edit`
- Auth routes use `guest` middleware, protected routes use `auth` middleware
- RESTful actions: `index`, `create`, `store`, `edit`, `update`, `destroy`
- Non-RESTful actions use custom verbs for state transitions and domain operations:
  - `updateStatus`, `transitionStatus` — status changes
  - `openShift`, `closeShift`, `forceCloseShift` — shift management
  - `submit`, `approve`, `pay`, `cancel`, `complete` — workflow actions
  - `addMovement` — adding child records
  - `generate`, `syncImages` — generation/sync operations
- Restore routes for soft-deleted models: `Route::put('/users/{user}/restore', ...)->withTrashed()`
- Nested resources use `Route::scopeBindings()->group(...)` for implicit route model binding

### Open receiving-shift receipt reassignment

`POST /sales-orders/{salesOrder}/payments/{receipt}/reassignment/open` (`sales-orders.payments.reassignment.open`) takes a positive integer `target_sales_order_id` and a nonblank `reason` (max 1,000 characters). The path identifies the source sale and its original payment application, not the physical receipt row.

The actor needs `sales.view`, `sales.manage`, `sales.correct_receipt`, and current access to both sales, the original receipt's store, and its receiving shift. The actor does not need a personal open shift. The destination must be a different sale of the same identified customer and accept the full application without changing its original monetary classification. The operation creates no physical receipt or movement and invalidates the receiving shift's reviewed close without changing its totals.

Success redirects to `sales-orders.show` for the source with `Sales receipt reassigned.` Validation uses `reason`, `target_sales_order_id`, or `receipt`; unauthorized access is forbidden. If close wins, the OPEN action rejects and does not run the historical action. The payment identifies an identical retry (same actor, source, target, and trimmed reason); it succeeds even after closure only with current access and the recorded OPEN audit marker. No caller operation ID is required. The historical route remains separate.

### Sales payment annulment

`POST /sales-orders/{salesOrder}/payments/{payment}/annulment` (`sales-orders.payments.annulment.store`) does not annul the valid application of a confirmed QR payment with positive excess. In both `open` and `historical` modes, the route redirects to `sales-orders.show` with the `annulment` error `A confirmed QR payment with excess cannot be annulled.` No financial records change, and the sale does not offer annulment for that payment.

The restriction does not change eligibility for zero-excess payments or replay of committed annulments. This route does not process returns of QR excess.

## API Routes (`routes/api.php`)

- Inertia is the default for application UI flows. An existing API endpoint does not make it the default data source for an Inertia page, and a new Inertia screen does not by itself require a parallel API endpoint. Use a dedicated UI API call only for a focused interaction with a concrete performance benefit, such as product lookup.
- Existing APIs may serve other consumers. Moving a screen to Inertia does not retire an API or remove its authorization, validation, or data-protection obligations.
- Grouped under `v1` prefix: `Route::prefix('v1')`
- Named with `api.v1.` prefix: `api.v1.users.index`, `api.v1.users.store`
- All protected by `auth:sanctum` middleware
- Standard CRUD actions: `index`, `show`, `store`, `update`, `destroy`
- Include `restore` endpoint for soft-deleted resources
- Nested resources use `scopeBindings()` for route model binding

## Review Existing APIs Before Retirement

- For each module refactor in scope, document whether each existing endpoint should be retained, migrated, or retired. Check named routes and URL references, frontend clients, jobs and integrations, and published contracts. Ask the owner about external consumers when the repository cannot establish usage. No in-repository references is not proof of no consumers.
- Keep endpoints with a confirmed consumer or a documented UI performance benefit. If usage is unknown, retain and protect the endpoint until the owner resolves the uncertainty. If consumers need to move, plan a migration and a retirement condition.
- Retire an endpoint only after the owner approves the specific removal and the scoped verification. Verify the Inertia flow works without the endpoint, the retired route no longer serves the old contract, and retained consumers still work. Remove API-only code, tests, and documentation that no longer apply; preserve resources and services shared with Inertia.

## API Response Format

- Single resources return via `JsonResource`:
  ```php
  return (new UserResource($user))->response()->setStatusCode(201);
  ```
- Collections return via `ResourceCollection` with pagination meta:
  ```json
  {
    "data": [...],
    "meta": {
      "current_page": 1,
      "last_page": 5,
      "per_page": 10,
      "total": 48
    }
  }
  ```

## Frontend Route Usage

- Use Ziggy's `route()` function for all URL generation:
  ```typescript
  import { route } from "ziggy-js";
  route("api.v1.users.store")       // API call URL
  route("users")                     // Web page URL
  route("users.edit", user.id)       // Web page with param
  ```
- Named routes only — never hardcode URLs

## Authentication

- Login uses `username` field (not `email`)
- `LoginController::username()` returns `'username'`
- Web authentication uses session-based `auth` middleware
- API authentication uses `auth:sanctum` middleware with Laravel Sanctum tokens
