## ADDED Requirements

### Requirement: Stage complete variants until final Product Edit Save

Product Edit SHALL let an authorized editor stage several missing complete combinations in one local draft. This requirement supersedes the one-at-a-time immediate add, manual-add destination, and Edit table **Configure** behavior of **Edit product options and add one missing variant per action** only for the Product Edit workflow. It SHALL NOT change the separate option/value actions, Product Create, or the independent manual-add channel.

The picker SHALL use saved option values and accept exactly one value per current option for each combination. Identity SHALL depend on the exact set of saved value identifiers, not labels or display order. An existing combination, including an archived one, SHALL be identified as **Already exists** and SHALL NOT be selectable. The map and the inline manual fallback SHALL stage and unstage choices without a mutation, a variant modal, SKU/barcode fields, or a separate Add confirmation.

The final product **Save** SHALL commit valid submitted product fields and exactly the staged variants as one database operation. New variants SHALL have no SKU or barcode and use the existing manual-add defaults. The submission SHALL NOT generate other combinations or reassign, replace, or delete existing variants. The write SHALL require existing product edit authority and enforce product/option/value ownership, any applicable assigned-store or record scope, and existing product state, identity and conversion limits. No new grant or store rule is introduced.

#### Scenario: Select and review exact combinations
- **WHEN** an editor selects only missing Rojo/M and Azul/S in a map that offers other combinations
- **THEN** both appear in the Edit variants table as **Pending save** / **Por guardar**, distinct from saved rows
- **AND** each pending row has no persisted actions, and selecting either sends no mutation
- **AND** activating a selected cell again deselects only that combination without a mutation; leaving before Save does not persist the selection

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
