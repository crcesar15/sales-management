# Product Catalog Specification

## Purpose

Define the owner-approved business baseline for configuring products, variants,
units, pricing, images, availability, and catalog authorization in the existing
sales management product. This specification records intended behavior; it does
not assert that the current application implements or has passed checks for it.

## Approval and scope

The owner approved the consolidated English baseline in the discovery
conversation and subsequently authorized its publication. The baseline includes
the final decisions, not earlier alternatives superseded during the interview.
Repository code and historic phase documents are supporting evidence, not the
authority for these requirements.

The subsequent owner-approved [supplier and offer baseline](../supplier-offers/spec.md)
resolves manual reference selection and price freshness and revises the
purchase catalog-update checkbox default to checked. These are bounded
integration agreements, not approval of a complete purchasing workflow.

Purchase, stock, and POS requirements below are integration contracts discovered
through catalog configuration. They are not complete baselines for those
modules. See [discovery.md](discovery.md) for evidence, deviations, verification
status, unresolved questions, and deferred coverage.

The subsequent Products list and quick-view change preserves the existing Web
authorization checks. References to separate existing grants in those scenarios
describe the current implementation boundary; they do not replace the approved
unified product and variant authorization requirement below.

## Requirements

### Requirement: Products group independently managed variants

The system SHALL store shared name, description, brand, categories, base unit,
and images on the product. It SHALL represent a simple product with one default
variant. Each variant SHALL have independent stock, supplier offers, and
configuration. Different commercial presentations, such as syrup bottles of
60 ml and 100 ml, SHALL be represented as separate products; purchase and sale
units SHALL express quantities of the same variant rather than redefine it.

#### Scenario: Flavor variants have separate commercial records
- **WHEN** a product has Strawberry and Mint variants
- **THEN** each variant has its own stock and supplier offers
- **AND** matching prices or unit configurations do not make those records shared

#### Scenario: Registering a simple product
- **WHEN** a product is created without configurable options
- **THEN** the system creates its default variant for downstream references

### Requirement: Minimum product registration information

The system SHALL require a product name, brand, at least one category, and base
unit before saving a new product. It SHALL allow prices, supplier offers,
identifiers, barcodes, and images to be completed later without treating the
record as automatically eligible for every operation.

#### Scenario: Missing mandatory catalog information
- **WHEN** registration omits the brand, all categories, or the base unit
- **THEN** saving the product is rejected with the relevant validation errors

#### Scenario: Incomplete commercial configuration
- **WHEN** mandatory registration information is present but prices and supplier offers are not
- **THEN** the product may be saved
- **AND** purchasing and selling eligibility remain subject to their respective requirements

### Requirement: Unique normalized product identity

The system SHALL enforce uniqueness of the combination of product name and
brand, including recoverably deleted products. Name comparison SHALL ignore
letter case, accents, leading and trailing spaces, and repeated internal spaces,
while preserving the chosen display spelling. It SHALL allow the same name
under different brands.

#### Scenario: Equivalent names under one brand
- **WHEN** a product named "Jarabe pediátrico" exists for a brand
- **THEN** registering " JARABE  PEDIATRICO " under that brand is rejected as a duplicate
- **AND** recoverably deleting the original does not free its identity

#### Scenario: The same medicine under different brands
- **WHEN** "Ibuprofeno 800mg" exists under one brand
- **THEN** that name may also be registered under a different brand

### Requirement: Optional globally unique variant codes

The system SHALL allow identifiers and barcodes to be omitted. Each supplied
identifier SHALL be globally unique among variant identifiers, and each supplied
barcode SHALL be globally unique among variant barcodes. Archived variants SHALL
continue to reserve their codes.

#### Scenario: Reusing an archived variant's barcode
- **WHEN** a new or edited variant supplies a barcode held by an archived variant
- **THEN** the change is rejected

#### Scenario: Variants without codes
- **WHEN** multiple otherwise valid variants omit their identifiers and barcodes
- **THEN** omission alone does not prevent their registration or operation

### Requirement: Saved operations establish historical protection

The system SHALL treat any saved referencing operation, including a draft or
cancelled operation, as a dependency for catalog identity and conversion
protection. Cancelling an operation SHALL NOT remove that protection.

#### Scenario: A cancelled purchase still references a unit
- **WHEN** a purchase operation referencing a unit is saved and subsequently cancelled
- **THEN** the unit remains protected against conversion changes and deletion

### Requirement: Correctable product labels and protected brand

The system SHALL allow product name corrections after operations exist and SHALL
display the corrected name in historical views, subject to name-and-brand
uniqueness. It SHALL prevent changing the brand after any variant has a saved
referencing operation. Before such operations exist, it SHALL allow brand
correction even when variants, additional units, or supplier offers are configured.

#### Scenario: Correcting a product before its first operation
- **WHEN** a product has supplier offers and units but no referencing operations
- **THEN** its brand may be corrected

#### Scenario: Correcting a name after a sale
- **WHEN** an authorized user corrects the name of a product with historical sales
- **THEN** historical views display the corrected name
- **AND** changing that product's brand remains prohibited

### Requirement: Protected and manually correctable base unit

The system SHALL use one product-level base unit shared by all variants.
Quantities and conversion factors SHALL use whole pieces; conversion factors
SHALL be positive integers. The system SHALL prevent a base-unit change after
any variant has a saved referencing operation. Without such operations, it SHALL
allow corrections despite configured units or supplier offers. If additional
units exist, it SHALL warn the user to review conversions and SHALL leave their
factors unchanged for manual correction.

#### Scenario: One variant protects the product base unit
- **WHEN** the Day variant has a saved operation and the Night variant does not
- **THEN** the product base unit cannot be changed for either variant

#### Scenario: Correcting the base before operations
- **WHEN** a product with additional units but no operations changes from Tablet to Blister
- **THEN** the change is allowed with a conversion-review warning
- **AND** no existing conversion factor is automatically recalculated

### Requirement: Selected complete variant combinations

The system SHALL allow only the commercially needed combinations to be created.
Each configured variant SHALL select exactly one value from every defined
option, and duplicate combinations within a product SHALL be prohibited.
Adding a value to an existing option SHALL NOT automatically create variants.

#### Scenario: Only two of four combinations are sold
- **WHEN** two options have two values each but only two combinations are selected
- **THEN** those two variants may be registered without creating the other combinations

#### Scenario: Adding a flavor value
- **WHEN** Lemon is added to an existing Flavor option
- **THEN** Lemon becomes an available option value without automatically creating a variant

### Requirement: Stable option structure and variant identity

The system SHALL prohibit adding new option dimensions once configured variants
exist. It SHALL prevent converting a simple product to a configurable product
when it has saved operations, additional purchase or sale units, or supplier
offers. A variant with referencing operations SHALL NOT be reassigned to a
different option-value combination.

#### Scenario: Additional configuration prevents conversion
- **WHEN** a simple product has no operations but has a purchase unit or supplier offer
- **THEN** conversion to a configurable product is rejected

#### Scenario: A sold flavor cannot be repurposed
- **WHEN** a Strawberry variant has a saved operation
- **THEN** reassigning it to Mint is rejected

### Requirement: Preserve used option records while allowing label corrections

The system SHALL prevent deleting an option value used by any variant and
prevent deleting an option when any variant uses any of its values. Unused
values MAY be deleted. The system SHALL allow text corrections without replacing
record identities or variant relationships, and historical views SHALL display
the corrected labels. These corrections SHALL NOT be implemented as combination
reassignment; distinguishing a genuine correction from a semantic change remains
an explicitly unresolved control question.

#### Scenario: Correcting a spelling error
- **WHEN** the text of a referenced value is corrected from "Freza" to "Fresa"
- **THEN** the same value and variant relationships are retained
- **AND** historical views show "Fresa"

#### Scenario: Deleting an option used by an archived variant
- **WHEN** an option or value is referenced by an existing variant, including an archived one
- **THEN** deleting the referenced value or its enclosing option is prohibited

### Requirement: Variant-only operational availability

The system SHALL use variant state as the sole operational state authority:
active permits new purchases and sales subject to eligibility requirements;
inactive prohibits new sales but permits purchases; archived prohibits both.
Archiving SHALL be reversible and SHALL preserve configuration and history.
There SHALL NOT be a separate product operational state overriding variants.

#### Scenario: Temporarily pausing a flavor
- **WHEN** a variant becomes inactive
- **THEN** it is excluded from new sales
- **AND** valid new purchases remain possible

#### Scenario: Restoring an archived variant to operation
- **WHEN** an authorized user changes an archived variant to active or inactive
- **THEN** its history and configuration remain intact
- **AND** eligibility follows the selected variant state and other requirements

### Requirement: Reviewable atomic variant-state editing

The system SHALL provide a variant table in product configuration with one
radio-button state group per variant and an explicit save button. Selecting a
radio SHALL NOT persist immediately. The table SHALL replace collective state
actions. Saving SHALL be atomic: any failure SHALL persist none of the changes,
explain the failure, and retain the user's selections for correction.

#### Scenario: A coordinated state edit fails
- **WHEN** several variant states are submitted and one change cannot be saved
- **THEN** none of the submitted states are persisted
- **AND** the failure is explained while the selections remain available for correction

### Requirement: Existing operations survive catalog retirement

The system SHALL permit existing purchases and sales to be completed after
their product or variant is archived or recoverably deleted, or their supplier
or purchase unit is deactivated, under the original operation conditions and
remaining applicable validations. Such retirement SHALL prevent new operations
according to the affected entity's eligibility rules, not erase existing ones.
Deactivating a supplier SHALL prevent new purchase orders from that supplier.

#### Scenario: A purchase unit is deactivated before receipt
- **WHEN** a purchase already references a unit that is subsequently deactivated
- **THEN** the existing purchase may be completed under its original conditions
- **AND** that unit cannot be selected for new purchases

### Requirement: Independent variant units and prices

The system SHALL associate additional purchase and sale units with individual
variants. Sale units SHALL have independent selling prices; changing a base
selling price SHALL NOT automatically recalculate package prices. Purchase-unit
prices SHALL belong to supplier offers, not to the unit definition.

#### Scenario: Changing the base price
- **WHEN** the base price changes from 10 to 11 and a twelve-piece package is priced at 100
- **THEN** the package price remains 100 until explicitly edited

### Requirement: Preserve previously used conversions

The system SHALL prevent changing the conversion factor or deleting a unit
referenced by any saved operation. It SHALL allow deactivation and future
selling-price changes without rewriting previous operation data. New commercial
presentations SHALL use new unit records. Unit protection SHALL be evaluated
independently rather than inherited from sibling variants.

#### Scenario: A new package size replaces a used one
- **WHEN** a previously used twelve-piece package is replaced commercially by a twenty-four-piece package
- **THEN** the old unit is preserved and a new unit is created

#### Scenario: A sibling unit has no operation history
- **WHEN** Day's Box unit has operations and Night's Box unit has none
- **THEN** Day's conversion is protected
- **AND** Night's conversion may still be corrected

### Requirement: Explicit and atomic configuration replication

The system SHALL replicate prices or units only when the user explicitly
enables the applicable "apply to all variants" option. Replication SHALL NOT
establish permanent synchronization or bypass historical protections. If
replication would change a protected conversion, the system SHALL reject the
entire save, identify the protected unit, and avoid partial modification.

#### Scenario: A replication target is protected
- **WHEN** an unused source unit's new conversion is submitted for replication to a used sibling unit
- **THEN** the entire save is rejected with the protected target identified
- **AND** neither the source nor other targets are partially updated

### Requirement: Pre-existing and positively priced supplier offers

The system SHALL require a pre-existing supplier offer identifying the variant,
purchase unit, and reference price before creating a purchase. It SHALL prevent
new purchases from a zero-priced offer. Purchase eligibility SHALL NOT depend
on a configured selling price.

#### Scenario: Buying before setting a selling price
- **WHEN** a variant has an eligible positively priced supplier offer but no positive selling price
- **THEN** purchasing is allowed while zero-priced sale units remain unavailable for sale

### Requirement: Explicit supplier-catalog updates from negotiated purchases

The system SHALL allow a negotiated purchase-order price different from the
catalog price. Updating the catalog from the order SHALL require an explicit
checkbox, checked by default and available to be unchecked, and SHALL occur on
purchase-order approval. Approval SHALL require both purchase-order approval and
catalog-edit permission, even when updating is unchecked. When unchecked, the
negotiated price SHALL NOT update the catalog. Catalog updates SHALL NOT rewrite
previous orders. The checked default deliberately replaces the earlier unchecked
default approved during initial catalog discovery.

#### Scenario: A one-off purchase discount
- **WHEN** a catalog offer is 100, an order negotiates 95, and catalog updating is unchecked
- **THEN** the order may use 95 while the catalog remains at 100

#### Scenario: Default catalog update at approval
- **WHEN** the catalog-update checkbox remains checked and an authorized user approves the order
- **THEN** the affected supplier catalog is updated at approval
- **AND** approval requires both approval and catalog-edit permissions
- **AND** no new reference supplier or selling price is selected automatically

### Requirement: Catalog-based replacement reference and manual selling prices

The system SHALL distinguish replacement cost from current stock cost. The
replacement reference SHALL use the selected supplier catalog offer normalized
to the base unit, not a negotiated order price unless that catalog is explicitly
updated. Margin SHALL be optional. Percentage suggestions SHALL use
`price = replacement cost / (1 - margin)` with margin represented as a fraction.
Final selling prices SHALL be entered or accepted explicitly; changing costs
SHALL NOT automatically publish new selling prices.

#### Scenario: Thirty-percent target
- **WHEN** a valid replacement reference and a 30 percent margin are selected
- **THEN** the suggestion is based on dividing replacement cost by 0.70
- **AND** accepting a suggestion still requires explicitly saving the selling price

#### Scenario: No reference or target is configured
- **WHEN** replacement cost or margin is missing
- **THEN** the selling price can still be entered manually
- **AND** the unavailable suggestion does not itself prohibit selling

### Requirement: Unit-specific selling eligibility

The system SHALL prohibit selling a unit whose selling price is zero. A
positively priced sale package SHALL remain eligible independently of a
zero-priced base unit, subject to the variant state and other checks. A missing
or outdated replacement reference SHALL NOT independently block a sale.

#### Scenario: Selling only a positively priced package
- **WHEN** the base unit price is zero and an otherwise eligible twelve-piece package has a positive price
- **THEN** the package may be sold while the base unit cannot be sold

### Requirement: Explicit below-cost POS exceptions

The POS SHALL evaluate effective selling prices after discounts against
replacement cost, show alerts on affected lines, and warn before confirming
payment. It SHALL permit a below-replacement-cost sale only with one mandatory
comment for the whole sale, justifying all affected lines. Any user authorized
to sell SHALL be able to provide this exception without an additional permission.
This exception SHALL NOT permit zero-priced units or expired stock. Detailed
non-POS handling and order-discount allocation remain deferred.

#### Scenario: A discount takes the effective price below cost
- **WHEN** replacement cost is 100, selling price is 120, and a discount leaves an effective price of 90
- **THEN** the POS displays a line alert and pre-payment warning
- **AND** completion requires one sale-level justification comment

#### Scenario: A pending sale becomes underpriced
- **WHEN** replacement cost increases before a pending sale is completed and makes it underpriced
- **THEN** completion follows the warning and mandatory-comment exception
- **AND** the superseded absolute below-cost prohibition is not applied

### Requirement: Optional product-owned images with cardinality-based inheritance

The system SHALL allow products to operate without images and SHALL store images
on the product. With exactly one variant, that variant SHALL inherit product
images. With two or more variants, including archived variants in the count,
images SHALL be assigned manually. A variant without assigned images in a
multi-variant product SHALL show a no-image placeholder rather than inherit all
product images. Product-image deletion SHALL remove its variant associations
without deleting products, variants, or operations.

#### Scenario: One active and one archived flavor
- **WHEN** a product has an active Strawberry variant and an archived Mint variant
- **THEN** it still follows manual multi-variant image assignment
- **AND** Strawberry without assigned images displays a no-image placeholder

### Requirement: Optional per-variant minimum evaluated per stocked store

The system SHALL allow a minimum stock threshold to be omitted. When configured,
one variant-level threshold SHALL be evaluated separately in each store that
has previously received that variant's stock, including subsequent depletion
to zero. It SHALL use saleable quantities, excluding expired or closed lots,
and alert only below the threshold, not at equality. Stores that never stocked
the variant SHALL NOT generate this threshold alert. Alerts SHALL NOT block
buying or selling. Out-of-stock alerts are a separate condition.

#### Scenario: Global stock does not mask a local shortage
- **WHEN** a threshold is 10, store A has 3 saleable pieces, and store B has 20
- **THEN** store A generates a minimum-stock alert while store B does not
- **AND** exactly 10 saleable pieces does not generate that threshold alert

### Requirement: Required expiration dates for new stock

The system SHALL require an expiration date on new stock entries for variants
configured to require expiration, including purchase receipts, opening
inventory, and positive stock adjustments. Dates SHALL belong to individual
lots rather than to one variant-wide date.

#### Scenario: Multiple lots have different dates
- **WHEN** stock for a date-controlled variant is registered across several lots
- **THEN** every lot requires its own expiration date
- **AND** those dates need not be equal

### Requirement: Safe changes to expiration policy

The system SHALL reject enabling required expiration while any lot with
remaining stock lacks a date. Depleted historical lots SHALL NOT prevent
activation. Disabling the policy SHALL preserve existing dates and existing
expired-lot restrictions, while removing the date requirement for future stock
entries.

#### Scenario: Existing stock has incomplete expiration information
- **WHEN** required expiration is enabled while a lot with remaining stock has no date
- **THEN** the policy change is rejected until that date is completed

### Requirement: Expiration-day sales boundary

The system SHALL allow a lot to be sold during its expiration date, subject to
other eligibility checks, and SHALL prohibit its sale from the following day.
Neither disabling required expiration nor supplying a below-cost comment SHALL
bypass this expired-stock restriction.

#### Scenario: A lot passes its expiration date
- **WHEN** the date advances from the lot's expiration date to the following day
- **THEN** the lot becomes unavailable for sale even if a seller supplies a below-cost comment

### Requirement: Protected variant deletion and recoverable product deletion

The system SHALL allow physical variant deletion only when it has no operations,
stock, or supplier offers. Otherwise it SHALL preserve the variant and use
archiving as the alternative to deletion. Product deletion SHALL remain
recoverable; if variants exist, all SHALL be archived first. It SHALL NOT
physically delete variants or historical operations. Product identity SHALL
remain reserved after recoverable deletion.

#### Scenario: An archived variant has a cancelled operation
- **WHEN** deletion is requested for an archived variant referenced by a cancelled operation
- **THEN** physical deletion is rejected

#### Scenario: Deleting a retired product
- **WHEN** a product's remaining variants are all archived
- **THEN** recoverable product deletion is allowed without physically deleting its variants or history

### Requirement: Restoration preserves variant availability

The system SHALL retain variant states when a product is restored and SHALL
require explicit state editing for reactivation.

#### Scenario: Restoring a product with archived variants
- **WHEN** a recoverably deleted product is restored
- **THEN** its variants remain archived until explicitly changed

### Requirement: Unified product and variant authorization

The system SHALL use one permission for all product and variant actions,
including consultation, creation, configuration, deletion, applicable
restoration, and viewing their costs, including stock cost. This grant SHALL
cover related options, values, images, prices, units, states, and inventory
policies without bypassing business protections. It SHALL NOT automatically
grant stock movements, supplier-offer editing, or profitability-report access.
The technical permission identifier remains an implementation-design decision.

#### Scenario: A unified catalog user configures a variant
- **WHEN** a user with the unified permission opens variant configuration
- **THEN** the user can configure its catalog fields and consult its stock cost without an additional inventory-edit or profitability-report grant
- **AND** a historically protected conversion remains unchangeable

### Requirement: Reference catalogs retain independent permissions

The system SHALL require each reference catalog's own permission to create a
brand, category, or base measurement unit, including through inline product
dialogs. Catalog updates from a negotiated purchase SHALL retain their separate
supplier-catalog authorization.

#### Scenario: An inline brand action is unauthorized
- **WHEN** a user has unified product permission but lacks brand-create permission
- **THEN** creating a brand from the product form is prohibited
- **AND** product permission does not implicitly grant brand creation

### Requirement: Products are scannable and actionable at the available width

The Products index SHALL present the same authorized, paginated results in one flat surface as a wide comparison table or as separated stacked rows when columns do not fit. Both presentations SHALL show a thumbnail or small fallback, product name, brand, status as text, existing stock, and the formatted selling price or range when present. Products that supply no aggregate price SHALL display a neutral absence indicator rather than a fabricated zero price. Essential facts and available actions SHALL fit without clipping or horizontal scrolling. Variant inspection SHALL be available only through the quick view from this list; the index SHALL NOT expose row expansion or a variant accordion at any width.

#### Scenario: Comparing products at desktop width
- **WHEN** an authorized catalog user opens the list at normal desktop width
- **THEN** brand, price, stock, the base unit column, and the accessibly named View product icon are visible without clipping or horizontal scrolling
- **AND** available actions follow the desktop action count rule in `DESIGN.md`
- **AND** direct actions use named icons with tooltips
- **AND** the product's variants cannot be expanded inline

#### Scenario: Finding a product at compact width
- **WHEN** an authorized catalog user opens the list at a narrow working width
- **THEN** each product appears as a separated row within the same results surface, not as a standalone card
- **AND** the View product icon remains visible at the top right beside the product identity with a touch target of at least 44 by 44 CSS pixels
- **AND** the ellipsis beside View has a tooltip and independent accessible name and appears only for authorized secondary actions; the bottom sheet identifies the product and keeps visible action labels

### Requirement: Product base measurement unit is visible without changing catalog rules

The existing authorized Products Web index payload SHALL include a product-level `measurement_unit` per result as `{id, name}` or `null` when the relation is absent. The wide table SHALL display the name in a base unit column, and the compact list and the read-only quick view SHALL display the same name as a labeled product fact. All three surfaces SHALL use `—` when the base unit is absent. The list and quick view SHALL NOT substitute a purchase or sales unit, perform another lookup to obtain the value, or change quantities, packaging, or base-unit rules.

#### Scenario: Product has a base unit different from its package unit
- **WHEN** an authorized user lists and opens a product whose base unit is `kg` and that also has an additional package unit
- **THEN** the Web list response includes the ID and name of the product's base unit
- **AND** the desktop column, compact row, and quick view all show `kg`, not the package unit

#### Scenario: Base unit is unavailable
- **WHEN** an authorized user lists and opens a product with no base unit relation
- **THEN** the Web list response includes `measurement_unit: null`
- **AND** the desktop column, compact row, and quick view all show `—`

### Requirement: Product list and quick-view actions respect existing access and state

The list and quick view SHALL require the existing catalog view access. The interface SHALL offer Create, Edit, Delete, and Restore only with the permission required by the corresponding Web action and applicable record state. The list header Create control SHALL keep its existing destination and use the single-entity Create label from `DESIGN.md`, with the corresponding full accessible name `Agregar producto` or `Add Product`. Each icon-only Products row button SHALL have a localized tooltip and a localized accessible name that identifies the action without relying on the tooltip. Compact menu entries SHALL retain visible action labels. In the quick view, Edit SHALL only navigate to the existing edit flow for a non-deleted eligible product with edit permission. UI visibility SHALL NOT replace existing server authorization, deletion/restoration protections, or the existing confirmations. The list and preview SHALL NOT change existing assigned-store access or stock scope, add per-store data, or confer inventory permissions.

#### Scenario: User cannot view the catalog
- **WHEN** a user without the required catalog view permission requests the Products index
- **THEN** the existing Web authorization denies the request and no list or preview payload is delivered

#### Scenario: Viewer has consultation rights only
- **WHEN** a user with view access but no create, edit, delete, or restore permissions inspects a result
- **THEN** View product is available but those other actions are not offered
- **AND** no empty secondary-actions menu is rendered

#### Scenario: Authorized user finds the localized Create action
- **WHEN** a user with catalog view and Create permission opens the Products list in Spanish or English
- **THEN** the header shows `+ Agregar` or `+ Add`, with accessible name `Agregar producto` or `Add Product` respectively
- **AND** activation opens the existing Create flow

#### Scenario: Live and recoverably deleted records offer different actions
- **WHEN** a user inspects live and recoverably deleted records
- **THEN** Edit and Delete are offered only for eligible live records with `product.edit` and `product.delete` respectively, and Restore only for eligible deleted records with `product.restore`
- **AND** edit permission alone does not make Restore available
- **AND** choosing Delete or Restore still requires its existing confirmation and server checks

#### Scenario: Identifying and canceling a desktop state change
- **WHEN** an authorized user hovers over the Delete icon on an eligible live product or the Restore icon on an eligible deleted product
- **THEN** a localized tooltip identifies the action, and the button has a localized accessible name independently of the tooltip
- **AND** activating the button opens the existing confirmation; canceling leaves the product unchanged

### Requirement: Product quick view is a bounded read-only inspection

The existing quick view SHALL expose the full product name as a readable accessible dialog title, text status, brand, base measurement unit as a labeled product fact, price, stock, categories, description, creation/deletion dates where applicable, and actual product images where present. It SHALL provide explicit Close, keyboard and touch operation, and focus restoration to the opener when it still exists. It SHALL fit narrow widths without horizontal overflow or a large missing-image placeholder. It SHALL NOT add mutation, identifier management, or a new detail route.

#### Scenario: Inspecting multiple or one configured variant
- **WHEN** a user opens a product with multiple variants or with a sole variant distinguishable as configured in the existing data
- **THEN** the preview shows those variants with their existing option context, status, price, stock, and identifier when present
- **AND** a missing identifier is not replaced with an invented code

#### Scenario: Inspecting a simple product
- **WHEN** a simple product has only its internal default variant and no configured option choices
- **THEN** the preview shows the product summary without presenting that record as a configured variant
- **AND** a long product name remains readable and available to assistive technology even without an image

#### Scenario: Closing an inspected product
- **WHEN** the user activates Close or presses Escape in the viewer
- **THEN** the read-only dialog closes without changes
- **AND** focus returns to the associated View product action if still present

### Requirement: Product queries stay consistent across presentations

The list SHALL keep applied query controls and pagination aligned with the server-returned results and URL. It SHALL keep existing product filter semantics and server-backed sort behavior, preserve applied filters and sort through page and size changes and history navigation, and SHALL NOT reset the query or page on resize. The list SHALL expose a named Filters control and applied structured-filter count, a labeled draft popover with Apply and Clear at wide widths or a compact bottom sheet with filters, sorting, direction, page size, Reset and Apply, and independently named text search with a 300 ms debounce. Pagination SHALL keep a readable results range, named page-size selector, and page navigation on compact layouts; page-size choices SHALL be 15, 25, 50, and 100, with 15 for an unqualified visit or unsupported size.

#### Scenario: Applying and clearing a status draft
- **WHEN** a user with an applied text search changes a status inside the filter controls
- **THEN** the choice stays in the open controls without querying or changing the applied count until Apply
- **AND** Clear or Reset restores the draft defaults without erasing the search, and Apply begins the resulting query at page one

#### Scenario: Paging, resizing, and returning to a query
- **WHEN** a user applies a search and sort, selects a page size, navigates to a later page, and crosses the responsive breakpoint
- **THEN** the compact or wide layout shows the same results, range, page, and applied query without a new visit for resizing
- **AND** returning through navigation history to a Products URL restores its query rather than retaining unrelated local drafts

#### Scenario: List loading, empty results, and failed requests
- **WHEN** a query is in flight, the unfiltered catalog is empty, an applied query matches nothing, or a request fails
- **THEN** the list distinguishes loading, initial empty, no matches, and failure
- **AND** initial empty offers Create only if authorized, no matches offers query adjustment, and a failure offers Retry for the failed query instead of presenting stale rows or a misleading empty result
