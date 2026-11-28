# Inventory and Lots Specification

## Purpose

Define the owner-approved baseline for stock positions, lots, quantity
corrections, opening inventory, alerts, replacement-reference freshness, and
bounded inter-store transfers in the existing sales management product.
This is intended behavior, not verified implementation.

## Approval and scope

The owner approved the consolidated English draft and then separately approved
seven new outcomes and two existing-outcome refinements, including their initial
classification, priority and preparation. The owner subsequently explicitly
requested publication on 2026-11-21.

Publication does not authorize implementation, operational-data access, cleanup,
migrations, mutating tests, commits, pushes, issue closure or OpenSpec archive.
Implementation remains on hold until whole-system discovery, cross-module plan
review and later separate explicit execution authorization.

This specification incorporates the approved
[catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md),
[purchase-order](../purchase-orders/spec.md), and
[purchase-reception](../purchase-receptions/spec.md) contracts. It does not
baseline complete sales/POS, returns, profitability reports, accounting, Users
or Stores. See [discovery.md](discovery.md) for evidence, gaps and deferrals.

## Requirements

### Requirement: Whole-piece variant and store stock positions

The system SHALL track whole base pieces by variant and store. It SHALL
distinguish total registered stock awaiting an outgoing movement, stock with
valid lot dates, reserved quantities, freely available quantities and expired
quantities. Valid lot dates SHALL NOT override variant selling eligibility or
other sale requirements. Expiration alone SHALL NOT post a loss or close a lot.
Expired pieces SHALL remain recorded until a documented outgoing movement.

#### Scenario: Recorded stock contains expired goods
- **WHEN** a store has twelve pieces with valid dates and eight expired pieces
- **THEN** it shows twenty registered pieces with twelve date-eligible and eight expired
- **AND** it does not describe all twenty as available for sale
- **AND** the expired eight remain recorded until their outgoing movement

### Requirement: Assigned-store stock and lot consultation

Ordinary users SHALL consult stock and lots only within their assigned stores.
The superadministrator SHALL consult all stores without assignment. Aggregated
totals SHALL NOT expose quantities outside the actor's store scope. Historical
consultation SHALL remain distinct from eligibility for new stock operations.

#### Scenario: An ordinary user requests another store
- **WHEN** a user assigned only to A requests stock or lot records for B
- **THEN** consultation is denied and aggregate totals do not disclose B's stock

#### Scenario: An administrator consults preserved history
- **WHEN** a superadministrator without assignments consults an inactive store's lot history
- **THEN** its preserved history remains consultable
- **AND** consultation does not make that store eligible for new stock operations

### Requirement: Freely available quantities and per-store minimums

Transfer reservations SHALL reduce quantities freely available for sales and
other transfer promises without removing physical stock from the source.
The optional variant minimum SHALL be evaluated separately in every historically
stocked store, including depletion to zero, against eligible quantities free of
transfer reservations. Alerts SHALL occur strictly below the minimum, not at
equality. Never-stocked stores SHALL NOT produce minimum-stock alerts.
Out-of-stock SHALL remain a distinct condition. Alerts themselves SHALL NOT
prohibit buying or selling.

#### Scenario: Reservations create a local shortage
- **WHEN** A has twenty eligible pieces, fifteen reserved for transfer and a minimum of ten
- **THEN** its five freely available pieces trigger the minimum-stock alert
- **AND** stock in another store does not conceal that shortage

#### Scenario: Equality and historical depletion
- **WHEN** a historically stocked store has exactly its configured minimum freely available
- **THEN** it does not generate a minimum-stock alert
- **AND** later depletion to zero does not remove that store from evaluation

### Requirement: Separate lot provenance

Separate purchase deliveries SHALL retain separate lots even when manufacturer
identifiers and expiration dates match. Manufacturer identifiers SHALL remain
optional. Receipt lots SHALL retain their purchase/reception provenance and the
original agreement's proportional net historical cost. Receiving SHALL NOT
publish catalog or selling prices.

#### Scenario: Matching manufacturer lots arrive separately
- **WHEN** the same manufacturer lot and date arrive through two completed receptions
- **THEN** each delivery retains its own lot and original receipt-cost provenance

### Requirement: Reasoned active-lot metadata corrections

Authorized users SHALL be able to correct an active lot's identifier and
expiration date even after sales. A written explanation SHALL be mandatory and
audit evidence SHALL be preserved. Corrections SHALL NOT rewrite the completed
reception or past quantity movements. Applicable required-date policy SHALL
remain enforced.

#### Scenario: A transcription error is discovered after sales
- **WHEN** an authorized editor corrects an active lot's expiration date with an explanation
- **THEN** the correction is allowed despite earlier sales
- **AND** the completed reception and previous quantity movements remain unchanged

#### Scenario: A correction has no explanation
- **WHEN** an active-lot metadata correction omits its written reason
- **THEN** the correction is rejected

### Requirement: Immutable closed lots and depletion-only closure

Closed lots SHALL NOT be edited or reopened, including identifier and expiration
corrections. Documented quantity movements SHALL close a lot upon depletion to
zero. Manual closure with remaining quantities merely to exclude stock SHALL
NOT be allowed. Pieces found after closure SHALL use a new independent lot.

#### Scenario: Damaged remaining stock is withdrawn
- **WHEN** eight remaining pieces are permanently withdrawn as damaged
- **THEN** an explained adjustment records the eight-piece outgoing movement
- **AND** the lot closes when its remaining quantity becomes zero

#### Scenario: A closed lot has an incorrect label
- **WHEN** correction of a closed lot's identifier or expiration is attempted
- **THEN** the correction is rejected without reopening the lot

### Requirement: Preserve expiration policies and sale boundaries

Applicable new-stock lots SHALL require their own date under the catalog policy.
Enabling required expiration SHALL be blocked while any lot with remaining stock
lacks a date; depleted history SHALL NOT block it. Disabling the policy SHALL
preserve dates and expired-stock restrictions. Existing stock MAY be sold during
its expiration date, but SHALL NOT be sold from the following day. Neither a
policy change nor a below-cost comment SHALL bypass that restriction.
Purchase-reception expiration SHALL remain strictly after the current date.

#### Scenario: Today-expiring found stock is sold
- **WHEN** found stock expires today and other selling requirements are satisfied
- **THEN** it may be sold today but not from tomorrow
- **AND** this does not permit a supplier purchase reception expiring today

### Requirement: Separate adjustment authority and scoped history

Stock adjustments SHALL require a specific movement permission independent of
catalog configuration. Ordinary authorized users SHALL operate in assigned active
stores; the superadministrator MAY operate in eligible active stores without
assignment. Authorized adjustment consultation SHALL include colleagues'
adjustments within store scope, not only the actor's own records.

#### Scenario: A colleague posted the adjustment
- **WHEN** an authorized user consults an adjustment created by a colleague in an assigned store
- **THEN** it is consultable despite its different author
- **AND** the same grant does not permit adjustment in an unassigned store

### Requirement: Explained bounded adjustments and compensating movements

Every adjustment SHALL require a reason category and written explanation, and
SHALL use nonzero whole-piece quantities. A deduction SHALL NOT exceed actual
remaining stock or create negative stock. The system SHALL preserve movements,
their actor and history. An erroneous adjustment SHALL be corrected through a
linked compensating movement with explanation, not editing or deleting the
original.

#### Scenario: A deduction was two pieces too large
- **WHEN** a five-piece deduction should have been three
- **THEN** an explained positive two-piece compensating movement links to the original
- **AND** the original deduction remains unchanged

#### Scenario: An outgoing adjustment exceeds the remnant
- **WHEN** a deduction exceeds the actual remaining quantity
- **THEN** it is rejected without creating negative stock

### Requirement: Positive corrections independent of purchase settlement

A positive adjustment SHALL allow selecting the actual corresponding active lot
or creating a distinct lot with its own data. Excess purchase goods SHALL use
this separate workflow without over-receiving or rewriting purchase agreements,
receptions or settlement. Inactive and archived variants SHALL remain eligible
for stock adjustments and transfers without reactivating their sales.

#### Scenario: Excess goods have a different lot
- **WHEN** two extra physical pieces cannot be received against a purchase and belong to a distinct lot
- **THEN** a separate positive adjustment may create that lot
- **AND** the purchase agreement, received balance and financial settlement are not rewritten

#### Scenario: A retired variant still has physical stock
- **WHEN** an inactive or archived variant needs adjustment or transfer
- **THEN** its commercial retirement alone does not prohibit those stock operations
- **AND** its selling restrictions remain intact

### Requirement: Independent lots for found untracked items

The system SHALL provide a specific reason such as "Found untracked items",
creating a new independent lot outside the opening-inventory lifecycle.
Past expiration dates and dates equal to today SHALL be allowed. Past-expiry
pieces SHALL be recorded but not sellable. A found-item lot SHALL NOT reopen,
merge into or automatically inherit data from a closed lot.

#### Scenario: Expired pieces are found after opening finalization
- **WHEN** three previously untracked expired pieces are found after opening inventory was finalized
- **THEN** the explained found-item movement creates a new independent lot
- **AND** the three pieces are recorded but cannot be sold

### Requirement: Optional historical cost distinct from replacement cost

New opening/found lots SHALL support an optional historical cost per base piece.
Omission SHALL mean unknown; explicit zero SHALL mean genuinely free stock.
Replacement cost SHALL NOT automatically substitute for unknown historical cost,
and a closed lot's cost SHALL NOT automatically be copied into a new found lot.
Transferred historical cost SHALL be preserved. Catalog-cost consultation SHALL
retain the approved unified catalog-permission boundary without granting
profitability-report access.

#### Scenario: The cost of found goods is unknown
- **WHEN** an authorized opening/found entry omits its historical cost
- **THEN** that cost remains unknown rather than zero or the current replacement cost

### Requirement: Multiple opening-inventory entries

Multiple positive opening entries SHALL be allowed for each store until its
opening inventory is finalized. Each entry SHALL create its own lot. Past-expiry
and today-expiring goods SHALL be allowed, preserving sale restrictions and
applicable required dates.

#### Scenario: Initial stock has several lots including expired goods
- **WHEN** opening stock is registered through several positive entries before finalization
- **THEN** each entry creates its respective lot, including recorded expired stock
- **AND** expired stock remains unavailable for sale

### Requirement: Definitive per-store opening finalization

A user with stock-adjustment permission SHALL be able to finalize opening
inventory for an assigned eligible store; the superadministrator MAY do so
without assignment. Finalization SHALL prevent further initial-stock entries
and SHALL NOT reopen. Subsequent omissions SHALL use found-item corrections.

#### Scenario: An omitted item is found after finalization
- **WHEN** opening inventory has been finalized and omitted pieces are found
- **THEN** another initial-stock entry is prohibited
- **AND** the separate found-item workflow remains available under its rules

### Requirement: Normal operation during opening inventory

Opening entries SHALL affect stock when recorded. Finalization SHALL NOT be a
prerequisite for selling or purchasing/receiving. Purchase receipts SHALL retain
separate lots and purchase provenance rather than becoming opening entries.

#### Scenario: A supplier delivery arrives during opening registration
- **WHEN** a store is still loading opening inventory and receives an eligible purchase
- **THEN** it may complete the purchase reception under the reception rules
- **AND** its purchase-origin lots remain separate from opening lots
- **AND** selling already registered eligible stock does not require opening finalization

### Requirement: Configurable anticipation with persistent expiration notices

The system SHALL use one global expiration advance-warning window, initially
thirty days and editable in system settings by authorized settings managers.
The setting SHALL accept whole days from zero without a business-defined maximum
and belong in the Inventory alerts configuration group. Technical representability
remains investigation, not an additional approved business cap.
Zero SHALL disable advance warnings only. Lots expiring today or already expired
SHALL still generate distinguishable notices while quantities remain. Notices
SHALL NOT automatically post losses or close lots.

#### Scenario: Advance warnings are disabled
- **WHEN** anticipation is zero and a lot has a positive remnant
- **THEN** future expiration does not produce an advance warning
- **AND** expiration today or in the past still produces the applicable notice

#### Scenario: A manager chooses a larger anticipation window
- **WHEN** an authorized settings manager enters a nonnegative whole number of days
- **THEN** no arbitrary business maximum is imposed
- **AND** the fixed sixty-day offer-validity rule remains independent

### Requirement: Variant-state-sensitive alert purposes

Minimum/out-of-stock and missing-replacement-reference alerts SHALL apply only
to active variants. Expiration alerts SHALL continue for inactive and archived
variants with remaining stock. Ordinary-user alerts SHALL respect assigned-store
scope; the superadministrator SHALL have global access.

#### Scenario: An archived variant still has expiring stock
- **WHEN** an archived variant retains pieces nearing or past expiration
- **THEN** expiration notices remain applicable
- **AND** minimum/out-of-stock and missing-reference alerts do not request its replenishment

### Requirement: Persistent variant-level missing-reference alerts

Ordinary users SHALL see missing-reference alerts for active variants historically
stocked in assigned stores, including depleted positions. Administrators SHALL
also see new active variants with no stock history. Group the configuration
condition by variant, not by lot. It SHALL persist until a valid offer is manually
selected. "Reviewed" SHALL be available only for cost-change notices, not as a
way to dismiss missing references or resolve other conditions. Reviewing a cost
change SHALL NOT itself change selling prices.

#### Scenario: A missing reference is acknowledged but not configured
- **WHEN** an active variant has no valid selected reference
- **THEN** its missing-reference alert cannot be dismissed by marking it reviewed
- **AND** selecting a valid offer resolves that condition

#### Scenario: A cost change is deliberately accepted
- **WHEN** an authorized user marks a cost-change notice reviewed
- **THEN** the change is recorded as reviewed without automatically changing selling prices
- **AND** independent unresolved conditions remain visible

### Requirement: Sixty-day offer-price business-date boundary

Each offer's price SHALL expire at the start of the business date obtained by
adding sixty days to its last price-update or explicit-confirmation date, using
the configured business timezone. This fixed duration SHALL remain separate
from configurable lot-expiration anticipation. Unrelated edits and confirmation
of another offer SHALL NOT renew it.

#### Scenario: An offer reaches its validity date
- **WHEN** the business date reaches the offer's last confirmation date plus sixty days
- **THEN** its price is outdated from the start of that date, regardless of the original capture hour

### Requirement: Manual reference recovery and independent price interfaces

Preserve manual reference selection and switching, no automatic substitutes,
and clearing of both current reference and usable cost upon supplier/offer/unit
retirement or price expiration. Explicit same-price confirmation SHALL renew
that offer but SHALL NOT automatically reselect a cleared reference. History and
manually saved selling prices SHALL remain intact. Purchase publication SHALL
continue to follow the approved purchase/catalog contracts.

#### Scenario: A cleared offer is confirmed again
- **WHEN** the previously selected offer's unchanged price is explicitly confirmed after expiry
- **THEN** that offer's validity renews
- **AND** the user must still manually select a valid reference to resolve the missing-reference condition

### Requirement: Transfer reservations before dispatch

A transfer request SHALL reserve source quantities without moving physical stock.
Sales or other transfer promises SHALL NOT consume those reserved quantities.
Actual losses MAY still be recorded with adjustment authority and explanation;
affected preparations SHALL be corrected before dispatch and SHALL NOT produce
negative stock.

#### Scenario: Reserved pieces prove missing
- **WHEN** ten pieces were reserved but a count finds only eight actually present
- **THEN** an authorized explained loss adjustment may record the physical difference
- **AND** the transfer must correct its preparation before dispatching no more than available

### Requirement: One transfer dispatch with actual source lots

Each transfer SHALL have one dispatch. Actual source lots SHALL be confirmed
during preparation/dispatch with earliest-expiration suggestions, rather than
silently selecting different lots at completion. Destination lots SHALL preserve
identifiers, dates, historical costs and source lineage. Dispatching fewer pieces
than requested SHALL release the unshipped reservation; a later shipment SHALL
use a new transfer.

#### Scenario: Only part of the requested stock is sent
- **WHEN** ten pieces were requested and eight are dispatched
- **THEN** the transfer's shipment contains those eight actual pieces and lots
- **AND** the remaining two are released from reservation
- **AND** sending them later requires another transfer

### Requirement: Separate in-transit stock and partial arrivals

Confirmed dispatch SHALL deduct sent pieces from source stock and represent them
as in transit, unavailable for sale at either endpoint. Destination stock SHALL
increase only by confirmed received pieces, supporting partial arrivals.
Goods expiring during transit SHALL be allowed to arrive as non-sellable stock
without changing their dates. This SHALL NOT relax supplier-reception eligibility.

#### Scenario: A partial delivery has arrived
- **WHEN** ten pieces leave A and B confirms receiving eight
- **THEN** all ten have left A, eight enter B and two remain pending in transit
- **AND** neither store may sell the two pending pieces

#### Scenario: Goods expire on the journey
- **WHEN** dispatched eligible goods arrive after expiration
- **THEN** B may record their actual arrival as non-sellable stock
- **AND** the date is not extended and the purchase-reception rule is unchanged

### Requirement: Reconciled transit losses and automatic transfer completion

Unreceived pieces SHALL remain pending until later arrival or a documented transit
loss. Recording that loss SHALL require stock-adjustment permission, access to the
transfer and a written explanation. Progression authority alone SHALL NOT authorize
the loss. A transfer SHALL complete automatically when every dispatched piece is
received or recorded as loss, without an additional completion action.

#### Scenario: Missing pieces are confirmed lost
- **WHEN** eight of ten dispatched pieces arrived and an authorized user records the other two as lost with an explanation
- **THEN** no fictitious stock is restored to A or added to B
- **AND** the fully reconciled transfer completes automatically

### Requirement: Transfer endpoint responsibilities and action grants

Preserve separate transfer consultation, creation, progression and cancellation
grants. An authorized user assigned only to A SHALL be able to create, prepare
and dispatch A-to-B transfers without B assignment; an authorized B user SHALL
be able to receive them. Assignment to either endpoint SHALL allow consultation
of that transfer, not unrelated lots of the other store. The superadministrator
SHALL be able to perform both sides without assignment.

#### Scenario: Different staff dispatch and receive
- **WHEN** one authorized user is assigned only to A and another only to B
- **THEN** the first may prepare and dispatch A-to-B and the second may receive it
- **AND** transfer access does not expose unrelated stock in the other store

### Requirement: Pre-dispatch cancellation and immutable transfer history

Before dispatch, cancellation SHALL require a written reason, release reservations
and retain a non-reopenable record. After dispatch, cancellation SHALL NOT restore
source stock automatically; actual disposition SHALL be recorded, with return
mechanics separately discovered. Completed transfers SHALL NOT be edited, reopened
or physically deleted. Later errors SHALL use separate movements.

#### Scenario: A prepared shipment is abandoned
- **WHEN** an authorized user cancels before dispatch with a reason
- **THEN** its reservations are released and the cancelled record remains terminal

#### Scenario: An error is found after completion
- **WHEN** an error is found in a completed transfer
- **THEN** its terminal history cannot be rewritten or reopened
- **AND** any correction requires a separate documented movement
