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

### Administrative sale cancellation

Use the existing `sales-orders.cancel` (`PATCH /sales-orders/{salesOrder}/cancel`) with a required `reason`. An eligible unpaid draft or validated order still takes the reason alone. For a validated, undelivered Admin sale with an advance supported by original collection receipts, include a `refund` object:

```json
{
  "reason": "Customer received the full advance back.",
  "refund": {
    "operation_id": "e7ffc408-658b-4e14-aa4f-3727af66581e",
    "cash_amount": "40.00",
    "qr_amount": "60.00",
    "confirmed": true,
    "cash_register_shift_id": 123
  }
}
```

Each amount is a non-negative decimal string (up to ten integer and six fractional digits). Use zero for an unused method. The combined amount must equal all proven actual funds, not the amount applied to the sale or cash tendered. Positive cash requires the ID of the operator's responsible open shift at the sale store; the server never substitutes a different shift. For QR-only, omit the shift or send `null`. The boolean `confirmed` attests that the operator already returned the funds; the endpoint does not initiate a payment.

A successful request redirects to sale detail. Retrying the same operation, with the same actor, reason, exact amounts and shift, succeeds without another write even after that shift closes. Malformed fields return validation errors; business failures on the return path redirect back with a `refund` error. The ordinary cancellation error remains `cancellation`. Original receipts and closed shift snapshots are preserved. Only the cash portion is counted in the pinned shift's cash outflow.

### Sales collection adjustments

An authorized administrator can annul a payment with a reason using `POST /sales-orders/{salesOrder}/payments/{payment}/annulment`. A new annulment requires the payment's original receiving shift to be open. A `historical` request or a new request after close redirects to the sale with an `annulment` error. An identical retry of an already committed open-shift annulment does not create another record. A confirmed QR payment with positive excess is not eligible for annulment; the error is `A confirmed QR payment with excess cannot be annulled.` Annulment does not process a refund.

For eligible administrative sales, the original cashier records the correct amount through the existing `POST /sales-orders/{salesOrder}/pay` while their original shift is still open. This is a separate ordinary collection using the cashier's own eligible shift and existing permissions. If close occurs between the two actions, the annulment remains committed; the cashier must not repost the same money in a later shift. The payment endpoint does not link the two actions or enforce that internal instruction. Ordinary collection of a POS-originated sale with an annulled payment remains blocked.

New ordinary QR collections in Admin (`sales-orders.pay`) can be partial but cannot exceed the rounded collectible balance. A settled sale does not accept a new QR receipt; an identical retry still recovers a previously accepted operation. In POS (`pos.sales.complete`), confirmed QR must equal the rounded checkout balance less retained cash, not cash tendered. Validation does not post an excess or modify historical receipts.

The dedicated replacement, open and historical reassignment, and QR documentary correction POST routes are retired. Existing corrections, frozen closes and authorized proof GETs remain readable. The active Admin/POS closing review excludes confirmed QR receipts linked directly to a regularly annulled payment. It still includes independent confirmed receipts and preserves existing replacement and reassignment history. A change in the reviewed QR set invalidates the previous review token; existing closed snapshots do not change.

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
