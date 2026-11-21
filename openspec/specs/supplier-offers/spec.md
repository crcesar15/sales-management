# Supplier and Offer Specification

## Purpose

Define the owner-approved baseline for supplier identity, lifecycle, commercial
offers, price freshness, replacement references, and their bounded purchasing
and inventory interfaces in the existing product.

## Approval and scope

The owner approved the consolidated English draft, subsequent identity and
authorization clarifications, and initial outcome classifications/priorities,
then explicitly authorized publication on 2026-11-21. This is intended behavior,
not a statement that the current implementation conforms.

This baseline reuses [product-catalog/spec.md](../product-catalog/spec.md).
The supplier interview deliberately changes the earlier catalog-update checkbox
default from unchecked to checked. It resolves reference selection as manual,
including initial selection, rather than approval-driven supplier switching.
Complete purchase, receipt, inventory, sales, and accounting workflows remain
outside scope. Evidence, gaps, verification limits, and remaining decisions are
recorded in [discovery.md](discovery.md).

## Requirements

### Requirement: Unique normalized supplier names

The system SHALL prevent duplicate supplier names, comparing names without
letter-case differences, accents, leading/trailing spaces, or repeated internal
spaces, while retaining the chosen display spelling. Inactive and archived
suppliers SHALL continue to reserve their names.

#### Scenario: An archived supplier reserves its equivalent name
- **WHEN** an archived supplier is named "Distribuidora Álvarez"
- **THEN** registering " DISTRIBUIDORA  ALVAREZ " as a different supplier is rejected
- **AND** archiving the original does not release its name

### Requirement: Optional unique supplier email

The system SHALL allow supplier email to be omitted. A supplied supplier email
SHALL remain unique across supplier records, including inactive and archived
suppliers.

#### Scenario: Distinct suppliers share a representative
- **WHEN** two distinct suppliers supply the same email address
- **THEN** the second supplier cannot save that duplicate address
- **AND** omitting the optional email remains possible

### Requirement: Auditable supplier-name corrections

The system SHALL allow supplier-name corrections subject to normalized
uniqueness. Historical queries SHALL display the corrected current name while
an audit trail retains the name changes.

#### Scenario: Correcting a supplier after purchasing
- **WHEN** an authorized user corrects a supplier name after purchases exist
- **THEN** historical queries display the corrected name
- **AND** the name change remains auditable
- **AND** the correction does not replace the supplier identity

### Requirement: Temporary and permanent supplier retirement

The system SHALL use inactive supplier state for temporary suspension of supply
and archived state for permanent commercial retirement. Archived supplier
records SHALL remain available for audit. Inactive and archived suppliers SHALL
NOT be eligible for new purchase orders. Existing operations SHALL remain
completable under their original conditions and remaining applicable validations.

#### Scenario: A supplier stops delivering temporarily
- **WHEN** a supplier with an existing purchase becomes inactive
- **THEN** new purchase orders from that supplier are prohibited
- **AND** the existing purchase is not independently blocked from completion

#### Scenario: Permanently retiring a supplier
- **WHEN** a supplier is archived
- **THEN** it is no longer considered an available supplier
- **AND** its record and historical relationships remain for audit

### Requirement: Restricted permanent supplier deletion

The system SHALL permit permanent supplier deletion only when the supplier has
no offers and no referencing operations. A saved operation, including a draft
or cancelled operation, SHALL remain a historical dependency.

#### Scenario: Removing an unused erroneous registration
- **WHEN** deletion is requested for a supplier with no offers or operations
- **THEN** an authorized user may permanently delete it

#### Scenario: A cancelled order prevents supplier deletion
- **WHEN** a supplier is referenced by a saved purchase subsequently cancelled
- **THEN** permanent supplier deletion is rejected

### Requirement: Independent supplier offers by variant and purchase unit

The system SHALL associate each offer with its supplier, variant, and purchase
unit, using the variant's base unit where no additional purchase unit applies.
Catalog prices SHALL belong to those offers, not to unit definitions or sibling
variants. Unit conversions and historical protection SHALL follow the approved
product-catalog baseline.

#### Scenario: Different packaging from one supplier
- **WHEN** a supplier offers one variant in boxes of 12 and boxes of 24
- **THEN** each offer identifies its respective purchase unit and catalog price
- **AND** changing one offer's price does not update the other offer's price

### Requirement: Preserve used offer identity and existence

The system SHALL prevent deleting an offer or reassigning its supplier, variant,
or purchase unit after any referencing operation is saved, including drafts and
cancelled operations. A different combination SHALL require a new offer. Used
offers MAY be deactivated. Prices and commercial terms MAY be edited for future
operations without rewriting original operation conditions.

#### Scenario: A saved draft protects the offer
- **WHEN** a draft purchase references a supplier's Strawberry box-of-12 offer
- **THEN** deleting that offer or reassigning its supplier, variant, or unit is rejected
- **AND** the offer may instead be deactivated

#### Scenario: Editing terms after an earlier purchase
- **WHEN** an authorized user changes a used offer's price or commercial terms
- **THEN** future operations may use the new terms
- **AND** existing operations retain their original conditions

### Requirement: Purchase-unit minimum quantities and advisory delivery times

The system SHALL express an offer's configured minimum order quantity in that
offer's purchase unit, not in base pieces. Delivery lead time SHALL be advisory
and SHALL NOT independently prohibit a purchase with another agreed date.

#### Scenario: Minimum for boxes of twelve
- **WHEN** a box-of-12 offer has a minimum quantity of five
- **THEN** the configured minimum represents five boxes, equivalent to 60 base pieces

#### Scenario: An exceptional delivery date
- **WHEN** a supplier normally delivers in seven days but another date is agreed
- **THEN** the advisory seven-day value does not independently block the purchase

### Requirement: Mandatory supplier default payment condition

The system SHALL require a default payment condition when creating a supplier:
immediate payment, credit, or both. Helper text below the selector SHALL explain
"Select the most common payment condition for this supplier." User-facing text
SHALL use the application's translations.

#### Scenario: Supplier creation omits its default condition
- **WHEN** a new supplier has no selected default payment condition
- **THEN** saving is rejected with a validation error

### Requirement: Editable payment defaults only initialize new offers

The system SHALL initialize each new offer's payment condition from the supplier
default and allow an explicit override on that offer. Changing a supplier's
default SHALL NOT modify existing offers. Offers from one supplier MAY have
different payment conditions.

#### Scenario: Different products have different payment terms
- **WHEN** a supplier defaults to immediate payment and a new offer is created
- **THEN** that offer initially uses immediate payment
- **AND** an authorized user may explicitly select credit for that offer

#### Scenario: A default changes after offers exist
- **WHEN** the supplier default changes from immediate payment to credit
- **THEN** existing offers retain their conditions
- **AND** subsequently created offers initialize with credit

### Requirement: Explicit manual replacement-reference selection

The system SHALL require explicit manual selection of the offer used as a
variant's replacement reference. Creating the first offer, adding alternative
offers, or approving a purchase SHALL NOT automatically select or switch that
reference. Reference cost SHALL use the selected offer's catalog price normalized
to base units, independently of stock cost and exceptional purchase negotiations.

#### Scenario: Only one offer exists
- **WHEN** the first eligible offer is registered for a variant without a reference
- **THEN** no replacement reference is selected automatically

#### Scenario: Buying from another supplier
- **WHEN** supplier A is selected as reference and a purchase from B is approved
- **THEN** approval does not select B as the replacement-reference supplier

### Requirement: Selected catalog-price changes refresh cost but not selling prices

The system SHALL automatically refresh normalized replacement cost when the
selected valid offer's catalog price changes. It SHALL NOT automatically change
base or package selling prices.

#### Scenario: The selected supplier raises its catalog price
- **WHEN** selected supplier A changes its catalog price from 100 to 120
- **THEN** the replacement reference follows the new catalog price, normalized for its unit
- **AND** selling prices remain unchanged

### Requirement: Invalid references are cleared without automatic substitution

The system SHALL clear the current reference and its usable replacement cost
when its supplier becomes inactive or archived, its offer or purchase unit is
deactivated, or its price becomes outdated. It SHALL generate an inventory alert
for the missing reference and SHALL NOT automatically choose another offer,
even when only one eligible alternative remains. Clearing a current reference
SHALL NOT erase historical audit records or change selling prices.

#### Scenario: A single alternative supplier remains
- **WHEN** selected supplier A becomes inactive and B is the only remaining eligible offer
- **THEN** the current reference and usable replacement cost become empty
- **AND** inventory alerts identify the missing reference
- **AND** B is not selected automatically

#### Scenario: Only one packaging offer is withdrawn
- **WHEN** selected supplier A stops offering the referenced box of 12 but still offers a box of 24
- **THEN** the reference is cleared and an inventory alert is generated
- **AND** the box of 24 is not selected automatically

### Requirement: Independent sixty-day offer-price validity

The system SHALL mark each offer's price outdated after 60 days without a price
update or explicit price confirmation. Confirming an unchanged price SHALL renew
that offer's 60-day validity. Updating notes, another offer, or a sibling variant
SHALL NOT count as confirmation of this offer's price.

#### Scenario: A supplier confirms an unchanged price
- **WHEN** an authorized user explicitly confirms that an offer still costs 100
- **THEN** that offer's 60-day validity restarts without requiring a changed amount

#### Scenario: Updating one of ten offers
- **WHEN** one offer is confirmed and nine other offers are not
- **THEN** only the confirmed offer's validity restarts
- **AND** the others retain their independent price-confirmation dates

#### Scenario: The selected offer ages beyond validity
- **WHEN** the selected offer's price becomes outdated under the 60-day rule
- **THEN** its current reference is cleared and an inventory alert is generated
- **AND** its historical price information is retained

### Requirement: Outdated prices do not independently prohibit purchase initiation

The system SHALL allow initiating a purchase from an otherwise eligible
pre-existing offer with an outdated price, without requiring prior catalog
refresh. The existing prohibition on zero-priced offers SHALL remain applicable.
A selling price SHALL NOT be required for purchasing.

#### Scenario: Negotiating from an outdated offer
- **WHEN** an active supplier's otherwise eligible positively priced offer is outdated
- **THEN** a purchase may be initiated without first updating the supplier catalog
- **AND** the outdated offer is not automatically made a replacement reference

### Requirement: Optional default-checked catalog update on purchase approval

The system SHALL provide an explicit purchase-order option to update the supplier
catalog, checked by default and available to be unchecked. The authorized update
SHALL occur when approving the order, not merely saving a draft, receiving goods,
or paying. When the option is unchecked, negotiated order prices SHALL NOT update
the catalog or independently change replacement cost. Authorized catalog-price
updates SHALL renew the affected offers' price validity without selecting a new
replacement-reference supplier or rewriting previous orders.

#### Scenario: Opting out for a one-off negotiated price
- **WHEN** a catalog offer is 100, an order negotiates 95, and catalog updating is unchecked
- **THEN** approval leaves the catalog at 100
- **AND** the negotiated order retains 95

#### Scenario: Approving an authorized catalog update
- **WHEN** catalog updating remains checked and an authorized user approves the order
- **THEN** the affected supplier offer is updated from the approved purchase price
- **AND** its price validity is renewed
- **AND** selling prices remain unchanged
- **AND** no different replacement-reference supplier is automatically selected

### Requirement: Purchase approval requires both approval and catalog-edit grants

The system SHALL require both purchase-order approval permission and supplier
catalog-edit permission to approve an order, including when catalog updating is
unchecked.

#### Scenario: An approver lacks catalog-edit permission
- **WHEN** a user has purchase-order approval permission but lacks catalog-edit permission
- **THEN** approval is denied even if the catalog-update option is unchecked

### Requirement: Action-specific supplier and offer authorization

The system SHALL retain separate consultation, creation, editing, and deletion
permissions for suppliers and offers. Every operation SHALL require permissions
for the actions actually performed. Creation permission SHALL NOT authorize
updating an existing offer. Editing or synchronizing a list SHALL NOT authorize
deleting omitted offers without deletion permission. Authorization SHALL NOT
bypass historical protections, and unified product/variant permission SHALL NOT
grant supplier or offer management permissions.

#### Scenario: A create endpoint finds an existing offer
- **WHEN** a user with creation permission but without edit permission submits an existing offer combination
- **THEN** the operation cannot modify that existing offer

#### Scenario: An edited list omits an existing offer
- **WHEN** synchronizing an offer list would delete an omitted offer and the user lacks deletion permission
- **THEN** deletion is not authorized by editing permission alone
- **AND** having deletion permission still does not permit deleting a historically protected offer
