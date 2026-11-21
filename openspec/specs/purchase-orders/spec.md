# Purchase Orders Specification

## Purpose

Define the owner-approved baseline for purchase agreements, approved-order
corrections, offers, discounts, catalog publication, delivery closure, and payment
records in the existing sales management product. This specification records
intended behavior, not implemented or successfully tested behavior.

## Approval and scope

The owner approved the consolidated English baseline and the initial outcome
classification, priorities, and preparation states, then explicitly authorized
publication on 2026-11-21. Publication does not authorize application changes,
operational-data access, migrations, mutating tests, commits, pushes, closure of
issues, or OpenSpec archive. Implementation remains on hold pending whole-system
discovery, cross-module review, and later separate execution authorization.

This baseline incorporates the previously approved
[product catalog](../product-catalog/spec.md) and
[supplier/offer](../supplier-offers/spec.md) contracts. It refines their purchasing
interfaces without replacing manual reference selection, offer freshness, or
historical protection. Full receipt, inventory, cash, credit, refund, and
accounting workflows are not approved by this specification.
See [discovery.md](discovery.md) for evidence, deviations, and unresolved details.

## Requirements

### Requirement: Global purchases and independent operational dimensions

The system SHALL manage purchase orders independently of destination store.
Separate receptions for the same purchase MAY target different stores. Order
state, receipt progress, and payment position SHALL remain independent: closure
ends expected deliveries, not necessarily the outstanding payment obligation.

#### Scenario: Deliveries to two stores
- **WHEN** one purchase is received through separate receptions for stores A and B
- **THEN** both receptions may refer to the same global purchase
- **AND** payment position is not inferred solely from those deliveries

### Requirement: Purchase lifecycle and permanent history

The system SHALL support draft approval, closure of approved orders, and
cancellation of draft or approved orders subject to the applicable guards.
Closed and cancelled orders SHALL NOT reopen or be commercially corrected.
Saved orders SHALL NOT be physically deleted. Closed orders MAY still receive
payment records under the payment rules.

#### Scenario: A closed order remains unpaid
- **WHEN** delivery is closed but an amount remains outstanding
- **THEN** payment may still be recorded without reopening the purchase
- **AND** its products, quantities, and prices cannot be commercially corrected

#### Scenario: Removing a mistaken saved purchase
- **WHEN** an authorized user wants to remove a saved draft
- **THEN** physical deletion is prohibited
- **AND** cancellation remains subject to its own guards and required reason

### Requirement: Eligible pre-existing offers and whole purchase units

The system SHALL require an eligible pre-existing supplier offer identifying the
supplier, variant, and purchase unit before a new purchase. It SHALL enforce the
product-catalog and supplier-offer availability contracts, including prohibition
of new orders from inactive or archived suppliers, archived variants, inactive
offers or purchase units, and zero-priced catalog offers. Inactive variants MAY
be purchased. An outdated positive offer price SHALL NOT independently block
purchase initiation, and a selling price SHALL NOT be required. Quantities SHALL
be positive whole purchase units.

#### Scenario: Buying an inactive variant from an outdated offer
- **WHEN** an inactive variant has an otherwise eligible positive but outdated supplier offer
- **THEN** a purchase may be initiated in whole purchase units without a selling price

#### Scenario: A zero catalog price has a positive negotiated input
- **WHEN** a new purchase selects a zero-priced catalog offer but supplies a positive negotiated price
- **THEN** the positive negotiated input does not bypass the offer eligibility prohibition

### Requirement: Stable supplier and one row per offer

The system SHALL retain the supplier of a saved order; changing supplier SHALL
require a new order. Each offer SHALL appear at most once per order, enforced
on the server as well as the interface. Different offers SHALL remain independent.

#### Scenario: Duplicating one offer with another negotiated price
- **WHEN** an order contains two rows for the same offer at different prices
- **THEN** saving is rejected rather than selecting one competing price

#### Scenario: Changing a saved order's supplier
- **WHEN** a correction attempts to assign a different supplier
- **THEN** the reassignment is rejected and a new order is required

### Requirement: Original commercial conditions and minimum quantities

The system SHALL preserve a saved order's original commercial conditions,
including its minimum purchase quantities, despite later catalog edits.
Existing operations SHALL remain completable under original conditions and the
remaining applicable validations. The minimum SHALL be expressed in the offer's
purchase unit. The system SHALL NOT provide an order-level minimum exception:
the supplier catalog rule must first be changed for a different minimum.

#### Scenario: The minimum increases after saving
- **WHEN** a draft for five boxes was saved with a five-box minimum and the offer later requires ten
- **THEN** the saved order retains the original five-box condition for editing and approval

#### Scenario: Negotiating below the current minimum
- **WHEN** a new agreement requires three boxes but the offer's minimum is five
- **THEN** an order-level exception cannot bypass that minimum
- **AND** the supplier catalog rule must first be changed

### Requirement: Direct correction of approved purchases

The system SHALL permit direct commercial correction of an approved order,
subject to its guards, without a proposal/reapproval workflow. It SHALL require
both `purchase_order.approve` and `catalog.edit`, without additionally requiring
the ordinary purchase-edit grant. A correction reason SHALL be mandatory.
Permitted changes SHALL include quantities, prices, discounts, adding/removing
products, dates, and notes, but not supplier reassignment. A dedicated
before/after revision feature SHALL NOT be required; this does not require
erasing existing audit records.

#### Scenario: An authorized approver corrects an unexecuted agreement
- **WHEN** a user with both grants corrects an eligible approved order and supplies a reason
- **THEN** the correction may take effect directly without a second approval workflow

#### Scenario: An editor lacks approval authority
- **WHEN** a user has purchase-edit permission but lacks purchase-approval permission
- **THEN** ordinary edit permission does not authorize correction of an approved order

### Requirement: Execution history blocks commercial correction

The system SHALL block correction of the entire order after any completed
receipt or any payment ever recorded, including payments subsequently voided.
Pending receptions SHALL be cancelled before a correction can proceed.

#### Scenario: Only one line has been received
- **WHEN** part of one line has a completed reception
- **THEN** commercial correction of the entire purchase is blocked

#### Scenario: All payments were voided
- **WHEN** every payment record was voided after entry errors
- **THEN** commercial correction remains prohibited despite a zero valid paid amount

#### Scenario: A reception is prepared but not completed
- **WHEN** an order has a pending reception and no completed receptions or payment history
- **THEN** the pending reception must be cancelled before commercial correction

### Requirement: Retirement blocks correction rather than existing completion

The system SHALL allow supplier, offer, and purchase-unit deactivation despite
open purchases. An inactive supplier, offer, or purchase unit SHALL block
commercial correction of the whole referencing order. It SHALL NOT independently
block completion under original conditions or closure/cancellation under their
remaining applicable rules.

#### Scenario: A referenced offer is deactivated
- **WHEN** an offer on an existing order becomes inactive
- **THEN** commercial correction of that order is blocked
- **AND** retirement alone does not prohibit receiving or settling the existing agreement

### Requirement: Positive normal prices and free goods through discounts

The system SHALL require negotiated unit prices greater than zero. It SHALL
permit discounts to reduce a line or entire order to zero. Free goods SHALL be
represented by discounts against positive normal prices, not by zero normal
prices. This SHALL NOT bypass positive catalog-offer eligibility.

#### Scenario: A supplier provides free goods
- **WHEN** an eligible offer has a positive normal price and a full discount is agreed
- **THEN** the order may retain the positive unit price with a zero net line amount

### Requirement: Sequential line and order discounts

The system SHALL support percentage or fixed-amount line discounts followed by
percentage or fixed-amount order discounts. A fixed line discount SHALL apply
to the entire row, not to each purchasing unit.

#### Scenario: A line reduction followed by a general reduction
- **WHEN** ten boxes cost 100 each, a fixed line discount is 100, and the order discount is ten percent
- **THEN** the line net is 900 and the final order amount is 810

### Requirement: Optional default-checked catalog publication

The system SHALL offer an explicit optional catalog-update checkbox, checked
by default and available to be unchecked, on approval and when saving a
permitted approved-order correction. Publication SHALL occur on those actions,
not on draft save, receipt, or payment. It SHALL use the negotiated unit price
before line and order discounts. When unchecked, the action SHALL NOT publish
the negotiated price to the catalog.

#### Scenario: Temporary discounts do not become the replacement catalog price
- **WHEN** ten boxes at 100 have discounts reducing effective unit cost to 81 and catalog updating is checked
- **THEN** the affected catalog offer is updated to 100, not 90 or 81

#### Scenario: Correcting an approved order without catalog publication
- **WHEN** an authorized user saves an eligible approved-order correction with catalog updating unchecked
- **THEN** the order changes but its negotiated price is not published to the catalog

### Requirement: Dual authorization for approval

The system SHALL require both `purchase_order.approve` and `catalog.edit` to
approve an order, even when the catalog-update option is unchecked.

#### Scenario: An approver opts out but lacks catalog editing
- **WHEN** a user has approval permission but not catalog-edit permission
- **THEN** approval is denied even with catalog updating unchecked

### Requirement: Explicit catalog publication confirms the affected price

Checked, authorized catalog publication SHALL renew the affected offer's
price validity even when the numeric amount is unchanged. Unchecked publication
SHALL NOT independently confirm or renew the catalog price. The supplier-offer
baseline's independent sixty-day rule SHALL remain applicable.

#### Scenario: An unchanged price is explicitly published
- **WHEN** catalog and purchase prices are both 100 and authorized publication remains checked
- **THEN** that offer's price validity is renewed

#### Scenario: An unchanged price is not published
- **WHEN** catalog and purchase prices are both 100 but publication is unchecked
- **THEN** the purchase action does not renew that offer's price validity

### Requirement: Express confirmation before overwriting intervening catalog edits

The system SHALL warn and require express confirmation before an approval or
approved-order correction overwrites a catalog change made while that action
was being prepared. It SHALL NOT silently replace the intervening value.

#### Scenario: Another user changes the catalog before approval
- **WHEN** a purchase is prepared at 100 and another user changes the catalog to 120 before approval
- **THEN** checked publication of 100 requires a warning and explicit overwrite confirmation

### Requirement: Catalog history is independent of cancellation and line removal

Cancelling an order or removing a line during a permitted correction SHALL NOT
reverse catalog prices previously published by that purchase or erase later
catalog updates. Reference selection SHALL remain manual, catalog-based cost
SHALL follow the selected valid offer, and selling prices SHALL NOT change
automatically, as defined in the related approved baselines.

#### Scenario: A published purchase is cancelled
- **WHEN** approval publishes 110 and the purchase is later cancelled
- **THEN** cancellation does not restore the earlier catalog price

#### Scenario: A newer update exists when a line is removed
- **WHEN** a line previously published 110, the catalog later became 120, and the line is removed
- **THEN** removing the line does not discard the later 120 catalog price

### Requirement: Automatic closure after full receipt

The system SHALL automatically close an approved purchase when completed
receptions fulfill all ordered lines. Receipt closure SHALL NOT imply payment.

#### Scenario: The final delivery completes the order
- **WHEN** the final required quantities are received through completed receptions
- **THEN** the purchase closes automatically even when it remains unpaid

### Requirement: Definitive early delivery closure

The system SHALL permit early closure of an approved purchase with a mandatory
reason, after pending receptions have been cancelled. Early closure SHALL
permanently end further deliveries against that order, including its unreceived
balance.

#### Scenario: The supplier will not deliver the remainder
- **WHEN** seven of ten boxes have been received and an authorized user closes with a reason
- **THEN** the remaining three boxes can no longer be received against that purchase

### Requirement: Separate original agreement and final payable value

Early closure SHALL preserve original ordered quantities and totals while
distinguishing a final payable amount based on actual received quantities. It
SHALL preserve agreed effective unit costs by proportionally applying original
line and order discounts, rather than concentrating fixed discounts on the
smaller delivery. It SHALL NOT alter catalog prices.

#### Scenario: A fixed discount is shared across ordered boxes
- **WHEN** ten boxes at 100 have a fixed discount of 100 and only seven are received before closure
- **THEN** the original agreement remains ten boxes with a net total of 900
- **AND** final payable value is 630, retaining the agreed net cost of 90 per box

### Requirement: Final settlement reflects valid payments and excess advances

The system SHALL subtract valid payments from the final payable value. It
SHALL show any overpaid difference in the buyer's favor without automatically
creating a refund.

#### Scenario: An advance is less than the final obligation
- **WHEN** final payable value is 700 and valid payments total 300
- **THEN** the outstanding balance is 400

#### Scenario: An advance exceeds the final obligation
- **WHEN** final payable value is 700 and valid payments total 1,000
- **THEN** the system shows a difference of 300 in the buyer's favor
- **AND** no physical refund is automatically recorded

### Requirement: Guarded cancellation with a mandatory reason

Cancellation SHALL require a reason, no completed receptions, and no valid
payments. Pending receptions SHALL be cancelled first. Fully voided payment
history SHALL NOT independently prohibit cancellation, although it SHALL
continue to prohibit commercial correction.

#### Scenario: A partial advance is still valid
- **WHEN** an order has a valid partial payment
- **THEN** cancellation is prohibited

#### Scenario: An erroneous advance was voided
- **WHEN** all payment entries are voided, no reception was completed, and pending receptions were cancelled
- **THEN** an authorized user may cancel with a reason
- **AND** commercial correction remains prohibited

### Requirement: Approval authority for closing or cancelling approved orders

Closing or cancelling an approved purchase SHALL require purchase-approval
permission rather than being authorized by ordinary purchase-edit permission
alone.

#### Scenario: An editor attempts to close an approved order
- **WHEN** a user has purchase-edit permission but lacks purchase-approval permission
- **THEN** closing or cancelling the approved order is denied

### Requirement: Multiple payments independent of delivery timing

The system SHALL support multiple payments on approved or closed purchases,
before or after goods are received. Each payment SHALL be positive and SHALL
NOT exceed the outstanding balance. Recording payments SHALL require
purchase-edit permission.

#### Scenario: Advance followed by settlement after delivery
- **WHEN** a purchase totals 1,000 and a valid advance of 300 is recorded
- **THEN** its payment position is partial with a balance of 700
- **AND** the remaining 700 may be recorded after receipt and closure

#### Scenario: Attempting an excessive payment
- **WHEN** an additional payment exceeds the outstanding balance
- **THEN** that payment is rejected

### Requirement: Independent details for each payment

Each payment SHALL record amount, effective date, and mandatory payment method,
with an optional reference and supporting document per payment.

#### Scenario: Two payments use different methods
- **WHEN** an advance uses transfer and settlement uses cash
- **THEN** each payment retains its own amount, effective date, method, optional reference, and optional proof

### Requirement: Auditable voiding of erroneous payment records

The system SHALL allow purchase editors to void erroneous payment records with
a mandatory reason. It SHALL retain the voided record in history and exclude
its amount from valid paid totals. Voiding SHALL NOT represent a physical
refund or erase the historical correction guard.

#### Scenario: An amount was entered incorrectly
- **WHEN** an editor voids an erroneous 300 payment with a reason
- **THEN** the original record remains identifiable as voided and no longer counts as paid
- **AND** a correct replacement payment may be recorded under the ordinary payment guards
- **AND** no refund is inferred from the void

### Requirement: Payment position and no-amount-payable purchases

The system SHALL distinguish unpaid, partially paid, fully paid, and no amount
payable. An order whose full amount is offset by discounts SHALL indicate no
amount payable without requiring or generating a fictitious payment.

#### Scenario: Discounts eliminate the entire amount
- **WHEN** positive normal prices are fully offset by discounts
- **THEN** the purchase displays no amount payable and needs no payment entry
