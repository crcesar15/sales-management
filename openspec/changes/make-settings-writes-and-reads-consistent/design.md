# Design

## Context

See [proposal](proposal.md) and the [Settings delta](specs/settings/spec.md). Authority and parameter ownership remain in the Settings baseline and discovery sections G-CFG-02, Explicit deferrals, and “Audit interface and cross-module review — 2026-11-28.” Use the later cross-module record for review status.

Static evidence at the planning revision: `app/Http/Controllers/SettingController.php:25–59` uses three group Form Requests and clears shared settings separately; `app/Http/Controllers/Api/SettingsController.php:18–46` queries directly and loops over raw input. `app/Services/SettingsService.php:18–43` filters stored group keys, bulk-updates individual rows, clears key/group caches, and supplies direct grouped reads. `app/Models/Setting.php:44–99` provides key/group cache reads, the single-key helper and activity options; `app/Http/Middleware/HandleInertiaRequests.php:42–72` supplies cached `auth.settings`. `app/Services/InstallationService.php:19–53` calls the helper inside a separate setup transaction. These are code observations, not executed findings.

## Goals / Non-Goals

**Goals:** Standardize the scoped backend layers: thin final web controller, authorized Form Requests, one Settings service transaction per web submission, and one commit-aware boundary for affected settings caches. Retire both Settings API operations; preserve web read formats and HTTP contracts.

**Non-goals:** No replacement API, schema or deployment data change, new domain policy, or Vue screen change. The grouped Inertia screen is not a paginated list. `DESIGN.md`, `PRODUCT.md` and the Vue list blueprint do not trigger visual work or review for wrapper-only cleanup; verify unchanged grouped props and screen. Do not refactor unrelated middleware, models, routes or resources.

## Decisions

### Retire only the Settings API; preserve the Inertia contract

| Channel | Decision | Contract |
| --- | --- | --- |
| Session-authenticated web | Retain `GET /settings`; `PUT /settings/general`, `/settings/tax`, `/settings/finance` | Preserve names `settings`, `settings.general.update`, `settings.tax.update`, `settings.finance.update`; grouped `Settings/Index` props (`settings`, `groups`); and existing redirect and session validation errors. Preserve shared `auth.settings` separately from management access. |
| Sanctum API | Retire `GET /api/v1/settings` (`api.v1.settings`) and `PUT /api/v1/settings` (`api.v1.settings.update`) together | Remove both registrations and their exclusive controller. No compatibility stub or replacement, and no change to shared `ApiCollection` or other API contracts. Until removal, preserve the existing route middleware and controller authorizations without exceptions. |

**Consumer evidence:** `resources/js/Pages/Settings/Index.vue:87,135,197` uses named web saves via Inertia. `resources/js/Composables/useSettingClient.ts:6–20` wraps both API routes; the bounded search of names, paths and wrapper calls found no active product caller. `tests/Feature/ApiSortDirectionTest.php:19,29` references the Settings GET in two shared datasets. The historical note in `.planning/research/ARCHITECTURE.md:537–538` does not establish current screen use, and `.planning/REQUIREMENTS.md` API-01/05 is not authorization. The owner confirmed there are no external applications using the software's APIs.

**Rationale and gate:** Retaining and standardizing the API was the earlier draft's way of satisfying Punto 43 across two channels. The revision proposes retirement instead, in the same release as the web fix; there is no rollout step that weakens existing API safeguards. This is not a change to the published baseline or historical approval. Reconfirm repository usage before execution; if a required internal consumer appears, stop before the test seal and return it to the owner rather than silently migrating it or removing its contract.

**Exact cleanup candidates for later authorization:** Alan removes only the Settings import and two registrations in `routes/api.php` and the exclusive `app/Http/Controllers/Api/SettingsController.php`. Murphy owns the two Settings dataset removals and replacement coverage before the test seal. Picasso removes only `resources/js/Composables/useSettingClient.ts` if still orphaned; preserve `useApi`, shared types, screen and props. Preserve shared resources/services. No specific live endpoint documentation file was established for cleanup; leave historical/planning documents intact and seek explicit execution scope for any newly evidenced exclusive live reference.

### Enforce admission rules for the existing web forms

- Use dedicated authorized Form Requests for each existing web write and the `PermissionsEnum::SETTINGS_MANAGE` gate with current middleware. Keep AUTH-01/#35 responsibility for current-account eligibility; do not add store, group or field grants.
- Make the existing General, Tax and Finance Form Requests the compatibility evidence for a shared explicit key/group and value-rule definition. General: `business_name`, `business_address`, `business_phone`, `timezone`, `date_format`, `datetime_format`; Tax: `tax_rate`; Finance: `currency`, `currency_symbol`, `decimal_precision`. Reuse observed constraints as current input compatibility, not as newly approved business ranges or currency policy. A database row alone does not make a key writable.
- The web route fixes the admitted group and retains its required/optional form shape. Reject unknown and out-of-group setting entries explicitly rather than relying on `validated()` silently dropping keys. Exclude only recognized framework metadata in its proper location. Check target rows and expected group before writes, fail closed if a supported target is missing or misgrouped, and do not create settings on a management save.
- Keep all existing applicable parameter protections on the service write path and evaluate any state-dependent enforcement at the point needed to protect the write. Do not invent a currency trigger, symbol derivation rule, precision/rounding rule, or timezone transition. A direct web currency-allowlist check is not evidence of a post-use lock.

Controller-local validation and silent key filtering were rejected: they do not reliably reject a bad submission as a unit. Use array rules and Form Request cross-field checks where needed; keep stateful domain checks in the service write boundary.

### Commit settings together, then refresh affected caches

- `SettingsService` owns the management transaction (`DB::transaction`) for the entire web submission. Normalize only validated entries, confirm all targets and applicable protections, and fail the transaction on any write error. Do not report success from a partial save.
- Centralize invalidation for `settings.{key}`, `settings.group.{group}` and shared `settings` for affected keys/groups at successful outer commit, before the successful response. Do not expose write-through values or invalidate so early that a reader can refill with pre-commit data. Direct grouped web reads keep their existing response shape and use committed rows. Preserve existing per-key casting/defaults. On rollback no tentative result should be published. This does not promise distributed snapshot isolation, remote cache outage recovery or exactly-once delivery.
- Keep `Setting::set()` a trusted internal helper, not an alternate permission-free management route. Make its affected invalidation commit-aware, including use within the existing installation transaction. Keep setup authorization, existing installed-state checks and setup behavior independent; adjust only cache coordination at that call site if necessary. Do not duplicate or move installation provisioning into Settings management.
- Provide one group-write boundary for AUD-04/#68, distinguishing completed changes from rejected or rolled-back attempts. The current bulk updates bypass model activity events; do not count them as evidence of complete audit behavior. Preserve applicable existing logging and coordinate at the service boundary, without defining event payload, cardinality, retention or a new audit framework. Do not block CFG-02 on implementing AUD-04 unless a concrete dependency is identified and approved.

## Risks / Trade-offs

- A required internal consumer may have escaped the static review → recheck before execution and stop for an owner decision if one appears. A stale wrapper must not ship calling removed routes.
- A helper called within a surrounding transaction may otherwise clear caches early → tie invalidation to the outer commit and verify both successful commit and late rollback using real transaction boundaries.
- Misgrouped or missing data must not produce a false success → report the invalid operation and change nothing; no automatic repair/backfill is authorized.

## Migration Plan

After separate authorization, deploy the retirement and web fix together. Ensure deployed route registration, including any route cache, reflects retirement. No database migration, backfill, seeder edits or data-cache-wide flush. A code rollback would restore the affected API routes with their original protections and restore prior web validation/cache behavior; it must not revert valid committed setting values.
