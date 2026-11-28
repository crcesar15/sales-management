# Stores Discovery Record

## Approval, publication and authority

- Publication date: 2026-11-22.
- Session: `ses_dfeafc2feffeADfvTFuP4cK5DG`.
- Independent owner-facing discovery, without child agents, delegation or other
  sessions. Spanish interview; English specifications, decisions and public issues.
- The owner approved the consolidated English baseline, then separately approved
  STO-01–STO-03 and four existing-outcome refinements with classification,
  initial priority and preparation. After leaving Plan mode, the owner explicitly
  requested publication.
- [spec.md](spec.md) records approved intent, not verified implementation.
- Publication authorizes these documents, external decisions and deduplicated
  backlog work, not implementation, operational-data access, cleanup, migrations,
  mutating tests, commit, push, issue closure or OpenSpec archive.
- Whole-system discovery, cross-module review and later separate execution
  authorization remain required. No private transcript or identifiable
  operational data is included.

## Evidence vocabulary and verification limits

- **Confirmed:** explicitly approved business intent, not automatic code acceptance.
- **Observed:** static repository evidence, not a reproduced production incident.
- **Executed verification:** a specifically reported check/result. No application
  business behavior was verified by execution during this discovery.
- **Gap:** missing approved behavior or a static difference from it.
- **Research:** an unresolved guarantee, not an assumed demonstrated defect.
- **Deferred:** unbaselined business or technical detail.

No application tests, browser transactions, operational database queries,
migrations or account/stock changes were run. Declared migrations are evidence,
not verification of deployed constraints. Future executable checks require
separate authorization and an isolated synthetic environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
Discovery and publication preflight found `chore/opencode-setup` clean at
`27bdff9`, eight commits ahead of upstream. Publication does not commit or push.

## Static coverage

| Area | Evidence read | Coverage and limits |
| --- | --- | --- |
| Approved interfaces | Complete spec/discovery pairs for product-catalog, supplier-offers, purchase-orders, purchase-receptions, inventory-lots and users-roles; external ADR 0001, 0004–0034 | Existing agreements reused; scope exceptions did not baseline Stores automatically |
| Routes, grants and entry points | `routes/web.php:244–252`; `routes/api.php`; `app/Http/Controllers/StoreController.php`; `PermissionsEnum.php:45–49`; store entries in `PermissionSeeder.php`; menu entry in `useMenuItems.ts` | Web list/create/edit/update/archive/restore/status traced; no Store API CRUD controller or StorePolicy located; historical docs describe absent paths |
| Identity and lifecycle | `app/Services/StoreService.php`; `app/Models/Store.php`; both `app/Http/Requests/Store/*StoreRequest.php`; stores migration and `StoreFactory.php` | Full core files read; no actual duplicates, deployed constraints or live lifecycle attempts inspected |
| Store frontend and representation | Full `resources/js/Pages/Stores/{Index,Create/Index,Edit/Index}.vue`; `resources/js/Types/store-types.ts`; store resource/collection | Fields, mutation payloads, archive/restore grants and employee selection traced; no browser/design/accessibility audit; no store-specific client composable located |
| Employee assignments | Store controller/update service/request; `app/Services/UserService.php` create/update/assign/remove paths; `Api/UserController.php:149–171`; `Api/Users/AssignStoreRequest.php`; `UserPolicy.php:66–69`; store-user migration | Individual and list replacement interfaces reviewed; UI eligibility is not server enforcement; no live accounts queried |
| Reception boundary | `ReceptionOrderService.php:70–160`; `ReceptionOrder.php`; reception resource; complete approved reception records | Pending edit/completion/cancellation, destination and retired-store history boundary traced; full reception redesign remains REC outcomes |
| Transfer boundary | Full `StockTransferController.php`, `StockTransferService.php`, `CreateTransferRequest.php`, `StockTransfer.php` and transfer resource | Both endpoints, current eligibility and transit/lifecycle gaps read; approved reservation/transit model is not implemented; post-dispatch returns remain deferred |
| Stock/opening boundary | `CreateAdjustmentRequest.php`; `StockAdjustmentService.php:46–141,155–203`; `Batch.php:71–99`; Stores edit opening handler/template; approved Inventory baseline | Movement state checks, registered-versus-sellable stock and definitive finalization boundary; no stock mutation or universal allocation policy inferred |
| Cash/Shift boundary | `CashRegisterShiftController.php`; `CashRegisterShiftService.php:78–235`; full `PosSessionService.php`; `CashRegister.php`; open/close shift requests | Open-shift ownership, store membership and retirement boundary only; complete Cash/Shift permissions, reconciliation and exceptions remain separate |
| Sales/history boundary | `SalesOrder.php:64–67`; `SalesOrderResource.php`; store-related references in `SalesOrderService.php` and sales/reception/transfer templates; `ReportingScopeService.php` | Current-name serialization and archive filtering risks reviewed; no complete pending-sale, collection or debt rules invented |
| Tests | Full `tests/Feature/Stores/StoreManagementTest.php` and `StoreUserAssignmentTest.php`; store-scoped sales test located | Assertions read, never executed; current restoration expectations differ from final intent; no claim of exhaustive indirect coverage |
| Historical documents | `docs/phase-1-foundation/04-store-management/{overview,backend}.md`; targeted `docs/PRD.md` store references | Evidence only: old API/show/policy descriptions, store-specific role wording and store-scoped purchases are not approved requirements |

Bare PHP names refer to corresponding `app/` directories; declared migrations,
factories and seeders are under `database/`. Source searches were restricted to
declared source, tests and docs, not runtime storage/logs. This is bounded
workflow coverage, not exhaustive security, UI, API-consumer or performance review.

## Confirmed decisions and reconciliation

1. An active store needs only name/code. Optional contact/address fields do not
   independently block registration or activation.
2. Names use normalized comparison ignoring case, accents and redundant spaces;
   codes remain unique. Inactive/archived records reserve both. Corrections
   retain identity and appear in sales without changing transaction values.
3. Store administration is global under applicable action authority. Store
   editors may self-assign; operational action grants remain independent.
4. Newly added employees must be active and non-archived. Removal requires prior
   closure of that employee's open shift in that store. All assignment paths
   retain their applicable grants and equivalent business guards.
5. Retirement/restoration preserves assignments without changing account states
   or global cumulative roles. Current eligibility and scope still govern access.
6. The final owner decision requires **zero registered pieces before both
   inactivation and archiving**, including expired/damaged stock. This replaces
   the earlier interview alternative allowing inactivation with stock.
7. Resolve every pending reception before either retirement action: authorized
   completion, cancellation or eligible destination correction. Do not automate
   cancellation or reassignments. Existing defensive destination rechecks remain.
8. Resolve transfers at either endpoint before retirement through reconciliation
   or valid cancellation. No automatic dispatched-stock restoration. The owner
   clarified that this referred to store reactivation, not variant reactivation.
9. Close every open shift before either retirement action, including direct
   archive. A configured active cash register without an open shift is not a
   retirement blocker; the owner explicitly distinguished these meanings.
10. Inactive stores cannot initiate sales, open shifts or move stock. Reactivate
    the store before movements without changing approved retired-variant
    movement eligibility.
11. Archive retains the pre-archive active/inactive state; restore preserves it.
    Keep assignments, historical store identification and opening finalization.
12. Preserve approved scope, global purchases, original agreements and settlement.
    Retirement creates no sale cancellation, payment, settlement or reopened
    opening inventory. Full pending-sales/collection/Cash rules remain deferred.

External ADRs 0035–0038 retain reasons and rejected alternatives. Earlier ADRs are
not rewritten: these choices refine the previously deferred store-lifecycle
interfaces of 0021/0024/0029 and preserve their defensive access/eligibility rules.

## Approved outcomes and static gaps

Initial classifications/priorities/preparation were approved separately from
content and publication. They remain globally revisitable, not a delivery order.
Every result retains its own regression; there is no generic final testing issue.

### G-STO-01 — Enforce normalized store identity

- Outcome: **STO-01**.
- Classification: **Validation correction**.
- Priority: **P1**; Preparation: **Ready for proposal**, not implementation readiness.
- Acceptance: unique normalized names; unique codes; inactive/archived identities
  remain reserved; authorized corrections retain store identity and appear in
  existing sales. Registration needs only name/code, with optional contact/address.
- Evidence: `app/Http/Requests/Store/CreateStoreRequest.php:24–32`;
  `UpdateStoreRequest.php:25–38`;
  `database/migrations/2026_01_18_211908_create_stores_table.php:18–25`.
  Name uniqueness is absent; code uniqueness already exists. Code uppercasing
  is observed behavior, not approval of additional normalization rules.
- Dependencies: STO-02 for archived-store historical identification. Existing
  collisions require separately authorized assessment, never automatic cleanup.
- Regression: case/accent/space equivalents; inactive/archived duplicates;
  unchanged own identity; conflicting corrections; historical sales display;
  active creation without optional contact/address fields.
- Skills: `laravel-best-practices`, `pest-testing`, `vue-best-practices`,
  `inertia-vue-development`; mandatory UI/styling skills if applicable.

### G-STO-02 — Guard store retirement and preserve restoration/history

- Outcome: **STO-02**.
- Classification: **Lifecycle business change plus integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: both inactivation and archive require zero registered pieces, no
  pending receptions, no unresolved transfers and no open shifts. No automatic
  stock erasure, cancellation or settlement. Inactive/archived stores cannot
  initiate prohibited operations. Restore pre-archive state; retain assignments,
  historical identification and definitive opening finalization.
- Evidence: `app/Services/StoreService.php:113–155` lacks retirement guards and
  forces active restoration. Historical relations in `app/Models/SalesOrder.php`,
  `ReceptionOrder.php`, `Batch.php`, `StockTransfer.php` and `CashRegister.php`
  normally exclude archived stores. `app/Services/PosSessionService.php:33–51`
  and `CashRegisterShiftService.php:78–123` do not establish full store-state
  eligibility. `StoreController.php:113–119` accepts status outside a Form Request;
  `Store.php:97–100` binds archived stores, so every mutation path needs review.
- Investigation/dependencies: REC-03/#24, INV-01/#26, TRF-01/#30, TRF-02/#31,
  INV-05/#32; Sales/POS and Cash discovery. Review all status/edit/archive paths,
  concurrent retirement versus new operations, legacy inconsistencies and
  restore-button/grant compatibility (`Stores/Index.vue:270–278` uses store-edit
  while the controller checks store-restore). Do not invent pending-sale/debt
  rules or a new unified store permission.
- Regression: each blocking condition independently; expired stock; either
  transfer endpoint; direct archive; active/inactive restoration; preserved
  historical identity; stale screens/direct requests; concurrent retirement
  boundaries only under later isolated-test authorization.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-STO-03 — Enforce eligible store membership and open-shift removal guards

- Outcome: **STO-03**.
- Classification: **Assignment validation and integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: only active, non-archived employees may be added. Store editors
  may self-assign. Removing an assignment requires closing that employee's open
  shift in the store. Equivalent guards apply through store-list synchronization
  and user-side assignment/removal. Lifecycle operations retain assignments
  without changing accounts or global roles.
- Evidence: `app/Http/Requests/Store/UpdateStoreRequest.php:39–40` checks
  existence only; `app/Services/StoreService.php:91–98,163–190` and
  `app/Services/UserService.php:86–87,129–130,164–190` lack the agreed
  eligibility/shift guards. `StoreController.php:72–80` offers active users,
  but a filtered selector is not server enforcement.
- Dependencies: STO-02, AUTH-01/#35 and Cash/Shift discovery. Investigate complete
  write-path coverage, bulk replacement, concurrent shift opening/removal and
  inactive existing-member representation. Do not duplicate global role/account
  safeguards or silently merge store-edit and user-edit grants.
- Regression: delegated editor without user-edit authority; self-assignment;
  inactive/archived additions; omitted versus empty member lists; individual/bulk
  removal with an open shift; preserved assignments through retirement/restoration.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

## Existing outcomes refined without duplication

All four retain their current priority, preparation, labels and execution status.
The new Store outcomes own retirement/membership guards, not the existing
operational filtering, dispatch/reconciliation or concurrency redesign.

- **REC-03/#24 — P1 / Needs investigation:** coordinate resolution of receptions
  before retirement with STO-02. Preserve reception action/scope enforcement and
  defensive active/non-deleted destination checks, including completion rechecks.
  Regression includes pending-reception retirement rejection, authorized
  destination correction and defensive rejection of inconsistent retired targets.
- **INV-01/#26 — P1 / Needs investigation:** explicitly require active stores for
  stock movements and prior store reactivation, not reactivation of commercially
  retired variants. Preserve assigned scope, admin exception and independent
  movement grants. Regression adds direct inactive-store movement requests and
  the distinction between store and variant state.
- **TRF-02/#31 — P1 / Needs investigation:** resolve the deferred retirement-in-
  transit question by blocking retirement of either endpoint until reconciliation
  or valid cancellation. Post-dispatch returns remain deferred, and no automatic
  source restoration is introduced. Regression includes either endpoint with
  partially arrived/unresolved quantities and terminal reconciliation boundaries.
- **INV-05/#32 — P1 / Needs investigation:** include retirement versus stock-
  movement concurrency in its bounded research rather than create another generic
  testing result. Investigate whether retirement guards and competing movements
  share sufficient authority/locking, including reception and dispatch interfaces.
  This is research, not a reproduced concurrency failure. Coordinate REC-04/#25
  without duplicating its purchase-reservation/completion research.

Required skills for these refinements: `spec-miner`, `laravel-best-practices`,
`pest-testing`; Vue/Inertia skills and mandatory UI/styling skills when applicable.
**AUTH-01/#35** and **TRF-01/#30** are coordination references without proposed
body/field changes. No new generic authorization, transfer or test outcome is created.

## Existing tests, limitations and deferrals

- `StoreManagementTest.php` covers seeded administrator versus salesman access,
  create/update validation, uppercase/unique codes including archived records,
  basic archive/restore and activity presence. Its inactive-to-active restoration
  assertion conflicts with the approved state-preserving rule.
- `StoreUserAssignmentTest.php` covers replacement, empty lists, existing IDs and
  activity presence, not eligible employee states, delegated editor/self-assignment,
  open-shift removal guards or all user-side paths.
- No application tests were executed. Searches/reading do not establish complete
  indirect coverage. Later regression belongs to its bounded outcome.

Deferred areas:

1. Full Customers, Sales/POS, pending-sale disposition, collections, debt and
   Cash/Shift workflows. No retirement-triggered cancellation or settlement rule
   is invented. Complete these discoveries before implementation planning closes.
2. Post-dispatch return/cancellation mechanics; no automatic stock restoration.
3. Exact code normalization, restore-grant compatibility, archived-record editing,
   legacy identity collisions or retired stores with remnant/open operations.
4. Concurrency, retries, atomic membership/lifecycle changes, actual deployed
   constraints, backfills and legacy remediation. No operational inventory or
   cleanup is authorized by discovery/publication.
5. Audit presentation/retention, complete location configuration, logos/receipt
   branding, exhaustive UI/accessibility/security/performance/API compatibility.
   Historical docs alone do not approve these capabilities.

Subsequent owner-approved [Customers discovery](../customers/discovery.md) defines
the same global customers for every store, not store-owned customer identities.
Customer inactivation/archive may retain debt; saved sales and authorized
existing-debt collections may continue without customer recovery. This does not
approve new operations in inactive stores, expand operational sales-history
scope or define complete Collections/Cash workflows. STO-02 retains store
retirement ownership; no existing Store outcome is modified.

Subsequent owner-approved [Sales/POS discovery](../sales-pos/discovery.md) resolves
the deferred pending-sale boundary: both inactivation and archive additionally
require resolution of every unhanded-over, uncancelled sale, including quotation
drafts and validated sales. Retirement does not cancel them or refund advances.
Delivered-sale debt alone does not block retirement and remains linked to
sale/customer/store without settlement. STO-02/#39 receives this bounded
refinement with unchanged priority/preparation/status; INV-05/#32 coordinates
competition with delivery. The sale store is fixed from first save. Later
collection routing remains for Collections/Cash and does not authorize opening
shifts or moving stock in inactive stores.

Subsequent owner-approved [Collections/Debt discovery](../collections-debt/discovery.md)
resolves later routing: collect existing delivered debt through another
authorized active receiving store and the collector's current open shift,
without restoring the retired origin store or relocating its sale. Preserve
original-store and receiving-store identification, customer links and closed
history; no retirement-triggered settlement. STO-02/#39 receives this bounded
addition with unchanged fields. SAL-01 and COL outcomes own collection action
scope and financial records. Existing zero-stock/reception/transfer/shift/
unfinished-sale retirement guards remain unchanged; complete Cash discovery
is still separate.

## Publication tracking

Subsequent owner-approved [Cash/Shift discovery](../cash-registers-shifts/discovery.md)
requires one open shift per register/cashier, prior closure before register
deactivation, fixed register store from its first shift and retained used-register
history. Independent cashier-entered openings do not inherit prior counts;
post-close owner pickup remains external, not a verified handover record.
Daily exceptional closure resolves absent/blocked cashiers without account
recovery, under current scope and authority. STO-02/#39 and STO-03/#40 retain
their existing retirement/membership guards and unchanged bodies/fields; CSH
outcomes implement their register/shift side and coordinate lifecycle concurrency.
This does not alter employee roles, make configuration access global financial
access or authorize operational-data access/implementation.

GitHub Issues owns bounded outcomes/acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live priority, preparation and execution. Repository issues are public.

Pre-publication readback found thirty-six existing open outcomes, all Project
items Backlog/on hold, and no separate Store outcome. The approved publication
adds STO-01–STO-03 and only refines the bodies of #24, #26, #31 and #32. Existing
priority, preparation, labels and execution fields are preserved.

No scoped OpenSpec change, design/tasks, duplicate Kanban/Todo backlog, application
implementation, commit, push, issue closure or archive is created by publication.
Public issue references and executed publication checks are recorded below only
after readback; this is a snapshot, not a second live backlog.

### Published backlog snapshot

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| STO-01 — Enforce normalized store identity | [#38](https://github.com/crcesar15/sales-management/issues/38) | P1 | Ready for proposal |
| STO-02 — Guard store retirement and preserve restoration/history | [#39](https://github.com/crcesar15/sales-management/issues/39) | P1 | Needs investigation |
| STO-03 — Enforce eligible store membership and open-shift removal guards | [#40](https://github.com/crcesar15/sales-management/issues/40) | P1 | Needs investigation |
| REC-03 — Reception eligibility, existing outcome refined | [#24](https://github.com/crcesar15/sales-management/issues/24) | P1 unchanged | Needs investigation unchanged |
| INV-01 — Movement eligibility, existing outcome refined | [#26](https://github.com/crcesar15/sales-management/issues/26) | P1 unchanged | Needs investigation unchanged |
| TRF-02 — Transfer retirement boundary, existing outcome refined | [#31](https://github.com/crcesar15/sales-management/issues/31) | P1 unchanged | Needs investigation unchanged |
| INV-05 — Retirement/movement concurrency, existing research refined | [#32](https://github.com/crcesar15/sales-management/issues/32) | P1 unchanged | Needs investigation unchanged |

All three new public issues were added to the existing private Project as
**Backlog** with `execution:on-hold`: all P1, one Ready for proposal and two
Needs investigation. One new `module:stores` label groups identity, lifecycle
and employee assignment outcomes. Existing labels and Project configuration,
fields, description and privacy were preserved. The Project contains
thirty-nine items after publication.

Each new issue contains acceptance, source evidence, dependencies/investigation,
focused regression, required skills and verification boundaries. The four
existing issues received one append-only Stores refinement each, with no
title/state/label/priority/preparation/status changes. AUTH-01/#35 and TRF-01/#30
remain coordination references with unchanged bodies and fields. Dependencies
do not establish automatic blocking relationships.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` confirmed the existing local root and
  no active changes; no change or detailed tasks were scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  seven specifications, zero failures. Long-requirement suggestions in earlier
  specifications are informational.
- `npx --no-install openspec list --specs --json` recognizes Stores with eighteen
  requirements, alongside catalog 30, supplier 18, purchase 25, reception 16,
  inventory 26 and Users/Roles 20.
- `git diff --check` passed. New Markdown and external ADRs were also checked
  for whitespace, final newlines, requirement/scenario structure and local links.
- Exact readback compared all thirty-six previous issue titles, bodies, states
  and labels. Thirty-two bodies remained unchanged; #24/#26/#31/#32 match the
  original bodies plus precisely their approved additions. Every prior title,
  state and label was preserved.
- Exact Project readback compared every prior complete item object, allowing
  only those four content-body additions. Item IDs, priority, preparation,
  labels and status remained unchanged. The Project stays private with the
  same configuration and fields and thirty-nine items.
- All three new issue titles, bodies and label sets matched publication inputs;
  all were open and had the approved Project fields and Backlog/on-hold status.
  Existing label descriptions/colors were also preserved.
- These checks establish documentation/backlog publication, not application
  conformance. No application test, operational-data query, migration, stock/account
  mutation, commit, push, issue closure or OpenSpec archive was performed.

Repository publication includes the two Stores files, bounded references in
reception/inventory/Users discovery records, AI setup context and the descriptive
OpenSpec capability list. No workflow-rule or application-code/configuration
changes were made. ADRs 0035–0038 remain external to the repository. Repository
changes remain uncommitted and unpushed; implementation stays on hold.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Store agreements (Puntos 31–32)
and Audit interfaces without altering prior specifications or execution status:

- **Confirmed Store scope and boundaries:** Normalized store identity
  (`STO-01/#38`); store retirement requiring zero stock (including expired and
  damaged), no pending receptions, no unresolved transfers at either endpoint, no
  open shifts, and no unfinished sales or quotations while preserving
  delivered-sale debt for cross-store collection (Punto 31, `STO-02/#39`); and
  closing an employee's open shift before removing store assignment across both
  store and user paths while keeping assignments, roles, and permissions separate
  and allowing immediate account blocking (Punto 32, `STO-03/#40`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** New audit entries retain
  event-time store and employee labels (`AUD-03/#67`) and deduplicated
  membership/lifecycle recording (`AUD-04/#68`) without modifying store
  permissions or workflows.

All Store outcomes remain `Backlog` with `execution:on-hold`; this review does
not authorize application edits, operational data/log access, mutating tests,
migrations, commits, pushes, issue closure, or OpenSpec archive.
