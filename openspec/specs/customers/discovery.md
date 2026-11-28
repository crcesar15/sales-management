# Customers Discovery Record

## Approval, publication and authority

- Publication date: 2026-11-22.
- Session: `ses_dfcd8494fffePpeAcxX1cLKzFk`.
- Independent owner-facing discovery without child agents, delegation or other
  sessions. Spanish interview; English specifications, decisions and public issues.
- The owner approved the consolidated English content and then separately approved
  CUS-01–CUS-03 with classification, initial priority and preparation. A subsequent
  explicit request authorized publication.
- [spec.md](spec.md) records intended behavior, not verified implementation.
- Publication authorizes these documents, short external decisions and the
  deduplicated backlog, not implementation, operational-data access, cleanup,
  migrations, mutating tests, commit, push, issue closure or OpenSpec archive.
- Whole-system discovery, cross-module review and later separate execution
  authorization remain required. No private transcript, credentials or identifiable
  operational data is published.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intent, not automatic acceptance of existing code.
- **Observed:** static repository evidence, not a reproduced production incident.
- **Executed verification:** an explicitly reported check/result; no customer
  business behavior was verified by execution.
- **Gap:** an observed deviation from approved intent or missing approved behavior.
- **Research:** an unresolved guarantee, not an assumed demonstrated defect.
- **Deferred:** unbaselined business or technical detail.

No application tests, browser transactions, operational database queries,
migrations or data mutations were executed. Declared migrations are evidence,
not deployed-constraint verification. Later executable checks require separate
authorization and an isolated synthetic environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
Discovery and publication preflight found `chore/opencode-setup` clean at
`d1628dd`, matching the local upstream reference. Read-only remote-head lookup
during discovery also returned that commit. Prior Stores commit/push authority
does not authorize committing or pushing Customers publication.

## Static coverage and evidence

| Area | Evidence read | Coverage and limits |
| --- | --- | --- |
| Approved interfaces | Complete spec/discovery pairs for all seven prior capabilities; actual external ADR 0001, 0004–0038 | Reused approved intent; none automatically baselined Customers |
| Routes and controllers | `routes/web.php:119–124,297–303`; `routes/api.php:138–141`; `CustomerController.php`; `Pos/PosCustomerController.php`; `Api/CustomerController.php` | Admin/POS CRUD and API search/exact lookup/create traced; actual POS class is PosCustomerController |
| Validation and grants | `Customers/StoreCustomerRequest.php`, `UpdateCustomerRequest.php`; `Api/Customers/ListCustomerRequest.php`; `CustomerPolicy.php`; customer enum/seeder entries | Shared write validation and action grants read; located API list request is not used by the inspected search/lookup/create controller |
| Identity and lifecycle | Complete `CustomerService.php`, `Customer.php`, customer migration and `CustomerFactory.php` | Global queries, exact lookup, string identity, unique email/identifier and physical deletion guard traced; no actual records or collation inspected |
| Forms and representation | Complete admin/POS customer page wrappers; shared CustomerForm/CustomerList; CustomerCollection; customer types/client; menu entries | Shared payloads, filtering, edit/delete grants and POS state synchronization traced; not a browser/design/accessibility audit |
| Sale customer selection | Complete `SalesOrders/Components/CustomerSelect.vue`; POS page customer references and `usePosStore.ts` state/selection excerpt | Exact-ID lookup, quick creation, explicit walk-in, selection/edit links and API integration traced; not exhaustive client-state verification |
| Historical sales | `SalesOrder.php:52–55`; customer representations in both sales resources; sale show/payment/list references | Current customer name/identifier representation traced; archived-reference behavior is future integration work |
| New-sale and saved-sale boundary | POS store/update requests; sales update request; customer references and update/preparation/paid-or-named checks in `SalesOrderService.php` | Existence-only validation, saved customer binding and walk-in handover boundary read; complete sale lifecycle and fulfillment rules deferred |
| Debt boundary | Complete CustomerReceivableEntry model and migration; charge/payment creation and customer relations in sale service/models | Existing customer/sale-linked ledger and balance interfaces identified; no dedicated customer account UI/service located in scoped references; no full collections baseline |
| Tests | Complete `tests/Feature/Pos/PosCustomersTest.php`; selected customer/walk-in assertions in `PosCheckoutTest.php` and `SalesOrders/CheckoutWorkflowTest.php`; customer display test located | Read/located only, not executed or exhaustive indirect coverage |
| Historical documents | `docs/PRD.md` customer references; customer phase overview/backend | Evidence only: PRD soft-deletion claim differs from physical-deletion implementation; old management/search grants differ from current action grants |

Bare PHP names refer to corresponding `app/` directories, requests to
`app/Http/Requests/`, Vue files to `resources/js/`, and migrations/factories to
`database/`. Searches were scoped to declared source/tests/docs, never runtime
storage or logs. Coverage is bounded, not exhaustive security, performance,
API-consumer or deployed-data verification.

## Confirmed decisions and reconciliation

1. Customers are one global registry, not owned by or originating in a store.
   This corrects the interview framing of a customer belonging to A and edited
   from B; the customer is the same everywhere.
2. Identification and name/business name suffice for both individual and business
   buyers. Personal names and contact fields are optional; no type classifier
   is required.
3. Leading zeros and separators are meaningful: 001234, 1234 and 12-34 differ.
   Do not import another module's normalization rules. Inactive/archived customers
   retain identifier reservations; names and email may repeat across identifiers.
4. Correct names, name/business name and CI/NIT with editing authority even after
   sales/debt. Historical sales show corrections while identity, values and debt
   remain unchanged. Do not overwrite through creation or merge customer accounts.
5. Retain separate consultation/create/edit/archive grants. The owner clarified
   that "activate" in the initial permission list meant "archive"; editing includes
   activation/inactivation and restoration. Selling alone grants no creation/editing.
6. No physical deletion, even for unused registrations. Archive is recoverable,
   preserves history and may occur with debt, as may inactivation.
7. Restore the pre-archive active/inactive state. Inactive recovery needs explicit
   activation; a previously active customer retains that active state.
8. Inactive/archived customers cannot be selected for new sales. A saved sale may
   finish after retirement without recovery, under remaining validations.
9. Authorized collections of existing debt may occur without customer recovery.
   Retirement/restoration itself never cancels sales, erases debt, settles balances
   or creates payments.
10. Keep explicit anonymous sales with no generic customer and no anonymous debt;
    require full payment before handover. This is a bounded interface, not a
    complete sale/payment/credit workflow.

External ADRs 0039–0041 retain these reasons and rejected alternatives.
They were not written while the session remained read-only. No prior ADR is
superseded; this resolves previously deferred Customers intent.

## Approved outcomes and static gaps

Classification, initial priority and preparation were approved separately from
baseline content and publication. They remain globally revisitable, not a delivery
schedule. Every outcome carries its own regression expectations; no generic final
testing result is created.

### G-CUS-01 — Allow shared optional customer email

- Outcome: **CUS-01**.
- Classification: **Deliberate validation/business change**.
- Priority: **P2**; Preparation: **Ready for proposal**, not implementation authority.
- Acceptance: shared email is accepted on create/edit through admin, POS and API
  quick creation. Email remains optional and format-validated when supplied.
  Identification remains unique/reserved; distinct identifiers may share names.
  Preserve minimum registration of identification plus name/business name.
- Evidence: `app/Http/Requests/Customers/StoreCustomerRequest.php:27` and
  `UpdateCustomerRequest.php:27` enforce unique email;
  `database/migrations/2024_05_26_213051_create_customers_table.php:20` declares
  its unique index. Shared forms and API creation use those requests.
  This is a deliberate rule change, not a reproduced incident.
- Dependencies/investigation: coordinate CUS-02 for archived identity reservations.
  Verify declared/deployed constraint compatibility only under later authorization;
  no operational-data query or cleanup is authorized. Broader identifier
  normalization remains outside scope.
- Skills: `laravel-best-practices`, `pest-testing`, `vue-best-practices`,
  `inertia-vue-development`; add `impeccable` and `ui-ux-pro-max` for UI changes,
  and `tailwindcss-development` when styling applies.
- Regression: different identifiers sharing email; edit to an already-used email;
  omitted/invalid email; duplicate identifier rejection; distinct 001234/1234/12-34;
  admin/POS/API creation and applicable edits. Later execution requires an
  authorized isolated environment.

### G-CUS-02 — Preserve customers through recoverable archive and restoration

- Outcome: **CUS-02**.
- Classification: **Lifecycle business change plus historical-integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: never physically delete customers, including unused registrations.
  Permit inactivation/archive with saved sales or debt; preserve prior state on
  restore and explicitly activate an inactive recovery. Retain identifier
  reservations, corrected historical customer data and all financial links.
  Existing sales may finish and authorized existing-debt collections may proceed
  without recovery. Lifecycle actions never cancel sales, settle debt or create
  payments. Keep separate view/create/edit/archive authority; edit covers status
  changes/restoration. Enforce equivalent guards across admin/POS/API interfaces.
- Evidence: `app/Services/CustomerService.php:77–83` physically deletes only without
  sales; `app/Models/Customer.php` and customer migration lack soft deletion;
  customer web routes have destruction but no restoration. Customer relations in
  `SalesOrder.php:52–55` and `SalesOrderResource.php:52–60` supply current history.
  `CustomerReceivableEntry.php` preserves financial links; declared sales and
  receivable foreign keys are not deployed-constraint verification.
- Dependencies/investigation: coordinate CUS-01/CUS-03, later Sales/Collections
  discovery and AUTH-01/#35 without duplicating shared actor access enforcement.
  Investigate archived historical relations, state representation, restore
  routing/grants, reserved-ID lookup, serializers, archive/correction/restore
  concurrency and compatibility. Do not assume previous physical deletions can
  be recovered, invent backfills or redesign complete collections.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`, `impeccable`, `ui-ux-pro-max`;
  `tailwindcss-development` when styling applies.
- Regression: unused/used customers; draft/cancelled/completed sales; debt before
  archive/inactivation; active/inactive archive/restore and explicit activation;
  no physical deletion or financial mutation; archived identifier reservation;
  authorized collection/completion without restoration; corrected historical
  name/CI/NIT; isolated action grants and direct requests. Replace incompatible
  physical-deletion assertions while preserving useful existing coverage.
  Later execution requires an authorized isolated environment.

### G-CUS-03 — Enforce customer eligibility for new sales without blocking history

- Outcome: **CUS-03**.
- Classification: **Eligibility/validation correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: customer search, exact lookup, POS selection and server-side
  new-sale binding consistently require active/non-archived eligibility.
  Preserve the global registry without store ownership. Do not block saved-sale
  completion or existing-debt collection merely because its customer retired.
  Keep explicit anonymous sales without a generic customer or anonymous debt,
  requiring full payment before handover. Quick creation requires creation
  authority and never silently edits an existing identity; correction needs edit.
- Evidence: `app/Services/CustomerService.php:91–108` filters active general search
  but not exact-ID lookup. `StorePosSaleRequest.php:27`,
  `UpdatePosSaleRequest.php:27` and `UpdateSalesOrderRequest.php:26` validate
  customer existence only. `CustomerSelect.vue:71–123` selects lookup results or
  offers creation. `SalesOrderService.php:932–936` already guards unpaid walk-in
  handover. These are static findings, not executed verification.
- Dependencies/investigation: CUS-02 supplies archive/history behavior. Complete
  Sales/POS discovery must define retaining an existing customer versus newly
  assigning/replacing one on a saved draft. Coordinate AUTH-01/#35 for current
  actor authority. CAT-07/#8 retains pricing eligibility/exceptions, unchanged.
  Investigate stale screens and retirement versus new selection without inventing
  complete sale transitions, debt permissions or global sales-history access.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`, `impeccable`, `ui-ux-pro-max`;
  `tailwindcss-development` when styling applies.
- Regression: active/inactive/archived lookup and selection; direct ineligible
  customer IDs; status changes after opening a screen; same global customer
  across stores; saved-sale completion versus new selection; collections with
  retired customers; no create/edit authority bypass; walk-in full payment and
  no-anonymous-debt protection. Executable regression/concurrency checks require
  later authorization and an isolated environment.

## Shared ownership without duplicate outcomes

Global customer registration, minimum fields, already-aligned identity correction
and walk-in behavior receive no standalone issues merely for being baselined.
Their regression accompanies the bounded outcomes above. AUTH-01/#35 retains
shared next-request account/authority enforcement; CAT-07/#8 retains product/unit
price eligibility and below-cost exceptions. Neither body nor Project fields
require a Customers refinement. Stores and operational scope outcomes remain
unchanged. References express coordination, not automatic blocking dependencies.

## Existing tests and explicit deferrals

`PosCustomersTest.php` covers POS consultation permission, filters, creation,
required fields, editing, physical deletion and the any-sales deletion guard.
Physical-deletion expectations differ from the approved virtual-deletion policy.
The inspected cases do not establish shared-email, archived reservation,
restore-state or direct inactive-customer selection behavior.

Selected sales tests cover explicit customer/walk-in selection, persisted
customer selection despite a stale walk-in flag and missing-choice rejection.
The located POS sales-index test expects the saved customer's business name.
These assertions were not executed and are not proof of complete history,
debt, eligibility or authority coverage.

Deferred:

1. Full Sales/Collections/Cash workflow, credit, debt aging, refunds, transfers,
   write-offs and collection permissions. No customer credit limit is invented.
2. Operational sales/history visibility across stores and a dedicated customer
   account/history UI. A global registry is not blanket global sales access.
3. Customer merging; additional identifier case/whitespace rules; archived-record
   editing details and lookup/recovery interaction; complete API compatibility.
   Global TrimStrings and selector trimming are observed, not approval of a
   complete identifier-normalization contract.
4. Actual deployed constraints, legacy collisions/state recovery, concurrency,
   retries and historical-reference representation. No operational access,
   cleanup, fabricated recovery or backfill is authorized.
5. Exhaustive security, UI/accessibility and performance review, audit presentation
   and retention. Historical documents do not independently approve capabilities.

Subsequent owner-approved [Sales/POS discovery](../sales-pos/discovery.md) resolves
retaining versus newly binding a customer during correction: preserve an original
retired buyer without recovery, require eligibility for new/replacement selection,
and keep customer fixed once payments exist. Administrative quotations may leave
buyer choice pending until validation; POS requires explicit choice before save.
Undecided buyer is not silently anonymous. CUS-03/#43 receives this bounded
refinement with unchanged fields; SAL-02/SAL-03 own quotation/correction behavior.
CUS-02 keeps global archive/history ownership. Anonymous handover remains fully
paid; credit is administrative. Complete Collections/Cash policy stays separate.

Subsequent owner-approved [Collections/Debt discovery](../collections-debt/discovery.md)
uses one-sale collections through administrative Sales, with no new customer
account, separate receipt, due-date/overdue policy, credit limit or forgiveness.
Retired customers remain collectible without recovery under action/shift guards.
The owner explicitly permits an aggregate company-wide debt warning when
selecting a customer in both sales channels, even for other-store debt; this
does not grant access to underlying out-of-scope sales or collection authority.
COL-04 owns that visibility exception; CUS-02/#42 and CUS-03/#43 retain their
existing lifecycle/binding scope and unchanged bodies/fields. Global identity
still does not imply global detailed operational history. Full Cash remains next.

## Publication tracking

GitHub Issues owns bounded outcomes and acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live status, priority and preparation. Repository issues are public.

Pre-publication readback found thirty-nine open outcomes, all Project items
Backlog with `execution:on-hold`, and no Customers outcome. Complete prior issue
objects and Project item objects were retained for exact before/after comparison.
Publication adds three outcomes only; no previous issue body or fields are
approved for modification.

No scoped OpenSpec change, design/tasks, duplicate Kanban/Todo backlog,
application implementation, commit, push, issue closure or archive is created.
Publication results and checks below are recorded only after actual readback.

### Published backlog snapshot

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| CUS-01 — Allow shared optional customer email | [#41](https://github.com/crcesar15/sales-management/issues/41) | P2 | Ready for proposal |
| CUS-02 — Preserve customers through recoverable archive and restoration | [#42](https://github.com/crcesar15/sales-management/issues/42) | P1 | Needs investigation |
| CUS-03 — Enforce customer eligibility for new sales without blocking history | [#43](https://github.com/crcesar15/sales-management/issues/43) | P1 | Needs investigation |

All three public issues were added to the existing private Project as
**Backlog** with `execution:on-hold`: two P1 and one P2, two Needs investigation
and one Ready for proposal. One new `module:customers` label groups the results;
existing business-change/fix/on-hold labels were reused, with `module:sales` also
on CUS-03. Existing labels, Project fields, metadata and privacy were preserved.
The Project contains forty-two items.

Each issue contains acceptance, evidence, dependencies/investigation, required
skills, focused regression and verification limits. No existing issue body or
field was changed, including CAT-07/#8 and AUTH-01/#35. This is a publication
snapshot, not another live backlog or an automatic dependency/execution sequence.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` confirmed the existing root and no
  active changes; no change or detailed tasks were scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  eight specifications, zero failures. Earlier long-requirement suggestions
  are informational.
- `npx --no-install openspec list --specs --json` recognized Customers with
  fifteen requirements, alongside catalog 30, supplier 18, purchase 25,
  reception 16, inventory 26, Users/Roles 20 and Stores 18.
- `git diff --check` passed. New Markdown and external ADRs were checked
  separately for whitespace, final newlines, local links and requirement/scenario
  structure.
- Exact readback compared all thirty-nine prior issue objects, including
  titles, bodies, states, labels, IDs and URLs; all remained unchanged.
- Exact readback compared all thirty-nine prior complete Project item objects;
  all IDs, content, labels, priority, preparation, status and other returned
  fields remained unchanged.
- All three new issue titles, bodies and label sets exactly matched the approved
  publication inputs; all were open with the expected Backlog, priority and
  preparation fields. Project item content was checked against each issue body.
- The existing Project remains private, with the same fields/options and metadata
  apart from its item count rising from 39 to 42. All forty-two items remain
  Backlog/on hold. Every prior label definition was unchanged; only
  `module:customers` was added.
- These checks verify documentation/backlog publication, not application
  conformity. No application tests, browser transactions, operational queries,
  migrations or customer/sales/debt mutations were executed.

Repository publication consists of the two Customers files, bounded references
in Users/Roles and Stores discovery, AI setup context and the descriptive
capability list in `openspec/config.yaml`. No workflow rule or application
code/configuration was changed. External ADRs 0039–0041 are not repository
commit content. Repository edits remain uncommitted and unpushed;
implementation remains on hold.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Customer agreements (Puntos 33–34)
and Audit interfaces without altering prior specifications or execution status:

- **Confirmed Customer scope and Punto 33 clarification:** Shared optional
  customer emails and names with exact unique identification (`001234`, `1234`,
  `12-34` distinct) and authorized identity correction without merging accounts
  or altering debt (Punto 34, `CUS-01/#41`, `CUS-02/#42`); recoverable archive
  without physical deletion (`CUS-02/#42`); and explicit confirmation of Punto 33
  (`CUS-02/#42`, `CUS-03/#43`, `COL-04/#51`): carrying debt never automatically
  inactivates a customer or blocks a new sale when the customer is active (the
  nonblocking company-wide debt warning is shown and an authorized seller
  decides, requiring full payment in POS and allowing credit in administrative
  sales), whereas an explicitly inactive or archived customer is blocked only
  from new sales while remaining collectible for existing debt and able to
  complete previously saved sales.
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** New audit entries retain
  event-time customer labels and stable references (`AUD-03/#67`) and
  deduplicated customer lifecycle/edit recording (`AUD-04/#68`).

All Customer outcomes remain `Backlog` with `execution:on-hold`; this review
does not authorize application edits, operational data/log access, mutating
tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
