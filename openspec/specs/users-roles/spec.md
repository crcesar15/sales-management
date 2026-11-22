# Users and Roles Specification

## Purpose

Define the owner-approved baseline for Users, Roles, delegated administration,
account lifecycle and their bounded authentication/access interfaces in the
existing product. This is intended behavior, not verified implementation.

## Approval and scope

The owner approved the English content after revising administrative password
replacement to an explicit default-unchecked choice, then separately approved
five outcomes and their classification/priority/preparation. The owner subsequently
explicitly authorized publication on 2026-11-21.

Publication does not authorize implementation, operational-data access, cleanup,
migrations, mutating tests, commit, push, issue closure or OpenSpec archive.
Whole-system discovery, cross-module review and separate execution authorization
remain required. See [discovery.md](discovery.md) for evidence and deferrals.

This baseline preserves the approved [catalog](../product-catalog/spec.md),
[supplier/offer](../supplier-offers/spec.md),
[purchase-order](../purchase-orders/spec.md),
[reception](../purchase-receptions/spec.md) and
[inventory/lot](../inventory-lots/spec.md) contracts. It does not baseline complete
Stores, Customers, Sales/POS, Cash/Shifts or every authentication/token policy.

## Requirements

### Requirement: Global administration under applicable action authority

Actors with applicable Users/Roles action permissions SHALL administer users and
roles business-wide, independently of their operational store assignments.
Global administrative authority SHALL NOT independently expand operational store
scope or bypass business protections.

#### Scenario: An assigned-store user administers another employee
- **WHEN** an actor assigned only to A has the applicable user-edit authority
- **THEN** that actor may administer an employee outside A
- **AND** this does not grant unrelated operational access to that employee's stores

### Requirement: Delegable assignment of any available role

Authorized user creators/editors SHALL be able to assign any available role,
including superadministrator. Assignment SHALL NOT be reserved to existing
superadministrators and SHALL remain subject to account and administrator guards.

#### Scenario: A delegated manager appoints a superadministrator
- **WHEN** a non-superadministrator with user-creation authority creates an eligible account
- **THEN** that manager may assign the superadministrator role

### Requirement: Broad authorized role and membership management

Authorized role creators/editors SHALL be able to create configurable roles,
select any available permissions even if they do not personally hold them, and
add/remove role members without an additional user-management grant.

#### Scenario: A role editor assigns a permission absent from their own roles
- **WHEN** an authorized role editor selects an available permission and assigns members
- **THEN** absence of that permission or user-edit authority on the actor does not independently prohibit the changes
- **AND** protected-role and account guards still apply

### Requirement: Store membership management interfaces

Store-edit authority SHALL permit adding/removing employees from the managed
store. User administration SHALL retain its user-side store-assignment interface.
This requirement SHALL NOT define the full Stores lifecycle or new operational
scope exceptions.

#### Scenario: A store editor updates assigned employees
- **WHEN** an actor is authorized to edit a store
- **THEN** that actor may add/remove employees through its membership interface
- **AND** resulting operational access follows current assignments and applicable action grants

### Requirement: Editable own account with self-retirement protection

Users with applicable management authority SHALL be able to edit their own
account fields and role assignments. They SHALL NOT inactivate or archive
themselves. Editing a role to which the actor belongs SHALL remain permitted,
subject to protected-role and last-administrator guards. Personal language/theme
choices, logout and password recovery SHALL remain available separately from
administrative permissions.

#### Scenario: An editor corrects their own identity
- **WHEN** an authorized user corrects their own account fields or eligible role assignments
- **THEN** the edit is not rejected merely because the actor is the target
- **AND** self-inactivation and self-archiving remain prohibited

### Requirement: Multiple cumulative global roles

Users SHALL support multiple cumulative roles. Role-derived permissions SHALL
combine across those roles. The same role set SHALL apply across assigned stores,
not separate store-specific role sets.

#### Scenario: An employee sells and receives in two stores
- **WHEN** an employee has seller and receiver roles and is assigned to A and B
- **THEN** both roles contribute their permissions in both assigned stores
- **AND** operation-specific scope and business eligibility still apply

### Requirement: Protected superadministrator role

The superadministrator role SHALL NOT be renamed or deleted, SHALL NOT lose
permissions, and SHALL retain all system permissions.

#### Scenario: An authorized role editor attempts to reduce administrator authority
- **WHEN** an edit would rename, delete or remove permissions from the superadministrator role
- **THEN** the protected change is rejected despite ordinary role-management authority

### Requirement: Preserve an active non-archived superadministrator

Actions SHALL NOT leave the system without an active, non-archived
superadministrator. The guard SHALL apply to inactivation, archiving and
role-membership removal, including bulk member editing.

#### Scenario: The final active administrator is removed through role editing
- **WHEN** a submitted membership change would remove the only active non-archived superadministrator
- **THEN** the change is rejected
- **AND** an inactive or archived administrator does not satisfy the replacement requirement

### Requirement: Remove every member before ordinary-role deletion

An ordinary role SHALL be deletable only after all its members have been removed.
Deletion SHALL NOT silently detach existing members.

#### Scenario: A role still has an inactive member
- **WHEN** an ordinary role still has any assigned member
- **THEN** deletion is rejected until its membership is explicitly emptied
- **AND** inactivity does not authorize silent detachment on deletion

### Requirement: Inactive roleless accounts and explicit reactivation

Removing a user's final role SHALL leave the account inactive and unable to
continue operating. A roleless account SHALL NOT remain active. Adding a role
later SHALL NOT reactivate an inactive account; activation SHALL require an
explicit authorized action. Administrator protections SHALL remain enforced.

#### Scenario: A removed member later receives a different role
- **WHEN** removal of the final role made an account inactive and another role is later assigned
- **THEN** the account remains inactive until explicitly activated
- **AND** its next request after losing the final role cannot continue operating

### Requirement: Required and reserved user identities

Registration SHALL require first name, last name, email and username. Email and
username SHALL each be unique, including identities held by archived accounts.

#### Scenario: A former employee's username is reused
- **WHEN** a new account supplies a username or email held by an archived account
- **THEN** the duplicate identity is rejected rather than reassigned

### Requirement: Temporary suspension and preserved retirement history

Inactivity SHALL support temporary suspension. Archiving SHALL retain the account,
its historical identity and operational relationships instead of erasing the
employee's history.

#### Scenario: An employee leaves after creating operations
- **WHEN** an authorized actor archives that employee
- **THEN** the account and historical relationships remain preserved
- **AND** the employee cannot continue operating under the access-blocking rules

### Requirement: Preserve pre-archive state on restoration

Restoration SHALL preserve the active/inactive state held before archiving,
rather than automatically activate the account. An account that was inactive
SHALL remain inactive until explicitly activated. The no-role inactivity rule
SHALL still apply.

#### Scenario: An inactive employee is archived and later restored
- **WHEN** an account was inactive before archiving and is subsequently restored
- **THEN** it remains inactive rather than receiving automatic operational access

#### Scenario: A previously active account is restored
- **WHEN** an account was active before archiving and still has roles on restoration
- **THEN** restoration preserves that active state
- **AND** an account without roles cannot become active through restoration

### Requirement: Block retired accounts from the next request

Inactivation or archiving SHALL block access from the next request, including
existing sessions, remembered authentication and API access. Password recovery
SHALL NOT reactivate an inactive or archived account.

#### Scenario: An employee has an open operational screen
- **WHEN** that employee is inactivated or archived before the next request
- **THEN** the next operational request is rejected despite the previously open session
- **AND** remembered authentication or password recovery does not override the account state

### Requirement: Apply current authority without relogin

Role-membership, role-permission and store-assignment changes SHALL affect
authorization from the next request without requiring logout/login. An already
open screen SHALL NOT authorize a subsequent forbidden operation.

#### Scenario: An adjustment permission is removed while the screen is open
- **WHEN** an actor loses adjustment authority before submitting an adjustment
- **THEN** the subsequent request follows the new permissions
- **AND** the old rendered action does not authorize the adjustment

### Requirement: Username login and email recovery

Login SHALL use username and password. Password recovery SHALL use the registered
email address.

#### Scenario: An employee requests recovery
- **WHEN** an employee uses the password-recovery interface
- **THEN** recovery uses the registered email rather than replacing the username login identity

### Requirement: Initial temporary passwords and optional forced change on editing

Passwords established administratively at registration SHALL be temporary and
require account-holder replacement before normal application use. User editing
SHALL provide an explicit, translated "Require password change at next login"
checkbox or switch, unchecked by default. When checked, the replacement password
SHALL require replacement before normal use; when unchecked, it SHALL NOT
independently require another change.

#### Scenario: An editor replaces a password with the default choice
- **WHEN** an authorized editor sets a new password without enabling the default-unchecked option
- **THEN** the user is not required to replace that password merely because it was set administratively

#### Scenario: An editor explicitly requires another change
- **WHEN** an authorized editor sets a new password and checks the option
- **THEN** the account holder must choose a replacement before normal application use

#### Scenario: A newly registered user signs in
- **WHEN** an employee first authenticates with an administratively established registration password
- **THEN** normal application use requires replacing that temporary password
- **AND** the edit-form opt-out does not remove this registration requirement

### Requirement: Administrative password replacement invalidates previous sessions

Administrative password replacement SHALL invalidate the user's previous sessions
from their next request regardless of the forced-change option. Those sessions
SHALL NOT continue operating without authentication and any applicable mandatory
password change.

#### Scenario: Forced change is unchecked but an old session is open
- **WHEN** an editor replaces a password with forced change unchecked
- **THEN** previous sessions cannot continue operating from their next request
- **AND** unchecked forced change does not preserve old-session validity

### Requirement: Definitive account-holder recovery passwords

A password selected by the account holder through email recovery SHALL be
definitive rather than another administratively assigned temporary password.
Inactive/archived status SHALL still prevent operational access.

#### Scenario: An inactive user selects a password through recovery
- **WHEN** an inactive account holder selects a replacement through email recovery
- **THEN** the chosen password is not another temporary administrative password
- **AND** recovery does not activate the account

### Requirement: Preserve approved cross-module scope and business protections

The previously approved catalog, supplier/offer, purchasing, reception and
inventory specifications SHALL remain authoritative for their action permissions,
business guards and store scope. Global roles SHALL NOT grant ordinary users
access to unassigned-store operations governed by those specifications.
The superadministrator's global store exception SHALL remain as previously
approved, without bypassing protected history or operation eligibility.

#### Scenario: A global user manager has no reception-store assignment
- **WHEN** an ordinary user manager requests a reception outside their assigned stores
- **THEN** global user administration does not authorize that reception operation
- **AND** the existing reception action grants and store scope remain applicable
