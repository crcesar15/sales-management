# Users and Roles Discovery Record

## Approval, publication and authority

- Date: 2026-11-21.
- Session: `ses_dfee6e7ecffes2rWrW4SjbOPIK`.
- Independent owner-facing session; no child sessions, agents or delegation.
- The owner approved the English baseline after correcting self-edit authority
  and the password-edit checkbox default, then separately approved five outcomes
  with classification, initial priority and preparation, then explicitly requested
  publication.
- [spec.md](spec.md) is intended behavior, not verified implementation.
- Spanish interview; English repository records, decisions and public issues.
  No private transcript, credentials or identifiable operational records are published.
- Publication does not authorize implementation, real-data access, cleanup,
  migrations, mutating tests, commit, push, issue closure or OpenSpec archive.
  Whole-system discovery, cross-module review and later execution authorization
  remain required.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intent, not automatic acceptance of code.
- **Observed:** static repository evidence, not a reproduced runtime incident.
- **Executed verification:** a specifically reported command/result; no application
  behavior was verified by execution.
- **Gap:** observed deviation from approved intent or missing approved behavior.
- **Research:** an unresolved guarantee or risk, not a presumed proven defect.
- **Deferred:** an explicitly unbaselined business/technical detail.

No application tests, login/recovery transactions, browser transactions,
operational database queries or data mutations were executed. Declared migrations
are schema evidence, not deployed-constraint verification. Future executable
checks require separate authorization and an isolated synthetic environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
The checkout was clean at `ab4139a` on `chore/opencode-setup`, seven commits ahead
of upstream. Publication does not commit or push those commits or these documents.

## Static coverage

| Area | Evidence read | Limits |
| --- | --- | --- |
| Approved interfaces | Complete spec/discovery pairs for all five prior capabilities; external ADR 0001, 0004–0029 | Reused intent; not full Users/Stores approval or implementation proof |
| User web/API entry points | `routes/web.php`; `routes/api.php`; web/API `UserController.php`; all user store/update/status/assignment/list requests; `UserService.php`; `UserPolicy.php` | CRUD, archive/restore, role/store synchronization and action checks traced; no requests executed |
| Role and permission entry points | Web/API `RoleController.php`; `Api/PermissionsController.php`; role requests; `RoleService.php`; `RolesEnum.php`; `PermissionsEnum.php`; role/permission seeders | Creation, permission selection, membership and deletion traced; inherited Spatie behavior not exhaustively verified |
| Models/schema/resources | `User.php`; user and Spatie permission-table migrations; store-user migration; `UserResource.php`; `RoleResource.php`; user factory | Multiple-role declarations, soft deletion, identity reservations and response shapes read; no stored records inspected |
| User/role frontend | Users create/edit/list scripts and selected templates; Roles create/edit scripts and templates, list script, PermissionMatrix; user types/client; usePermissions | Field validation, multiple roles, role-member editing and submission traced; no visual/browser/accessibility audit |
| Shared access | `AuthServiceProvider.php`; `AppServiceProvider.php`; `Kernel.php`; `Authenticate.php`; `HandleInertiaRequests.php`; useAuth, v-can directive, sidebar excerpt, `ReportingScopeService.php` | Current authority representation and scope precedent read; not exhaustive security/caching/API verification |
| Store assignment boundary | `StoreController.php:67–92`; `StoreService.php:84–106,163–190`; store update request; assignment tests | Store-edit/user-edit routes into membership traced; complete Stores lifecycle remains separate |
| Authentication/recovery | Login/ForgotPassword/ResetPassword controllers; Auth LoginRequest; Auth page scripts and selected templates; useAuthClient; route declarations | Username entry, email recovery, inherited traits and route/client mismatches identified; no actual login, mail or session checks |
| Personal access/bootstrap boundary | UserPreference controller/request/service; AppUserMenu; ProfileController/ProfileUpdateRequest; `InstallationService.php` | Preference independence and unrouted profile references reviewed; installation policy and complete profile feature deferred |
| Tests | `UserTest.php`; `RoleTest.php`; `Stores/StoreUserAssignmentTest.php`; `UserActivityLogTest.php`; scoped test searches | Assertions read, never executed; searches found guest redirects but no direct authentication/recovery lifecycle suite |
| Historical documents | Foundation user/authentication/role overviews; AI setup context | Evidence only; fixed-role/no-role-creation claims and old permission names differ from current code and approved intent |

Bare PHP names refer to corresponding `app/` files; Vue evidence is under
`resources/js/`; migrations/factories/seeders under `database/`; tests under
`tests/Feature/`. Coverage is bounded, not an exhaustive UI, security, performance
or API-consumer assessment.

## Confirmed decisions and reconciliation

1. Retain global cumulative roles and global delegated Users/Roles administration.
   User managers can appoint superadministrators; role managers can grant any
   available permission and edit members without an extra user-management grant.
2. Store editing includes employee membership, without baselining complete Stores.
3. Protect the superadministrator role and all system permissions; preserve an
   active non-archived superadministrator across account and membership changes.
4. Delete ordinary roles only after explicit removal of every member.
5. Removing the final role inactivates the account. Later assignment never
   automatically activates it.
6. Preserve pre-archive active/inactive state on restoration, identity reservations
   and operational history. No unknown historical state is fabricated.
7. The final self-edit rule allows authorized own-field and own-role edits but
   prohibits self-inactivation/archiving. It replaces the earlier interview
   alternative prohibiting all own-account administration.
8. Inactive/archived access and authority changes take effect from the next request,
   including API/remembered access where applicable. Recovery never activates.
9. Initial administrative passwords are temporary. On editing, mandatory change
   is explicitly optional and **unchecked by default**. This replaces the earlier
   draft making every administrative replacement temporary.
10. Every administrative password replacement invalidates previous sessions,
    independently of that option. Email-recovery passwords are definitive.
11. Existing action/scope/business-history contracts remain unchanged; administration
    is not a new ordinary-user global stock/reception exception.

External ADRs 0030–0034 retain reasons and rejected alternatives. They do not
rewrite old ADRs or supersede prior catalog, receiving or inventory contracts.

## Approved outcomes and static gaps

All five outcomes have owner-approved initial classification/priority/preparation.
They remain globally revisitable, not a delivery schedule. Every outcome includes
its regression expectations; no generic final testing issue is created.

### G-USR-01 — Protect administrator roles and guarded membership management

- Outcome: **USR-01**.
- Classification: **Authorization/integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: preserve multiple cumulative global roles and broad authorized
  role/member assignment; protect the superadministrator from renaming, deletion
  and permission loss; retain all system permissions; protect the last active
  non-archived superadministrator on every membership path; reject ordinary-role
  deletion until all members are removed. Do not expand operational store scope.
- Evidence: `app/Services/RoleService.php:79–131`;
  `app/Http/Controllers/Api/RoleController.php:50–97`;
  `app/Services/UserService.php:80–84,123–127`; role requests and role/permission
  seeders. Current deletion detaches members and inspected paths lack the guards.
- Dependencies/investigation: coordinate USR-02 account-state/roleless transitions,
  AUTH-01 effective grants and CAT-05/#6's separate catalog permission redesign.
  Investigate archived-member visibility, every membership-changing path,
  protected-role identity, future permission provisioning and concurrent final-
  administrator removal. No automatic blocking relationship is assumed.
- Regression: authority in isolation, own-role editing, multiple roles, protected
  mutations, active/inactive/archived members, occupied/empty deletion and competing
  final-administrator changes.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-USR-02 — Preserve user lifecycle state and roleless-account inactivity

- Outcome: **USR-02**.
- Classification: **Correction plus business change**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: retain history and identity; restore pre-archive active/inactive state;
  inactivate on final-role loss without automatic reactivation on reassignment;
  allow authorized own-field/own-role editing but no self-inactivation/archive;
  protect the final active administrator on retirement. Apply equivalent business
  guards through web/API. Preserve mandatory identity and reserved uniqueness.
- Evidence: `app/Services/UserService.php:105–139,146–158,196–207`;
  `app/Http/Controllers/UserController.php:86–107`; API user controller;
  `app/Policies/UserPolicy.php:39–60`; web/API user requests. Archive overwrites
  state, restore forces active, and API own-update policy differs from final intent.
- Dependencies/investigation: USR-01 owns role protection/deletion; AUTH-01 owns
  access enforcement. Investigate archived records lacking recoverable prior state,
  roleless transitions, restore-grant mapping, archived-account editing and
  transactional state/membership coordination. No invented legacy-state backfill.
- Regression: active/inactive archive/restore, both final-role-removal interfaces,
  reassignment without activation, own edits versus retirement, last-admin state
  guards and preserved history/identities.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-AUTH-01 — Enforce current account access and next-request authorization

- Outcome: **AUTH-01**.
- Classification: **Access-control correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: block inactive/archived operation from the next request through web,
  remembered authentication and API; recovery never activates. Apply current roles,
  permissions and stores without relogin. Administrative password replacement
  invalidates previous sessions with either forced-change choice. Stale UI is not
  authority.
- Evidence: `app/Http/Controllers/Auth/LoginController.php`;
  `app/Http/Middleware/Authenticate.php`; `app/Http/Kernel.php`;
  `app/Http/Middleware/HandleInertiaRequests.php`; user mutation methods; useAuth
  and v-can. Inspected custom paths do not establish every required guarantee;
  no security incident was reproduced.
- Dependencies/investigation: USR-01/02 supply authority/state; AUTH-02 supplies
  password-change state. Trace inherited authentication/recovery in installed
  versions, session/remembered-login semantics, Sanctum request paths, permission
  caching and races. REC-03/#24 and INV-01/#26 retain module-specific store
  enforcement. Token issuance/abilities and post-recovery-session policy are deferred.
- Regression: each next-request change, existing sessions, remembered login, API,
  stale UI/direct requests, permission addition/removal, revoked assignment and
  password replacement under either option.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-AUTH-02 — Support initial temporary passwords and optional forced changes on editing

- Outcome: **AUTH-02**.
- Classification: **New functionality / business improvement**.
- Priority: **P2**; Preparation: **Needs investigation**.
- Acceptance: initial registration requires replacement before normal use. Editing
  offers a translated explicit forced-change checkbox/switch, unchecked by default;
  checked requires replacement, unchecked does not. AUTH-01 invalidates previous
  sessions for either choice. Provide the account-holder mandatory-change
  interaction. Recovery passwords are definitive without activation. Unrelated
  profile saves must not silently replace credentials.
- Evidence: user requests/model/declared migration and
  `resources/js/Pages/Users/{Create,Edit}/Index.vue` lack the reviewed state/flow.
  `AppUserMenu.vue:28–30` references a profile route not located in `routes/`.
  Existing ProfileController/ProfileUpdateRequest do not establish a routed,
  compatible password-change feature.
- Dependencies/investigation: AUTH-01/USR-02; safe routing, own-profile integration,
  temporary-state handling, legacy-account/installer compatibility. No invented
  forced-reset backfill, complete profile redesign or public registration feature.
- Regression: first access, checked/unchecked default, omitted password,
  mandatory-change bypasses, recovery, own password interaction, inactive accounts
  and old-session rejection.
- Priority rationale: P2 new user-facing functionality, distinct from P1 account
  blocking/access safeguards, subject to later owner reprioritization.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`, `impeccable`, `ui-ux-pro-max`;
  `tailwindcss-development` if styling changes.

### G-AUTH-03 — Assess credential exposure in user activity logging

- Outcome: **AUTH-03**.
- Classification: **Bounded security research**, not a reproduced leak.
- Priority: **P1**; Preparation: **Needs investigation**.
- Research acceptance: trace automatic/explicit registration and password-
  replacement events; establish whether secrets or password hashes can reach
  activity properties, resources or responses; identify actual affected paths and
  recommend a bounded correction only where justified. Do not inspect operational
  logs/data or define an unapproved retention policy.
- Evidence: `app/Models/User.php:63–70` excludes password from automatic logging;
  `app/Services/UserService.php:119–137` may pass password-update changes into an
  explicit event. `tests/Feature/UserActivityLogTest.php:69–85` covers direct model
  logging, not the entire service sequence.
- Dependencies/investigation: coordinate AUTH-02 changes without duplicating its
  UI or AUTH-01 session work. Later executable checks require separate authorization
  and isolated synthetic fixtures.
- Regression/output: complete service creation/update/password replacement and
  both event types; distinguish demonstrated exposure, confirmed safeguards and
  hypotheses. This is not a general final testing outcome.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`.

## Shared outcomes without duplication

- CAT-05/#6 keeps catalog grant/cost visibility redesign. This baseline permits
  broad administration, not implicit widening of that catalog permission.
- REC-03/#24 and INV-01/#26 keep their operational store-scope enforcement.
  AUTH-01 coordinates next-request assignment changes rather than reimplementing
  reception/inventory filtering or endpoint responsibility.
- Global multi-role support, broad management and identity uniqueness do not
  receive standalone issues merely for being baselined.
- Existing issue bodies, labels, priority, preparation and status remain unchanged.

## Existing tests and explicit deferrals

User/role tests primarily exercise seeded administrator versus salesman authority.
They do not establish all approved delegated-grant, own-edit, final-administrator,
restoration-state or temporary-password guarantees. Store assignment tests exercise
replacement/empty lists and activity presence, not every authority/scope combination.
Password activity tests exercise model events, not complete service credentials.
None was executed.

Deferred: direct-per-user permission management; exact restore-grant mapping;
normalization beyond confirmed identity uniqueness; password strength, expiry and
rate-limit policy; recovery-link and post-recovery-session details; token issuance,
abilities, renewal and administrative-password effects on tokens; bootstrap
exceptions; audit presentation/retention; deployed constraints and legacy accounts;
concurrency/retries; exhaustive security/UI/performance/API-consumer review.
Technical research does not authorize operational-data access or cleanup.

Discovery order remains Users/Roles, then Stores, then Customers, then Sales/POS,
collections and Cash/Shifts. Store-scope agreements do not baseline complete Stores.

Subsequent owner-approved [Stores discovery](../stores/discovery.md) confirms
global store administration under applicable action grants, editor self-assignment,
active/non-archived additions and closure of an employee's store shift before
assignment removal. Store lifecycle actions preserve assignments, account states
and global roles. STO-03 owns equivalent membership guards across store-list and
user-side paths; AUTH-01/#35 retains next-request authority enforcement without
changes. STO-02 owns store retirement/restoration, not user lifecycle or protected
role redesign. Customers, Sales/POS, collections and Cash/Shifts remain separate.

Subsequent owner-approved [Customers discovery](../customers/discovery.md) defines
one global customer registry without store ownership, with separate consultation,
creation, editing and archive grants; editing includes status changes and
restoration. This does not extend ordinary-user operational sales/history scope.
CUS-02/CUS-03 retain customer lifecycle and eligibility enforcement; AUTH-01/#35
keeps shared next-request actor authority without body or field changes.
Complete Sales/Collections/Cash discovery remains separate.

Subsequent owner-approved [Sales/POS discovery](../sales-pos/discovery.md) confirms
current assigned-store administrative operations, the eligible superadministrator
exception, separate `sales.view_all` consultation including colleagues' POS
drafts, and administrative collaboration with retained creator/action actors.
POS-origin continuation retains its original cashier/current original shift
through all entry points. SAL-01 owns sale-specific enforcement; AUTH-01/#35
retains shared next-request actor authority unchanged. No global administrative
role becomes an ordinary-user global sales grant. Complete collection authority
and cash attribution remain for Collections/Cash discovery.

Subsequent owner-approved [Collections/Debt discovery](../collections-debt/discovery.md)
retains `sales.manage` for administrative advances/collections plus current
consultation, store scope and collector shift for all methods. Additional
annulment and excess-return authorities are distinct from collection and each
other, without a fixed administrator-role requirement. SAL-01/#44 receives the
bounded collection interface; COL-02/COL-03 own new financial action grants.
The company-wide debt warning is aggregate-only, not global sale consultation
or mutation authority. AUTH-01/#35 keeps shared next-request enforcement
unchanged. Exact new permission identifiers and complete Cash rules remain
investigation, not authorization to alter accounts or application code.

## Publication tracking

Subsequent owner-approved [Cash/Shift discovery](../cash-registers-shifts/discovery.md)
separates global register configuration from scoped financial operations and
own-shift reading from explicit additional colleague consultation authority.
`shift.manage` governs explicit explained exceptional closure, including a
responsible actor's own turn without mandatory second approval; another cashier's
cash movements also require `cash_movement.create`. Blocked accounts do not
automatically close drawers or require recovery before authorized same-day
resolution. Current permissions still govern the next affected request.
CSH-02 owns module-specific enforcement; AUTH-01/#35 and Store membership
outcomes retain unchanged bodies/fields. Exact new permission identifiers remain
design work. This does not broaden ordinary operational scope or authorize code,
account changes, live-data access or implementation.

GitHub Issues owns bounded outcomes and acceptance. The existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live priority/preparation/status. Repository issues are public.

Pre-publication readback found thirty-one existing open outcomes, all Project
items Backlog/on hold, and no separate Users/Roles outcome. CAT-05/#6,
REC-03/#24 and INV-01/#26 were read for deduplication and retain their fields/body.
No scoped OpenSpec changes, detailed tasks or duplicate Kanban/Todo items are
created. No agents, commit, push, issue closure or archive are authorized.

### Published backlog snapshot

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| USR-01 — Protect administrator roles and guarded membership management | [#33](https://github.com/crcesar15/sales-management/issues/33) | P1 | Needs investigation |
| USR-02 — Preserve user lifecycle state and roleless-account inactivity | [#34](https://github.com/crcesar15/sales-management/issues/34) | P1 | Needs investigation |
| AUTH-01 — Enforce current account access and next-request authorization | [#35](https://github.com/crcesar15/sales-management/issues/35) | P1 | Needs investigation |
| AUTH-02 — Support initial temporary passwords and optional forced changes on editing | [#36](https://github.com/crcesar15/sales-management/issues/36) | P2 | Needs investigation |
| AUTH-03 — Assess credential exposure in user activity logging | [#37](https://github.com/crcesar15/sales-management/issues/37) | P1 | Needs investigation |

All five public issues were added to the existing private Project as Backlog
with `execution:on-hold`. Four are P1 and one P2; all five are Needs investigation.
One new module label, `module:access`, groups Users, Roles and authentication/access
lifecycle; existing type/on-hold labels were reused. No existing label, Project
field, Project description or automation was changed. The Project contains
thirty-six items after publication.

Each new body contains acceptance, evidence, dependencies/investigation,
regression expectations, required skills, verification limits and baseline
references. Related outcomes express coordination, not automatic GitHub blocking
edges. CAT-05/#6, REC-03/#24 and INV-01/#26 were referenced without edits.

This is a verified publication snapshot, not another live backlog.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` found the existing root and no active
  changes; no change or tasks were scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  six specifications, zero failures. Long-requirement suggestions in earlier
  specifications were informational.
- `npx --no-install openspec list --specs --json` recognized users-roles with
  twenty requirements, alongside catalog 30, supplier 18, purchase 25, reception 16
  and inventory 26.
- `git diff --check` passed. New Markdown and external ADRs were checked
  separately for trailing whitespace, final newlines, requirement/scenario
  structure and local Markdown links.
- Issue readback compared all thirty-one previous titles, bodies, states and
  labels exactly; all remained unchanged.
- Project readback compared all thirty-one previous complete item objects,
  including IDs, labels, priority, preparation and status; all remained unchanged.
- All five new issue bodies/titles/labels matched publication inputs; each was
  open and had the approved Backlog, priority and Needs investigation fields.
  The existing Project was verified private; its item count rose from 31 to 36.
- These checks verify documentation/backlog publication, not application
  conformity. No application tests, operational-data access, migrations, login/
  recovery transactions or account/stock mutations were performed.

Repository publication contains the two Users/Roles baseline files, bounded
follow-up notes in catalog/reception/inventory discovery records, AI setup context,
and the descriptive capability list in `openspec/config.yaml`. Workflow rules and
application configuration/code are unchanged. External ADRs 0030–0034 are not
repository commit content. Repository edits remain uncommitted and unpushed.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Users/Roles/Authentication
agreements (Puntos 35–38) and Audit interfaces without altering prior
specifications or execution status:

- **Confirmed Users/Roles/Authentication scope:** Delegated role and member
  management with protection of the superadministrator role, the last active
  non-archived superadministrator on every path, and occupied-role deletion
  rejection (Punto 36, `USR-01/#33`); preserved user lifecycle state and
  inactivation without automatic reactivation on final-role loss (Punto 36,
  `USR-02/#34`); next-request enforcement of account status, roles, permissions,
  store assignments, and administrative password replacement without erasing
  open-shift responsibilities (Punto 35, `AUTH-01/#35`); mandatory initial
  temporary password replacement and unchecked-by-default forced change on edit
  (Punto 37, `AUTH-02/#36`); and reuse of `AUTH-03/#37` for `AUD-01/#37`
  (Punto 38, P0).
- **Audit interface (`AUD-01/#37`–`AUD-04/#68`):** `AUD-01/#37` closes secret
  recording in `UserService::update()` (`UserService.php:119–137`) and scrubs
  secrets on historical reads. `AUD-02/#66` (Punto 39) audits role, permission,
  and user-role membership changes (`RoleService.php`) plus login, failed-login
  (identifier only, unverified), logout, and password-reset/change events with
  client IP. `AUD-03/#67` (Punto 40) preserves event-time causer/subject labels
  for archived or renamed users instead of falling back to "System".
  `AUD-04/#68` (Punto 41) removes redundant manual `activity('users')` CRUD
  duplicates.

All Users/Roles/Auth outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
