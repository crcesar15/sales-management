# Product Catalog Delta

## MODIFIED Requirements

### Requirement: Minimum product registration information

The system SHALL require a nonblank product name, an existing brand, at least one existing category, and an existing base unit before saving a new product. It SHALL reject applicable product edits that clear required information. It SHALL allow prices, supplier offers, identifiers, barcodes, and images to be completed later without treating the record as automatically eligible for every operation. These checks SHALL NOT override protected brand or base-unit rules.

#### Scenario: Missing mandatory catalog information
- **WHEN** registration omits the name, brand, all categories, or the base unit, or supplies a blank name
- **THEN** saving the product is rejected with the relevant field errors
- **AND** neither the product nor its variants are created

#### Scenario: Clearing a required field on edit
- **WHEN** an authorized user submits an edit that clears the name, brand, base unit, or last category of a complete product
- **THEN** the system rejects the edit with the relevant field error
- **AND** the saved product and its associations are unchanged

#### Scenario: Incomplete commercial configuration
- **WHEN** mandatory registration information is present but prices and supplier offers are not
- **THEN** the product may be saved
- **AND** purchasing and selling eligibility remain subject to their respective requirements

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

The system SHALL allow identifiers and barcodes to be omitted. Each supplied identifier SHALL be globally unique among variant identifiers, and each supplied barcode SHALL be globally unique among variant barcodes. Archived variants, including those of recoverably deleted products, SHALL continue to reserve their codes. The system SHALL enforce these rules across products and stores on code-bearing writes, including multi-variant submissions and edits, without disclosing the record holding a conflicting code. An edit SHALL exclude only the variant being edited from its own check.

#### Scenario: Reusing an archived variant's barcode
- **WHEN** a new or edited variant supplies a barcode held by an archived variant, including one on another product or outside the caller's assigned stores
- **THEN** the change is rejected with a barcode field error
- **AND** the reservation and saved records are unchanged

#### Scenario: Variants without codes
- **WHEN** multiple otherwise valid variants omit their identifiers and barcodes
- **THEN** omission alone does not prevent their registration or operation

#### Scenario: Codes belong to separate fields
- **WHEN** a variant submits an identifier already used as another variant's identifier
- **THEN** that identifier is rejected even if the other variant is archived
- **AND** using a value solely held in the other code field is not a duplicate

#### Scenario: Batch contains a code conflict
- **WHEN** selected variants submitted together repeat a supplied identifier or barcode in the same field, or one selected row conflicts with a saved variant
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
- **WHEN** concurrent valid writes assign the same supplied code to different variants in the same code field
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
