# Proposal

## Why

Operators should be able to find a product, compare its key facts, and open it without horizontal scrolling or hunting for an action. The legacy list splits variant information between row expansion and quick view, and its filters and compact pagination do not support a consistent find-and-inspect flow.

## What Changes

### Owner-confirmed scope

- Standardize the Products index as one flat results surface: a comparison table at normal desktop widths and separated stacked rows at compact widths. Show the thumbnail or compact fallback, name, brand, text status, formatted price range, stock, and product-level base measurement unit in both without clipping or horizontal scrolling. Keep **View product** visible. Desktop shows eligible Edit/Delete or Restore directly beside View, without an overflow menu; compact rows keep the View text button on the right and show a named secondary-actions menu on the left only when it has eligible actions. Existing grants, state checks, and confirmations remain in force.
- Products-only row action exception: Use the same icon-only treatment for desktop View, Edit, Delete, and Restore whenever eligible. Every icon-only row button, including the compact ellipsis, has a localized tooltip and an independent localized accessible name. The compact menu entries keep their visible labels. This does not change the shared design rule or the variant editor.
- Remove row expansion at all widths. Keep variant facts and the existing identifier in the read-only quick view, including a single genuinely configured variant when distinguishable from the simple product's default variant. Keep the product name readable, preserve useful existing preview information, and only offer **Edit** when the existing permission and record state allow it.
- Show the same existing product base unit in a desktop column and as a labeled compact and quick-view fact (for example, `kg`). If absent, show `—`, not a purchase or sales unit. This only displays the existing value; quantities and packaging do not change.
- Use `+ Producto` / `+ Product` in the list header with the full translated accessible name `Agregar producto` / `Add Product`. Keep the existing Create grant and destination; the no-plus empty-state action can keep its explicit verb. This decision is local to Products.
- Keep the current Inertia data source and align the list with the local filter, search, feedback, and pagination patterns. Use Activity Logs as the compact paginator reference, not as a shared component or a change target.
- Preserve the approved Activity Logs page sizes (15, 25, 50, 100), with 15 for an unqualified visit or unsupported size. Popover **Clear** resets only the structured draft; **Apply** submits it without erasing an independent text search such as “Menta”.
- The owner approved the text treatment for **Delete/Remove** in the separately staged variant editor. Verify it on a later combined revision; list and quick-view planning and delivery can proceed independently.

### Observed code, not new business rules

- The current index exposes a desktop expander and immediate status filtering. The viewer omits the identifier and a sole configured variant, and offers Edit without its own guard. The view lays out the same product rows from a paginated Inertia collection.
- The Web controller currently defaults the paginator to 10 while returning 20 in `filters.per_page`. Some table sort indicators advertise fields the service does not actually sort by. Restore visibility currently checks `product.edit`, but the Web route requires `product.restore`.

### Open questions

No unresolved behavior choice for this preview round. The shared design rule remains deferred.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: Adds the responsive Products list and read-only quick-view contract without modifying the approved catalog classification, availability, permission, or retirement requirements.

## Non-Goals / Exclusions

- No changes to Create/Edit, variant staging, deletion/restoration behavior, permission definitions or unification, assigned-store grants, stock computations, pricing rules, currency settings, brand/category management, supplier/inventory/POS workflows, APIs, or database files. No new detail route, code editing, gallery workflow, global paginator, Activity Logs edits, or design-system changes.
- No integration of the other checkout or recreation of its work in this change. The later combined check is a separate pending acceptance item, not authorization for integration or corrective Edit work.
- The approved refinement round stops at a refreshed synthetic preview for owner review. Preserve the sealed repository tests unchanged; no commits, specification sync/archive, integration, or GitHub writes in this round.

## Impact

- **Progressive Module Standardization — frontend:** `Products/Index.vue` and its existing `List/ItemViewer.vue` (plus local support and translations as necessary) must meet `DESIGN.md`, `PRODUCT.md`, and `.opencode/rules/vue-frontend.md` in both presentations and themes.
- **Progressive Module Standardization — backend:** Retain the thin authorized Web index controller and scoped Form Request with consistent query metadata, and align the affected read service and `ProductCollection` with `.opencode/rules/laravel-backend.md`. Add only the nullable base unit from the existing relation to each Web index item; retain the collection envelope, pagination, Web route, and all API consumers/contracts unchanged.
