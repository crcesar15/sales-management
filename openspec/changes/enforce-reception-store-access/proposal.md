# Proposal

## Why

REC-03 ([issue #24](https://github.com/crcesar15/sales-management/issues/24)) closes a gap between the approved reception access rules and the current request paths. Receiving teams need to work only in stores they are assigned to, without losing the global quantity information they need for a shared purchase.

## What Changes

### Owner-confirmed requirements

- Apply the current store assignments and the corresponding independent reception grant to lists, filters/options, detail, preparation, correction, completion, and cancellation, including direct requests. No assignments means no store access for an ordinary user. A destination change requires access to both stores; revocation takes effect on the next request.
- Require active, non-deleted destinations for creation, retargeting, and completion. Preserve authorized history at inactive and archived stores. Preserve the superadministrator's global consultation and ability to operate without assignment, subject to destination eligibility and existing operation rules.
- Keep purchases global and retain approved global availability and progress totals. Authorize identifiable reception records in direct and nested responses on the server. Receipt-driven auto-close continues without purchase-approval or catalog-edit grants.

### Code observations

- Static evidence in `openspec/specs/purchase-receptions/discovery.md` (G-REC-03) and the bounded investigation identifies missing assignment checks on reception paths, incomplete destination eligibility checks, and unscoped identifiable reception relationships loaded for the web purchase detail.
- Implicit serialization in receiving purchase selectors and purchase API `include` exposure were not empirically verified. They are contract verification targets, not asserted runtime findings.

### Open questions and dependencies

No unresolved product decision blocks this proposal. Confirm actual response shapes and API consumers during authorized verification/implementation. The Stores retirement guard belongs to STO-02; this proposal depends on its approved interface, not its delivery. REC-03 verifies defensive receiving checks independently.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `purchase-receptions`: Specify current assignment and action authority across direct and embedded reception paths; make origin, destination, and global-aggregate boundaries explicit.

## Non-Goals / Exclusions

No new API, endpoint removal, purchase store partitioning, quantity or progress recalculation, unrelated inventory changes, store lifecycle implementation, database schema or membership management change, new permission model, or application-wide UI/API redesign. This proposal does not authorize execution or lift `execution:on-hold`.

## Impact

- Reception Orders web listing, create/edit pages, detail, and mutation endpoints; corresponding controllers, service queries and transactions, requests, resources, and scoped historical relationships.
- Purchase detail's reception section and its payload, receiving purchase selector payloads, and the existing purchase list/detail API response boundaries only where relevant to identifiable reception data. Retain existing endpoints and approved aggregates; verify non-reception fields and supported consumers.
- **Progressive Module Standardization is an acceptance requirement:** align Reception Orders `Index.vue` and dedicated `Create`, `Edit`, and `Show` pages, plus only the reception section of `PurchaseOrders/Show/Index.vue`, with `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md`. Align only affected reception and related purchase HTTP, request, service, and resource paths with `.opencode/rules/laravel-backend.md` (thin final controllers, service-backed behavior, authorized Form Requests, and applicable `ResourceCollection` contracts). No unrelated module rewrite.
