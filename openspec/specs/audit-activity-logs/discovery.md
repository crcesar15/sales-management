# Audit and Activity Logs Discovery Record

## Approval, publication and authority

- Date: 2026-11-28.
- The owner initially approved the English baseline and three bounded outcomes,
  then approved review corrections and four revised outcomes (`AUD-01`–`AUD-04`)
  with classification, priority, and Preparation as recorded below.
- The owner authorized publishing OpenSpec documentation only
  (`openspec/specs/audit-activity-logs/`, `openspec/config.yaml`,
  `docs/ai-setup.md`). GitHub issue publication was
  deferred per owner choice.
- Subsequent bounded revision approval covers `spec.md`, this discovery record,
  only the audit summary in `docs/ai-setup.md`, external ADRs 0093–0095, and
  documentation validation/diff checks. It does not authorize changing other
  baselines, existing ADRs, application files, or live backlog items.
- The owner later authorized GitHub publication and separately selected reuse
  of AUTH-03/#37 for AUD-01 rather than a duplicate issue, addition of P0 to the
  existing Project Priority field, `module:audit`, and bounded traceability
  updates. ADR 0096 records the decision; its only prior-ADR edit is the
  GitHub-publication restriction in ADR 0095's Status line.
- [spec.md](spec.md) is approved intent, not delivered or tested conformance.
- No implementation, operational-data/log access, mutating tests, migrations,
  integrations, agents/sessions/worktrees, commit, push, closure, or archive
  is authorized.
- With Audit and Activity Logs baselined, all 14 system modules have approved
  OpenSpec baselines; the **cross-module review** is next before any
  implementation gate is lifted.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intention.
- **Observed:** static source evidence, not a reproduced operational incident.
- **Executed verification:** explicitly reported documentation validation checks.
- **Gap:** missing approved capability or a static difference from approved intent.
- **Research:** an unresolved representation or coverage question, not a
  reproduced operational incident.
- **Deferred:** unbaselined detail or separately owned remaining work.

No application tests, operational database/log queries, or browser submissions
were executed during discovery. Declared migrations are not deployed-schema
verification, and read tests (`UserActivityLogTest.php`) are not executed
behavior.

## Static coverage and evidence

| Area | Sources read | Limits |
| --- | --- | --- |
| Required context | `AGENTS.md`, `.opencode/rules/product-workflow.md`, `openspec/config.yaml`, `docs/ai-setup.md`, `openspec/specs/dashboard-reports/{spec,discovery}.md`, ADR 0086 | Read-only inspection; prior deferrals retained |
| Routes, controllers & requests | `routes/web.php:325`, `routes/api.php:144`, `app/Http/Controllers/ActivityLogController.php`, `app/Http/Controllers/Api/ActivityLogController.php`, `app/Http/Requests/Api/ActivityLogs/ListActivityLogRequest.php`, `app/Http/Resources/ActivityLog/ActivityLogResource.php` | Static trace; no executed HTTP requests |
| Authorization & menu | `app/Enums/PermissionsEnum.php:67`, `database/seeders/PermissionSeeder.php:71-73`, `resources/js/Layouts/Composables/useMenuItems.ts:227-233` | Static trace of single `activity_log.view` grant |
| Models & `LogsActivity` | Presence/options search across 35 top-level models in `app/Models/`; `app/Models/User.php:50-71,103-118` | 29 top-level models use `LogsActivity`; 6 lack it (`PendingMediaUpload`, `ProductOption`, `ProductOptionValue`, `ProductVariantOptionValue`, `ReceptionOrderProduct`, `StockTransferItem`); trait presence is not operational coverage |
| Manual `activity()` calls | Searches across `app/Services/` and `app/Http/Controllers/`, `app/Services/UserService.php:80-209`, `app/Services/RoleService.php`, `app/Http/Controllers/RoleController.php`, `app/Http/Controllers/ProfileController.php`, `app/Http/Controllers/Auth/` | Source-supported unsafe password-hash recording path in `UserService.php:119-137`; overlapping CRUD logging paths; no explicit Role/Auth audit recording found in inspected entry points; not deployed-incident verification |
| Schema, config & scheduling | `database/migrations/2026_02_08_002614_create_activity_log_table.php` (+ 2615, 2616), `vendor/spatie/laravel-activitylog/config/activitylog.php`, `app/Console/Kernel.php` | `config/activitylog.php` unpublished; `subject_returns_soft_deleted_models = false` default; no scheduled `activitylog:clean` |
| Frontend & i18n | `resources/js/Pages/ActivityLogs/Index.vue`, `resources/js/Composables/useActivityLogClient.ts`, `resources/js/Types/activity-log-types.ts`, `resources/lang/{en,es}.json` | Behavioral trace only; no browser, visual, or accessibility audit |
| Tests | `tests/Feature/UserActivityLogTest.php` | Read only, never executed |
| Review: historical reads and identities | `ActivityLogResource.php:19-54`, `Index.vue:186-205`, `vendor/spatie/laravel-activitylog/src/Models/Activity.php:66-80`, `app/Models/User.php:115-118` | Current API restricts property keys; missing causer displays "System"; resolving soft-deleted models alone does not preserve event-time names |
| Review: child mutation paths | `ReceptionOrderService.php:81-85`, `ProductVariantService.php:85-96`, `ProductVariant.php:104-112`, `ProductVariantOptionValue.php` | Bulk line deletion and pivot synchronization do not establish events on the proposed child models; not executed operations |
| Review: auth context | `app/Providers/EventServiceProvider.php`, Auth controllers, `app/Http/Middleware/TrustProxies.php` | Framework auth lifecycle is distinct from audit recording; actual client-IP trust/deployment behavior has not been verified |

## Confirmed decisions

1. Keep `activity_log.view` global (not store-scoped) and strictly read-only.
   Never log credentials, password hashes, or tokens anywhere. Users trusted
   with `activity_log.view` may view recorded cost and purchase-price changes
   (ADR 0087).
2. Record and display both human-readable business actions (description and
   structured context) and field-level before/after diffs. Deduplicate
   redundant manual CRUD logs. Audit Role/Permission changes and Auth events
   (ADR 0088).
3. Keep the Audit Log strictly append-only with indefinite retention (no
   automatic cleanup purge). Keep consultation in-app without CSV/Excel export,
   with structured filters (date range, user, module/entity, event/action,
   search) and timestamps formatted in the configured business timezone and
   date/time format (ADR 0089).
4. Audit successful logins, failed logins (attempted identifier only, never
   password), logouts, and password resets/changes, capturing client IP address
   (ADR 0090).
5. Audit the 5 business child models (`ReceptionOrderProduct`,
   `StockTransferItem`, `ProductOption`, `ProductOptionValue`,
   `ProductVariantOptionValue`), exclude temporary `PendingMediaUpload`, and
   preserve soft-deleted actor/subject names on historical entries (ADR 0091).
6. Keep Audit consultation centralized in `/activity-logs` with expandable rows
   or a detail modal and authorized links to reachable subjects; do not add
   inline History tabs across every entity detail page (ADR 0092).

External ADRs **0087–0092** retain rationale and rejected alternatives.
The review additionally confirmed:

7. Record relevant costs in future lot/allocation audit entries under the audit
   grant, without historical cost backfill or expanded operational/report
   authority (ADR 0093).
8. Retain event-time actor and subject labels plus stable identity references
   for new entries; explicitly identify unavailable historical labels rather
   than inventing or backfilling them (ADR 0094).
9. Suppress secrets in historical as well as new audit responses; distinguish
   unauthenticated attempts from verified actors and genuine system events;
   require real bulk/pivot-operation coverage; separate urgent secret
   protection from recording improvements (ADR 0095).
10. Reuse credential-audit issue AUTH-03/#37 for AUD-01, preserving its original
    research body and labels while appending the approved correction scope.
    Add `type:fix` and `module:audit`, update its title and set P0 / Ready for
    proposal. Create only AUD-02–AUD-04 as new issues. Add the P0 Project option
    with prior option IDs/values preserved, and change only the readme's
    priority definition. Keep every outcome Backlog / execution:on-hold
    (ADR 0096).

These approvals do not establish conformance. In particular, exposing currently
hidden custom properties must not reveal legacy secrets. Recovering archived
models is not a substitute for retaining event-time identity labels.

## Approved bounded outcomes

All outcomes were published **Backlog / execution:on-hold**. Priority is
revisitable during cross-module review; Preparation never grants execution
authority. The publication map below is a traceability snapshot; GitHub Projects
owns subsequent live field values.

### G-AUD-01 — Prevent secret recording and secret exposure

- **AUD-01 / `bug` / P0 / Ready for proposal.**
- **Acceptance:** Close the unsafe `UserService::update()` recording path and
  prevent model/manual audit entries from containing passwords, hashes, or
  tokens. Exclude secrets from descriptions, properties, and diffs returned by
  the API or displayed in the UI, including historical entries. Read protection
  must not depend on database cleanup. No historical cleanup is authorized.
- **Evidence:** `app/Services/UserService.php:119-137` passes `$user->getChanges()`
  to `activity('users')->withProperties(...)` after updating a password cast as
  hashed in `User.php:107`. The current resource exposes only `old`/`attributes`;
  planned exposure of custom properties introduces a historical-read safety
  boundary. No deployed rows or actual historical exposure were inspected.
- **Ownership/dependencies:** Published in existing AUTH-03/#37, not a separate
  duplicate security issue. Preserve its original research history and actual
  exposure uncertainties; the current scope is secret protection. Coordinate
  AUTH-01/#35 access and AUTH-02/#36 password lifecycle without duplicating them.
- **Regression:** Service and direct-model password changes never record secrets;
  synthetic legacy entries containing secrets in custom properties, nested
  diffs, or descriptions never expose them through responses or display.
  The existing password test checks direct-model `old`/`attributes`, not the
  service's top-level custom properties (`UserActivityLogTest.php:69-85`).
- **Skills:** `laravel-best-practices`, `pest-testing`.

### G-AUD-02 — Audit Role/Permission changes and Authentication events

- **AUD-02 / `improvement` / P1 / Ready for proposal.**
- **Acceptance:** Record audit entries for role creation, edits, deletion,
  permission syncs, and user-role syncs (`RoleService` / Spatie `Role`). Record
  successful logins, failed logins (attempted identifier only—never password),
  logouts, and password resets/changes with client IP address. Label failed
  unauthenticated attempts explicitly and treat their identifiers as unverified,
  never as a verified account or a genuine system actor.
- **Evidence:** `app/Services/RoleService.php` and `app/Http/Controllers/Auth/`
  contain no explicit lifecycle audit recording in the inspected paths.
  Framework authentication events alone are not proof of an audit entry.
- **Dependencies:** Coordinates with `AUTH-01/#35` and `AUD-01`.
- **Regression:** Role CRUD, permission/user syncs, successful login, failed
  login for existing and nonexistent identifiers (password absent, IP present,
  attribution unverified), logout, and password reset/change. Validate client-IP
  attribution against the applicable trusted-proxy configuration in later
  authorized verification, not through operational access during discovery.
- **Skills:** `laravel-best-practices`, `pest-testing`.

### G-AUD-03 — Safe Audit consultation, identities, filters and business timezone

- **AUD-03 / `improvement` / P1 / Needs investigation.**
- **Acceptance:** Expose secret-safe action descriptions and structured properties
  alongside `old`/`attributes` in `ActivityLogResource`; render unified action
  summary, expandable/modal detail view, and authorized subject links in
  `Pages/ActivityLogs/Index.vue`. Retain event-time causer/subject labels and
  stable identity references for new entries despite later renaming/archive.
  For older entries, mark unavailable event-time names explicitly and distinguish
  any current labels. Soft-deleted relation retrieval alone is insufficient.
  Do not backfill historical names or label every missing actor "System". Add
  filters for date range, user/causer, module/entity, event/action, and text
  search. Format timestamps in the configured business timezone and date/time
  format (ADR 0074). Keep strictly append-only, indefinite retention, and
  in-app without export.
- **Evidence:** `ActivityLogResource.php:33-55` strips custom properties and
  formats raw server time (`Y-m-d H:i`); `Api/ActivityLogController.php:22`
  omits `withTrashed()` on `causer`; `ListActivityLogRequest.php:25-35` lacks
  date, causer, and module filters; `Index.vue:179-211` hides `description`,
  shows `Changes` only for `event === 'updated'`, and has no detail modal or
  subject link; `config/activitylog.php` is unpublished.
- **Dependencies:** `CFG-05/#62` (business timezone and date/time formats),
  `AUD-01` for safe historical/custom-property reads; coordinate identity and
  action representation with `AUD-02` and `AUD-04`. Exact representation remains
  investigation, not an approved schema.
- **Regression:** Manual business-action properties and descriptions render;
  renaming/archive preserves new event-time labels and identity references;
  legacy missing labels are explicit; unauthenticated and system actors remain
  distinct; subject links recheck independent authority; date/user/module/event
  filters and business timezone formatting work; no edit/delete/export routes.
- **Skills:** `laravel-best-practices`, `vue-best-practices`,
  `inertia-vue-development`, `tailwindcss-development`, `pest-testing`.
  Actual UI design/review also requires `impeccable` and `ui-ux-pro-max`.

### G-AUD-04 — Complete business recording without redundant CRUD entries

- **AUD-04 / `improvement` / P1 / Needs investigation.**
- **Acceptance:** Deduplicate redundant manual CRUD copies while retaining
  complementary action context and diffs. Cover business child creation,
  replacement, removal, and variant-option synchronization through actual
  application paths, without prescribing a trait as sufficient. Keep temporary
  upload staging excluded. Record relevant future lot/allocation costs without
  historical backfill. Coordinate new-entry identity evidence with AUD-03.
- **Evidence:** `ReceptionOrderService.php:84` bulk-deletes existing lines;
  `ProductVariantService.php:85,96,148,188` synchronizes values through a
  `belongsToMany` relation not configured to use `ProductVariantOptionValue`
  (`ProductVariant.php:104-112`). `Batch.php:142` and
  `SalesOrderStockAllocation.php:41` currently exclude `unit_cost`. Inspected
  service/manual and model paths also contain overlapping CRUD recording.
- **Dependencies:** `AUD-01` secret protection; coordinate event/identity
  representation with `AUD-02`/`AUD-03` and relevant Catalog, Reception,
  Inventory and Sales contracts. This outcome does not authorize rewriting
  their business workflows or changing their permissions.
- **Regression:** Exercise reception-line replacement, variant-value sync,
  child mutations, and future lot/allocation cost recording through real
  application paths; assert relevant removal/addition evidence and parent
  references. Verify redundant CRUD copies are absent without erasing useful
  business actions/diffs. Verify temporary staging exclusion.
- **Skills:** `laravel-best-practices`, `pest-testing`.

The owner approved this revised separation and preparation classification.
Original AUD-01's non-security recording work belongs to AUD-04; AUD-02 retains
its scope with explicit attribution safety. AUD-03 now identifies unresolved
historical/new identity representation. The later authorized publication reused
#37 and created three issues as recorded below; it did not authorize execution.

## Explicit deferrals

1. Historical database cleanup/redaction of any already-persisted password
   hashes in deployed `activity_log.properties` requires separate operational
   authorization. This deferral does not permit exposing secrets on reads.
2. Exact UI layout/design review of the expandable detail modal and subject-link
   map (`subject_type` to authorized routes) is deferred to proposal/design
   time.
3. Detailed OpenSpec changes/proposals/designs/tasks remain future preparation
   work; no change artifacts were created by backlog publication.
4. Full security, accessibility, visual, and performance verification, plus
   the **cross-module review** across all 14 baselined modules.
5. Exact snapshot/action representation, complete bulk/pivot/cascade path
   coverage, legacy missing identities/costs and safe client-IP attribution.
   No historical backfill, deployed-data inventory or operational log access
   is authorized.

## Executed documentation verification

- `OPENSPEC_TELEMETRY=0 npx --no-install openspec validate --all --strict --no-interactive`:
  14 specifications passed, 0 failed. The revised Audit specification has
  12 requirements. Informational long-requirement notices remain.
- `git diff --check`: passed. Because the audit directory is untracked, a
  separate read-only check also covered whitespace and final newlines in all
  six authorized documents and resolved relative links in the audit spec and
  discovery record; those checks passed.
- This revision changed only the audit spec/discovery pair and audit setup
  summary, and added external ADRs 0093–0095. The pre-existing
  `openspec/config.yaml` change was not edited by this revision.
- No application tests, operational queries, historical cleanup/backfill,
  GitHub publication, commits, pushes or implementation were performed.

These checks establish document structure and local consistency only, not
application conformance, exhaustive security coverage or completion of the
cross-module review.

## Authorized GitHub publication and readback

The owner first authorized publishing the Audit outcomes, then answered the
live-preflight ownership/priority questions: reuse #37 and add P0. These choices
also authorized the `module:audit` label, limited issue/Project changes,
ADR 0096 and Audit-only publication references in this spec/discovery pair and
the audit summary in `docs/ai-setup.md`. Earlier publication deferrals above
describe the preceding approval stages, not the current publication state.

### Published outcome map

| Outcome | Public issue | Initial Priority / Preparation |
| --- | --- | --- |
| AUTH-03 / AUD-01 — Prevent secret recording and exposure | [#37](https://github.com/crcesar15/sales-management/issues/37) — reused | P0 / Ready for proposal |
| AUD-02 — Audit Role/Permission and Authentication lifecycle | [#66](https://github.com/crcesar15/sales-management/issues/66) | P1 / Ready for proposal |
| AUD-03 — Safe audit consultation, identities and filters | [#67](https://github.com/crcesar15/sales-management/issues/67) | P1 / Needs investigation |
| AUD-04 — Business audit coverage and deduplicated recording | [#68](https://github.com/crcesar15/sales-management/issues/68) | P1 / Needs investigation |

All four read back **OPEN**, **Backlog**, `execution:on-hold`, without assignees
or milestones. #37 retains its original research body byte-for-byte as a prefix,
with an append-only current-scope refinement and updated title. Its original
`type:research`, `module:access` and on-hold labels are retained; `type:fix`
and `module:audit` are added. Its initial P1 / Needs investigation wording
remains historical; the appended refinement and Project fields explicitly
establish P0 / Ready for proposal. No issue is closed or replaced.

New issues use existing `type:improvement` and `execution:on-hold` labels with
`module:audit`. Their bodies retain acceptance, static evidence, coordination,
required skills, focused regression and authority limits, not implementation
task checklists. AUD-03 coordinates CFG-05/#62; no refinement to #62 or #35
was published. No automatic blocking relationships or execution order were added.

### Executed publication checks

- Preflight read all 64 issue bodies/metadata, all 64 Project items, field/label
  definitions and Project metadata, including the complete #37 research scope.
  This identified the duplicate owner and the missing P0 option before writes.
- External before/after snapshots are retained under
  `/tmp/opencode/ses_e03ae07abffe6RwYGHXM5Czdcu-audit-publication/`.
  They include repository/decision-log preservation hashes, not operational data.
- Readback found exactly 67 issues and 67 Project items: three additions and
  one refined existing outcome, not four duplicate additions.
- Full returned issue and Project-item comparisons preserved the 63 unrelated
  issues and 63 unrelated items. #37 changed only the authorized title/body,
  added labels, Priority and Preparation; its Backlog state remained intact.
- The only new repository label is `module:audit`; all prior label definitions
  were preserved. All 15 Project field definitions remain, with only P0 added
  to Priority. Prior P1/P2 IDs, colors, descriptions and unrelated values were
  preserved. Only the Project readme's priority-definition line changed.
- Repository file hashes, HEAD and branch were unchanged before the authorized
  local traceability updates. Earlier ADR hashes were preserved except ADR
  0095's authorized Status line; ADR 0096 was added.
- No automation/assignment/milestone/closure mutations were issued. Hidden
  GitHub configuration and automation behavior were not independently verified.
- No application code, operational database/log access, mutating tests,
  cleanup/backfill, commits/pushes, issue closure or OpenSpec archive occurred.
- After recording publication references, strict OpenSpec validation again
  passed all 14 specifications with 0 failures; informational length notices
  remain. `git diff --check` and separate untracked-document whitespace checks
  passed. Repository hashes confirmed only the three authorized traceability
  documents changed from the publication preflight; the pre-existing
  `openspec/config.yaml` change and all unrelated files were preserved.

Publication and readback verify backlog representation, not implementation.
Cross-module review remains pending; all implementation remains on hold.

## Cross-module review completion — 2026-11-28

On 2026-11-28, the owner reviewed and confirmed completion of the 49-point
cross-module review across all 14 baselined modules (`openspec/specs/*/`) and all
67 published backlog outcomes (`#2`–`#68`), with no unresolved cross-module
contradictions or open discovery questions remaining:

- **Catalog, Suppliers, and Purchasing:** Variant-only operational state
  (`CAT-04/#5`), unified catalog and stock-cost visibility separate from stock
  movements, offer edits, auxiliary catalogs, and profitability reporting
  (`CAT-05/#6`, `INV-01/#26`, `RPT-01/#63`–`RPT-03/#65`, `AUD-04/#68`), protected
  used units/conversions (`CAT-03/#4`), manual replacement-cost references
  (`CAT-06/#7`), sale-level below-cost justifications (`CAT-07/#8`),
  actual-action supplier/offer permissions and historical protection
  (`SUP-02/#14`), 60-day offer freshness (`SUP-03/#15`), and purchase-order
  preserved conditions, guarded corrections, partial supplier payments/voids
  independent of sales cash shifts, and early-close receipt settlement
  (`PO-01/#17`–`PO-05/#21`).
- **Receptions and Inventory:** Piece-level partial/selective receipts, strict
  post-today supplier receiving expiration, assigned-store active destinations,
  and lot/transfer reservation, transit reconciliation, reasoned adjustments, and
  concurrency boundaries (`REC-01/#22`–`REC-04/#25`, `INV-01/#26`–`INV-05/#32`,
  `TRF-01/#30`–`TRF-02/#31`).
- **Stores and Customers:** Store retirement requiring zero stock, no pending
  receptions/transfers, no open shifts, and no unfinished sales while preserving
  delivered-sale debt for cross-store collection (`STO-02/#39`); closing an
  employee's open shift before removing store assignment while keeping
  assignments, roles, and permissions separate (`STO-03/#40`); shared global
  customers with recoverable archive, optional shared email/names, and exact
  unique identifiers (`CUS-01/#41`, `CUS-02/#42`); and explicit clarification of
  Punto 33 (`CUS-03/#43`, `COL-04/#51`): carrying debt never automatically
  inactivates a customer or blocks new sales for an active customer (the
  nonblocking company-wide debt warning is shown and an authorized seller decides,
  with full payment required in POS and credit permitted in administrative sales),
  whereas explicitly inactive or archived customers are excluded only from new
  sales while remaining collectible for existing debt and able to complete
  previously saved sales.
- **Users, Roles, and Authentication:** Next-request enforcement of account
  state, permissions, store assignments, and administrative password replacement
  without erasing pending open-shift responsibilities (`AUTH-01/#35`), delegated
  role administration with last-active-superadministrator and occupied-role
  deletion guards plus roleless-account inactivation without automatic
  reactivation (`USR-01/#33`, `USR-02/#34`), and mandatory initial temporary
  password replacement with an unchecked-by-default forced-change option on edits
  (`AUTH-02/#36`).
- **Audit and Activity Logs:** Secret-safe activity logging and historical reads
  (`AUD-01/#37`, P0), role/permission and authentication lifecycle auditing with
  client IP and explicit unverified failed-attempt attribution (`AUD-02/#66`),
  global read-only audit consultation with event-time labels, stable identity
  references, explicit missing legacy labels, structured filters, and business
  timezone formatting (`AUD-03/#67`), and deduplicated business recording covering
  child/bulk/pivot paths and future lot/allocation costs (`AUD-04/#68`).
- **Settings and Dashboard/Reports:** Single-permission four-group settings with
  Bolivia initial defaults without overwriting existing configuration
  (`CFG-01/#58`), consistent web/API validation and cache invalidation
  (`CFG-02/#59`), initial BOB with automatic symbol and post-monetary-use lock
  (`CFG-03/#60`), configurable decimal precision applied to new calculations and
  collections with upward collection rounding and identifiable settlement
  differences (`CFG-04/#61`), safe business-timezone transition research
  (`CFG-05/#62`), effective-date collection reporting by receiving store and
  original collector (`RPT-01/#63`), distinct net-amount and base-piece variant
  rankings using saved sale conversions (`RPT-02/#64`), and current collected
  administrative sales awaiting handover (`RPT-03/#65`).

All 67 backlog outcomes remain `Backlog` with `execution:on-hold`. Following the
owner's explicit option-2 authorization, the 13 sibling `discovery.md` records
and the 34 cross-module/Audit-interfacing GitHub issues (`#3`, `#4`, `#5`, `#6`,
`#10`, `#14`, `#22`, `#27`, `#28`, `#30`, `#31`, `#33`–`#37`, `#39`–`#44`, `#51`,
`#58`–`#68`) received the append-only `## Audit interface and cross-module
review — 2026-11-28` traceability section, verified by GitHub readback
(`/tmp/opencode/cross-module-review-2026-11-28/after.json`) with all 33
non-targeted issues and all 67 Project items (`Backlog`, `execution:on-hold`,
`Priority`, `Preparation`, labels, and titles) preserved. Recording this review
does not verify application behavior or authorize application code edits,
operational data/log access, mutating tests, migrations, GitHub mutations,
commits, pushes, issue closure, or OpenSpec archive; each scoped proposal,
investigation, or implementation still requires explicit owner authorization
under `.opencode/rules/product-workflow.md`.
