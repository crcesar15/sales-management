# Collections and Debt Specification

## Purpose

Define the owner-approved baseline for administrative advances, delivered-sale
debt, collections, payment evidence, correction, debt consultation and electronic
excess returns in the existing product. This is intended behavior, not verified
implementation.

## Approval and scope

The owner approved the consolidated English content, then separately approved
four new outcomes and two existing-outcome refinements with classification,
initial priority and preparation, then explicitly authorized publication on
2026-11-23. Decisions remained in conversation during read-only discovery.

Publication does not authorize application implementation, operational-data
access, cleanup, migrations, mutating tests, agents, commit, push, issue closure
or OpenSpec archive. Whole-system discovery, cross-module review and later
separate execution authorization remain required.

Preserve all nine prior capability contracts, particularly
[Sales/POS](../sales-pos/spec.md), [Customers](../customers/spec.md),
[Stores](../stores/spec.md) and [Users/Roles](../users-roles/spec.md).
Supplier-payable rules in [Purchase Orders](../purchase-orders/spec.md) remain
independent. Cash/Shift requirements below are bounded collection interfaces,
not a complete baseline for that next module. Complete product returns, fiscal
documents and bank integration are not introduced.
See [discovery.md](discovery.md) for evidence, gaps and explicit deferrals.

Subsequent owner-approved [Cash/Shift discovery](../cash-registers-shifts/spec.md)
narrows new Sales/POS collections to cash/QR, resolves historical correction and
omitted-cash attribution, requires exceptional closure for any unresolved cash
difference or QR incident without a tolerance, and requires complete QR-only
excess returns. These bounded refinements do not change Purchases or establish
provider feasibility, automatic confirmation or implementation approval.

## Requirements

### Requirement: Cash and QR eligibility is independent from Purchases

New administrative Sales/POS collections SHALL support cash and QR only, not bank
transfer or debit/credit-card options. Purchase payments SHALL retain their
independent policy. Preserve historical financial evidence rather than deleting
old-method records to enforce new eligibility. The desired payer-noneditable
per-operation QR requires provider feasibility investigation; confirmation SHALL
remain manual unless separately revised.

#### Scenario: A direct collection request selects a removed method
- **WHEN** a new Sales collection submits transfer or card instead of cash/QR
- **THEN** new collection eligibility rejects it without deleting historical payments
- **AND** this restriction does not redefine supplier-payment methods

### Requirement: Distinguish undelivered balances from delivered debt

Administrative sales MAY receive advances after validation and before handover.
Before handover, unpaid value SHALL be shown as a pending balance on an
undelivered sale, not debt for delivered goods. Complete handover SHALL create
the identified customer's debt for the remainder only, without counting advances
twice. Full prepayment SHALL create no debt at handover.

#### Scenario: An advance precedes delivery
- **WHEN** a validated administrative sale totals 200 and receives an advance of 50
- **THEN** its undelivered pending balance is 150
- **AND** complete handover creates delivered debt of 150, not 200
- **AND** a subsequent valid collection of 60 leaves 90

#### Scenario: Full prepayment precedes delivery
- **WHEN** the full 200 is paid before handover
- **THEN** handover creates no remaining customer debt
- **AND** full payment alone does not establish that handover already occurred

### Requirement: Independent delivery and payment positions

The system SHALL distinguish unpaid, partially paid and fully paid positions
independently from physical delivery. Corrections to payment records SHALL
recalculate financial positions without changing the fact of delivery or
commercially reopening delivered sales.

#### Scenario: A settled delivered sale has an erroneous payment corrected
- **WHEN** an authorized correction changes valid paid amounts and leaves a genuine balance
- **THEN** the remaining financial position reflects that balance
- **AND** products, prices and completed delivery are not rewritten or repeated

### Requirement: Preserve administrative credit and paid POS boundaries

Credit SHALL remain administrative. POS completion SHALL require full payment
and complete handover. Anonymous sales SHALL require full payment before
handover and SHALL NOT create anonymous debt. Existing zero-total draft and
pre-handover commercial-correction guards SHALL remain applicable.

#### Scenario: A paid POS shift has a cash shortage
- **WHEN** a shift's counted cash is less than expected
- **THEN** that difference does not automatically convert paid POS sales to credit
- **AND** no anonymous customer debt is created

### Requirement: Existing management and consultation authority for collections

Administrative advances and later collections SHALL retain `sales.manage`
authority, together with applicable consultation authority and access to the
sale. Consulting colleagues' sales SHALL require `sales.view_all`.
Consultation, POS access, customer access or the debt warning alone SHALL NOT
authorize collection. Current roles, assignments and account eligibility SHALL
apply under the Users/Roles baseline.

#### Scenario: A reader can see but not collect a sale
- **WHEN** an actor can consult a colleague's sale but lacks administrative sales-management authority
- **THEN** consultation does not authorize recording a collection

### Requirement: Colleague collections preserve creator and collector

An authorized colleague within scope SHALL be able to collect an administrative
sale without its creator being present. The sale's original creator SHALL remain
identified, and every payment SHALL identify its actual registering actor.
Preserve the approved superadministrator scope exception without business-guard
bypass. Administrative collection SHALL NOT bypass POS-origin continuation rules.

#### Scenario: Another employee receives the customer's payment
- **WHEN** Ana created an administrative sale and authorized Bruno collects it
- **THEN** Ana remains its creator and Bruno is identified on the collection
- **AND** this does not permit Bruno to take over Ana's POS draft

### Requirement: Current collector shift for every collection method

Every ordinary new cash or QR collection SHALL require the collector's own
current open shift. It SHALL use the actual receiving shift, not require the
original sale shift to remain open. QR amounts SHALL belong to payment history
without increasing physical cash. The explicitly authorized historical
documentary-correction and omitted-cash regularization rules below SHALL remain
distinct from a new physical receipt.

#### Scenario: A later QR collection follows the original sale shift
- **WHEN** Bruno records a confirmed QR collection against an eligible administrative sale
- **THEN** Bruno needs his own current open shift
- **AND** the original sale shift is not reopened or silently modified
- **AND** the electronic amount does not become physical cash

### Requirement: Separate original sale store and receiving store

A collection MAY occur in another eligible active store when the actor is
authorized both to access and collect the original sale and to operate at the
receiving location. Preserve the sale's fixed original store and identify the
receiving store through the actual collector shift. An open shift SHALL NOT
grant otherwise unauthorized sale access.

#### Scenario: A customer pays in another authorized store
- **WHEN** an actor authorized for a sale in A receives its payment in an authorized active B shift
- **THEN** the sale remains in A and the collection identifies B as receiving location
- **AND** no sale relocation or unrelated store access is inferred

### Requirement: Collect existing debt after customer or origin-store retirement

Existing debt SHALL remain collectible for inactive or archived customers
without recovery. Delivered-sale debt from inactive or archived origin stores
MAY be collected through another authorized active receiving store and current
collector shift. Preserve customer, sale and origin-store identification.
Retirement SHALL NOT itself create payments or settlement, and SHALL NOT permit
opening shifts or moving stock in a retired store.

#### Scenario: The origin store is archived
- **WHEN** A is archived with delivered debt and an authorized collector operates in active B
- **THEN** collection may occur in B without restoring A or its retired customer
- **AND** the original sale, customer and A identification remain preserved

### Requirement: One sale per collection application

Each collection SHALL apply to one specific sale. Paying several sales SHALL
require separate collection operations. Do not introduce grouped payments,
automatic allocation across sales or an unallocated customer credit account.

#### Scenario: One customer pays against two sales
- **WHEN** a customer owes 150 and 100 on separate sales and pays 180 toward both
- **THEN** separate collections may apply 150 to the first and 30 to the second
- **AND** the second retains 70 without a shared unallocated payment

### Requirement: Positive bounded partial collections

Amounts applied to a sale SHALL be positive and SHALL NOT exceed its remaining
balance. Multiple partial collections SHALL be permitted. Valid paid totals
SHALL exclude annulled records and unapplied electronic excess amounts.
Approved collection-rounding differences SHALL be distinguished from sale
application and actual electronic excess under the requirement below.

#### Scenario: A partial payment reduces a genuine debt
- **WHEN** a sale has debt of 90 and receives a valid applied payment of 40
- **THEN** 50 remains outstanding
- **AND** zero, negative or excessive applied amounts are not accepted

### Requirement: Current collection precision and separate rounding settlement

New collections SHALL use current configured precision without recalculating
previous sale prices, costs or totals merely because payment is registered.
Collection amounts SHALL round upward when discarded fractional digits remain,
not add an increment to an exact amount. Collecting 10.13 against an older
10.125 balance at two decimals SHALL settle the debt with an identifiable 0.005
rounding difference, not excess pending return. Preserve actual receipt and
application evidence, historical amounts and original closes; do not treat
rounding as cash-close tolerance. Real QR excess SHALL retain its separate
complete QR-only return rules. Representation and partial-payment arithmetic
remain investigation rather than an invented storage/accounting algorithm.

#### Scenario: A new collection uses more decimals than the saved sale
- **WHEN** an unchanged 10.12 balance is collected at three-decimal precision
- **THEN** it can be collected as 10.120 without repricing the old sale

#### Scenario: A fraction below half a cent remains
- **WHEN** a collection calculation is 10.121 at two-decimal precision
- **THEN** collect 10.13, while an exact 10.120 remains 10.12

#### Scenario: Reduced precision settles an older balance
- **WHEN** the debt is 10.125 and collection at two decimals is 10.13
- **THEN** the debt is settled and the distinct rounding difference is 0.005
- **AND** that difference is not an actual QR excess awaiting return

### Requirement: Retained cash tender and calculated change

Cash collections SHALL retain applied amount, cash tendered and calculated
change. Net cash actually retained SHALL increase physical cash; distinguish
the sale application from any approved identifiable rounding difference.
Ordinary change SHALL NOT be treated as a payment refund,
unallocated credit or another receipt.

#### Scenario: A customer tenders more cash than the debt
- **WHEN** debt is 90 and the customer tenders 100 cash
- **THEN** 90 is applied, 10 is recorded as change and net cash increases by 90
- **AND** no customer credit of 10 is created

### Requirement: Effective date separate from actual registration

Each payment SHALL retain its effective date separately from the actual system
registration timestamp. Effective dates MAY be past or current, not future.
Preserve the registering actor and current shift without inserting movements
into a prior closed shift. This SHALL NOT authorize receiving cash outside a
shift; omitted historical cash needs separate reconciliation treatment.

#### Scenario: An earlier QR receipt is manually registered today
- **WHEN** a Monday QR receipt is verified and manually registered on Tuesday
- **THEN** its effective date may be Monday while registration remains Tuesday
- **AND** the registering actor and current shift remain identified
- **AND** Monday's closed shift is not rewritten

### Requirement: Optional reference and supporting proof

Reference and supporting proof SHALL be optional per payment. Retain proof when
provided without treating an attachment alone as payment confirmation.

#### Scenario: A verified payment has no attachment
- **WHEN** an otherwise valid verified collection has no reference or proof file
- **THEN** those omissions alone do not prevent registration
- **AND** a supplied screenshot alone does not establish successful receipt

### Requirement: Manual electronic confirmation

Before a collection is recorded as confirmed, QR payments SHALL require manual
verification of the actual amount and successful receipt or approval through the
relevant account or provider. A customer assertion or screenshot alone SHALL
NOT suffice. No bank connection, automatic import or automatic bank transfer is
assumed.

#### Scenario: The customer's claimed QR receipt cannot be confirmed
- **WHEN** the customer claims a QR payment but the operator cannot verify its actual receipt
- **THEN** the claim alone does not authorize registering it as confirmed payment

### Requirement: Existing administrative Sales consultation path

The system SHALL use administrative Sales, including its delivered-debt filter, rather than add
a dedicated Collections section or customer current account. Show each sale's
total, valid paid amount and remaining balance, with customer/name and
identification search and access to payment history. Distinguish undelivered
pending balances from delivered debt.

#### Scenario: A collector locates a customer's delivered debt
- **WHEN** an authorized actor searches by customer identification and filters delivered debt
- **THEN** matching authorized sales show their totals, valid paid amounts and balances
- **AND** an undelivered quotation is not represented as delivered debt

### Requirement: Scoped history independent of collection eligibility

Consultation SHALL require no open shift and SHALL preserve ordinary sale/store
access scope and retired identities under existing contracts. History SHALL
identify payment dates, actors, shifts, methods, amounts, evidence and annulments.
Consultation SHALL NOT independently authorize mutation or disclose out-of-scope
sales through detailed history.

#### Scenario: An authorized reader has no open shift
- **WHEN** that reader consults payment history within scope
- **THEN** history remains consultable without opening a shift
- **AND** registering a new collection still requires the applicable authority and shift

### Requirement: Informational company-wide customer debt warning

Selecting an identified customer for a new administrative or POS sale SHALL
show the customer's current total delivered debt to the company across all
stores. Changing customer SHALL update the warning. Anonymous sales SHALL NOT
inherit another customer's debt.

#### Scenario: A customer owes another store
- **WHEN** a seller in B selects a customer who owes 150 in A
- **THEN** the warning includes that 150 in the company-wide debt total
- **AND** the amount is not described as debt only in B

### Requirement: Aggregate warning does not grant global operational access

The company-wide warning SHALL be an explicit aggregate-visibility exception,
not authorization to open or collect otherwise inaccessible sales. Preserve
ordinary detailed-history and action scope separately.

#### Scenario: A seller cannot open a foreign-store sale
- **WHEN** the aggregate warning includes an inaccessible A sale's debt
- **THEN** seeing the total does not grant access to that sale or authority to collect it

### Requirement: Existing debt does not automatically prohibit new credit

The warning SHALL remain informational. Existing debt alone SHALL NOT
automatically block another administrative credit sale, require collection of
previous debt or an additional override grant. No credit limit is introduced.
The authorized seller SHALL decide under remaining validations. New POS sales
SHALL still be fully paid at completion.

#### Scenario: An indebted customer requests a new sale
- **WHEN** a customer with debt of 150 requests an otherwise eligible administrative credit sale of 200
- **THEN** the warning informs the seller without automatically prohibiting the sale
- **AND** the same customer must fully pay a new POS purchase before its completion

### Requirement: No overdue inference or debt forgiveness in this flow

Manage balances without agreed due dates or automatic overdue classification.
Do not infer interest, penalties or sales blocks from elapsed time. This flow
SHALL NOT include write-offs, forgiveness or negotiated debt reduction disguised
as collection.

#### Scenario: A customer asks to settle for less
- **WHEN** a customer owes 150 and actually pays 100 while asking to forgive the remainder
- **THEN** the flow records 100 collected and retains 50 pending
- **AND** it does not generate a fictitious 150 payment or silently erase the remainder

### Requirement: Sale history instead of a separate collection receipt

Sale history SHALL suffice for this scope; no separate customer receipt feature
is required. This SHALL NOT imply a fiscal document, public receipt link or
approval of historical receipt plans.

#### Scenario: Reviewing an earlier payment
- **WHEN** an authorized actor needs evidence of an earlier collection
- **THEN** the sale payment history retains the agreed information
- **AND** a separate receipt application is not required by this baseline

### Requirement: Reasoned annulment with retained original and replacement

Correct an identified erroneous payment by annulling it with a mandatory reason
and retaining the original visibly as annulled. Exclude it from valid paid totals
and link any correct replacement. Preserve actors, registration dates and
correction relationships. Annulment SHALL NOT represent physical repayment or
rewrite the commercial sale.

#### Scenario: An incorrect amount is replaced
- **WHEN** 60 was recorded although only 40 was paid against debt of 150
- **THEN** authorized reasoned annulment retains the 60 record as annulled
- **AND** its linked valid replacement of 40 leaves debt of 110
- **AND** no physical refund is inferred

### Requirement: Additional annulment authority

Annulment SHALL require authority additional to ordinary collection authority.
An authorized responsible actor MAY correct their own or a colleague's record
within scope without requiring a fixed administrator role.

#### Scenario: A collector lacks annulment authority
- **WHEN** an actor may register collections but lacks the additional annulment authority
- **THEN** ordinary collection permission does not authorize annulling a payment

### Requirement: Correct identified errors before shift closure

Resolve identified payment-record errors before closing. This SHALL NOT require
inventing a correction or changing a valid sale when a real unexplained
difference persists.

#### Scenario: An error is discovered while the shift is open
- **WHEN** the operator identifies a specific payment recorded as 60 instead of the actual 40
- **THEN** the error is resolved through the authorized correction mechanism before closing
- **AND** a genuine unrelated shortage is not concealed through that correction

### Requirement: Permit traceable corrections discovered after closure

Errors discovered after closure SHALL remain correctable under the additional
authority and access guards. A balanced drawer SHALL NOT establish correct sale
allocation. Do not charge the customer again or manufacture a new physical
receipt or refund. Same-customer examples SHALL NOT authorize unrestricted
reassignment between customers.

For a purely documentary correction of a real historical receipt applied to the
wrong sale of the same customer, preserve the original receiving shift/custody
and link the visibly annulled application and correct replacement. Identify
original collector/date separately from correcting actor/actual date. Require
additional annulment authority and access to both sales and the affected record.
This correction SHALL NOT require a current personal shift or count as fresh
physical cash today.

#### Scenario: Balanced cash was applied to the wrong sale
- **WHEN** yesterday's real 40 payment was recorded against B instead of A for the same customer
- **THEN** authorized correction may restore the correct sale balances after closure
- **AND** the customer does not pay again and the 40 is not counted as today's new cash

### Requirement: Preserve original closes and commercial guards

Preserve the original close and link subsequent correction evidence, including
responsible actor, reason, registration date and original/replacement records.
Do not silently reopen or rewrite closed figures. Payment annulment SHALL NOT
automatically unlock commercial reopening, cancellation or buyer reassignment
under existing Sales rules.

#### Scenario: A later correction affects a previously closed record
- **WHEN** an authorized payment correction is recorded after a close
- **THEN** the original close remains identifiable with its original figures
- **AND** the correction is explicitly linked rather than silently replacing history

### Requirement: Verified omitted historical cash uses explicit regularization

An omitted historical cash collection SHALL require confirmation of actual
receipt and inclusion in its historical count, application to the correct sale,
effective date distinct from actual registration, and links to the affected
receiving shift/close. Require `sales.manage`, additional financial-correction
authority and applicable sale/shift access. The registering actor SHALL have
their own current open shift as registration context, without adding fresh cash.
Preserve original close figures plus later clarification; do not insert ordinary
movements into the closed shift or infer that yesterday's funds belong to today's
independent opening. Owner pickup remains external, not verified by the system.

#### Scenario: A historical five-unit overage is identified as an omitted payment
- **WHEN** the real payment and its inclusion in yesterday's count are confirmed and today's actual opening is thirty
- **THEN** authorized regularization reduces the correct sale's balance by five
- **AND** today's drawer does not receive a fictitious five or become thirty-five
- **AND** yesterday's original close remains with a linked clarification

### Requirement: Net cash reconciliation interface

Expected physical cash SHALL consist of opening cash plus net cash collections
and recorded cash entries, minus recorded cash exits. Include cash advances and
later debt collections; exclude electronic methods and uncollected sale
balances. Do not count ordinary change as a second receipt.

#### Scenario: Electronic sales coexist with cash collections
- **WHEN** opening cash is 50, POS cash receipts are 100, QR receipts are 80, a cash debt collection is 40 and a recorded cash exit is 10
- **THEN** expected physical cash is 180
- **AND** QR and uncollected balances are not added to the drawer

### Requirement: Count before expected and review every difference

The system SHALL collect the physical cash count before revealing the expected amount, following the existing
POS interaction. Review every discrepancy before closing by recounting and
inspecting payments, change, methods and movements. Correct identified errors
through the authorized mechanism; do not invent their cause.

#### Scenario: A count is twenty below expected
- **WHEN** expected cash is 180 and the initial physical count is 160
- **THEN** the operator recounts and reviews the relevant records before closing
- **AND** a corrected count or identified record error is distinguished from a persistent real shortage

### Requirement: Explained real differences may remain at close

If a genuine shortage or overage persists after review, the system SHALL permit
only explicit exceptional closure under `shift.manage` and applicable access,
with actual count, expected amount, difference and mandatory explanation of
review and closure decision. No cash tolerance remains: even a small unresolved
difference blocks ordinary closure. Do not invent movements or false counts to
force zero. Close in the day under the Cash/Shift operating agreement.

#### Scenario: Review does not identify the missing cash
- **WHEN** 180 is expected, 160 is actually present and review cannot identify the cause
- **THEN** authorized exceptional closure may retain the actual 160, expected 180 and shortage of 20 with an explanation
- **AND** the explanation does not erase the shortage

### Requirement: A drawer difference does not establish client debt or fault

A shortage SHALL NOT automatically establish fault, an employee deduction or
customer debt. Do not distribute it among valid sales or automatically convert
paid POS sales to credit.

#### Scenario: A paid POS day ends with missing cash
- **WHEN** paid POS cash records total 100 but only 80 is present without other relevant movements
- **THEN** the remaining shortage is investigated and retained under the close rules
- **AND** no customer's debt or automatic employee deduction of 20 is created

### Requirement: Review electronic collections separately

Review QR separately against actual account/provider confirmation. Physical cash
equality SHALL NOT verify QR. An unresolved QR incident SHALL block ordinary
closure and require explicit explained exceptional closure under `shift.manage`
and applicable access in that day. That close SHALL NOT establish successful
payment confirmation or resolve the incident automatically. A responsible actor
may exceptionally close their own turn without a mandatory second approver.
This deliberately refines the earlier absence of an electronic close gate.

#### Scenario: Cash matches but an electronic amount differs
- **WHEN** physical cash matches while a recorded QR of 100 has confirmed receipt of only 80
- **THEN** the electronic discrepancy requires investigation and authorized correction
- **AND** cash equality does not confirm the claimed 100

### Requirement: Preserve electronic receipt excess separately

When a QR receipt exceeds sale debt, the system SHALL preserve actual receipt, amount
applied and excess separately. Settle the sale independently of the pending
return. Do not discard the excess, create automatic customer credit, allocate
it to another sale or annul the valid applied amount.

Two distinct actual successful QR receipts SHALL remain distinct from repeated
notices of one transaction. A real second receipt beyond the balance SHALL
remain excess pending return; repeated notices alone SHALL NOT fabricate excess.

#### Scenario: A QR receipt exceeds the outstanding debt
- **WHEN** confirmed receipt is 100 against debt of 90
- **THEN** 90 settles the sale and 10 remains identified as pending return
- **AND** the full 100 receipt and its disposition remain traceable

### Requirement: Separate real return of an electronic excess

Return the complete outstanding QR excess through one separate traceable actual
confirmed QR operation. The flow SHALL NOT offer voluntary partial returns or a
cash alternative. The excess SHALL remain pending until actual repayment is
verified and recorded. A request, failed or pending attempt SHALL NOT establish
completed return; verify the previous attempt before retry to avoid duplication.
No automatic bank execution or product-return workflow is introduced. Provider
anomalies and erroneous-return-record correction remain investigation.

#### Scenario: A return is requested but has not occurred
- **WHEN** return of the 10 excess is requested but no actual repayment has been recorded
- **THEN** the 10 remains pending return
- **AND** the valid 90 sale payment remains settled

### Requirement: Independent return authority and current responsible shift

Require specific excess-return authority independent of collection and annulment
authority. The responsible actor SHALL have access to the original transaction
and their own open shift in an authorized active store for the actual QR return.
Link it to original receipt/excess and current shift; preserve previous closes.
QR returns SHALL NOT be physical cash exits or a second reduction of sale debt.

#### Scenario: A later responsible actor returns an excess
- **WHEN** Carla has return authority, original transaction access and her own eligible open shift after yesterday's receiving shift closed
- **THEN** the actual return may be recorded against her current shift with original links
- **AND** yesterday is not reopened and no second debt reduction or fictitious cash exit is posted
