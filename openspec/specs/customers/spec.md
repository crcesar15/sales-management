# Customers Specification

## Purpose

Define the owner-approved baseline for customer registration, identity,
corrections, permissions, lifecycle and bounded Sales/POS and debt interfaces.
This is intended behavior, not verified implementation.

## Approval and scope

The owner approved the consolidated English content and then separately approved
three outcomes with classification, initial priority and preparation. The owner
subsequently explicitly authorized publication on 2026-11-22.

Publication does not authorize implementation, operational-data access, cleanup,
migrations, mutating tests, commit, push, issue closure or OpenSpec archive.
Whole-system discovery, cross-module review and separate execution authorization
remain required. See [discovery.md](discovery.md) for evidence and deferrals.

This baseline preserves the approved [catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md),
[purchase-order](../purchase-orders/spec.md),
[reception](../purchase-receptions/spec.md),
[inventory/lot](../inventory-lots/spec.md),
[Users/Roles](../users-roles/spec.md) and [Stores](../stores/spec.md) contracts.
Customers do not inherit operational store ownership from inventory or receptions.
Full Sales, Collections and Cash/Shift workflows remain outside scope.

## Requirements

### Requirement: One global customer registry

The system SHALL use one shared customer registry across all stores. Customers
SHALL NOT belong to an originating or owning store. Applicable customer
permissions SHALL govern access and administration independently of store assignment.

#### Scenario: One customer buys in two stores
- **WHEN** the same customer buys in stores A and B
- **THEN** both stores use the same global customer identity
- **AND** separate store-specific customer registrations are not required

### Requirement: Minimum registration and optional details

Identification number and name/business name SHALL suffice to register a customer,
for both individual and business buyers. Personal first/last names, email and
phone SHALL remain optional. Registration SHALL NOT require a separate
individual/company classification.

#### Scenario: Quick registration with only identity details
- **WHEN** an authorized creator supplies identification and name/business name without personal or contact details
- **THEN** registration is allowed, including through POS quick creation

### Requirement: Distinct identification representations

Identification SHALL retain meaningful differences in leading zeros and
separators: `001234`, `1234` and `12-34` SHALL be treated as distinct identifiers.
Further letter-case and whitespace comparison details remain deferred; no
broader normalization policy is implied.

#### Scenario: Similar-looking identification numbers
- **WHEN** separate registrations supply 001234, 1234 and 12-34
- **THEN** those three representations do not conflict solely through removal of leading zeros or separators

### Requirement: Unique and reserved identification

An identification number SHALL identify at most one customer and SHALL remain
reserved while that customer is inactive or archived. A conflicting creation or
correction SHALL be rejected rather than duplicate or overwrite another customer.

#### Scenario: An archived customer retains their identifier
- **WHEN** creation supplies an identifier already held by an archived customer
- **THEN** creating a replacement identity is rejected
- **AND** recovery of the existing customer remains subject to its applicable authority

#### Scenario: A correction conflicts with another customer
- **WHEN** an editor changes a customer's identification to one held by another customer
- **THEN** the conflicting correction is rejected without merging their operations

### Requirement: Repeated names and email addresses

Different customer identifiers MAY share personal names, name/business name and
email. Email SHALL remain optional and SHALL NOT be required to be unique.

#### Scenario: Two customers share contact details
- **WHEN** customers with different identifiers supply the same name/business name and email
- **THEN** those repeated fields do not independently prevent creation or editing

### Requirement: Actual-action customer permissions

Consultation, creation, editing and archiving SHALL retain separate permissions.
Editing SHALL authorize activation/inactivation and restoration. POS access or
authority to sell SHALL NOT independently grant customer creation or editing.
Customer business guards SHALL apply through administration, POS pages and
API-backed dialogs.

#### Scenario: A seller lacks customer-creation authority
- **WHEN** a seller without customer-create permission attempts quick customer creation
- **THEN** selling authority alone does not authorize that creation

#### Scenario: An editor restores an eligible customer
- **WHEN** an actor with customer-edit authority restores a customer
- **THEN** restoration follows the state-preservation rule without requiring a separate activation grant

### Requirement: Explicit correction rather than create-time overwrite

When an identifier already exists but supplied customer details differ,
correction SHALL require customer-edit authority. Creation SHALL NOT silently
modify the existing customer's identity.

#### Scenario: An existing identifier has a different business name
- **WHEN** a creator submits an existing identifier with a different name/business name
- **THEN** creation does not overwrite the existing customer
- **AND** correcting that record requires editing authority

### Requirement: Correctable identity reflected in historical sales

Authorized editors SHALL be able to correct personal names, name/business name
and identification even after sales or debt exist, subject to identification
uniqueness. Historical sales SHALL display the corrected customer data.
Corrections SHALL preserve the customer identity, sales relationships,
transaction amounts and debt; they SHALL NOT transfer operations to a different
customer.

#### Scenario: Correcting a CI or NIT after sales
- **WHEN** an authorized editor corrects a customer's mistyped identification without conflicting with another customer
- **THEN** historical sales display that customer's corrected identification
- **AND** the same customer retains their sales and debt without changing transaction amounts

#### Scenario: Correcting the business name
- **WHEN** an authorized editor corrects name/business name after a sale
- **THEN** historical sales display the corrected name without replacing the customer identity

### Requirement: Inactive and archived customers excluded from new sales

Inactive or archived customers SHALL NOT be selected for new sales. These
restrictions SHALL apply to direct requests as well as selectors, without
preventing authorized historical consultation.

#### Scenario: A stale selector still holds an inactive customer
- **WHEN** a new-sale request selects a customer who became inactive after the screen opened
- **THEN** the ineligible selection is rejected despite the previously displayed choice

### Requirement: Recoverable archive and no physical deletion

Customer removal SHALL use recoverable virtual deletion, never physical deletion,
including for unused registrations. Archiving SHALL preserve the customer,
reserved identification, sales and financial relationships.

#### Scenario: Removing an unused mistaken registration
- **WHEN** an authorized actor removes a customer with no operations
- **THEN** removal is recoverable rather than physical deletion

#### Scenario: Archiving a customer with sales history
- **WHEN** a customer with saved sales is archived
- **THEN** the customer and historical sales identification remain preserved

### Requirement: Retirement allowed with outstanding debt

A customer MAY be inactivated or archived while owing money. Neither action
SHALL erase debt, cancel sales or record a payment or settlement automatically.

#### Scenario: An archived customer still owes money
- **WHEN** an authorized actor archives a customer with an outstanding balance
- **THEN** the debt remains linked to that customer without automatic payment or cancellation

### Requirement: State-preserving restoration

Restoration SHALL preserve the active/inactive state held before archiving.
A previously inactive customer SHALL remain inactive until an authorized editor
explicitly activates them. A previously active customer SHALL retain that active
state.

#### Scenario: Recovering an inactive customer
- **WHEN** a customer was inactive before archive and is restored
- **THEN** the customer remains inactive until explicitly activated

#### Scenario: Recovering a previously active customer
- **WHEN** a customer was active before archive and is restored
- **THEN** the preserved active state is retained

### Requirement: Existing sales survive customer retirement

A previously saved sale MAY be completed after its customer is inactivated or
archived, without requiring customer activation or restoration. The sale SHALL
retain its customer relationship and remain subject to all other applicable
validations.

#### Scenario: A customer is archived after saving a pending sale
- **WHEN** an authorized actor completes that existing sale
- **THEN** customer retirement alone does not require restoring the customer first
- **AND** the sale retains its customer identity and remaining validations

### Requirement: Existing debt remains collectible

Authorized collections against existing debt SHALL remain possible while the
customer is inactive or archived, without first activating or restoring the
customer. Restoration itself SHALL NOT create payments or alter debt.

#### Scenario: Collecting after archive
- **WHEN** an authorized actor records a collection against an archived customer's existing debt
- **THEN** customer restoration is not a prerequisite
- **AND** archiving or restoration is not itself treated as a collection

### Requirement: Anonymous sales without anonymous debt

The system SHALL retain explicit walk-in sales without creating a generic
customer record. Such sales SHALL require full payment before handover and SHALL
NOT create anonymous debt. This requirement does not approve the complete
sales/payment workflow.

#### Scenario: An anonymous sale remains partly unpaid
- **WHEN** handover is requested for a walk-in sale without full payment
- **THEN** handover is rejected rather than recording anonymous debt or creating a generic customer
