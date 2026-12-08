## ADDED Requirements

### Requirement: Stage complete variants until final Product Edit Save

Product Edit SHALL let an authorized editor stage several missing complete combinations in one local draft. For the Product Edit picker and final Save, this requirement supersedes the one-at-a-time immediate add and its Inventory destination in **Edit product options and add one missing variant per action**; it also supersedes that requirement's Edit table **Configure** behavior. It SHALL NOT change separate option/value saves, saved-value removal, Product Create, or the independent manual-add channel's contract.

The picker SHALL use saved option values and accept exactly one value per current option for each combination. Identity SHALL depend on the exact set of saved value identifiers, not labels or display order. An existing combination, including an archived one, SHALL be identified as **Already exists** and SHALL NOT be selectable. The map and the inline manual fallback SHALL stage and unstage choices without a mutation, a variant modal, SKU/barcode fields, or a separate Add confirmation.

The final product **Save** SHALL commit valid submitted product fields and exactly the staged variants as one database operation. New variants SHALL have no SKU or barcode and use the existing manual-add defaults. The submission SHALL NOT generate other combinations or reassign, replace, or delete existing variants. The write SHALL require existing product edit authority and enforce product/option/value ownership, any applicable assigned-store or record scope, and existing product state, identity and conversion limits. No new grant or store rule is introduced.

The existing Web whole-option removal SHALL remain a separate action requiring `product.delete`, ownership by the requested product, and any existing applicable record or assigned-store scope. In accordance with **Preserve used option records while allowing label corrections**, it SHALL refuse removal if any variant, including an archived variant, references any value of the option. This protection SHALL hold even when final Save and whole-option removal overlap. Authorized removal of an unused owned option SHALL retain its existing success behavior.

#### Scenario: Select and review exact combinations
- **WHEN** an editor selects only missing Rojo/M and Azul/S in a map that offers other combinations
- **THEN** both appear in the Edit variants table or compact rows as **Pending save** / **Por guardar**, distinct from saved states
- **AND** pending rows use the same option-chip presentation as saved rows in each layout, with any row warning independently visible
- **AND** in compact Edit, saved and pending combinations use the same flat, separated row layout and the same state tag shape and placement; saved tags still show **Active**, **Archived**, or the applicable existing state, without relying on color alone
- **AND** compact saved rows show price and stock as secondary metadata; compact pending rows do not show price or stock
- **AND** each pending row has no persisted actions, and selecting either sends no mutation
- **AND** activating a selected cell again deselects only that combination without a mutation; leaving before Save does not persist the selection

#### Scenario: Remove one pending combination from its row
- **WHEN** an editor with the existing edit permission activates the pending Rojo/M row's trash action, whose accessible name identifies removal of that pending combination
- **THEN** only Rojo/M is removed from the local draft, with no confirmation or server request
- **AND** in compact Edit, eligible rows have one aligned trailing trash action with the same small visual size and a touch target of at least 44 × 44 CSS pixels, visibly labeled **Remove** / **Remover** for pending and **Delete** / **Eliminar** for saved; saved deletion retains its existing permissions, state protections, confirmation, and handler
- **AND** the compact pending action's accessible name includes the visible verb and identifies the local draft combination
- **AND** in the wide table, both trash actions remain icon-only and their accessible names and existing state tags remain unchanged

#### Scenario: Complete manual selection when the map is unsuitable
- **WHEN** the map cannot be used and the editor selects one saved value for every option using the inline fallback
- **THEN** the editor can toggle that complete missing combination into the same local draft
- **AND** incomplete or existing combinations cannot be staged, and no codes or immediate save are requested

#### Scenario: Save two variants and a product edit
- **WHEN** an authorized editor stages only Rojo/M and Azul/S, edits the description and successfully chooses final **Save**
- **THEN** only those two variants and their option-value associations are created, and the description is saved in the same database commit
- **AND** existing variants retain their identity, values and data
- **AND** Edit shows the committed rows from saved data, clears the committed selection and does not redirect to Inventory

#### Scenario: A competing write saves a selected combination
- **WHEN** a competing write saves Azul/S before Edit's submission of Rojo/M, Azul/S and a new description can commit
- **THEN** Edit's submission creates neither variant and the old description and existing data are preserved, including the competing Azul/S
- **AND** both draft rows and the new description remain visible in Edit, Azul/S is identified as a conflict, and no other selection is substituted or skipped
- **AND** the editor can remove the conflicting draft entry without a mutation and explicitly retry **Save**

#### Scenario: A selection becomes stale or violates a product boundary
- **WHEN** a selected value no longer exists or belongs to a different product, a dimension changed, the current product state or conversion rules disallow the write, or the submitted combinations contain duplicates
- **THEN** the submission writes nothing and indicates the affected selection or variant area without exposing records outside the editor's scope
- **AND** the complete draft remains available for explicit correction, even when an original cell can no longer be displayed

#### Scenario: Product form validation fails
- **WHEN** any submitted product field is invalid, including alongside valid selected variants
- **THEN** no submitted product change or variant is saved
- **AND** the field error is shown and all pending selections and form inputs remain available for correction

#### Scenario: Edit authority is lost before Save
- **WHEN** an editor with an open draft loses the existing edit permission or applicable record or assigned-store scope before submitting
- **THEN** the server denies the save and writes nothing
- **AND** the open editor keeps the local draft and explains that it cannot be saved under current authority, without granting access to fresh protected data or allowing a bypass

#### Scenario: Keep existing management destinations
- **WHEN** the Edit variants table shows saved and pending rows
- **THEN** neither row type offers **Configure**, and saved rows retain the existing authorized deletion behavior as a separate action
- **AND** Inventory still opens its existing variant detail, where authorized users can edit optional SKU and barcode under existing code and permission rules

#### Scenario: Separate option and value changes do not submit variants
- **WHEN** an editor separately saves an option or appends or removes a saved value through an existing eligible action
- **THEN** the action retains its existing save behavior and removal protections and does not submit product fields or staged variants
- **AND** refreshing the affected Edit data preserves the draft, marking any now-stale selection instead of clearing it or assigning a new value

#### Scenario: Read the existing guidance when options need confirmation
- **WHEN** Product Edit would show **Confirm options to manage variants**
- **THEN** that same copy is available from an accessibly named `?` next to **Variants** by keyboard focus or activation, pointer hover, and touch activation, rather than as inline copy
- **AND** button eligibility is unchanged, and all other warnings and critical errors remain visible

#### Scenario: Recognize why a saved option value cannot be removed
- **WHEN** the options editor indicates that a saved value is referenced by a saved variant, including an archived one
- **THEN** it shows a non-actionable lock with an accessible **In use** name and one visible legend for the options editor, with no hover required to understand the lock
- **AND** **Last value** remains a distinct explanation, and removal eligibility, permissions, confirmation and navigation are unchanged

#### Scenario: Save commits a complete combination before whole-option removal
- **WHEN** final Save commits Rojo/S before a concurrent authorized request to remove its Color option can decide whether it is used
- **THEN** the removal is refused with an option-in-use error through the existing Edit response flow, not silent success
- **AND** the Color option and all its values, the committed product changes, and both associations of Rojo/S remain intact

#### Scenario: Unused whole-option removal commits before a stale Save
- **WHEN** an authorized removal of unused Color commits before a concurrent final Save with Rojo/S and a new description can validate against committed data
- **THEN** the removal succeeds and the stale Save creates no variants or associations and leaves the old description and other submitted product fields unchanged
- **AND** Edit identifies the stale selection and retains the complete draft for correction without substituting S for Rojo/S

#### Scenario: An existing variant protects its whole option
- **WHEN** an authorized user requests removal of an owned option with any value referenced by an active or archived variant, even with no stock or operations
- **THEN** the action returns an option-in-use error and preserves the option, its values, the variants and their associations

#### Scenario: An authorized user removes an unused whole option
- **WHEN** a user with the existing removal authority requests deletion of an owned option with no variant references
- **THEN** only that option and its values are removed and the action returns to the owning product's Edit page as before
- **AND** no variant, association or other product data is changed

#### Scenario: Whole-option removal is outside authority or ownership
- **WHEN** an authenticated user lacks `product.delete` or existing applicable scope, or a user with the grant requests removal of an option owned by a different product
- **THEN** the server rejects the action without disclosing out-of-scope details
- **AND** neither the requested product nor any other product's options, values, variants or associations change
