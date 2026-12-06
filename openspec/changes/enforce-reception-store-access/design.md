# Design

## Context

See [proposal.md](proposal.md) and the [reception delta](specs/purchase-receptions/spec.md). The relevant baseline contracts are Purchase Receptions (reservations, store scope, action grants and atomic progress), Stores (preserved assignments, pending resolution before retirement and inactive-store restrictions), Users/Roles (membership interfaces), and Purchase Orders (global purchases and independent operational dimensions).

`routes/web.php:288–295` defines the eight reception entry points. `ReceptionOrderController.php:36–172,175–219`, the four `ReceptionOrders` Form Requests, and `ReceptionOrderService.php:27–176` are the enforcement points. The Store model uses soft deletion; the current reception-to-store relation uses an ordinary `belongsTo`. `ReportingScopeService.php:18–43` demonstrates a historical store lookup and an administrator exception, but its report-specific permissions and rejection semantics are not a receiving contract.

## Goals / Non-Goals

- One request-time reception scope rule shared across direct Web and nested Web/API reads, consistent with the mutation guards. Scope visible data independently of commercial access and computation.
- No database files, data repair, new route, permission, or API migration. No rewrite of inventory, stock locking/retry mechanics, purchase lifecycle, or Reports/Stores/Users services. Store retirement screening belongs to STO-02, not this change.

## Decisions

### 1. Separate action authority, store access, and destination eligibility

Thin `final` controllers pass the authenticated actor to a `final` service and retain existing `PermissionsEnum` checks. Reuse a reception-domain scope query/check for current assignments including archived stores; use the existing superadministrator role/Gate semantics, not a new role or grant. Derive the destination-choice query separately by intersecting that scope with active and non-deleted stores. Never treat an empty membership set as an omitted filter; apply actor scope before search, filters, sorting, counts, pagination, and resource hydration. Keep historical store labels available through an explicitly historical relationship/query, without making archived stores eligible elsewhere.

| Entry point | Grant | Server rule |
| --- | --- | --- |
| Reception list/detail | Reception view | Authorized history, including store filter options. A foreign filter cannot broaden results or expose foreign labels, records or counts. |
| Create form/save | Reception create | Only eligible, in-scope destination choices and submitted destination. Approved purchase selection and availability stay global. |
| Edit form/update | Reception edit | Check persisted origin before exposing the pending record or validating destination-specific data. Retargeting additionally checks the requested destination's scope and eligibility. Render an ineligible origin as current context, not as a new destination choice. |
| Complete/cancel | Reception manage | Check persisted current store; completion requires an eligible destination, while cancellation retains its pending-only rule and does not enter stock. |
| Purchase detail/API reception relationships | Existing purchase authority for the parent; reception view for embedded identifiable history | Return global parent and existing aggregates; scope all embedded reception records and children, including archived-store history. |

Use dedicated Store/Update/Complete/Cancel Reception Order Form Requests with existing grant checks, array rules and appropriate cross-field checks. Check record scope before returning record-specific errors or details. Preserve safe HTTP denial and validation conventions; do not make a new status-code, failure-precedence, or redirect contract. A mutation's follow-up navigation must not add another grant to the mutation or expose an unauthorized detail. Use Ziggy route names and retain existing channels.

Re-read the bound reception under its transaction lock, check current origin scope against that persisted record, and validate current destination eligibility in the transaction before writes. Preserve existing purchase/quantity/status guards and lock ordering; if a destination lock is introduced, document its ordering and STO-02 interface. A failed check must leave reservations, reception status, batches/stock, and purchase progress unchanged. Do not gate atomic completion or auto-close on purchase approval or catalog edit. Request checks give timely feedback but are not the only guard; a form snapshot, binding alone, or `v-can` is not authority. Rejected: `ReportingScopeService` reuse by wholesale transplant, active-only history, and client-only filtering.

### 2. Project global totals and scoped detail independently

`PurchaseOrdersController.php:104–119` loads top-level receptions and line-level receipt relationships for the Inertia detail. `PurchaseOrder.php:49,75–115` and `PurchaseOrderProduct.php:37,68–94` compute appended progress quantities from receipt relationships, which can hydrate more data during serialization. The reception service computes global claims separately (`ReceptionOrderService.php:165–176`), including exclusion of the current reception when editing.

Use explicit resources/projections for the affected purchase and receiving response shapes. Compute globally authorized scalars independently of relations used for display, with existing definitions, conversions, rounding, and status predicates. Project only intended fields and scope each identifiable reception branch before rendering the resource: top-level reception rows and line-level receipt items/parents, including related store, operator and allocation data. No raw model graph or accessor-triggered hydration may add back those branches. In create/edit, expose the allowed purchase/line and availability fields, plus the authorized correction target in edit; the quantity lookup needs no other reception identities. Keep authorized store names in history. Preserve the existing separation between completed-only remaining-to-receive and reservation-adjusted availability. Rejected: scoping the shared aggregate relation (incorrect totals), or pruning only the final Vue table (identities remain in props).

Example fixture: a purchase for 10 units has 2 completed at A, 3 completed at B, and 4 pending at B. Progress is 5 delivered and 5 still to receive; available to another reception is 1. An A-only actor with the relevant grants sees those authorized totals and only A's identifiable history. An authorized editor of the B pending reception can recalculate its own allocation against 5 available to that edit.

### 3. Retain and protect the existing purchase API

Keep `routes/api.php:123–124` purchase list/detail, existing purchase-view authorization, response envelope, pagination and non-reception contracts. At `Api/PurchaseOrdersController.php:25–66`, bound response shaping to supported includes and enforce the same reception scope on any exposed reception branch, direct or nested; do not let a raw eager-load `include` or implicit serialization determine what is returned. The show resource (`PurchaseOrderResource.php:42–81`) explicitly selects completed progress fields; keep that contract independent of the internal relationship load. Affected reads should delegate to services and return explicit resources, preserving the canonical `ResourceCollection` `{ data, meta }` pagination contract without normalizing unrelated API responses.

The confirmed in-repo purchase API client uses the separate financial preview (`usePurchaseOrderPreview.ts:43`, out of scope). The purchase detail and reception pages are known Inertia consumers. No purchase list/detail API consumer was identified in the scoped `resources/` read; jobs, integrations, published contracts, and external clients remain to be checked, not presumed absent. Retain and protect the routes even if no further consumer is found. At the authorized contract review, record named routes, URL references, confirmed consumers and supported response/include shapes; if external usage would change acceptance, ask the coordinator for the smallest contract decision before sealing tests. Rejected: retiring the purchase API, adding a reception API, or moving browser primary data to Axios.

**Approved compatibility decision:** the list uses an explicit include set: `user`, `vendor`, `lineItems`, `lineItems.productVariant`, `lineItems.productVariant.product`, `lineItems.catalog`, `lineItems.unit`, and the scoped reception branches `receptionOrders`, `lineItems.receptionOrderItems`, and `lineItems.receptionOrderItems.receptionOrder`. These branches return explicit fields and include reception identities only with the required view grant and current store scope. Do not load unsupported paths; ignore them without failing otherwise valid list requests. Preserve the existing detail resource without introducing a detail include parameter. Historical repository documentation does not declare an include set; external usage remains unverified. Verify supported shapes at the HTTP boundary in the isolated contract checks.

### 4. Progressive Module Standardization (acceptance boundary)

- **Reception `Index.vue`:** Inertia `ReceptionOrderCollection` `{ data, meta }` plus applied filters; one visible title and authorized `uppercase raised` create button. One flat results `Card`, lazy paginated/resizable `DataTable` with server-backed controls. In `#header`, use an accessibly named outlined Filters button (primary with applied filters) and applied-count `Badge`; a labeled `Popover` with draft values, Apply and Clear; and right-aligned, accessibly named `IconField` search (`fa-search`, 300 ms debounce via `router.visit`). Keep loading, initial empty, no matches, and failure with Retry distinct. Keep the usual authorized row action visible with `v-can` and applicable state guards (`text rounded`, large and named in tables; visible text if rows stack).
- **Reception `Create/Index.vue`, `Edit/Index.vue`, `Show/Index.vue`:** retain dedicated `AppLayout` pages for line items and lifecycle; use one visible task title, Back only to a valid destination, flat sibling Cards, one column by default (8+4 only if a helpful summary fits), and Save in flow after the last section. Use VeeValidate + Yup/`toTypedSchema`, Inertia mutations and inline accessible server errors; retain draft input on eligible validation failures. Display eligibility and next available actions without relying on color or on hidden UI for authorization.
- **Purchase `Show/Index.vue` reception section only:** consume scoped rows and server-backed availability of applicable actions. Keep authorized history links keyboard-operable, use applicable `v-can`/state guards, and do not imply a global absence of receptions from an empty scoped list. Keep global progress distinct from the local history section; do not rework other purchase panels.
- **All touched UI:** PrimeVue-first, typed Inertia props, i18n (Spanish default), semantic `surface-*` and `.app-dark` tokens, no `gray-*`, no nesting or resting shadows, status text, visible focus and reduced motion per `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md`. No shared theme or unrelated page changes.
- **Affected server paths only:** conform to `.opencode/rules/laravel-backend.md`, `authorization.md`, and `routes-and-api.md`: thin final Web/API controllers, final services, existing independent grants using each channel's Gate conventions, dedicated aligned authorized Form Requests where applicable, explicit resources and paginated collection parity on affected reads. No corresponding reception mutation API is implied. Verify these structural and visual criteria independently before delivery.

## Risks / Trade-offs

- Revoked assignments or stale destination options → evaluate fresh server scope on every request and reject ineligible completion before any side effects.
- Scoped relation accidentally changes global progress, or computation leaks the underlying relation → assert both the numeric totals and absence of identifiable unauthorized fields in actual Inertia/JSON responses, not only rendered HTML.
- Inactivation/archive integration might not yet block an unresolved pending receipt → verify REC-03 with synthetic inconsistent states representing pre-existing data, without using a production retirement path to create them. STO-02 owns the separate end-to-end retirement guard and integrated evidence.
- Larger option/results queries → constrain scope before loading detail; keep pagination and avoid per-row membership lookups. No unrelated performance refactor.

## Migration Plan

No schema/data migration, backfill, or operational cleanup. Deploy the scoped app/resource/UI changes together after independent verification. Any rollback that would restore unscoped responses requires coordinator review; do not treat reversing this access fix as a harmless fallback.
