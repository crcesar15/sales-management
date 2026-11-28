# Audit and Activity Logs Specification

## Purpose

Define owner-approved audit recording, sensitivity protection, retention,
immutability, and in-app consultation for Audit and Activity Logs. This is
intended behavior, not implemented or successfully executed conformance.

## Approval and scope

The owner initially approved the Audit and Activity Logs baseline and three
outcomes on 2026-11-28, then approved review corrections, future cost recording,
event-time identities, and four revised bounded outcomes (`AUD-01`–`AUD-04`).
The revision authorization covers this specification, its discovery record,
the audit summary in `docs/ai-setup.md`, three new external ADRs, and
documentation-only verification. The owner subsequently authorized bounded
GitHub publication, reuse of AUTH-03/#37 for AUD-01, addition of P0 to the
Project Priority field and publication traceability. AUD-02–AUD-04 are
issues #66–#68. See the discovery record for verified mappings and limits.

Publication does not authorize application implementation, operational-data/log
access, mutating tests, migrations, integrations, agents, commit, push, closure,
or archive. Cross-module review remains next before any implementation gate is
lifted.

Preserve all thirteen prior capability contracts under `openspec/specs/`,
particularly [Users and Roles](../users-roles/spec.md),
[Settings](../settings/spec.md), and
[Dashboard and Reports](../dashboard-reports/spec.md).
See [discovery.md](discovery.md) for evidence, ownership, gaps, and deferrals.

## Requirements

### Requirement: Global read-only audit access

Access to the Audit Log web screen (`/activity-logs`) and API endpoint
(`/api/v1/activity-logs`) SHALL require the `activity_log.view` permission.
Audit visibility SHALL remain global rather than store-scoped, and the UI and
API SHALL NOT expose any edit, delete, or purge actions for audit records.

#### Scenario: Authorized auditor consults the Audit Log
- **WHEN** a user with `activity_log.view` opens `/activity-logs` or requests `/api/v1/activity-logs`
- **THEN** the system returns matching audit entries across all stores and modules
- **AND** no edit, delete, or purge controls are exposed

#### Scenario: Unauthorized user attempts to access the Audit Log
- **WHEN** a user without `activity_log.view` requests `/activity-logs` or `/api/v1/activity-logs`
- **THEN** the system denies access with an authorization error

### Requirement: Never persist credentials or authentication secrets

Neither automatic model activity logging nor manual service activity calls
SHALL persist passwords, password hashes, remember tokens, or other
authentication secrets in `activity_log.properties` or descriptions.

#### Scenario: Updating a user's password
- **WHEN** an administrator or user changes an account password
- **THEN** the audit trail records that a password change occurred without storing the plaintext password or password hash in any log field or property

### Requirement: Secret-safe consultation of historical and new entries

Audit responses and displayed descriptions, context, and diffs SHALL exclude
authentication secrets even when an older stored entry contains them. Preventing
new secret recording SHALL NOT be treated as sufficient protection for reading
historical entries. Read-time protection SHALL NOT depend on historical database
cleanup, which requires separate operational authorization.

#### Scenario: Inspecting an older entry containing a secret
- **WHEN** an auditor requests an older entry whose stored properties contain a password hash or token
- **THEN** neither the API response nor the displayed entry exposes the secret
- **AND** implementing safe consultation does not itself authorize modifying the stored historical entry

### Requirement: Auditor visibility of recorded cost and price changes

Users trusted with `activity_log.view` SHALL be able to view cost and
purchase-price changes recorded in audit logs without a separate cost-masking
layer on top of the audit grant.

#### Scenario: Reviewing a cost or purchase-price update in Audit Logs
- **WHEN** an auditor with `activity_log.view` inspects a recorded lot, allocation, catalog, or replacement-cost change
- **THEN** the recorded cost or price values remain visible to the auditor

### Requirement: Record future lot and allocation costs

New audit entries SHALL retain relevant lot and sale-stock-allocation costs
when those costs are recorded or changed by business operations. Audit readers
SHALL be able to consult these values under `activity_log.view`. This recording
scope SHALL NOT grant access to otherwise unauthorized operational pages or
profitability reports, nor require backfilling costs into historical entries.

#### Scenario: Recording the cost of a new sale allocation
- **WHEN** a sale-stock allocation is created with a recorded unit cost
- **THEN** the audit trail retains that cost as part of the allocation evidence
- **AND** earlier entries lacking a cost are not silently backfilled or described as having known historical costs

### Requirement: Unified business actions and deduplicated field diffs

The system SHALL record both human-readable business actions (description and
structured context such as cancellation reasons, status transitions, actors,
and monetary or stock deltas) and field-level before/after diffs. Services
SHALL NOT emit redundant manual CRUD (`created`, `updated`, `deleted`) entries
that duplicate automatic `LogsActivity` records for the same operation.

#### Scenario: Cancelling a sales or purchase order with a reason
- **WHEN** an authorized user cancels an order with a business reason
- **THEN** the audit log retains the action description, status transition, actor, and cancellation reason
- **AND** redundant manual CRUD copies are not emitted
- **AND** complementary business-action context and field diffs may remain separate related entries without losing evidence

### Requirement: Audit Role and Permission administration

The system SHALL record an audit trail for role creation, role edits, role
deletion, permission synchronization, and user-role assignment changes,
identifying the acting administrator, affected role or user, and changed
permissions or memberships.

#### Scenario: Modifying a role's permissions
- **WHEN** an administrator adds or removes permissions on a role
- **THEN** the audit log records the role, acting user, and resulting permission changes

### Requirement: Audit Authentication lifecycle events with IP address

The system SHALL audit successful logins, failed login attempts, logouts, and
password resets or changes, capturing the client IP address with each event.
Failed login records SHALL record only the attempted identifier (such as email
or username) as credential input and SHALL NOT store the submitted password.
An unauthenticated attempt SHALL be identified as such, not as a verified action
by an account whose identifier happens to match. A missing or unavailable actor
SHALL NOT by itself be described as a genuine system-initiated action.

#### Scenario: Failed login attempt
- **WHEN** a login attempt fails with invalid credentials
- **THEN** the audit log records a failed-login event with the attempted identifier and client IP address
- **AND** the submitted password is never recorded
- **AND** the actor is displayed as an unauthenticated attempt with an unverified attempted identifier, not as a verified account or "System"

### Requirement: Audit business child models and exclude temporary staging

Business child models (`ReceptionOrderProduct`, `StockTransferItem`,
`ProductOption`, `ProductOptionValue`, and `ProductVariantOptionValue`) SHALL
be audited consistently with other domain models. Temporary upload staging
records (`PendingMediaUpload`) SHALL be excluded from business audit logging.
Coverage SHALL include business operations that replace child records in bulk
or synchronize variant-option associations. Adding a model logging trait alone
SHALL NOT establish coverage when an operation bypasses that model's events.

#### Scenario: Modifying a reception line or transfer item
- **WHEN** a user creates, updates, or removes a reception item, stock transfer item, or product option value
- **THEN** the audit log records the change
- **AND** transient `PendingMediaUpload` staging records do not clutter the audit trail

#### Scenario: Replacing reception lines or synchronizing variant values
- **WHEN** an authorized operation replaces reception lines or changes variant-option associations through bulk deletion or synchronization
- **THEN** the audit trail retains the relevant removals and additions with their parent or association references
- **AND** verification exercises the actual application operation rather than only direct model creation or deletion

### Requirement: Preserve soft-deleted actor and subject identities

Historical audit entries SHALL preserve and display the names or labels of
soft-deleted or archived users (causers) and subjects rather than hiding the
subject or falling back to "System" when a user has been archived.
For new entries, labels SHALL reflect the time of the event and retain stable
identity references. Later renaming or archiving SHALL NOT rewrite those
historical labels. For older entries without a retained event-time label,
historical unavailability SHALL be explicit; a current label, if displayed,
SHALL NOT be presented as a known event-time label. No historical identity
backfill is authorized by this baseline.

#### Scenario: Viewing historical activity of an archived user
- **WHEN** an auditor inspects entries created by a user who was later soft-deleted or archived
- **THEN** a new-format entry continues to display the user's retained event-time name and stable identity reference
- **AND** an older entry without a retained historical name identifies that limitation rather than substituting "System"

#### Scenario: Renaming a user or subject after an event
- **WHEN** an actor or subject is renamed after a new audit entry was recorded
- **THEN** the entry retains its event-time label and stable identity reference
- **AND** a current name may be displayed separately without replacing the historical label

### Requirement: Append-only indefinite retention

Audit log records SHALL be append-only and retained indefinitely. The system
SHALL NOT schedule automatic retention purges or expose destructive cleanup
actions in the application UI.

#### Scenario: Reviewing entries older than one year
- **WHEN** an auditor queries audit entries recorded more than 365 days earlier
- **THEN** the entries remain present and consultable without having been purged automatically

### Requirement: Centralized in-app consultation with structured filters and details

Audit consultation SHALL remain centralized in the global `/activity-logs`
screen without CSV/Excel export or inline Audit tabs across individual entity
detail pages. The screen SHALL display action descriptions alongside
structured context and before/after diffs via expandable rows or a detail
modal, provide authorized navigation links to reachable subjects, support
filtering by date range, user/causer, module/entity, event/action, and text
search, and format timestamps in the configured business timezone and
date/time format (ADR 0074).

#### Scenario: Filtering and inspecting a business action in the Audit Log
- **WHEN** an auditor filters `/activity-logs` by date range, user, module, or action and expands a row
- **THEN** matching entries display timestamps in the configured business timezone and date/time format
- **AND** the detail view shows the full action description, structured context properties, before/after field diffs, and an authorized link to the subject when reachable
