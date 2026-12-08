# Proposal

## Why

Operators should be able to find a product, compare its key facts, and open it without horizontal scrolling or hunting for an action. The legacy list splits variant information between row expansion and quick view, and its filters and compact pagination do not support a consistent find-and-inspect flow.

## What Changes

### Owner-confirmed scope

- Standardize the Products index as one flat results surface: a comparison table at normal desktop widths and separated stacked rows at compact widths. Show the thumbnail or compact fallback, name, brand, text status, formatted price range, and stock in both. Keep **View product** visible; compact rows use the approved text button on the right and an authorized secondary-actions menu on the left.
- Remove row expansion at all widths. Keep variant facts and the existing identifier in the read-only quick view, including a single genuinely configured variant when distinguishable from the simple product's default variant. Keep the product name readable, preserve useful existing preview information, and only offer **Edit** when the existing permission and record state allow it.
- Keep the current Inertia data source and align the list with the local filter, search, feedback, and pagination patterns. Use Activity Logs as the compact paginator reference, not as a shared component or a change target.
- The owner approved the text treatment for **Delete/Remove** in the separately staged variant editor. Verify it on a later combined revision; list and quick-view planning and delivery can proceed independently.

### Observed code, not new business rules

- The current index exposes a desktop expander and immediate status filtering. The viewer omits the identifier and a sole configured variant, and offers Edit without its own guard. The view lays out the same product rows from a paginated Inertia collection.
- The Web controller currently defaults the paginator to 10 while returning 20 in `filters.per_page`. Some table sort indicators advertise fields the service does not actually sort by. Restore visibility currently checks `product.edit`, but the Web route requires `product.restore`.

### For plan approval

- Adopt the Activity Logs choices of 15, 25, 50, and 100; propose 15 for a fresh unqualified Products visit and for unsupported page sizes. Confirm before sealing tests (for example, opening Products without a size returns up to 15 instead of 10 rows).
- Propose that popover **Clear** resets the structured draft to its defaults and **Apply** submits it; text search stays independent. For example, clearing **Inactive** leaves an applied search for “Menta” in place. Confirm this behavior with the plan before sealing tests.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: Adds the responsive Products list and read-only quick-view contract without modifying the approved catalog classification, availability, permission, or retirement requirements.

## Non-Goals / Exclusions

- No changes to Create/Edit, variant staging, deletion/restoration behavior, permission definitions or unification, assigned-store grants, stock computations, pricing rules, currency settings, brand/category management, supplier/inventory/POS workflows, APIs, or database files. No new detail route, code editing, gallery workflow, global paginator, Activity Logs edits, or design-system changes.
- No integration of the other checkout or recreation of its work in this change. The later combined check is a separate pending acceptance item, not authorization for integration or corrective Edit work.

## Impact

- **Progressive Module Standardization — frontend:** `Products/Index.vue` and its existing `List/ItemViewer.vue` (plus local support and translations as necessary) must meet `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md` in both presentations and themes.
- **Progressive Module Standardization — backend:** Only the Products Web index query boundary needs alignment with `.opencode/rules/laravel-backend.md`: a thin authorized controller and scoped Form Request with consistent collection/query metadata. Retain the existing read service, `ProductCollection` contract and Web route; retain API consumers and contracts unchanged.
