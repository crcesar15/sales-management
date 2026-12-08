# Stage Product Edit variants until Save

## Why

Catalog editors selecting several combinations must currently confirm and save them one at a time, separately from product edits. They should be able to review exactly what they selected and save it together without leaving Product Edit.

## What Changes

**Owner-confirmed outcome**

- In Product Edit, selecting or deselecting a missing complete combination changes a local draft only. Show each selected combination in the variants table or compact rows as **Pending save** / **Por guardar**. Keep an equivalent inline manual selection when the map is unsuitable. No variant modal, SKU/barcode fields, separate Add confirmation, or automatic generation.
- Final product **Save** persists the submitted product fields and exactly the selected variants together and stays in Edit. Each new variant starts with null codes and the existing manual-add defaults. Existing and archived combinations cannot be selected for addition.
- Reject the whole submission if a submitted change is invalid or unauthorized, or any combination has become stale or already exists. Keep the complete draft and identify the affected fields or combinations; do not silently skip or replace a selection.
- Keep whole-option removal separate and enforce the existing Catalog rule on its Web action: an option used by any variant, including an archived variant, cannot be removed. An authorized user can still remove an unused option from its owning product. If Save commits Rojo/S first, deleting Color is refused and Rojo/S stays complete. If unused Color is removed first, a stale Save creates nothing, leaves product fields unchanged, and keeps the draft for correction.
- Remove **Configure** from both Edit variants layouts. Pending rows have no persisted actions. Keep persisted variant deletion behavior unchanged. Authorized users can still manage an existing variant, including optional SKU/barcode, from Inventory detail.
- Keep **Pending save** / **Por guardar**, matching option chips and independently visible row warnings. In compact Product Edit only, use the same flat, separated row layout and state tag placement for saved and pending combinations, with one aligned trailing trash action when allowed, using the same small visual size and a touch target of at least 44 × 44 CSS pixels: **Delete** / **Eliminar** for saved and **Remove** / **Remover** for pending. Price and stock remain secondary metadata on saved rows only. The wide table keeps its icon-only actions and existing status tags. Pending removal only affects the named local combination, without confirmation or a request.
- Move only the existing **Confirm options to manage variants** guidance to an accessible `?` by **Variants**. Replace the existing inline **In use** marker for referenced saved values, including archived references, with a static lock explained by one visible legend in the options editor. Keep **Last value**, all action eligibility, and existing warning, deletion and navigation behavior unchanged.
- For example, select only Rojo/M and Azul/S and change the description. A successful Save creates only those two and updates the description. If another writer saves Azul/S first, this editor's Save creates neither variant, leaves the old description intact and keeps both choices visible for correction.

**Source observations, not runtime acceptance**

- The Edit picker hands one choice to a dialog that posts to `variant.store`. Edit's product fields already save separately through `products.update`, which also handles pending media. Both named mutations remain available.
- Existing product update and manual creation take a product lock. The new joint save needs authoritative checks under that lock, not just the picker's or existing request's checks. See `design.md` for the writer, media and permission-denial gates.
- An isolated baseline Web run showed whole-option deletion waiting behind manual variant creation, then returning a redirect without errors and stripping Color from the committed Rojo/S variant. This demonstrates the gap, not acceptance of the fix; see `design.md` for the evidence and required proof.

**Open acceptance evidence**

- Implementation precedence is recorded in `design.md`; the older plan, baseline and separate unaccepted Add-value pilot remain untouched. Before activation, prove both Save/removal orders, qualify all other relevant writers and verify denial handling preserves the draft and data boundary. Product/variant database atomicity is not a promise that the filesystem is transactional.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: Stage missing complete variants in Edit and commit them with final product Save. Replace only the conflicting one-combination immediate-add behavior and its Edit table Configure action from the active alignment change; preserve the rest of its option workflow. Enforce the existing used-option protection at the whole-option removal boundary shared with Save.

## Non-Goals / Exclusions

No Create, default-variant, saved-value deletion or persisted-variant deletion behavior changes. No changes to separate option/value save semantics, blanket deletion policy, grant redesign, new API or API consumer migration, schema/data changes, upload workflow redesign, live data or deployment. The single Variants guidance control and options-editor in-use marker and legend are the only exceptions to the exclusion of help and lock polish. No general help overhaul, option-deletion redesign, separate no-reload work, or acceptance of the Add-value pilot. This amendment edits the active artifacts only: no application, tests, database, demo, baseline, older change, GitHub or board changes; no commit, sync or archive.

## Impact

**Progressive Module Standardization acceptance:** Apply `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md` only to the dedicated Product Edit page, picker/fallback, pending and persisted variant rows, Save and conflict feedback, the two visual exceptions above, and existing option-action feedback if refusal mapping is needed. Apply `.opencode/rules/laravel-backend.md` to the touched Catalog Web controller actions, Form Requests, Inertia Edit props and services for the atomic write and its shared manual-create and whole-option-delete boundary. Preserve existing channels and Inventory configuration, and regression-check rather than restyle Inventory, Create, and the rest of the independent option/value workflow. No standalone list or API layer rewrite.
