# Design

## Context

See [proposal](proposal.md) and the [Settings delta](specs/settings/spec.md). Authority and parameter ownership remain in the Settings baseline and discovery sections G-CFG-02, Explicit deferrals, and “Audit interface and cross-module review — 2026-11-28.” Use the later cross-module record for review status.

Current implementation checkpoint `abd5139` follows `cc1d072`, `cb72a7b`, `974c8e6` and `8dbfe65`; this revision is not an implementation verdict. `SettingsService` owns the group transaction and direct management read; `Setting` and `HandleInertiaRequests` use `SettingsCacheInvalidator` for per-key, group and shared reads. `InstallationService` writes via `Setting::set()` inside its setup transaction, and `PharmacySpanishSeeder` separately schedules shared Settings eviction.

House's static findings in `app/Services/SettingsCacheInvalidator.php:20–83`: the 30-second lease can expire while an older fill is still in progress, allowing an obsolete value to be stored indefinitely after a writer succeeds. A 10-second mutex wait in the after-commit eviction can time out after the DB commit is durable, leaving stale entries and returning an apparent failure. Neither failure was reproduced at runtime in this planning phase.

## Goals / Non-Goals

**Goals:** Preserve the scoped thin final web controller, authorized Form Requests (including current JSON handling), service-owned web batch transaction, direct read formats and HTTP contracts. Replace persistent Settings reads and their invalidation with database reads. Keep retirement of both Settings API operations unchanged.

**Non-goals:** No replacement API, schema or deployment data change, new domain policy, or Vue screen change. The grouped Inertia screen is not a paginated list. `DESIGN.md`, `PRODUCT.md` and the Vue list blueprint do not trigger visual work or review for wrapper-only cleanup; verify unchanged grouped props and screen. Do not refactor unrelated middleware, models, routes or resources.

## Decisions

### Retire only the Settings API; preserve the Inertia contract

| Channel | Decision | Contract |
| --- | --- | --- |
| Session-authenticated web | Retain `GET /settings`; `PUT /settings/general`, `/settings/tax`, `/settings/finance` | Preserve names `settings`, `settings.general.update`, `settings.tax.update`, `settings.finance.update`; grouped `Settings/Index` props (`settings`, `groups`); and existing redirect and session validation errors. Preserve shared `auth.settings` separately from management access. |
| Sanctum API | Retire `GET /api/v1/settings` (`api.v1.settings`) and `PUT /api/v1/settings` (`api.v1.settings.update`) together | Remove both registrations and their exclusive controller. No compatibility stub or replacement, and no change to shared `ApiCollection` or other API contracts. Until removal, preserve the existing route middleware and controller authorizations without exceptions. |

**Consumer evidence:** `resources/js/Pages/Settings/Index.vue:87,135,197` uses named web saves via Inertia. `resources/js/Composables/useSettingClient.ts:6–20` wraps both API routes; the bounded search of names, paths and wrapper calls found no active product caller. `tests/Feature/ApiSortDirectionTest.php:19,29` references the Settings GET in two shared datasets. The historical note in `.planning/research/ARCHITECTURE.md:537–538` does not establish current screen use, and `.planning/REQUIREMENTS.md` API-01/05 is not authorization. The owner confirmed there are no external applications using the software's APIs.

**Rationale and gate:** Retaining and standardizing the API was the earlier draft's way of satisfying Punto 43 across two channels. The revision proposes retirement instead, in the same release as the web fix; there is no rollout step that weakens existing API safeguards. This is not a change to the published baseline or historical approval. Reconfirm repository usage before execution; if a required internal consumer appears, stop before the test seal and return it to the owner rather than silently migrating it or removing its contract.

**Original retirement scope to preserve, not repeat:** The Settings import and two registrations in `routes/api.php`, their exclusive `app/Http/Controllers/Api/SettingsController.php`, the two Settings entries in the shared sort regression and the orphaned `resources/js/Composables/useSettingClient.ts` were the bounded cleanup targets. Preserve their removal, the retirement regressions, `useApi`, shared types, resources/services, screen and props. Leave historical/planning documents intact; this revision adds no API, test-dataset or frontend cleanup.

### Enforce admission rules for the existing web forms

- Use dedicated authorized Form Requests for each existing web write and the `PermissionsEnum::SETTINGS_MANAGE` gate with current middleware. Keep AUTH-01/#35 responsibility for current-account eligibility; do not add store, group or field grants.
- Make the existing General, Tax and Finance Form Requests the compatibility evidence for a shared explicit key/group and value-rule definition. General: `business_name`, `business_address`, `business_phone`, `timezone`, `date_format`, `datetime_format`; Tax: `tax_rate`; Finance: `currency`, `currency_symbol`, `decimal_precision`. Reuse observed constraints as current input compatibility, not as newly approved business ranges or currency policy. A database row alone does not make a key writable.
- The web route fixes the admitted group and retains its required/optional form shape. Reject unknown and out-of-group setting entries explicitly rather than relying on `validated()` silently dropping keys. Exclude only recognized framework metadata in its proper location. Check target rows and expected group before writes, fail closed if a supported target is missing or misgrouped, and do not create settings on a management save.
- Keep all existing applicable parameter protections on the service write path and evaluate any state-dependent enforcement at the point needed to protect the write. Do not invent a currency trigger, symbol derivation rule, precision/rounding rule, or timezone transition. A direct web currency-allowlist check is not evidence of a post-use lock.

Controller-local validation and silent key filtering were rejected: they do not reliably reject a bad submission as a unit. Use array rules and Form Request cross-field checks where needed; keep stateful domain checks in the service write boundary.

### Commit settings together and read them from the database

- `SettingsService` owns the management transaction (`DB::transaction`) for the entire web submission. Normalize only validated entries, confirm all targets and applicable protections, and fail the transaction on any write error. Do not report success from a partial save.
- In `app/Models/Setting.php`, read `Setting::get()` and `Setting::group()` directly from DB, preserving casts, defaults and group values. In `app/Http/Middleware/HandleInertiaRequests.php`, source shared `auth.settings` directly from the database without changing nesting, value representation or visibility. Reuse the existing grouped DB read in `SettingsService::all()` where it preserves the exact contract; do not require cross-request memoization. Preserve the grouped `settings` and `groups` props. The shared settings prop is not a management permission.
- Remove `app/Services/SettingsCacheInvalidator.php` after coordinating removal of all its app and seeder references. In `Setting::set()` and `SettingsService::updateGroup()` remove only the now-unused cache coordination, not transactions, target-row locks, guards, writes or logging. Ignore legacy `settings.{key}`, `settings.group.{group}` and `settings` entries: do not read, refill, lock or evict them as part of these paths, and do not flush other caches.
- Same-connection reads inside a writing transaction can see their own tentative data. There is no persistent publication step: a separate subsequent request after actual commit or rollback reads the database result. This relies on the existing database transaction behavior; it does not certify concurrent production traffic or guarantee arbitrary failures cannot occur.
- Keep `Setting::set()` trusted and `app/Services/InstallationService.php`'s setup eligibility, provisioning and transaction intact. In `database/seeders/InitialData/PharmacySpanishSeeder.php` remove only `SettingsCacheInvalidator::sharedAfterCommit()` and its import; preserve `PermissionRegistrar::forgetCachedPermissions()`, seeded rows and transaction. No schema, migration or consumer changes.
- Provide one group-write boundary for AUD-04/#68, distinguishing completed changes from rejected or rolled-back attempts. The current bulk updates bypass model activity events; do not count them as evidence of complete audit behavior. Preserve applicable existing logging and coordinate at the service boundary, without defining event payload, cardinality, retention or a new audit framework. Do not block CFG-02 on implementing AUD-04 unless a concrete dependency is identified and approved.

Retaining or tuning the mutex was rejected: lease and wait tuning would retain a post-commit cache dependency and would not remove stale-fill risk. This uses direct reads to meet Punto 43's coherence outcome without promising production concurrency guarantees or changing the historical baseline.

## Risks / Trade-offs

- A required internal consumer may have escaped the static review → recheck before execution and stop for an owner decision if one appears. A stale wrapper must not ship calling removed routes.
- Removing persistent reuse can increase SQL → capture before/after Settings-table `SELECT` and total SQL counts for the same synthetic fixtures, requests, dependency/configuration and repetition sequence. Include grouped `GET /settings` (direct and shared props) and representative sales, cash shift, inventory and dashboard/reporting reads that use `Setting::get()` (e.g. `SalesOrderService`, `CashRegisterShiftService`, `StockAlertService`, `ReportingPeriodService`). Record initial/repeated requests, counts and deltas, plus revision and environment. Compare cold and previously warm legacy-cache reads at `abd5139` against the candidate; do not change consumer logic to measure. These counts are not a latency target. If the change causes a material regression, stop and submit the measured example for owner scope approval; no unrelated tuning.
- Misgrouped or missing data must not produce a false success → report the invalid operation and change nothing; no automatic repair/backfill is authorized.

## Migration Plan

After separate authorization, keep the retired route registrations absent and adopt direct reads and the narrow seeder cleanup together. No database migration, backfill or data-cache-wide flush. A rollback to the prior cache implementation could consume old keys that direct reads ignored, and reintroduces the documented risk; require a separate reviewed rollback plan rather than assuming a safe cache state. Do not revert valid committed setting values as a side effect.
