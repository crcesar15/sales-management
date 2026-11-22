# Stores Specification

## Purpose

Define the owner-approved baseline for store registration, identity corrections,
global administration, employee assignments, retirement, restoration and bounded
operational interfaces. This is intended behavior, not verified implementation.

## Approval and scope

The owner approved the consolidated English content and then separately approved
STO-01–STO-03 and four existing-outcome refinements, including classification,
initial priority and preparation. After leaving Plan mode, the owner explicitly
authorized publication on 2026-11-22.

Publication does not authorize implementation, operational-data access, cleanup,
migrations, mutating tests, commit, push, issue closure or OpenSpec archive.
Whole-system discovery, cross-module review and separate execution authorization
remain required. See [discovery.md](discovery.md) for evidence and deferrals.

This baseline preserves the approved [catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md),
[purchase-order](../purchase-orders/spec.md),
[reception](../purchase-receptions/spec.md),
[inventory/lot](../inventory-lots/spec.md) and
[Users/Roles](../users-roles/spec.md) contracts. It resolves store retirement
guards, not complete Customers, Sales/POS, collections or Cash/Shift workflows.

## Requirements

### Requirement: Minimum store registration

A store SHALL be registrable as active with only its name and code. Address,
city, state, postal code, phone and email SHALL remain optional.

#### Scenario: Preparing an operational store without contact details
- **WHEN** an authorized creator supplies an eligible name and code without address or contact fields
- **THEN** the store may be registered as active
- **AND** missing optional details do not independently prevent activation

### Requirement: Unique normalized store names

Store names SHALL be unique, comparing without letter-case differences, accents,
leading/trailing spaces or repeated internal spaces. The chosen display spelling
SHALL be retained.

#### Scenario: An equivalent name uses different spelling presentation
- **WHEN** a store named "Tienda Álvarez" already exists
- **THEN** registering another as " TIENDA  ALVAREZ " is rejected as a duplicate
- **AND** normalization for comparison does not replace the chosen display spelling

### Requirement: Unique codes and reserved store identities

Store codes SHALL be unique. Inactive and archived stores SHALL continue to
reserve both their names and codes. Additional code-normalization rules beyond
confirmed uniqueness remain deferred.

#### Scenario: Reusing a retired store's identity
- **WHEN** a different store attempts to use an archived store's name or code
- **THEN** saving the duplicate is rejected
- **AND** archiving or inactivating the original does not release its identity

### Requirement: Correctable store identity labels in existing sales

Authorized actors SHALL be able to correct store names and codes subject to
uniqueness. Corrections SHALL retain the store identity and appear in existing
sales without rewriting transaction quantities or amounts.

#### Scenario: Correcting a store code after sales
- **WHEN** an authorized editor corrects a store's code after sales exist
- **THEN** existing sales display the corrected code for that same store
- **AND** the correction does not replace the store or alter sale amounts or quantities

### Requirement: Global store administration under applicable action authority

Applicable store-management action permissions SHALL authorize administration of
all stores independently of the actor's operational assignments. This authority
SHALL NOT independently grant inventory, reception, transfer or sales operations.

#### Scenario: An editor is not assigned to the managed store
- **WHEN** an actor has the applicable store-edit authority but no assignment to B
- **THEN** that absence alone does not prohibit administration of B
- **AND** store editing does not supply missing operational action permissions

### Requirement: Store membership authority and authorized self-assignment

Store-edit authority SHALL include adding and removing employees, including
assigning the editor to the store without a previous assignment. The user-side
assignment interface SHALL remain available under its applicable authority.
Equivalent business guards SHALL apply across assignment paths without merging
their applicable permissions.

#### Scenario: A delegated store editor assigns themselves
- **WHEN** an eligible actor authorized to edit a store assigns themselves to it
- **THEN** no prior assignment or additional user-edit authority is required for that store-side action
- **AND** resulting operational access still requires applicable action permissions

### Requirement: Active non-archived employees for new assignments

Only active, non-archived employees SHALL be newly assigned to stores.
Assignment SHALL NOT activate an account or change its global cumulative roles.

#### Scenario: An inactive employee is submitted directly
- **WHEN** a new assignment submits an inactive or archived employee's existing identifier
- **THEN** the assignment is rejected despite that identifier existing
- **AND** assigning an eligible employee does not alter their account state or roles

### Requirement: Close an employee's store shift before assignment removal

An employee's open shift in the store SHALL be closed before that employee's
assignment to the store can be removed. The guard SHALL apply through individual
removal and member-list replacement.

#### Scenario: A member list omits the current cashier
- **WHEN** a submitted replacement list would remove an employee with an open shift in that store
- **THEN** the removal is rejected until the shift is closed
- **AND** list synchronization does not bypass the guard

### Requirement: Preserve assignments independently of store lifecycle

Inactivation, archiving and restoration SHALL preserve assigned employees without
changing their account states or roles. Operational access SHALL remain subject
to current account eligibility, assignments, permissions and store eligibility.

#### Scenario: A store is archived and subsequently restored
- **WHEN** a store with assigned employees is archived and restored
- **THEN** its assignments remain intact without activating employees or changing their roles
- **AND** an inactive employee does not acquire operational access through store restoration

### Requirement: Separate inactivation and recoverable store archiving

Inactivation SHALL retain the store record. Archiving SHALL remain recoverable
and preserve history rather than physically deleting the store and its operations.
Neither lifecycle action SHALL substitute for an operational movement.

#### Scenario: Retiring a store with historical operations
- **WHEN** an eligible store is archived
- **THEN** the store and its historical operational relationships are retained
- **AND** no physical deletion of the store or its operations is inferred

### Requirement: Zero registered pieces before either retirement action

Both inactivation and archiving SHALL require zero registered pieces of every
kind, including expired or damaged quantities. Zero sellable stock SHALL NOT
suffice. Actual explained movements SHALL resolve remaining stock; retirement
itself SHALL NOT erase quantities or generate fictitious movements. This final
rule deliberately replaces the earlier interview alternative allowing
inactivation while retaining stock.

#### Scenario: Only expired pieces remain
- **WHEN** a store has no sellable stock but still has three registered expired pieces
- **THEN** both inactivation and archiving are rejected
- **AND** the pieces must first be resolved through actual authorized movements

### Requirement: Resolve pending receptions before store retirement

Before either inactivation or archiving, every pending reception SHALL be
completed, cancelled or moved to an eligible destination by an authorized actor.
Retirement SHALL NOT automatically cancel receptions or change their destination.
Previously approved action, old/new destination scope and receiving-eligibility
guards SHALL remain applicable.

#### Scenario: An empty store still has a prepared reception
- **WHEN** a store has zero stock and no open shifts but retains a pending reception
- **THEN** both inactivation and archiving are blocked until that reception is resolved
- **AND** changing destination still requires authority over the existing and new destinations

### Requirement: Resolve transfers at either endpoint before retirement

A store SHALL NOT be inactivated or archived while its transfers remain
unresolved at either endpoint. Transfers SHALL first be reconciled or validly
cancelled under the approved transfer rules. Post-dispatch cancellation SHALL
NOT automatically restore source stock; post-dispatch return mechanics remain
separately deferred.

#### Scenario: Two dispatched pieces remain pending
- **WHEN** ten pieces left A for B and eight arrived while two remain unresolved
- **THEN** neither A nor B may be inactivated or archived
- **AND** no retirement action automatically returns or writes off the missing pieces

### Requirement: Close all store shifts before retirement

All open shifts in the store SHALL be closed before either inactivation or
archiving. A configured cash register marked active without an open shift
SHALL NOT independently block retirement.

#### Scenario: Archiving directly instead of inactivating first
- **WHEN** an active store has an open shift and an actor requests direct archiving
- **THEN** archiving is rejected just as inactivation would be
- **AND** closing every shift satisfies this guard without requiring every configured register to be disabled

### Requirement: Operational restrictions on inactive stores

Inactive stores SHALL NOT permit new sales, opening shifts or inventory
movements. The store SHALL be reactivated before inventory movements. This
SHALL NOT require commercially inactive or archived variants to be reactivated
for otherwise authorized stock adjustments or transfers. Archived stores SHALL
NOT be eligible operational destinations.

#### Scenario: A request targets an inactive store directly
- **WHEN** an actor submits a new sale, shift-opening request or inventory movement for an inactive store
- **THEN** the prohibited operation is rejected despite any previously displayed action
- **AND** reactivating a store does not remove applicable variant selling restrictions

### Requirement: Preserve pre-archive state on store restoration

Archiving SHALL preserve the store's pre-archive active/inactive state.
Restoration SHALL retain that same state rather than always activating it.
Restoration SHALL NOT reset opening-inventory finalization, account states,
roles or assignments.

#### Scenario: An inactive store is restored
- **WHEN** a store was inactive before archiving and is subsequently restored
- **THEN** it remains inactive until explicitly reactivated
- **AND** finalized opening inventory remains finalized

#### Scenario: A previously active store is restored
- **WHEN** a store was active before archiving and is subsequently restored
- **THEN** its preserved state is active rather than an invented replacement state
- **AND** its retained assignments remain subject to current account and action eligibility

### Requirement: Preserved historical identification and operational scope

Retirement SHALL NOT erase sales, receptions, lots, movements, transfers or shift
history and its store identification. Previously approved operational
consultation scopes SHALL remain applicable: current assignments and applicable
action permissions for ordinary users, with the approved superadministrator
exception. Global store administration SHALL NOT independently authorize
ordinary-user global operational-history access.

#### Scenario: An archived store appears in reception history
- **WHEN** an authorized reader consults preserved reception history for an archived store within their approved scope
- **THEN** the reception retains its store identification rather than losing it through archive filtering
- **AND** unrelated out-of-scope operational history remains unauthorized

### Requirement: Independent commercial records and definitive opening finalization

Global purchases, their original agreements and settlement SHALL remain
independent of store retirement. Opening-inventory finalization SHALL remain
definitive. Store retirement SHALL NOT automatically cancel sales, settle debts,
record payments or reopen initial inventory loading. Detailed pending-sale,
collection and Cash/Shift workflows remain for their own discovery.

#### Scenario: Retirement follows a store's final stock movement
- **WHEN** an otherwise eligible store is retired after all required operations are resolved
- **THEN** retirement does not rewrite purchase agreements or create a financial settlement
- **AND** restoration does not reopen its finalized opening inventory
