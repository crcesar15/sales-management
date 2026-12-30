# Cash Registers and Shifts Specification

## Purpose

Define the owner-approved baseline for register configuration, operational
authority, opening, physical cash movements, counting, daily closure, retained
history, corrections and bounded QR collection interfaces. This baseline describes
intended behavior.

## Approval and scope

In independent owner-facing session `ses_dea1252bfffe4kSo4t7A3tWkeR`, the owner
approved consolidated English content, separately approved six outcomes and four
existing-outcome refinements with initial classification/priority/preparation,
then explicitly authorized bounded publication on 2026-11-27.

Decisions remained in conversation during read-only discovery. Publication does
not authorize implementation, operational-data access, migrations, mutating
tests, agents, worktrees, commit, push, issue closure or OpenSpec archive.
Whole-system discovery, cross-module review and separate execution approval
remain required.

Preserve the ten prior capability contracts, particularly
[Collections/Debt](../collections-debt/spec.md),
[Sales/POS](../sales-pos/spec.md), [Stores](../stores/spec.md) and
[Users/Roles](../users-roles/spec.md), with the explicit refinements below.
Purchases retain their independent payment policy. See [discovery.md](discovery.md)
for evidence, gaps, approved ownership and verification limits.

The final decisions remove the default-register field and the initially accepted
Bs 5 tolerance. They restrict new sales collections to cash/QR and require
explicit exceptional closure for unresolved differences or QR incidents. The
later owner-approved QR amount rule supersedes the earlier excess-return
decision for new ordinary collections.

## Requirements

### Requirement: Global register configuration is separate from financial operations

Applicable register consultation, creation, editing and deletion permissions
SHALL authorize business-wide configuration administration independently of
operational assignments. They SHALL NOT grant global shift, cashier, collection
or financial-history access. Configuration MAY show occupancy to explain a guard
without exposing otherwise unauthorized financial details.

#### Scenario: A configuration manager administers another store
- **WHEN** a register editor assigned operationally only to A administers B's register
- **THEN** the configuration action does not independently grant B's shift details, money movements or closure authority

### Requirement: Close an open shift before register deactivation

A register SHALL NOT be deactivated while its shift is open. Closure SHALL follow
its own authority and guards. Deactivation SHALL prevent new shifts without
automatically closing a shift, cancelling sales or moving money. Preserve
authorized historical consultation.

#### Scenario: Retiring an occupied register
- **WHEN** an editor attempts to deactivate a register with an open shift
- **THEN** deactivation is rejected until that shift is validly closed

### Requirement: Any shift protects register existence

A register SHALL be deletable only without any shifts. Open, ordinarily closed
and exceptionally closed shifts SHALL all protect its existence. Retire a used
register by deactivation, not deletion of its history.

#### Scenario: All historical shifts are closed
- **WHEN** deletion targets a register with ten closed shifts
- **THEN** deletion is rejected despite the absence of an open shift

### Requirement: Store binding is protected from the first shift

The register's store SHALL become fixed with its first shift. Before any shift,
an authorized correction MAY change the store under remaining validations.
Moving physical equipment SHALL NOT relocate historical shifts or funds;
operation in another store SHALL require another register record.

#### Scenario: Equipment moves from A to B
- **WHEN** a register used in A is needed physically in B
- **THEN** its existing shifts retain A and a separate B register record is required

### Requirement: Remove the default-register preference

The intended register configuration and selection model SHALL NOT retain
`is_default` or introduce a replacement default preference.

#### Scenario: Choosing a register after default removal
- **WHEN** a cashier prepares to open a shift
- **THEN** selection follows eligible availability rather than a stored default flag

### Requirement: Current operational scope governs shift actions and history

Ordinary users SHALL consult and operate within current assigned-store scope and
applicable account/action authority. No assignments SHALL NOT mean global access.
Preserve the eligible superadministrator exception without bypassing business
guards. Inactive or archived stores SHALL NOT open shifts.

#### Scenario: A previously displayed store becomes ineligible
- **WHEN** a shift-opening request targets a now-inactive store
- **THEN** opening is rejected despite the earlier displayed option

### Requirement: Explicit authority for colleagues' shift consultation

Cashiers SHALL consult their own shifts under applicable access authority.
Consulting colleagues' shifts SHALL require explicit additional consultation
authority within permitted stores. Consultation SHALL need no open shift and
SHALL NOT grant mutations or independent sale access. Technical grant identifiers
remain for design; shift access SHALL NOT replace `sales.view_all`.

#### Scenario: A reader has only ordinary own-shift consultation
- **WHEN** that reader requests a colleague's financial shift history
- **THEN** ordinary consultation alone does not authorize it

### Requirement: Current account authority and blocked-cashier resolution

Current account, role and permission changes SHALL govern the next affected
request. Inactivation/archive SHALL NOT automatically count or close a drawer.
An authorized responsible actor SHALL resolve and exceptionally close the shift
in the same day without restoring the cashier's account. Preserve the original
cashier and actual closer; losing one permission SHALL NOT imply loss of every
other retained authority.

#### Scenario: The cashier is inactivated during a shift
- **WHEN** the original cashier can no longer operate
- **THEN** an authorized responsible actor may resolve the shift without reactivation or automatic closure

### Requirement: Preserve shift-safe membership and store retirement

An employee's store shift SHALL close before assignment removal, including bulk
replacement. Store retirement SHALL retain its prior all-shifts-closed guard.
A configured active register without an open shift SHALL NOT independently
block retirement.

#### Scenario: A replacement membership list omits the cashier
- **WHEN** that cashier still has an open shift in the store
- **THEN** assignment removal remains blocked until closure

### Requirement: Management grants do not replace access or business guards

Management authority SHALL be permission-based rather than restricted to a fixed
administrator role. Access to affected stores, shifts and transactions SHALL
remain necessary. Global register configuration SHALL NOT supply operational
management authority.

#### Scenario: A non-administrator holds management authority
- **WHEN** an eligible actor has the required management grant and applicable access
- **THEN** absence of a fixed administrator role alone does not prevent the authorized action

### Requirement: Exclusive open shifts per register and cashier

At most one shift SHALL be open per register and at most one per cashier across
the company, including different stores. A cashier SHALL close the previous
shift before opening another.

#### Scenario: A cashier assigned to A and B changes location
- **WHEN** the cashier still has an open shift in A
- **THEN** opening another shift in B is prohibited

### Requirement: Availability-based register selection

Present an existing personal open shift, subject to current authority, rather
than open another. Otherwise offer active, free registers in eligible authorized
stores. The only eligible register SHALL be preselected; with several, selection
SHALL be explicit and identify store, name and code. With none, opening SHALL
remain unavailable.

#### Scenario: Several registers are available
- **WHEN** a cashier without an open shift has multiple eligible choices
- **THEN** no default flag chooses among them and the cashier selects explicitly

### Requirement: Explicit opening with actual cashier-entered cash

Preselection SHALL NOT open a shift. The cashier SHALL enter the actual opening
cash received and explicitly confirm. At submission recheck account, grants,
assignments, active store/register and register/cashier availability.

#### Scenario: The preselected register becomes occupied
- **WHEN** another shift occupies it before confirmation
- **THEN** opening is rejected rather than sharing that register's shift

### Requirement: Independent openings and external owner pickup

Opening cash SHALL be independent of the previous closing count and SHALL NOT
carry automatically. The cashier closes first; subsequent owner pickup remains
an external procedure. No separate handover feature is required. Closure SHALL
NOT assert a verified owner receipt or pickup time.

#### Scenario: Yesterday closed with 105 and today opens with 30
- **WHEN** the cashier receives and enters 30 for the new shift
- **THEN** opening is 30 rather than yesterday's closing count
- **AND** the system does not claim to have verified the owner's intervening pickup

### Requirement: Separate shifts for cashier relief

Relief SHALL require closing the original cashier's shift and opening a separate
successor shift with cash actually received. Do not share, reassign or silently
transfer an open shift. Cash retained for successor opening SHALL NOT become a
second sale or collection.

#### Scenario: The successor receives the same physical drawer
- **WHEN** one cashier ends and another begins
- **THEN** they retain separate shifts and actual closing/opening counts

### Requirement: Auditable opening correction while open

An actor with `shift.manage` and applicable access MAY correct a verified
opening-input error while the shift is open. The correction SHALL require a reason
and retain original and corrected amounts, actor and actual correction time.
Recalculate expected cash without inventing physical movements or concealing a
genuine shortage.

#### Scenario: Thirty was entered as three hundred
- **WHEN** authorized review confirms actual opening cash of 30 rather than the entered 300
- **THEN** an explained correction uses 30 and retains the original 300 as evidence

### Requirement: Actual physical movements with own and colleague authority

Genuine cash entries/exits SHALL identify amount, mandatory reason and actor
against an open shift. Own-shift movements SHALL require `cash_movement.create`.
Other-shift movements SHALL additionally require `shift.manage` and authorized
access, retaining the original cashier.

#### Scenario: An authorized responsible actor removes cash for safekeeping
- **WHEN** 200 actually leaves another cashier's open drawer under both grants and applicable access
- **THEN** that drawer records the explained exit with its cashier and the registering actor separately identified

### Requirement: Other-drawer movements are not collection or return bypasses

An authorized actor documenting another drawer's physical movement SHALL NOT
need a separate personal shift for that act. The movement SHALL belong to the
drawer actually affected. Generic movements SHALL NOT replace customer
collections, disguise QR discrepancies or create fictitious difference
adjustments. Closed shifts SHALL NOT accept ordinary movements.

#### Scenario: A movement is used to disguise a customer collection
- **WHEN** an actor attempts to use generic cash entry instead of the required collection operation
- **THEN** movement authority does not bypass collection permissions or personal-shift requirements

### Requirement: Reasoned movement annulment and linked replacement

Correct erroneous movement records through mandatory-reason annulment with
retained visibly annulled original and a linked correct replacement when
applicable, not silent editing/deletion or invented opposite physical movements.
Require `cash_movement.create` plus `shift.manage` and applicable access, including
for one's own errors. A nonexistent movement SHALL NOT receive a fake replacement.

#### Scenario: Twenty actually left but two hundred was recorded
- **WHEN** an authorized actor corrects the error on an open shift
- **THEN** the 200 exit remains visibly annulled and the linked valid exit is 20
- **AND** no fictitious physical entry of 180 is created

### Requirement: Preserve ordinary collection authority and receiving attribution

Administrative advances/collections SHALL retain `sales.manage`, applicable
consultation/colleague authority and original-sale/receiving-location scope.
Every ordinary new cash/QR collection SHALL use the collector's own current open
shift. Preserve creator/origin store separately from collector/receiving store.
Retired-origin delivered debt SHALL remain collectible through an authorized
active receiving location under existing contracts.

#### Scenario: A colleague receives payment in another eligible location
- **WHEN** all original-sale and receiving-location access guards hold
- **THEN** the collector's actual current shift receives the ordinary collection without relocating the sale

### Requirement: Physical cash reconciliation without duplicate money

Expected physical cash SHALL use actual opening cash plus valid net physical
cash collections and entries, minus recorded actual exits. Include advances and
later debt collections; exclude QR, unpaid balances and documentary corrections
without fresh physical receipt. Preserve tendered/applied/change distinctions and
never count ordinary change twice. Do not import Purchase settlement policy.

#### Scenario: QR and a historical regularization coexist with current cash
- **WHEN** a shift opens with 30 and registers a historical omitted payment without new physical receipt
- **THEN** that regularization does not increase the drawer above 30
- **AND** current QR receipts do not increase physical expected cash either

### Requirement: Count first and review cash and QR separately

The closing interaction SHALL collect the physical count before revealing the
expected amount. The same review SHALL allow recounting and an explicit choice
of authorized exceptional closure when an unresolved difference remains. Review
payments, change, methods and movements without inventing a cause or creating a
movement to make the amounts match.

Review the set of attributable QR receipts against actual account/provider
confirmation, separately from physical cash and without requiring confirmation
of each ordinary receipt. If an unresolved QR difference is known only for the
set as a whole, retain it as QR evidence without assigning it to a receipt or
changing a genuine receipt. Cash equality SHALL NOT verify QR.

#### Scenario: Cash matches but the reviewed QR total differs
- **WHEN** the drawer count equals expected cash and the operator can confirm only an unresolved QR difference for the set
- **THEN** ordinary closure remains unavailable and authorized exceptional closure retains the QR difference separately with an explanation
- **AND** no receipt is selected or changed merely to record that difference

### Requirement: Ordinary closure without a cash tolerance

Ordinary closure SHALL require no unresolved cash difference and no unresolved
QR incident, in addition to other guards and applicable ordinary-close authority.
Any persistent nonzero cash difference or unresolved QR incident SHALL require
the explicit exceptional path. No Bs 5 tolerance remains. Possessing
`shift.manage` SHALL NOT silently disable ordinary-close controls.

#### Scenario: A small difference remains after review
- **WHEN** the unresolved cash difference is only 0.10
- **THEN** ordinary closure remains unavailable and exceptional authority is required

### Requirement: Explicit exceptional closure with real evidence

Exceptional closure SHALL require `shift.manage`, applicable access, actual
counted/expected amounts and retained differences/incidents, mandatory explanation
of review and closure decision, original cashier, actual closer and real
registration time. It SHALL NOT mark unconfirmed QR or unexplained differences
resolved. Authorized actors MAY exceptionally close their own shift; a second
approver is not mandatory.

#### Scenario: A responsible actor closes their own discrepant shift
- **WHEN** that actor has `shift.manage` and follows the explicit explained exceptional path
- **THEN** no second person is mandatory and the original difference remains visible

### Requirement: Exceptional closure for another absent or blocked cashier

A different responsible actor SHALL close an absent/blocked cashier's shift
exceptionally, with a mandatory reason even when cash matches. Register
configuration-edit authority SHALL NOT substitute for closure authority.

#### Scenario: Another actor closes a balanced drawer
- **WHEN** the cashier is absent and an authorized responsible actor closes it
- **THEN** the exceptional close identifies both actors and requires its reason despite zero cash difference

### Requirement: Reconciled ordinary closure after the opening business date

When all ordinary requirements are satisfied, passing into the next calendar day
in the shift's recorded timezone SHALL NOT require exceptional authority or a
reason by itself. Preserve the opening business date and record and show the
actual close date and time. An unknown historical opening date or timezone SHALL
NOT be inferred or treated as a known late shift.

Continue to escalate unresolved end-of-day cases to a responsible actor under
the applicable exceptional rules. Do not introduce routine next-day deferral,
automatic closure, fabricated or backdated closes, or reallocation between shifts.

#### Scenario: A reconciled shift closes after midnight
- **WHEN** a shift opened on the 12th closes at 00:15 on the 13th in its recorded timezone with all ordinary requirements satisfied
- **THEN** it may close ordinarily and retains the 12th as the opening business date and 00:15 on the 13th as the actual close time

#### Scenario: An unresolved difference requires escalation
- **WHEN** ordinary closure cannot proceed at the end of the day
- **THEN** the authorized actor follows the existing exceptional review and reason requirements without a false count

### Requirement: Resolve drafts before either closure path

Ordinary and exceptional closure SHALL require resolution of POS drafts.
The original cashier MAY complete or explicitly discard eligible drafts under
POS rules, retaining cancelled history. For an absent cashier, a responsible
actor with `shift.manage` and required store/shift/sale consultation access MAY
expressly cancel only unpaid, undelivered drafts with mandatory reason and
retained original/action actors.

The closing review SHALL distinguish eligible drafts from remaining blockers.
The operator MAY confirm the displayed eligible group in one explicit action,
separate from closing, under the existing applicable authority and reason rules.
Revalidate the confirmed group before applying any discard. If any member is no
longer eligible, discard none, show the updated list and require a new confirmation.
Do not automatically cancel on Close, take over checkout, relocate drafts or
dispose of paid/delivered sales through this exception.

#### Scenario: An absent cashier left two eligible drafts and a blocker
- **WHEN** an authorized responsible actor confirms the two eligible drafts with a reason before exceptional closure
- **THEN** both cancelled records remain, the blocker still prevents close, and no checkout takeover or automatic financial/stock movement is inferred

#### Scenario: One confirmed draft becomes ineligible
- **WHEN** a member of the displayed group has a recorded collection by the time the group is confirmed
- **THEN** no draft in that group is discarded and the operator must review the updated list

### Requirement: Preserve real differences without inferred fault or debt

A difference SHALL NOT establish employee fault, payroll deduction or customer
debt. Paid POS sales SHALL NOT automatically become credit. Preserve commercial
handover, paid-buyer and cancellation/reopening guards. Closed shifts SHALL NOT
be silently reopened or rewritten.

#### Scenario: A real cash shortage persists
- **WHEN** authorized exceptional closure records a shortage
- **THEN** the amount remains visible without automatically charging an employee or customer

### Requirement: Explicit post-close documentary clarification

Later-discovered errors SHALL remain correctable through explicit linked
documentary clarification, not permission to postpone known errors. Preserve
original close figures separately from subsequently corrected evidence, actor,
reason and actual correction date. Do not change today's expected physical cash
without a new actual receipt/exit.

#### Scenario: A small movement-input error is found after closure
- **WHEN** a one-unit historical discrepancy is explained by a verified input error
- **THEN** a later clarification can explain it without replacing the original close or moving money today

### Requirement: Retained opening and movement evidence after closure

Historical opening/movement correction SHALL retain original/corrected opening
evidence or a visibly annulled original movement and linked replacement.
Require `shift.manage` for opening and additionally `cash_movement.create` for
movements, with applicable access. Pure documentary corrections SHALL NOT require
a current personal shift or insert ordinary physical movements into a closed one.

#### Scenario: A closed shift's opening amount was mistyped
- **WHEN** an authorized actor records the subsequent verified correction
- **THEN** original opening/close figures remain and the explanation identifies the corrected evidence separately

### Requirement: Historical collection application retains receiving custody

For a real historical payment applied to the wrong sale of the same customer,
preserve original receiving shift/custody, visibly annul the erroneous application
and link the correct replacement. Identify original collector/date separately
from correcting actor/actual time. Require additional collection-annulment
authority and access to both sales and the affected record. This documentary
correction SHALL need no current personal shift and SHALL NOT create another
physical receipt/refund or unrestricted cross-customer reassignment.

#### Scenario: Yesterday's forty was applied to B rather than A
- **WHEN** authorized correction restores the correct same-customer sale application
- **THEN** yesterday's real receiving attribution remains without counting 40 as today's new cash

### Requirement: Separate regularization for omitted historical cash

A verified omitted cash collection SHALL use explicit historical regularization,
not ordinary backdated drawer movement. Confirm actual receipt and inclusion in
the historical count, apply it to the correct sale and preserve effective date,
actual registration and affected receiving shift/close. Require `sales.manage`,
additional financial-correction authority and applicable access. The registering
actor SHALL have their own current open shift as registration context, without
adding fresh cash. Preserve original close plus clarification; do not infer
carryover into today's opening or invent a payment from unidentified overage.

#### Scenario: Yesterday's five was omitted and today opens independently
- **WHEN** a verified historical five-unit payment is regularized while today's actual opening is 30
- **THEN** the sale balance decreases by five but today's expected drawer does not become 35

### Requirement: Distinguish snapshots, corrected applications and new cash flows

Historical presentation and reporting SHALL distinguish original close snapshots,
subsequent financial/application corrections and actual new cash flows. Exact
representation, new grant identifiers, precision, retries, concurrency and legacy
compatibility remain investigation, not inferred implementation rules.

#### Scenario: A report displays a corrected historical turn
- **WHEN** subsequent clarification exists
- **THEN** the report does not silently describe recalculated evidence as the original close

### Requirement: Cash and QR only for new sales collections

New administrative Sales/POS collections SHALL support cash and QR, not bank
transfer or debit/credit-card options. Purchases SHALL remain unaffected.
Historical financial evidence SHALL NOT be erased to enforce new eligibility.

#### Scenario: A supplier is paid by another method
- **WHEN** Purchases uses its independently authorized payment policy
- **THEN** the Sales cash/QR restriction does not prohibit that supplier payment

### Requirement: Fixed-amount QR per collection operation

The desired QR SHALL be per operation with an amount the payer cannot edit,
including an authorized partial administrative collection or QR component.
Provider capability requires investigation; no generation, contracting or
integration is authorized by this baseline. Confirmation SHALL remain manual
unless separately revised. Do not assume expiration, single-success or retry
guarantees without provider evidence.

#### Scenario: An authorized partial collection is thirty
- **WHEN** the debt is ninety but the approved current collection is thirty
- **THEN** its intended fixed QR amount is thirty rather than the full debt

### Requirement: Distinguish retries from additional QR transfers

An authorized identical retry of an accepted operation SHALL NOT create
another receipt or apply debt twice. A distinct external transfer against a
settled sale SHALL NOT be registered as a new ordinary collection or disguised
as a drawer movement. Handle the discrepancy outside ordinary collection;
this rule introduces no return workflow. See
[Collections/Debt](../collections-debt/spec.md#requirement-bound-new-ordinary-qr-collections).

#### Scenario: Ninety is transferred twice for a ninety-unit balance
- **WHEN** the first transfer has settled the sale and a second distinct transfer is submitted
- **THEN** the ordinary collection is rejected, without another receipt or cash movement
- **AND** a matching retry of the first accepted operation does not create another receipt

### Requirement: Preserve historical QR excess in shift evidence

Maintain existing receipt identities and amounts in authorized historical
readers. The new collection cap SHALL NOT rewrite saved closing snapshots or
suppress distinct existing evidence that otherwise belongs in shift review.

#### Scenario: A prior close contains actual QR excess
- **WHEN** a recorded closing snapshot includes receipt, application and excess amounts
- **THEN** the original snapshot and receipt evidence remain unchanged
