# Product Catalog Delta

## MODIFIED Requirements

### Requirement: Minimum product registration information

The system SHALL require a nonblank product name, a live brand, at least one live category, and a live base unit before saving a new product or an ordinary applicable edit. Live means present and not soft-deleted. The system SHALL reject any retired category submitted for registration, even alongside a live one. For an edit, these requirements SHALL apply to the resulting product, including valid saved values for fields omitted by a partial edit; the historical activation warning SHALL NOT relax existing writer validation. The system SHALL report the affected fields and reject the entire edit if any required information would remain missing or invalid, even if the edit does not change those fields. It SHALL allow prices, supplier offers, identifiers, barcodes, and images to be completed later without treating the record as automatically eligible for every operation. These checks SHALL NOT override protected brand or base-unit rules or automatically fill missing values.

The supported activation path for CAT-01 identity constraints SHALL require rollout authorization and a read-only health check across the catalog, including recoverably deleted products and archived variant reservations. The check SHALL block activation for any product without a live brand, live base unit, or at least one live linked category, or for any existing name, key, or identity conflict blocker. It SHALL report mixed live and soft-deleted category links separately as a warning without changing them. This warning alone SHALL NOT block activation. The supported path SHALL require verified exclusion of competing writers continuously from before the check through migration and schema verification. Results SHALL distinguish warnings from blockers without disclosing operational records. A blocked or inconclusive preflight SHALL make no data or schema changes.

After a successful simple product Create save, the system SHALL keep the existing Inventory variant detail destination when the creator has `inventory.view`, independently of `inventory.edit`. If the creator lacks `inventory.view`, the system SHALL return to a fresh Create form with the same localized, accessible, one-time confirmation as the configurable Create fallback. For either fallback the confirmation SHALL state that the product was saved and variant configuration is not accessible, without a duplicate notice, a link to the denied destination, disclosure of protected details, or indication of a save error. Refreshing or revisiting the form SHALL NOT replay the confirmation or resubmit the save. Rejected saves and existing permissions and assigned-store scope SHALL remain unchanged.

#### Scenario: Missing mandatory catalog information
- **WHEN** registration omits the name, brand, all categories, or the base unit, or supplies a blank name
- **THEN** saving the product is rejected with the relevant field errors
- **AND** neither the product nor its variants are created

#### Scenario: Registration submits a retired reference
- **WHEN** an authorized creator submits a retired brand, retired base unit, or a retired category, even alongside a live category
- **THEN** the relevant field is rejected
- **AND** no product, variant, or association is created

#### Scenario: Historical product has mixed category links
- **WHEN** the supported preflight finds a product linked to both a live and a soft-deleted category and finds no other blocker
- **THEN** it reports a separate aggregate warning without changing either association
- **AND** the warning does not prevent otherwise authorized activation or change registration validation

#### Scenario: Historical product lacks a live required reference
- **WHEN** the supported preflight finds any product with a missing or retired brand or base unit, or no live linked category, including a product linked only to retired categories
- **THEN** it reports a blocker and stops activation before key reconciliation or index changes, even if other products only have warnings
- **AND** it does not repair, remove, or disclose any record or association

#### Scenario: Activation prerequisites or verification cannot be established
- **WHEN** the operator is not authorized, preflight cannot complete or produces an unknown result, or the writer fence cannot be verified for the checked target
- **THEN** the supported path does not start the activation migration
- **AND** if the fence is lost or schema verification fails after activation starts, the path does not report success or permit writers to resume until an authorized recovery verifies the target

#### Scenario: Ordinary writer attempts a write during activation
- **WHEN** an otherwise authorized catalog writer attempts a write during the fenced preflight, migration, or schema verification on the activation target
- **THEN** the database rejects that write and the attempted mutation does not persist
- **AND** only the scoped, separately authorized activation identity can perform the planned migration writes while the fence remains in force

#### Scenario: Clearing a required field on edit
- **WHEN** an authorized user submits an edit that clears the name, brand, base unit, or last category of a complete product
- **THEN** the system rejects the edit with the relevant field error
- **AND** the saved product and its associations are unchanged

#### Scenario: A description edit leaves an existing product incomplete
- **WHEN** an authorized user submits only a description correction for a product that has no category
- **THEN** the system rejects the edit with a category field error
- **AND** the saved description and associations are unchanged

#### Scenario: Completing the categories in the same edit
- **WHEN** an authorized user submits a valid category with the description correction for a product whose only missing information is a category
- **THEN** the system saves the category and description together if the edit is otherwise valid, whether or not the product has saved referencing operations
- **AND** existing historical references and brand and base-unit protections remain unchanged

#### Scenario: Partial edit of a complete product
- **WHEN** an authorized user submits an otherwise valid description-only correction for a product whose saved required information is valid and complete
- **THEN** the system saves the correction without requiring the omitted fields to be resubmitted

#### Scenario: Incomplete commercial configuration
- **WHEN** mandatory registration information is present but prices and supplier offers are not
- **THEN** the product may be saved
- **AND** purchasing and selling eligibility remain subject to their respective requirements

#### Scenario: Simple creator can open the existing detail
- **WHEN** an authorized creator with `inventory.view` but without `inventory.edit` saves a valid simple product in Create
- **THEN** the system saves the product with exactly one default variant and redirects to that variant's existing Inventory detail
- **AND** viewing the detail does not grant permission to edit it

#### Scenario: Simple creator cannot open the existing detail
- **WHEN** an authorized creator without `inventory.view` saves a valid simple product in Create
- **THEN** the product and its single default variant are saved once, and the creator reaches a fresh Create form with the same one-time accessible success confirmation as for a restricted configurable creator
- **AND** the confirmation does not link to the detail or show a save error, and does not repeat on refresh or revisit
- **AND** direct access to the detail remains subject to its existing authorization and scope

#### Scenario: Unauthorized catalog mutation
- **WHEN** a caller lacks the applicable permission or attempts a mutation on a target outside its authorized scope
- **THEN** the system rejects the request without evaluating or disclosing identity conflicts
- **AND** no product, variant, or association changes

### Requirement: Unique normalized product identity

The system SHALL enforce uniqueness of the combination of product name and brand on registration and applicable edits, including recoverably deleted products. Name comparison SHALL ignore letter case, accents, leading and trailing whitespace, and repeated internal whitespace, while preserving the chosen display spelling. It SHALL allow the same name under different brands. The system SHALL exclude only the product being edited from its own conflict check, and SHALL enforce uniqueness across stores without expanding the caller's access.

#### Scenario: Equivalent names under one brand
- **WHEN** a product named "Jarabe pediátrico" exists for a brand
- **THEN** registering " JARABE  PEDIATRICO " under that brand is rejected as a duplicate
- **AND** recoverably deleting the original does not free its identity

#### Scenario: The same medicine under different brands
- **WHEN** "Ibuprofeno 800mg" exists under one brand
- **THEN** that name may also be registered under a different brand

#### Scenario: Correcting a label without replacing historical identity
- **WHEN** an authorized user makes a valid name correction, including a spelling change that keeps the product's own comparison key, and no other product reserves the resulting name and brand
- **THEN** the corrected display name is saved on the same product and is shown in historical operation views
- **AND** saved operation references and brand and base-unit protections remain intact

#### Scenario: Edit collides with a reserved identity
- **WHEN** an authorized rename or otherwise permitted brand correction would take another product's name-and-brand combination
- **THEN** the conflict is reported on the product identity fields without disclosing the other record
- **AND** no part of the edit is saved

#### Scenario: Concurrent equivalent registrations
- **WHEN** concurrent valid requests try to save the same normalized name under the same brand
- **THEN** at most one request saves that identity
- **AND** a competing request that loses to the committed write receives a duplicate-identity error without a partial save

### Requirement: Optional globally unique variant codes

The system SHALL allow identifiers and barcodes to be omitted. Each supplied identifier SHALL be globally unique among variant identifiers, and each supplied barcode SHALL be globally unique among variant barcodes. For otherwise valid codes, comparison SHALL ignore only letter case; it SHALL NOT ignore differences in diacritics, spaces, leading zeros, or other differences beyond letter case. The system SHALL preserve the original stored and displayed code values rather than rewriting them for comparison. Archived variants, including those of recoverably deleted products, SHALL continue to reserve their codes. The system SHALL enforce these rules across products and stores on code-bearing writes, including multi-variant submissions and edits, without disclosing the record holding a conflicting code. An edit SHALL exclude only the variant being edited from its own check.

The product Create form SHALL NOT provide interactive SKU (identifier) or barcode fields or submit populated codes in simple or configurable mode. A product created through the form SHALL have its variant codes unset; general product images SHALL remain available. Existing HTTP callers SHALL still be able to submit explicit valid codes through the same supported contracts. Authorized actors SHALL still be able to configure codes later through existing operations, subject to the same validation, uniqueness, permissions and applicable assigned-store scope.

#### Scenario: Reusing an archived variant's barcode
- **WHEN** a new or edited variant supplies a barcode held by an archived variant, including one on another product or outside the caller's assigned stores
- **THEN** the change is rejected with a barcode field error
- **AND** the reservation and saved records are unchanged

#### Scenario: A case-only difference does not free an archived code
- **WHEN** an archived variant holds `ABC123` in a code field and a different variant submits `abc123` in that same field on creation or edit
- **THEN** the system rejects the change with an error on that field, whether it is the identifier or the barcode
- **AND** the archived variant's stored and displayed value remains `ABC123`

#### Scenario: Greek sigma pair is the same code within one field
- **WHEN** a variant holds `Σ123` and another variant submits `ς123` in the same code field, or the same values are submitted in reverse order
- **THEN** the system treats the pair as a duplicate, independently for identifiers and for barcodes, including when the reservation is archived
- **AND** the rejected write leaves the reserving variant's stored and displayed spelling unchanged

#### Scenario: Variants without codes
- **WHEN** multiple otherwise valid variants omit their identifiers and barcodes
- **THEN** omission alone does not prevent their registration or operation

#### Scenario: Simple Create defers codes but keeps product images
- **WHEN** an authorized creator registers an otherwise valid simple product with a general product image through Create
- **THEN** no SKU or barcode control is offered and no populated code is submitted
- **AND** the general image is saved on the product and the default variant is saved with both codes unset
- **AND** an actor with the applicable permissions and scope can later save valid codes through the existing variant configuration

#### Scenario: Existing code-bearing Create callers remain supported
- **WHEN** an authorized caller of the existing Create HTTP write submits otherwise valid unique explicit codes for a simple default variant or selected configurable variants
- **THEN** the codes are accepted and stored with the submitted spelling under the existing contract
- **AND** deferring code entry in the form does not bypass existing validation or uniqueness checks

#### Scenario: Codes belong to separate fields
- **WHEN** a variant submits an identifier already used as another variant's identifier
- **THEN** that identifier is rejected even if the other variant is archived
- **AND** using a value solely held in the other code field is not a duplicate, even if it matches ignoring letter case

#### Scenario: Differences other than letter case remain distinct
- **WHEN** two otherwise valid codes in the same field differ in diacritics, spaces, or leading zeros and would match only by ignoring that difference
- **THEN** that difference does not cause a duplicate-code rejection

#### Scenario: Batch contains a code conflict
- **WHEN** selected variants submitted together supply codes that match ignoring letter case in the same field, or one selected row has such a conflict with a saved variant
- **THEN** the system reports the affected variant row and code field
- **AND** the submission persists no product, variant, option, or association changes

#### Scenario: Generated variants omit codes
- **WHEN** otherwise eligible generation retains the existing default variant and creates additional variants without codes
- **THEN** the existing variant keeps its identity and code reservations
- **AND** the additional variants may be saved with no codes

#### Scenario: Editing a variant without changing its codes
- **WHEN** an authorized user edits a variant while retaining its own unique identifier and barcode
- **THEN** its existing codes do not cause a conflict

#### Scenario: Concurrent writes for one code
- **WHEN** concurrent valid writes assign codes that match ignoring letter case to different variants in the same code field
- **THEN** at most one write assigns that code
- **AND** a competing write that loses to the committed write receives a code field error without a partial save

### Requirement: Protected and manually correctable base unit

The system SHALL use one product-level base unit shared by all variants. Quantities and conversion factors SHALL use whole pieces; conversion factors SHALL be positive integers. The system SHALL prevent a base-unit change after any variant has a saved referencing operation. Without such operations, it SHALL allow corrections despite configured units or supplier offers. If additional conversion units exist, the product Edit interface SHALL show a warning recommending review of existing conversions before the user saves the changed base unit. The warning SHALL NOT block an otherwise authorized and valid save or require an additional confirmation. The system SHALL leave existing conversion factors unchanged for manual correction.

#### Scenario: One variant protects the product base unit
- **WHEN** the Day variant has a saved referencing operation and the Night variant does not
- **THEN** the product base unit cannot be changed for either variant

#### Scenario: Correcting the base before operations
- **WHEN** an authorized user selects Blíster instead of Tableta on the product Edit interface for a product with no saved referencing operations and an additional conversion unit with factor 12
- **THEN** the interface shows a conversion-review warning before the user selects Save
- **AND** the user can save the valid change without an additional confirmation
- **AND** after the save, the base unit is Blíster and the existing conversion factor remains 12

### Requirement: Selected complete variant combinations

The system SHALL allow only the commercially needed combinations to be created.
Each configured variant SHALL select exactly one value from every defined
option, and duplicate combinations within a product SHALL be prohibited.
Adding a value to an existing option SHALL NOT automatically create variants.

In configurable product Create, the system SHALL provide one visible editor for defining options and values and selecting eligible combinations. Eligible combinations SHALL reflect the current options and values before saving. The editor SHALL use a list for one option, two axes for two options and a layer for the third option when the map applies. The three-option map limit SHALL NOT restrict server-supported combinations; a sparse or manual selection within the same flow SHALL remain available when the map does not apply. An all-combinations shortcut, where offered, SHALL require an explicit action and make its scope clear. **Save product** SHALL persist only the selected complete combinations, without an intervening step to confirm options, open the map or add marked variants. The editor SHALL retain the draft through tab or layer changes and validation failure. It SHALL NOT silently drop choices made impossible by an option change; it SHALL identify the affected choices before removing them or let the user explicitly remove them.

Configurable product Create SHALL NOT offer per-variant identifier, barcode or image assignment controls, send populated variant codes, or request per-variant image associations. General product images SHALL remain available. Deferring variant details SHALL NOT require configuration permission to register, grant access to a protected destination, or change the rules for code-bearing and image operations.

After a successful configurable product Create save, the system SHALL keep the existing destination if the creator is authorized to open it: Product Edit for more than one saved variant, requiring `product.edit`, or Inventory variant detail for one saved variant, requiring `inventory.view`. Permission to update variant details (`inventory.edit`) SHALL NOT determine whether the creator follows either redirect. When the creator lacks permission for the applicable destination, the system SHALL return to a fresh Create form and show the one-time confirmation defined in **Minimum product registration information**. The fallback SHALL NOT alter rejection handling or existing destination and mutation authorization.

#### Scenario: Only two of four combinations are sold
- **WHEN** two options have two values each but only two combinations are selected
- **THEN** those two variants may be registered without creating the other combinations

#### Scenario: Adding a flavor value
- **WHEN** Lemon is added to an existing Flavor option
- **THEN** Lemon becomes an available option value without automatically creating a variant

#### Scenario: Select two of six in one Create flow
- **WHEN** an authorized creator defines Color Rojo/Gris and Talla S/M/L, selects Rojo/S and Gris/M in the editor and saves an otherwise valid product
- **THEN** exactly those two variants are created, with identifiers, barcodes and variant image associations unset
- **AND** any supplied general product images are saved as product images

#### Scenario: An option change invalidates a selection
- **WHEN** removing Gris would invalidate the selected Gris/M combination
- **THEN** the editor identifies what would be removed before removing it, or leaves the affected choice visible for explicit removal
- **AND** unaffected Rojo/S remains selected and a now-impossible combination cannot be saved

#### Scenario: Draft survives navigation and rejection
- **WHEN** a creator selects combinations on different layers, changes tabs or layers, and submits a product that is rejected
- **THEN** the options and selected combinations remain available for correction
- **AND** the editor identifies the relevant field or selection problem without creating the product or variants

#### Scenario: A creator can open the existing destination
- **WHEN** an authorized creator saves multiple variants with `product.edit`, or one configured variant with `inventory.view`
- **THEN** the creator reaches the existing Product Edit or Inventory variant detail destination, respectively, even without `inventory.edit`
- **AND** configuration actions remain subject to their own existing permissions, scope, and validation

#### Scenario: A creator cannot open the existing destination
- **WHEN** an authorized creator saves multiple variants without `product.edit`, or one configured variant without `inventory.view`
- **THEN** the product and exactly the selected variants are saved once with deferred details unset
- **AND** the creator gets a fresh Create form with one accessible success confirmation instead of an access-denied page
- **AND** direct access to the protected destination remains denied, while an actor with the applicable permissions can later configure valid codes and product-owned images as before
