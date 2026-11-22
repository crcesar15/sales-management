# Purchase Receptions Specification

## Purpose

Define the owner-approved baseline for receiving purchased goods, pending
quantity reservations, partial deliveries, lots, expiration, destination access,
completion, cancellation, and historical preservation in the existing product.
This is intended behavior, not a claim of implemented or successfully tested
behavior.

## Approval and scope

The owner approved the consolidated English baseline and the four bounded
outcomes with initial priorities/preparation, then separately authorized
publication on 2026-11-21. Publication does not authorize application changes,
operational-data access, migrations, mutating tests, commits, pushes, issue
closure, or OpenSpec archive. Implementation remains on hold pending whole-system
discovery, cross-module review, and later explicit execution authorization.

This baseline incorporates the approved [catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md), and
[purchase-order](../purchase-orders/spec.md) contracts. It does not define complete
stock adjustments, transfers, returns, cash, refunds, or accounting workflows.
See [discovery.md](discovery.md) for evidence, gaps, and verification limits.

## Requirements

### Requirement: Stable purchase and line binding

Each reception SHALL belong to one approved purchase and one destination store.
Its products SHALL reference lines of that purchase. Its linked purchase SHALL
NOT change after saving. Separate receptions of the same global purchase MAY
target different stores. Closed or cancelled purchases SHALL NOT receive further
deliveries.

#### Scenario: Receiving a different purchase's product
- **WHEN** a reception submits a line belonging to another purchase
- **THEN** saving is rejected without reserving quantities or changing stock

#### Scenario: Deliveries to two stores
- **WHEN** an approved global purchase has separate receptions for stores A and B
- **THEN** both may receive their respective unclaimed quantities
- **AND** neither reception changes the purchase's supplier or identity

#### Scenario: Delivery after definitive closure
- **WHEN** a purchase has been closed early or cancelled
- **THEN** no further reception against that purchase may be created or completed

### Requirement: Partial deliveries in whole base pieces

A reception SHALL allow only selected purchase lines and part of each included
line. Quantities SHALL use whole base pieces without requiring a whole number
of purchase packages. Original ordered quantities SHALL remain unchanged.
Each reception SHALL contain at least one positive received allocation.

#### Scenario: Loose pieces in a partial delivery
- **WHEN** ten boxes of twelve pieces were ordered and two boxes plus five pieces arrive
- **THEN** the reception records 29 base pieces
- **AND** 91 pieces remain outstanding if no other reception claims them
- **AND** the original purchase remains ten boxes

#### Scenario: Only one of several products arrives
- **WHEN** a purchase contains syrups and tablets but only syrups arrive
- **THEN** the reception may contain only the delivered syrups
- **AND** tablets remain available for another reception

#### Scenario: Empty or zero receipt
- **WHEN** a reception has no included lines or an allocation has no positive pieces
- **THEN** saving is rejected rather than recording an empty delivery

### Requirement: Pending quantity reservations across stores

Saving a pending reception SHALL reserve its quantities without increasing stock
or counting as completed delivery. Availability SHALL account for completed
quantities and pending reservations across all stores. Editing SHALL recalculate
the reception's own reservation without double counting. Cancellation SHALL
release its reservation.

#### Scenario: Another store prepares a competing delivery
- **WHEN** seven of ten boxes are reserved by a pending reception for A
- **THEN** only three boxes remain available for another reception for B
- **AND** the pending seven boxes have not increased stock

#### Scenario: Reducing a pending reservation
- **WHEN** a pending seven-box reception is changed to five boxes
- **THEN** its reservation becomes five boxes and two boxes become available again

### Requirement: No purchase over-receipt

No reception SHALL exceed the unclaimed balance of any purchase line. Excess
physical goods SHALL be handled through a separate stock-adjustment workflow,
not through an over-receipt exception against the purchase. This requirement
does not define or authorize that adjustment workflow.

#### Scenario: Twelve pieces arrive against a ten-piece balance
- **WHEN** ten pieces remain available against a purchase line
- **THEN** receiving twelve against that line is rejected
- **AND** no stock adjustment for the excess is automatically created

### Requirement: Editable pending receptions

An authorized user SHALL be able to change included purchase lines, quantities,
lot allocations, dates, notes, and eligible destination while a reception remains
pending. Changes SHALL retain the linked purchase and satisfy quantity,
expiration, purchase, and access validations. Supplier and commercial prices
SHALL remain governed by the purchase, not renegotiated through reception.

#### Scenario: Correcting a prepared delivery
- **WHEN** a pending reception for A contains twenty pieces but eighteen will enter B
- **THEN** an authorized editor with access to both destinations may correct quantity and destination
- **AND** the original purchase binding remains unchanged

#### Scenario: Changing which products arrived
- **WHEN** a pending reception is corrected to remove one purchase line and include another from the same purchase
- **THEN** the included lines and reservations change together under the remaining validations

### Requirement: Per-line positive lot allocations

Each included purchase line SHALL support multiple lots represented using
purchase packages and loose base pieces. Each allocation SHALL have a positive
whole-piece base quantity. Every lot SHALL require an expiration date when the
variant requires expiration. Manufacturer lot identifiers SHALL remain optional.

#### Scenario: One received package contains two lots
- **WHEN** a ten-piece package contains eight pieces from one lot and two from another
- **THEN** both positive allocations may be recorded with their respective dates
- **AND** no manufacturer lot identifier is mandatory

#### Scenario: One required lot date is absent
- **WHEN** a date-controlled variant is received across two lots and one lacks a date
- **THEN** the reception cannot introduce those goods into stock

### Requirement: Strict current-date expiration eligibility

Every supplied reception-lot expiration date SHALL be strictly after the current
business date, including where the variant does not require a date. Goods
expiring today or already expired SHALL NOT be received. Completion SHALL
recheck expiration and the applicable required-date policy. An earlier entered
reception date SHALL NOT bypass current-date checks.

This receiving boundary SHALL NOT change the approved rule allowing existing
stock to be sold during its expiration date.

#### Scenario: Goods expire today
- **WHEN** a lot's expiration date equals the current business date
- **THEN** its receipt is rejected even though it has not passed into the next day

#### Scenario: Goods expire after preparation
- **WHEN** a pending reception was prepared with a valid date but the lot expires on or before completion day
- **THEN** completion is rejected without partial stock entry

#### Scenario: Optional dates still identify ineligible goods
- **WHEN** a variant does not require expiration but a supplied lot date is today or earlier
- **THEN** receiving that lot is rejected

#### Scenario: Backdating does not admit expired stock
- **WHEN** an earlier reception date is entered for goods currently expired
- **THEN** the current-date eligibility check still rejects receipt

### Requirement: Past or current effective reception dates

The system SHALL allow past and current reception dates and SHALL reject future
dates. An omitted date at creation SHALL default to the current date. The
effective date SHALL remain distinct from system audit timestamps.

#### Scenario: Recording yesterday's delivery
- **WHEN** an otherwise eligible delivery is recorded with yesterday's reception date
- **THEN** that effective date is accepted without backdating the system audit event

#### Scenario: Future reception date
- **WHEN** a reception supplies a date after the current business date
- **THEN** saving is rejected

### Requirement: Separate delivery provenance

Separate deliveries SHALL retain separate inventory lot records even when
manufacturer lot identifiers and expiration dates match. They SHALL NOT be
automatically merged. Each SHALL retain its reception origin and applicable
historical purchase cost.

#### Scenario: The same manufacturer lot arrives twice
- **WHEN** ten pieces arrive today and fifteen tomorrow with the same lot identifier and expiration
- **THEN** the two deliveries retain separate inventory records and reception provenance

### Requirement: Active destinations and assigned-store scope

New receptions and destination changes SHALL require an active, non-deleted
store. Completion SHALL be blocked if the destination is no longer active;
an authorized editor SHALL select an eligible destination before completion.

Ordinary users SHALL consult and operate only on receptions in assigned stores,
including historical list/detail access. Destination changes SHALL require access
to the existing reception and the new destination. The superadministrator SHALL
be able to consult all stores and operate in any eligible active store without
explicit assignment. The active-destination rule SHALL NOT prohibit consultation
of preserved history within the user's authorized scope.

#### Scenario: The destination becomes inactive
- **WHEN** a reception is pending for A and A is deactivated
- **THEN** completion is blocked until an authorized editor selects an eligible active destination

#### Scenario: Ordinary user targets another store
- **WHEN** a user assigned only to A requests a reception in B by URL or mutation payload
- **THEN** the unauthorized consultation or operation is denied
- **AND** B's history is not exposed through reception listings

#### Scenario: An assignment is revoked
- **WHEN** a user's assignment to the reception's store is removed after preparation
- **THEN** subsequent reception actions follow the updated assignments

#### Scenario: Superadministrator operates without assignment
- **WHEN** a superadministrator has no explicit assignment to active store B
- **THEN** the superadministrator may consult and operate on receptions for B
- **AND** inactive destinations remain ineligible for completion

### Requirement: Separate reception action permissions

The system SHALL retain separate reception consultation, creation, editing,
and management grants: view for consultation, create for preparation, edit for
pending correction, and manage for completion/cancellation. Store scope and
business guards SHALL still apply. Completion SHALL NOT additionally require
purchase-approval or catalog-edit grants, including when full receipt
automatically closes a purchase.

#### Scenario: Creator lacks management authority
- **WHEN** a user may create receptions but lacks reception-management permission
- **THEN** creating a pending reception does not authorize completing or cancelling it

#### Scenario: Final receipt automatically closes the purchase
- **WHEN** an authorized reception manager completes the final quantities without purchase-approval or catalog-edit grants
- **THEN** reception may complete and the fully received purchase closes automatically

### Requirement: Atomic completion and accurate purchase progress

Only pending receptions SHALL be completed. Completion SHALL create the allocated
inventory batches, increase stock by actual base-piece quantities, mark the
reception completed, and update purchase progress atomically. Repeated or
concurrent actions SHALL NOT duplicate stock or exceed purchase balances.
Exact retry/idempotency mechanics remain an investigation matter.

Only completed receptions SHALL count toward actual delivered quantities.
Full completed receipt SHALL automatically close the purchase without implying
payment.

#### Scenario: Completion fails for one allocation
- **WHEN** a reception cannot complete one of its allocations
- **THEN** no partial stock, batch, reception-status, or purchase-progress update persists

#### Scenario: Completion is submitted twice
- **WHEN** the same reception completion is submitted repeatedly or concurrently
- **THEN** its goods enter stock no more than once

### Requirement: Optional-reason pending cancellation

Only pending receptions SHALL be cancelled. A cancellation reason SHALL be
optional. Cancellation SHALL release reservations without creating or reversing
stock movements. Cancelled receptions SHALL remain in history, SHALL NOT be
reactivated, and SHALL NOT be physically deleted. A later delivery SHALL require
a new reception.

#### Scenario: Cancelling without explanation
- **WHEN** an authorized manager cancels a pending reception without a reason
- **THEN** cancellation succeeds, releases the reservation, and retains the record
- **AND** stock remains unchanged

#### Scenario: Delivery resumes after cancellation
- **WHEN** goods later arrive for a cancelled reception
- **THEN** a new reception is required rather than reopening the cancelled one

### Requirement: Immutable completed reception history

Completed receptions SHALL NOT be edited, cancelled, reopened, or physically
deleted. Subsequent errors SHALL be corrected through a separate inventory
movement rather than undoing or rewriting the receipt. The detailed adjustment
workflow remains deferred to Inventory discovery.

#### Scenario: A counting error is found after completion
- **WHEN** twenty pieces were completed but the actual count was eighteen
- **THEN** the completed reception remains unchanged
- **AND** the correction belongs to a separate inventory movement

### Requirement: Original conditions and independent price interfaces

Existing operations SHALL remain completable under approved original-condition
and retirement contracts and remaining applicable validations. Reception SHALL
NOT reinterpret protected conversions or replace purchase identities. Stock cost
SHALL derive from the original agreement's effective net cost, applying original
line/order discounts proportionally and normalizing by the receiving conversion.

Reception SHALL NOT publish catalog or replacement prices, select a reference
supplier, change selling prices, or record payment. Early delivery closure and
final payable settlement SHALL retain the purchase-order baseline's authority.

#### Scenario: An offer is retired before receipt
- **WHEN** an existing purchase's supplier, offer, or unit is retired
- **THEN** retirement alone does not prohibit completion under original conditions
- **AND** applicable expiration, destination, access, and quantity checks still apply

#### Scenario: Partial receipt with fixed discounts
- **WHEN** ten boxes at 100 have an original fixed discount of 100 and only part is received
- **THEN** receipt cost preserves the agreed effective cost of 90 per box, proportionally per piece
- **AND** receipt does not change catalog, replacement-reference selection, or selling prices

### Requirement: Preserved reception traceability

The system SHALL retain reception, purchase-line, destination, allocation, and
resulting batch relationships and existing audit evidence. Later product/supplier
label corrections SHALL follow approved historical-display rules without
repurposing record identities. Purchase corrections SHALL NOT erase cancelled
reception history.

#### Scenario: Correcting a purchase after cancelling its pending receipt
- **WHEN** an eligible approved purchase is corrected after its pending reception was cancelled
- **THEN** the cancelled reception and its original line/allocation evidence remain available
- **AND** no replacement of purchase lines may silently erase that history
