## MODIFIED Requirements

### Requirement: Global read-only audit access

The system SHALL provide audit consultation only through the Web screen `/activity-logs`, requiring `activity_log.view` on initial and subsequent requests. Visibility SHALL remain global across stores and modules, without edit, delete or purge actions. The Web response SHALL supply the requested page of protected entries, pagination metadata and applied filters via Inertia; the screen SHALL NOT fetch entries from a separate API.

#### Scenario: Authorized auditor consults the Audit Log
- **WHEN** a user with `activity_log.view` opens `/activity-logs`, searches, applies an event filter, sorts or changes page
- **THEN** the initial Web response and subsequent Inertia visits each deliver the matching page in the requested order, with consistent totals and applied query
- **AND** entries outside the auditor's assigned stores remain consultable without a separate API request or mutation controls.

#### Scenario: Unauthorized user attempts to access the Audit Log
- **WHEN** a signed-in user without `activity_log.view` requests the screen or repeats a filtered Inertia visit, even for their assigned store
- **THEN** the system denies access without returning audit records.

#### Scenario: No registered audit API or active consumer remains
- **WHEN** the Web migration is complete
- **THEN** the application SHALL NOT register the former audit GET route by name (`api.v1.activity-logs`) or path (`/api/v1/activity-logs`)
- **AND** no active consumer SHALL reference that route or its retired client.

### Requirement: Never persist credentials or authentication secrets

Neither automatic model activity logging nor manual service activity calls SHALL persist passwords, password hashes, remember tokens, or other authentication secrets in `activity_log.properties` or descriptions. This applies to top-level fields, nested objects and lists, and both sides of a diff. The audit trail SHALL retain the action and its authorized nonsecret context.

#### Scenario: Updating a user's password
- **WHEN** an administrator or user changes an account password, alone or alongside a profile change
- **THEN** the audit trail records that a password change occurred without storing either plaintext or either password hash in any log field or property
- **AND** nonsecret changes remain distinguishable from the password-change fact.

#### Scenario: Recording account creation and ordinary updates
- **WHEN** account creation or update produces automatic or manual activity with a credential among otherwise safe attributes or nested context
- **THEN** each persisted entry excludes credential values from its description, properties and before/after snapshots
- **AND** the authorized account action and safe context remain auditable without treating ordinary updates as password replacements.

### Requirement: Secret-safe consultation of historical and new entries

Audit responses and displayed descriptions, context, and diffs SHALL exclude authentication secrets even when an older stored entry contains them. Preventing new secret recording SHALL NOT be treated as sufficient protection for reading historical entries. Read-time protection SHALL NOT depend on historical database cleanup, which requires separate operational authorization.

#### Scenario: Inspecting an older entry containing a secret
- **WHEN** an auditor requests an older entry whose stored properties contain a password hash or token
- **THEN** the server excludes the secret before serializing the initial page or subsequent Inertia props, and the displayed entry does not expose it
- **AND** implementing safe consultation does not itself authorize modifying the stored historical entry.

#### Scenario: Consulting mixed safe and unsafe evidence
- **WHEN** a user with `activity_log.view` consults a new or legacy entry with credentials in a description, top-level context, nested lists or before/after values
- **THEN** no secret reaches the response or screen, even if unsafe legacy text cannot be safely interpreted
- **AND** reviewed numeric and state before/after values, including recorded cost and purchase-price changes, remain available across stores regardless of store assignment, independently of human-text change markers
- **AND** consultation leaves the stored entry unchanged and offers no write or purge action.

#### Scenario: A recognized human-text field changed
- **WHEN** a new or historical entry proves a change to an allowlisted human-text field in its recognized subject and diff shape
- **THEN** the server SHALL send only a fixed field identifier for that change and the screen SHALL show its localized change label, even if there is no numeric or state diff
- **AND** neither the previous nor the replacement text SHALL appear as audit evidence in initial HTML, subsequent Inertia responses or the rendered view, or contribute to search matches or totals.

#### Scenario: Evidence does not justify a marker
- **WHEN** values are unchanged, a snapshot does not establish a change, or the key occurs only in an unknown shape, credential field or opaque branch
- **THEN** consultation SHALL NOT infer a human-text change or expose a stored key or label as a marker
- **AND** independently established safe changes remain visible.
