# Settings Spec Delta

## ADDED Requirements

### Requirement: Retire the two Settings API operations

The system SHALL NOT register or serve `GET /api/v1/settings` or `PUT /api/v1/settings` after retirement. It SHALL NOT expose a replacement Settings API or retire any other API operation under this change. Existing authorization SHALL remain in effect until removal; there SHALL NOT be an interim exception to it.

#### Scenario: A previously eligible manager calls the former Settings API
- **WHEN** an eligible manager with `setting.manage` requests either former URL and method after retirement
- **THEN** neither operation is registered or available over HTTP, and the request returns no Settings management data and persists no setting changes
- **AND** authorized web Settings management and unrelated API operations remain available under their existing contracts

### Requirement: Authorization for web business settings management

The existing web management operations SHALL enforce the business-wide `setting.manage` permission and existing applicable account and action eligibility. They SHALL NOT require an assigned store as an additional grant or accept a store assignment in place of the permission. Consumption of shared settings outside management SHALL NOT by itself require management permission or confer it.

#### Scenario: A caller lacks permission or permission is revoked
- **WHEN** a caller without `setting.manage`, including a previously authorized caller whose grant was revoked before the request, directly requests a web management read or write
- **THEN** the web operation denies management access using its existing authorization response
- **AND** no submitted setting changes and no management result is returned

#### Scenario: Settings authority is business-wide, not store-scoped
- **WHEN** an otherwise eligible manager saves supported settings without an assigned store
- **THEN** the save does not fail solely for that reason and the result is business-wide
- **AND** an otherwise eligible user assigned to a store but lacking `setting.manage` cannot manage those settings

### Requirement: Whole-batch validation on every web management save

Each existing web management save SHALL validate the entire submission before persisting settings. It SHALL admit only keys currently supported for that operation and enforce the applicable value rules and parameter protections. Framework metadata SHALL NOT be interpreted as setting entries. A malformed batch, unknown or out-of-group setting entry, or invalid or prohibited value SHALL reject the whole batch through the existing web error contract, without creating any setting or changing previously saved values.

#### Scenario: A valid setting is accompanied by an unsupported key
- **WHEN** a manager sends an otherwise valid web group save with an unknown setting entry
- **THEN** the entire submission is rejected, the unknown key is not created, and no valid entry in the same submission is written

#### Scenario: An existing key is submitted to the wrong web group
- **WHEN** a manager includes a valid finance setting in an otherwise valid general-group save
- **THEN** the save is rejected and neither group's values change

#### Scenario: A valid entry is accompanied by an invalid value
- **WHEN** a web submission contains valid entries and another setting has an invalid value
- **THEN** the whole submission is rejected rather than saving the valid entries or silently dropping the invalid one

#### Scenario: A web save carries JSON
- **WHEN** an eligible manager sends a supported, valid JSON submission to its web group route
- **THEN** it follows the existing successful web save contract
- **AND** a malformed JSON body is reported through the existing web error contract without changing any setting

#### Scenario: A direct web request cannot bypass a parameter protection
- **WHEN** a manager submits a change prohibited by a protection applicable to the setting directly to its web route
- **THEN** the server rejects the batch with no settings changed, even without the Settings page's client-side checks

#### Scenario: Framework metadata is not a setting
- **WHEN** an otherwise valid submission includes supported framework metadata outside its setting entries
- **THEN** that metadata does not cause an unknown-setting error and is not persisted as a setting

### Requirement: Atomic management saves and coherent settings reads

Each valid web group save SHALL persist as one unit. Affected per-key, grouped, direct web management and shared Inertia reads SHALL use database values rather than persistent Settings cache entries. Preserve existing types, defaults and nested response shapes. Separate subsequent requests after commit SHALL see committed values; after rollback they SHALL see the prior values in the absence of a later successful write. A read in the same transaction can see its own tentative writes, but those values SHALL NOT be published to other requests. A corrected or repeated valid submission after a failed batch SHALL be handled as an ordinary save; exactly-once delivery is not required.

#### Scenario: A successful save is visible despite stale legacy cache entries
- **WHEN** stale legacy per-key, group and shared settings entries exist and a manager successfully saves via any existing web group route
- **THEN** subsequent per-key, group, direct web and shared Inertia reads ignore the stale entries and return the committed values in their existing representations
- **AND** unrelated settings remain unchanged

#### Scenario: Persistence fails after part of a batch has been attempted
- **WHEN** a valid multi-setting submission encounters a persistence failure after an earlier entry has been written within the batch
- **THEN** the operation does not report success, no part of the batch remains committed, and subsequent affected reads return the prior database values
- **AND** retrying the valid submission after the failure is removed commits the batch and makes the new values visible

#### Scenario: A read inside the writing transaction does not publish its tentative result
- **WHEN** a read on the writing transaction sees its own tentative setting and that transaction later rolls back
- **THEN** a separate subsequent request and affected reads outside the completed transaction return the original database value, not the tentative value

### Requirement: Installation retains its separate settings write boundary

The existing authorized installation flow SHALL retain its setup rules and transaction, without becoming an alternate settings-management channel or requiring the ordinary signed-in Settings manager grant. The affected settings helper SHALL leave subsequent affected settings reads consistent with the enclosing transaction's outcome.

#### Scenario: Setup writes the business name before installation finishes
- **WHEN** authorized setup writes the business name and the installation transaction commits
- **THEN** subsequent affected reads return the committed name
- **AND** if installation instead fails after the write, no rolled-back name becomes visible and prior settings remain intact
