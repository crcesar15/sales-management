# Sales and POS Specification

## Purpose

Define the owner-approved baseline for administrative quotations and sales, POS,
buyer choice, corrections, prices, discounts, tax, operational authority,
complete handover, cancellation and bounded customer/store/stock interfaces.
This is intended behavior, not verified implementation.

## Approval and scope

The owner approved the consolidated English content, then separately approved
four new outcomes and five existing-outcome refinements with classification,
initial priority and preparation, then explicitly authorized publication on
2026-11-22. Decisions remained in conversation during read-only discovery.

Publication does not authorize application implementation, operational-data
access, cleanup, migrations, mutating tests, agents, commit, push, issue closure
or OpenSpec archive. Whole-system discovery, cross-module review and later
separate execution authorization remain required.

Preserve the approved [catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md),
[purchase-order](../purchase-orders/spec.md),
[reception](../purchase-receptions/spec.md),
[inventory/lot](../inventory-lots/spec.md),
[Users/Roles](../users-roles/spec.md), [Stores](../stores/spec.md) and
[Customers](../customers/spec.md) contracts. Complete Collections/Debt,
Cash/Shifts and post-sale returns remain separate discoveries.
See [discovery.md](discovery.md) for evidence, gaps and explicit deferrals.

## Requirements

### Requirement: Quotations are drafts of the same administrative sale

An administrative quotation SHALL be the draft of the same sale. Acceptance
SHALL continue that record rather than automatically generate another sale.
Saving SHALL NOT itself imply validation, payment or delivery.

#### Scenario: A quotation is accepted
- **WHEN** a buyer accepts a saved administrative quotation
- **THEN** the same sale may continue through the remaining validations
- **AND** no second sale is automatically created merely for acceptance

### Requirement: Distinguish an undecided buyer from an anonymous buyer

The first administrative save MAY leave the buyer undecided. Before validation,
an actor SHALL select a customer or explicitly choose anonymous sale. POS SHALL
require this explicit choice before saving. An empty customer reference SHALL
NOT silently convert an undecided administrative quotation into an anonymous
sale. Customer creation/editing SHALL retain their independent grants.

#### Scenario: Preparing a quotation without buyer details
- **WHEN** an administrative quotation is saved before knowing its buyer
- **THEN** its buyer may remain undecided
- **AND** validation requires a customer or explicit anonymous choice

#### Scenario: A POS sale has no buyer choice
- **WHEN** a POS save supplies neither a customer nor explicit anonymous choice
- **THEN** saving is rejected rather than silently selecting anonymous sale

### Requirement: Administrative quotations may exceed current stock

An administrative draft SHALL allow quantities greater than current free stock,
including when stock is zero, and SHALL make insufficiency clear. It SHALL NOT
reserve or deduct pieces. Validation SHALL require sufficient eligible free
stock at that moment. This quotation flexibility SHALL NOT silently relax POS
checkout rules through shared components.

#### Scenario: Quoting ten boxes with four available
- **WHEN** ten boxes are requested but only four are currently freely available
- **THEN** an administrative quotation for ten may be saved with the shortage shown
- **AND** validation is blocked until sufficient stock exists or the sale is corrected

### Requirement: Fixed store from first save

The store SHALL remain fixed from the first saved draft, including quotations.
An operation for another store SHALL require another record rather than
silently relocating the existing sale. Cancellation of the original SHALL
remain subject to its own guards.

#### Scenario: The buyer decides to purchase in another store
- **WHEN** a quotation was saved for A but the purchase will occur in B
- **THEN** the saved quotation is not reassigned to B
- **AND** any new B operation and cancellation of A follow their respective rules

### Requirement: Current assigned-store administrative operational scope

Ordinary users SHALL create and continue administrative sales only within
currently assigned stores and under applicable action authority. No assignments
SHALL NOT grant global scope. The superadministrator MAY operate in eligible
active stores without explicit assignment, without bypassing business guards.
Global Users/Roles or Stores administration SHALL NOT independently grant sales
operations or unrelated operational-history access.

#### Scenario: A delegated store manager has no sales assignment
- **WHEN** an ordinary actor administers B globally but is assigned operationally only to A
- **THEN** that administrative responsibility does not authorize B sales operations

#### Scenario: A superadministrator operates without assignment
- **WHEN** a superadministrator operates on an administrative sale in eligible active B
- **THEN** absence of assignment alone does not prohibit the operation
- **AND** payment, state, quantity and other business guards remain applicable

### Requirement: Separate consultation of colleagues' sales

Consulting another employee's sale SHALL require `sales.view_all` in addition
to applicable consultation/access authority. This SHALL include colleagues' POS
drafts. The grant SHALL NOT independently broaden store scope or authorize
mutation. It SHALL NOT make a colleague's POS draft resumable.

#### Scenario: A POS user lacks the additional consultation grant
- **WHEN** that user requests a colleague's draft within the current store
- **THEN** POS access alone does not authorize its consultation

#### Scenario: A reader lacks management authority
- **WHEN** a user may consult a colleague's administrative sale but lacks the action grant
- **THEN** consultation does not authorize correcting, validating or handing it over

### Requirement: Administrative collaboration preserves creator and action actors

An authorized colleague within scope SHALL be able to correct, validate and
hand over an administrative sale with the necessary consultation and action
authority. The original creator SHALL remain identified and later action actors
SHALL be recorded rather than silently replacing authorship. Collection
authority and cash/shift attribution SHALL remain separately defined.

#### Scenario: Another employee continues an administrative sale
- **WHEN** Ana saved a sale in A and authorized Bruno continues it within his scope
- **THEN** creator ownership alone does not prevent the administrative action
- **AND** Ana remains creator while Bruno is identified for his actions

### Requirement: POS-origin continuation retains cashier and shift boundaries

Continuing a POS draft SHALL require its original cashier and original currently
open shift. These restrictions SHALL apply across entry points. Administrative
authority SHALL NOT silently take over the draft or bypass its POS origin.
Authorized read-only consultation SHALL remain distinct from continuation.

Subsequent [Cash/Shift rules](../cash-registers-shifts/spec.md) permit a limited
exceptional discard, not checkout continuation: an actor with `shift.manage`
and required store/shift/sale consultation access MAY expressly cancel an absent
cashier's unpaid, undelivered POS drafts with mandatory reason and retained
original/action actors before exceptional closure. This SHALL NOT authorize
collection, delivery, credit conversion, paid/delivered-sale discard, automatic
cancellation on Close or relocation to another cashier/shift.

#### Scenario: Another cashier uses an administrative URL
- **WHEN** Bruno cannot resume Ana's POS draft and attempts to continue it through administration
- **THEN** the administrative entry point does not bypass cashier and original-shift restrictions

#### Scenario: An absent cashier left unpaid drafts at daily close
- **WHEN** an authorized responsible actor expressly cancels those unpaid, undelivered drafts under the Cash/Shift exception with a reason
- **THEN** their cancelled records and original/action actors remain identifiable
- **AND** no ordinary checkout takeover, new collection or delivery is authorized

### Requirement: Apply current authority on subsequent sale requests

Account eligibility, roles, permissions and assignments SHALL govern subsequent
requests without relogin under the Users/Roles baseline. Previously rendered
screens SHALL NOT retain revoked sale authority. Consultation of preserved
history SHALL remain distinct from new-operation eligibility.

#### Scenario: An assignment is removed while editing
- **WHEN** an ordinary actor loses the sale's store assignment before submitting an action
- **THEN** the next request follows current scope despite the old screen

### Requirement: Explicit reasoned reopening before administrative correction

A validated administrative sale SHALL be explicitly reopened before commercial
correction and SHALL require renewed validation afterwards. Guarded reopening
and correction of that previously validated sale SHALL require applicable
authority and a mandatory reason. Recorded advances SHALL NOT independently
prohibit this pre-handover correction.

#### Scenario: A buyer changes quantity after paying an advance
- **WHEN** a validated unhanded-over sale has an advance and an authorized correction reason
- **THEN** it may be reopened and corrected under the remaining guards
- **AND** it must be validated again before continuation requiring validation

### Requirement: Corrected final total cannot be below collected money

Pre-handover correction SHALL retain all payment records and their history.
The corrected final payable total after discounts and retained-rate additional
tax SHALL be at least the amount already collected. Equality SHALL leave no
remaining balance. The correction SHALL NOT refund money, delete payments or
automatically create customer credit.

#### Scenario: Discounted items fall below an advance
- **WHEN** 80 was collected and items total 100 before a discount that leaves 70 payable
- **THEN** correction is rejected because final payable value is below collected money

#### Scenario: A permitted reduction preserves the advance
- **WHEN** a sale of 300 with an advance of 50 is corrected to a final total of 200
- **THEN** the recorded 50 remains unchanged and the remaining balance is 150

### Requirement: Payments fix the customer and preserve the store

Once payments exist, correction SHALL retain the same customer and store.
Preserving a customer's identity SHALL NOT prohibit authorized identity-label
corrections under the Customers baseline. The store SHALL already be fixed
independently by the first-save rule.

#### Scenario: Reassigning a sale with an advance
- **WHEN** a correction attempts to replace the buyer after an advance
- **THEN** replacement is rejected without transferring or rewriting payments

### Requirement: Guarded administrative cancellation and retained POS discard

Administrative cancellation SHALL require no handover, applicable authority and
scope, and a reason. It SHALL retain the cancelled sale and SHALL NOT reverse
stock or leave the sale collectible. A draft or validated sale without payments
SHALL NOT generate a financial movement on cancellation.

A validated administrative sale with an advance SHALL be cancelled only when
the authorized operator attests that the full valid amount received has already
been returned. In the same action, the operator SHALL record the exact outgoing
amounts by cash and QR. Their sum SHALL equal the full advance established by
verifiable receipt evidence. The outgoing methods MAY differ from the incoming
methods. Cancellation SHALL NOT execute a payment, accept a partial or pending
return, transfer the advance, or infer an amount when the evidence is insufficient.

The cancellation and its return record SHALL be saved together and recorded
only once. The original collections, proofs and frozen shift closings SHALL
remain unchanged, even if the receiving shift is closed. An outgoing cash
amount SHALL count once against the operator's selected open shift for the
affected drawer at the sale's store, and SHALL appear there as a read-only cash
outflow, not a separate manual movement. A QR-only return SHALL NOT require an
open shift or affect a cash drawer. A closed or ineligible selected cash shift
SHALL NOT be replaced by another shift when submitting the cancellation.

Discarding a saved POS draft SHALL likewise retain a cancelled record rather
than physically delete it; detailed POS reason-entry and shift-close
interactions remain deferred.

#### Scenario: Cancelling a validated sale without payments
- **WHEN** an authorized actor supplies a reason before delivery and no payments exist
- **THEN** cancellation retains the record without a stock reversal or refund

#### Scenario: Cancelling a sale after a full mixed return with the original shift closed
- **WHEN** an authorized operator has returned a valid advance of 100.00 as 40.00 cash and 60.00 QR and records both amounts with a reason before handover
- **THEN** the sale is cancelled and only 40.00 is recorded as a cash outflow in the selected open shift, even if the original receiving shift is closed or used a different collection split
- **AND** the original collections, proofs and closing remain intact and an equivalent retry does not record another return

#### Scenario: Cancelling after a QR-only return without an open shift
- **WHEN** an authorized operator records that the full valid advance was already returned by QR before handover and the operator has no open shift
- **THEN** the sale is cancelled and the QR return is retained without a drawer movement

#### Scenario: Rejecting an unconfirmed, inexact or unverifiable return
- **WHEN** an operator does not attest to the return, submits amounts that do not match the full valid advance, or lacks evidence to establish its amount
- **THEN** the sale is not cancelled and no financial movement is recorded

#### Scenario: The selected cash shift is no longer eligible
- **WHEN** the selected shift has closed or otherwise become ineligible before the cancellation with cash is saved
- **THEN** the cancellation and outflow are not saved and the outflow is not attributed to a different shift

### Requirement: Delivered sales are not commercially reopened

Delivered sales SHALL NOT be reopened or commercially rewritten through this
workflow. Post-delivery returns and corrective procedures SHALL remain separate
discovery rather than being inferred from pre-handover correction.

#### Scenario: A buyer requests a product change after delivery
- **WHEN** a sale was already handed over
- **THEN** ordinary reopening cannot rewrite its products, quantities or commercial amounts

### Requirement: Retain retired buyers without allowing new ineligible binding

A saved sale SHALL be able to retain its original inactive or archived customer
for correction or completion without customer recovery, under remaining guards.
Newly assigning or replacing a customer SHALL require active, non-archived
eligibility. Payments SHALL continue to prohibit replacement.

#### Scenario: The original buyer becomes inactive before a quantity correction
- **WHEN** that saved sale is corrected without replacing its buyer
- **THEN** customer inactivity alone does not require activation

#### Scenario: A draft selects a different retired buyer
- **WHEN** a correction newly binds an inactive or archived customer
- **THEN** the ineligible selection is rejected despite the saved-sale exception

### Requirement: Bounded saved-line continuity after variant retirement

A saved line MAY survive subsequent variant retirement under original terms.
Its quantity MAY be retained or reduced, or the line removed, subject to all
remaining guards including the advance floor. Retirement SHALL NOT authorize
adding that variant again or increasing its quantity. Completion SHALL still
require eligible stock and dates, without mandatory catalog recovery.

#### Scenario: Five quoted boxes become commercially retired
- **WHEN** the saved variant is inactivated or archived after five boxes were quoted
- **THEN** the saved line may remain five, be reduced or be removed under the other guards
- **AND** increasing it to eight or newly adding the retired variant is prohibited

### Requirement: Preserve saved selling terms and protected conversions

Saved selling prices SHALL remain unchanged when catalog prices change or a
quotation proceeds to a real sale, unless an authorized seller explicitly
changes them. Protected units and saved conversions SHALL retain the meaning of
previous quantities. No catalog update SHALL silently reinterpret saved sale
prices, units or quantities.

#### Scenario: The catalog price rises after quoting
- **WHEN** ten boxes were quoted at 100 and the catalog later becomes 120
- **THEN** continuing that quotation retains 100 unless the seller explicitly changes it

### Requirement: Authorized sale-only price and discount decisions

Any authorized seller SHALL be able to negotiate sale-only line prices and
discounts in POS and administration without extra price/discount grants or
additional seller-specific commercial caps. Changes SHALL NOT publish catalog
prices. Positive-price and unit-specific eligibility, discount bounds, total
and advance guards SHALL remain applicable. An independently positively priced
package MAY remain eligible despite a zero-priced base unit.

#### Scenario: A seller negotiates a one-off price
- **WHEN** a seller changes an eligible unit's sale price from 100 to 90
- **THEN** the change affects that sale without changing the catalog or requiring an extra override grant

### Requirement: Ordered discounts and proportional general allocation

A fixed line discount SHALL apply once to the entire row, not per unit. Apply
line discounts first, then the fixed-amount or percentage general discount.
Discounts SHALL NOT exceed their applicable amounts. Allocate the general
discount proportionally to post-line-discount amounts before tax for effective
line-price evaluation.

#### Scenario: A row discount followed by a general discount
- **WHEN** three boxes at 100 receive a row discount of 30 followed by a general ten-percent discount
- **THEN** the row becomes 270 before the general discount, then 243 before tax

#### Scenario: General discount spans two lines
- **WHEN** post-line-discount amounts are 100 and 300 and the general discount is 40
- **THEN** their allocated reductions are 10 and 30, leaving 90 and 270 before tax

### Requirement: Bonuses within positive-total sales

A positively priced line MAY be fully discounted as a bonus when the overall
sale remains positive. A completely zero-total operation MAY remain saved as a
draft for correction but SHALL NOT be validated or handed over through either
workflow. No fictitious payment SHALL be generated. The advance floor remains
independent.

#### Scenario: One item is bonified within a positive sale
- **WHEN** a line priced at 100 is fully discounted and another line remains payable at 200
- **THEN** the bonus line is permitted under the remaining eligibility and below-cost rules

#### Scenario: Every item is fully discounted
- **WHEN** the final sale total is zero
- **THEN** the draft may remain for correction but validation and handover are prohibited

### Requirement: Additional tax with a rate retained from first save

Tax SHALL be calculated after all discounts and added to the discounted amount.
The sale SHALL retain the rate held at first save. Later configuration changes
to the tax rate SHALL affect new sales, not silently refresh saved ones. Quantity
correction SHALL recalculate tax using the retained rate; delivered transactions
SHALL NOT be rewritten. This defines application behavior, not statutory tax compliance.

#### Scenario: A discounted sale has additional tax
- **WHEN** 100 less a discount of 20 uses an illustrative ten-percent rate
- **THEN** the payable total is 80 plus 8, or 88

#### Scenario: Settings change before a quotation is corrected
- **WHEN** a quotation saved at ten percent is corrected after settings become thirteen percent
- **THEN** it retains ten percent while a new sale uses the new configured rate

### Requirement: Current precision for permitted commercial recalculation

A precision-setting change SHALL NOT alone recalculate saved sale amounts.
A permitted element modification requiring recalculation SHALL use current
precision while retaining the original tax rate, unchanged prices and all
advance-floor, authority and lifecycle guards. Registering a new collection
SHALL NOT independently reprice the sale; its current-precision and rounding
rules follow Settings and Collections.

#### Scenario: Precision changes before a quantity correction
- **WHEN** precision changes from two to three and a permitted quotation quantity correction requires recalculation
- **THEN** the recalculation uses three decimals and the saved tax rate
- **AND** unrelated catalog-price changes are not silently adopted

#### Scenario: Only precision configuration changes
- **WHEN** the manager changes precision without a sale modification
- **THEN** saved commercial amounts are not recalculated by that change alone

### Requirement: Valid replacement-cost exceptions in both sales channels

Both POS and administration SHALL compare effective after-discount, pre-tax
amounts against the valid catalog replacement reference normalized to base
pieces, not historical lot cost. Show affected-line alerts and warn before
payment confirmation. A valid-reference increase making a pending sale
underpriced SHALL follow the warning/comment exception, not an absolute
prohibition or automatic selling-price change.

#### Scenario: A discount makes a sale underpriced
- **WHEN** a reference cost is 80 and a negotiated price of 90 is discounted to 75
- **THEN** the affected line and pre-payment warning identify the below-cost exception

### Requirement: One persisted and reviewable sale-level justification

Any authorized seller SHALL be able to complete a valid-reference below-cost
exception with one mandatory persisted sale-level comment covering affected
lines, without an extra exception grant or per-line comments. Authorized later
sale consultation SHALL retain that comment. After commercial correction,
re-evaluate and have the seller confirm or update the same sale-level
justification, retaining change traceability. Zero-priced units and expired
stock SHALL NOT become eligible through this exception.

#### Scenario: Correction introduces another below-cost line
- **WHEN** an authorized correction introduces another affected line
- **THEN** renewed validation reviews the comparison and confirmation/update of the retained sale-level justification
- **AND** no separate comment is required for each line

### Requirement: No selling-screen notices for missing replacement references

Missing or outdated usable references SHALL NOT produce additional notices in
either selling interface, independently block selling, or require an
absence-only justification. Stale reference amounts or historical lot costs
SHALL NOT substitute for a valid replacement reference. Other valid-reference
below-cost lines SHALL still trigger their normal exception. Inventory SHALL
retain its previously approved missing-reference management.

#### Scenario: A former replacement reference expires
- **WHEN** a sale lacks a usable current reference
- **THEN** it does not add a selling-screen absence notice or require an absence-only comment
- **AND** the expired amount is not treated as a current cost for comparison

### Requirement: Sales leave stock free until handover

Saving, validation, advances and temporary previews SHALL NOT reserve sales
quantities or deduct physical stock. Sales SHALL nevertheless respect the
previously approved transfer reservations and other availability guards.
Validation SHALL NOT guarantee stock remains available until delivery.

#### Scenario: Another operation uses stock after validation
- **WHEN** eight pieces were validated without reservation and another eligible operation consumes some before handover
- **THEN** the earlier validation does not override current availability
- **AND** delivery must wait or the sale must be corrected under its remaining guards

### Requirement: Current free-stock checks without partial effects

Validation and handover SHALL check eligible freely available quantities in the
sale's store. Handover SHALL recheck current stock and dates. Insufficiency SHALL
NOT permit partial deduction, negative stock or silent substitution. Waiting
for replenishment or commercial correction SHALL retain the advance floor.

#### Scenario: Stock becomes insufficient after an advance
- **WHEN** the sale has an advance but cannot cover the full handover quantity
- **THEN** the advance does not authorize negative stock or partial handover
- **AND** correction cannot reduce the final payable total below collected money

### Requirement: Mandatory nearest-expiration-priority lot proposals

The system SHALL propose lots using nearest-expiration priority and show the
list before confirmation. Those proposed lots SHALL be mandatory, not manually
substituted by the seller. The list SHALL NOT reserve stock. An invalidated list
SHALL be regenerated and reviewed rather than silently swapping lots.
Technical tie/null-date and acknowledgement mechanics remain design matters.

#### Scenario: A seller prefers a later-expiring lot
- **WHEN** an earlier-expiring eligible lot is proposed
- **THEN** the seller cannot manually substitute a later-expiring lot through this workflow

#### Scenario: A proposed lot is depleted before confirmation
- **WHEN** the list can no longer be fulfilled from its proposed lots
- **THEN** confirmation is rejected and a regenerated list must be reviewed

### Requirement: One complete atomic handover

Each sale SHALL have one complete handover, not partial deliveries under the
same sale. Confirming SHALL atomically retain the sale's actual proposed lot
and base-piece allocations and applicable historical-cost evidence, deduct sold
pieces once, and preserve nonnegative stock and traceability. Unknown historical
cost SHALL remain distinct from zero or replacement cost. Exact retry/locking
guarantees require investigation, not an assumption of implemented correctness.

#### Scenario: Only six of ten boxes can be handed over
- **WHEN** the sale requires ten boxes but only six can be supplied
- **THEN** no partial handover under that sale is recorded
- **AND** stock is not partially deducted while the sale waits or is validly corrected

### Requirement: Preserve expiration-day selling boundaries

Existing stock MAY be sold on its expiration date, subject to other guards, but
SHALL NOT be sold from the following business date. Neither a below-cost comment,
a disabled required-date policy nor an earlier quotation/advance SHALL bypass
that restriction. Purchase receiving SHALL retain its stricter separate rule.

#### Scenario: A lot expires after the quotation was saved
- **WHEN** delivery is attempted on the day after the lot's expiration date
- **THEN** that lot is ineligible despite the earlier quotation or collected advance

### Requirement: Administrative credit and paid POS completion remain distinct

Credit sales SHALL belong to administration. An identified customer's
administrative sale MAY be handed over with a balance. POS completion SHALL
require full payment and complete handover. A saved POS draft need not already
be paid. Anonymous sales SHALL be fully paid before handover and SHALL NOT create
anonymous debt or a generic customer. Full administrative payment alone SHALL
NOT establish that physical delivery occurred.

#### Scenario: An identified buyer pays only an advance
- **WHEN** 50 of a 200 administrative sale is collected and the remaining guards hold
- **THEN** the identified buyer may receive the complete goods with 150 outstanding
- **AND** that credit operation is not offered as ordinary POS completion

#### Scenario: An anonymous sale remains unpaid
- **WHEN** handover is requested without full payment for an anonymous sale
- **THEN** handover is rejected without creating anonymous debt

### Requirement: Preserve historical identities and transaction conditions

Preserve quantities, conversions, agreed prices, discounts, retained tax rate and
amounts, payments, creator/action actors, store and lot relationships. Approved
customer, store and catalog label corrections SHALL appear according to their
existing historical-display contracts without replacing identities or rewriting
transaction quantities and amounts. Retirement SHALL NOT erase historical
identification. Consultation SHALL retain current authority and scope.

#### Scenario: A store or customer label is corrected after delivery
- **WHEN** an authorized correction changes that existing identity's display details
- **THEN** historical sales show the approved corrected details
- **AND** their quantities, payments and commercial amounts remain unchanged

### Requirement: Resolve unhanded-over sales before store retirement

Both store inactivation and archive SHALL require resolution of all
unhanded-over, uncancelled sales, including quotation drafts and validated
sales, in addition to prior stock/reception/transfer/shift guards. Retirement
SHALL NOT automatically cancel sales or refund advances.

#### Scenario: An otherwise empty store retains a quotation
- **WHEN** the store meets the earlier retirement guards but retains an uncancelled quotation draft
- **THEN** both retirement actions are blocked until the sale is resolved

### Requirement: Delivered-sale debt does not independently block store retirement

Outstanding debt on delivered sales SHALL NOT independently prohibit store
retirement. Preserve sale, customer, store and balance without automatic
settlement. Later collection routing SHALL remain for Collections/Cash; this
SHALL NOT authorize opening shifts or moving stock in an inactive store.

#### Scenario: All deliveries ended but a customer still owes money
- **WHEN** delivered-sale debt remains and every other store retirement guard is satisfied
- **THEN** that debt alone does not block inactivation or archive
- **AND** retirement creates no payment, settlement or reopened shift
