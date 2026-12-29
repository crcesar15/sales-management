# Settings Specification

## Purpose

Define the owner-approved Configuration baseline for the existing product:
business-wide parameters, management authority, functional organization,
currency protection, monetary precision, collection rounding and business dates.
This is intended behavior, not a claim of implemented or executed conformance.

## Approval and scope

The owner approved English baseline content after a Spanish interview, separately
approved classification/priority/preparation, then explicitly authorized bounded
documentation, external ADR and GitHub publication on 2026-11-28.
Publication does not authorize implementation, operational-data/log access,
mutating tests, migrations, integrations, commit, push, closure or archive.
Whole-system discovery and cross-module review remain incomplete.

Use [discovery.md](discovery.md) for evidence, ownership, gaps and deferrals.
Existing Sales/POS, Collections, Cash/Shifts, Inventory and Purchase guards remain
applicable. Settings does not baseline Dashboard/Reports or Audit, introduce a
conversion system or establish statutory compliance.

## Requirements

### Requirement: One business-wide configuration management authority

Configuration SHALL use one business-wide management permission, not separate
grants per group or field. It SHALL NOT independently grant Sales, Collections,
Shift or unrelated operational authority. Current account/action eligibility
remains applicable; consumption of parameters by operational screens is not
equivalent to settings-management authority.

#### Scenario: A delegated role receives configuration management
- **WHEN** an eligible user has the configuration-management permission
- **THEN** that permission covers all configuration groups
- **AND** it does not independently permit collecting money or closing shifts

### Requirement: Four functional configuration groups

The system SHALL organize Configuration into Business details; Dates and times;
Currency, precision and tax; Inventory alerts. This grouping SHALL NOT introduce
additional permissions or require an application-wide visual redesign.

#### Scenario: An authorized manager locates expiration anticipation
- **WHEN** the manager opens Configuration
- **THEN** anticipation belongs in Inventory alerts, distinct from offer validity
- **AND** monetary precision and tax belong in Currency, precision and tax

### Requirement: Required business name and optional contact details

Business name SHALL be required. Business address and telephone SHALL remain
optional and SHALL NOT substitute for the individual stores' own details.

#### Scenario: A business has no contact details configured
- **WHEN** an authorized manager saves a valid business name without address or phone
- **THEN** omission of those contact details does not independently reject the save

### Requirement: Personal preferences remain independent

Personal language and theme choices SHALL remain separate from business-wide
Configuration and SHALL NOT require configuration-management authority.

#### Scenario: A user cannot manage business settings
- **WHEN** an authenticated eligible user changes their own language or theme
- **THEN** lacking configuration-management permission does not independently prohibit it
- **AND** other users' preferences and business parameters are not thereby changed

### Requirement: Initial reference currency without conversion

The initial currency SHALL be BOB. Other supported currencies SHALL remain
available for selection before monetary use. Currency is a reference, not an
exchange-rate, conversion or simultaneous multi-currency feature. Selecting a
reference SHALL NOT convert amounts.

#### Scenario: Correcting currency before monetary operations
- **WHEN** the initial reference was chosen incorrectly and no monetary operations exist
- **THEN** an authorized manager may select another supported reference
- **AND** the selection does not perform an amount conversion

### Requirement: Automatic currency symbol and post-use protection

The symbol SHALL follow the selected currency automatically. Once monetary
operations exist, currency and symbol SHALL be protected against routine changes,
including by configuration managers. A genuine currency transition SHALL remain
separate discovery rather than an ordinary edit that relabels old amounts.
The exact usage trigger and initial-operation compatibility remain investigation.

#### Scenario: A manager attempts to change a used currency
- **WHEN** monetary operations exist and a manager submits a currency or symbol change
- **THEN** the ordinary configuration change is rejected
- **AND** old amounts are not converted or relabelled through that edit

### Requirement: Configurable monetary precision with two initial decimals

Monetary precision SHALL initially be two decimal places and remain configurable.
It SHALL affect new calculations and collections, not merely formatting.
Supported technical limits and internal allocation/cost precision remain
investigation, not an approved universal rounding algorithm.

#### Scenario: A later requirement calls for three decimals
- **WHEN** the configured precision becomes three
- **THEN** new applicable calculations and collections can use three decimals
- **AND** the setting is not merely a three-decimal label over two-decimal charging

### Requirement: Setting changes alone do not recalculate existing operations

A precision-setting change SHALL NOT itself recalculate existing operations.
A permitted element modification requiring recalculation SHALL use the current
precision without bypassing lifecycle, collected-amount-floor or historical
protections. Retained prices SHALL NOT silently refresh; the original saved
sales-tax rate SHALL remain independent of current precision.

#### Scenario: A saved quotation is modified after a precision change
- **WHEN** an authorized permitted quantity correction requires recalculation
- **THEN** the recalculation uses current precision and the retained tax rate
- **AND** it does not silently substitute current catalog prices or unlock a delivered sale

#### Scenario: Configuration changes without an operation modification
- **WHEN** precision changes but an existing operation is merely consulted
- **THEN** the setting alone does not recalculate its stored amounts

### Requirement: Current precision for new collections without repricing

New collections SHALL use current precision without recalculating the previous
sale's prices, costs or totals merely because a collection is recorded.

#### Scenario: Collecting an older two-decimal balance at three decimals
- **WHEN** an unchanged balance is 10.12 and a new collection uses three decimals
- **THEN** it may be collected as 10.120 without changing its numeric value
- **AND** the collection does not independently recalculate historical commercial amounts

### Requirement: Upward collection rounding and identifiable settlement differences

Collection amounts SHALL round upward whenever discarded fractional digits
remain at current precision; exact amounts SHALL NOT receive an extra increment.
Collecting 10.13 against an older 10.125 balance at two decimals SHALL settle that
debt with an identifiable 0.005 rounding difference, not QR excess.
Preserve actual receipt/application evidence and original closes. This SHALL NOT
be treated as cash-close tolerance or automatically applied to internal costs,
supplier payments or proportional allocations.

#### Scenario: A fraction remains below half a cent
- **WHEN** a collection calculation yields 10.121 at two-decimal precision
- **THEN** the amount to collect is 10.13 rather than 10.12

#### Scenario: The value is already exact
- **WHEN** the value is 10.120 at two-decimal precision
- **THEN** the amount remains 10.12 without an extra cent

#### Scenario: Reduced precision settles an existing balance
- **WHEN** an old 10.125 balance is collected as 10.13 at two decimals
- **THEN** the debt is settled and the 0.005 rounding difference remains identifiable
- **AND** that difference is not classified as QR excess

### Requirement: Configurable additional sales tax with zero initial rate

The additional sales-tax rate SHALL initially be zero and remain configurable
under the single settings-management permission. Apply the existing discount-then-
additional-tax order and retain the first-save rate on saved sales. Tax-rate
changes SHALL affect new sales, not silently refresh saved ones.

#### Scenario: A quotation predates a rate change
- **WHEN** a quotation saved at ten percent is corrected after the setting becomes thirteen
- **THEN** it retains ten percent while a new sale uses thirteen
- **AND** permitted current-precision recalculation does not refresh the saved rate

### Requirement: Configurable common business timezone

The business SHALL use one common timezone, initially America/La_Paz, independently
of the user's connection location. The timezone SHALL remain configurable.
Safe change handling across business dates and ongoing operations remains
investigation; this permission SHALL NOT imply automatic/backdated closure or
rewriting historical evidence.

#### Scenario: A user connects from another country
- **WHEN** the business timezone is Bolivia and the user's browser is elsewhere
- **THEN** operational business-date rules use the common business timezone

#### Scenario: Preparing a later timezone change
- **WHEN** an authorized manager needs to change the business timezone
- **THEN** the parameter remains configurable rather than permanently fixed to Bolivia
- **AND** operational transition mechanics require the bounded cross-module investigation

### Requirement: Configurable date and time presentation

Initial date presentation SHALL be DD/MM/YYYY, and initial date/time presentation
SHALL be DD/MM/YYYY HH:mm with 24-hour time. Formats SHALL remain configurable
independently of timezone. A presentation-format change SHALL NOT change recorded
moments.

#### Scenario: Changing the visual date format
- **WHEN** an authorized manager selects another supported presentation format
- **THEN** display changes without modifying the recorded moment or business timezone

### Requirement: Nonnegative whole-day expiration anticipation

Inventory alerts SHALL expose one global anticipation window, initially thirty
whole days and editable under the configuration-management permission. Accept
whole days from zero without a business-defined maximum. Zero SHALL disable only
advance warnings; today-expiring and expired remnants retain distinguishable
notices. Notices SHALL NOT automatically post losses or close lots.

#### Scenario: A manager disables anticipation
- **WHEN** anticipation is set to zero
- **THEN** future expiration does not generate an advance warning
- **AND** today's and already expired remaining stock retain the applicable notices

### Requirement: Fixed operational rules are not configuration switches

The fixed sixty-day supplier-offer validity, saved-rate protection, no ordinary
cash tolerance and ordinary QR amount rules SHALL remain governed by their
approved module baselines, not new settings switches. Collection precision does
not permit a new QR receipt above the rounded collectible amount or erase
historical excess.

#### Scenario: Collection precision changes the collectible amount
- **WHEN** a debt of 10.125 is collected at two-decimal precision
- **THEN** 10.13 is a valid settlement amount and the 0.005 difference is rounding
- **AND** a new QR of 10.14 is still rejected; changing precision does not authorize excess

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
