# Collections and Debt Discovery Record

## Approval, publication and authority

- Publication date: 2026-11-23.
- Session: `ses_dfc3bead9ffecRB1PIsg5idm1V`.
- Independent owner-facing session, not delegated work for the Sales session.
  No child agents, delegation or new sessions.
- Spanish interview; English specifications, external decisions and public issues.
- The owner approved the consolidated English content, separately approved four
  outcomes and two existing-outcome refinements with classification, initial
  priority and preparation, then explicitly authorized publication.
- Decisions remained in conversation while discovery was read-only.
- [spec.md](spec.md) records intended behavior, not verified implementation.
- Publication permits these documents, seven short external decisions and the
  deduplicated backlog, not application implementation, operational access,
  cleanup, migrations, mutating tests, agents, commit, push, issue closure or
  OpenSpec archive.
- Whole-system discovery, cross-module review and separate later execution
  authorization remain required. No identifiable operational data, credentials
  or private transcripts are published.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intent, not automatic acceptance of code.
- **Observed:** static repository evidence, not a reproduced production incident.
- **Executed verification:** a specifically reported command/result. No
  application business behavior was verified by execution.
- **Gap:** missing approved functionality or a static difference from intent.
- **Research:** an unresolved guarantee, not a presumed demonstrated defect.
- **Deferred:** an explicitly unbaselined business or technical detail.

No application tests, browser transactions, operational database/log queries,
migrations or data mutations were performed. Declared migrations are schema
evidence, not deployed-constraint verification. Later executable checks need
separate approval and an isolated synthetic environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
Initial and publication Git checks found the expected
`/var/www/html/sales-management` checkout clean on `chore/opencode-setup` at
`ac58a73`, synchronized with the local upstream; read-only remote-head lookup
also returned that commit during discovery. The preceding Sales commit/push
permissions did not carry over. This publication does not commit or push.

## Static coverage and evidence

| Area | Evidence read | Coverage and limits |
| --- | --- | --- |
| Approved interfaces | Complete `spec.md` and `discovery.md` pairs for all nine prior capabilities; actual external ADR 0001, 0004–0053, including workflow decisions 0042–0046 | Existing intent reused; entire referenced context read from the originating checkout, not assumed inherited |
| Routes and grants | Web Sales/POS/customer routes; complete `routes/api.php`; `SalesOrderController.php`; `PaySalesOrderRequest.php`; `ReportingScopeService.php`; sales/cash permission entries | Per-sale registration, history and scope traced; no dedicated collection/account/receipt/refund route located in scoped searches |
| Core debt flow | `SalesOrderService.php:60–119,188–230,241–325,362–779,908–952` | Creation, advances, residual charge, later payments, correction/cancellation restrictions and cash ownership/shift queries read; no execution |
| Models and declared schema | Complete `SalesOrder.php`, `SalesOrderPayment.php`, `CustomerReceivableEntry.php`, `Customer.php`; payment and receivable migrations; cash-shift model/migration | Links, timestamps, tendered/change and current lack of inspected annulment/excess representation established; not a live-data or deployed-schema audit |
| Representation | Sale/payment resources; sale types; `useSalesOrderClient.ts` | Balance queries, actor/shift/date serialization and frontend differences read; no claim of full API-consumer coverage |
| Administrative frontend | Sales list filters/columns; edit script and principal collection/history templates; complete show page and payment/history components | Existing entry path, amount limits, references, history and absent effective-date/proof controls traced; not a browser/design/accessibility audit |
| Customer consultation boundary | Customer controller and located customer pages; complete prior customer records; scoped debt references | Existing shared identity versus scoped operational access distinguished; no dedicated customer account workflow located |
| Shift interface | `PosSessionService.php`; `CashRegisterShiftService.php:78–297`; cash-shift model/migration; both close dialogs; close/force-close requests; POS session controller | Current shift, physical cash reconciliation, count-before-expected, explained differences, stored close and post-close response traced; not complete Cash/Shift discovery |
| Reporting boundary | `DashboardService.php:238–276` | Collection reports currently sum payment amounts by original sale store and registration time; general dashboard/report baseline remains separate |
| Tests read | Complete `SalesOrders/CheckoutWorkflowTest.php` and `SalesOrderIndexTest.php`; relevant `PosCheckoutTest.php` cash/QR/split, full-checkout rollback and close-with-draft assertions | Read only, not executed or claimed exhaustive; other related tests located |
| Historical documents | Sales, Cash/Shifts, receipts and returns phase overviews | Old statuses, paid-time stock, public receipt and product-refund plans are evidence only, not new approved requirements |
| GitHub deduplication | Live issue list and complete Project items; full #20/#35/#39/#42/#43/#44/#46 bodies | Purchase payables, shared actor access and existing Sales/Customer/Store ownership retained independently |

Bare PHP names refer to their corresponding `app/` paths; Vue evidence is under
`resources/js/`, migrations under `database/migrations/`, tests under
`tests/Feature/`. Source searches excluded runtime storage, logs and secrets.
Coverage is bounded, not an exhaustive security, UI, performance, legacy-data or
API-consumer assessment.

## Confirmed decisions and reconciliation

1. Undelivered balance is distinct from delivered debt. Advances reduce the
   residual debt created at complete handover without being counted twice.
2. Retain administrative credit, fully paid POS completion and no anonymous debt.
   Payment correction changes financial position, not delivered commercial terms.
3. `sales.manage` registers administrative advances/collections; current
   consultation, colleague-view and operational scope remain necessary.
4. All methods require the collector's own current open shift. Authorized
   colleagues may collect while preserving original creator and payment actor.
5. Separate original sale store and active receiving store. Access is required
   to both the original sale and receiving location; an open shift is not global
   authority. Retired customers and origin stores need no recovery to collect
   existing delivered debt through an eligible active location.
6. Collect one sale at a time, with positive balance-bounded applied amounts and
   multiple partial payments. No grouped payment or unallocated customer account.
7. Administrative cash retains applied amount, cash tendered and calculated
   ordinary change; only net cash is retained. These fields already exist for
   POS, so extend administrative inputs rather than assume a new generic ledger.
8. Preserve effective date separately from registration, permitting past/current
   but not future dates, without altering old closes. Reference and proof are
   optional; proof alone never confirms electronic receipt.
9. Use Sales filters/history rather than a separate Collections section or
   customer receipt feature. Distinguish pending delivery from delivered debt.
10. The owner explicitly chose a company-wide customer debt amount in the
    nonblocking warning for both POS and administration. This deliberately
    rejects the narrower scoped-warning recommendation. It is aggregate-only,
    not a grant to open or collect inaccessible sales.
11. No automatic debt-based block, extra override, credit limit, due-date/overdue
    rule, forgiveness or write-off is introduced. Keep ordinary seller decisions
    and POS full payment.
12. Annul erroneous records with additional authority, mandatory reason, retained
    original and linked replacement. Annulment is not a physical refund.
13. Correct identified errors before close; also permit later-discovered
    correction. Same-customer wrong-sale allocation can survive a balanced drawer.
14. Preserve original closed figures and link later corrections. Do not charge
    the customer again, duplicate today's cash or silently rewrite the old close.
15. Review every real difference, retain actual counted/expected amounts and
    permit a persistent explained shortage/overage. No fictitious zeroing,
    automatic client debt, employee deduction or declaration of cause.
16. Independently confirm/review electronic receipts. Cash equality does not
    verify them. No automatic bank connection or new electronic close gate.
17. Electronic receipt 100 against debt 90 retains 90 applied and 10 pending
    return, with no automatic credit or other-sale allocation.
18. Return excess through a separate actual operation, preferably the original
    method; a request is not completed return. Require specific return authority,
    original transaction access and the responsible actor's own authorized
    active-store open shift for every method. Preserve original closes and
    distinguish electronic returns from physical cash exits.

External ADRs 0054–0060 retain reasons and rejected alternatives. They refine
Sales/Customer/Store interfaces without rewriting earlier ADRs, importing
supplier-payable grants or approving a full product-return/Cash baseline.

## Approved new outcomes and static gaps

Initial classification, priority and preparation were separately approved.
They remain globally revisitable, not a delivery schedule. Every outcome owns
focused regression; no generic final testing issue is created.

### G-COL-01 — Record payment dates, cash details and supporting evidence

- Outcome: **COL-01**.
- Classification: **New functionality plus consistency correction**.
- Priority: **P2**; Preparation: **Needs investigation**.
- Execution: **Backlog**, `execution:on-hold`.
- Acceptance: effective date separate from actual registration; past/current
  dates only; actor/current shift; optional reference and per-payment proof.
  Administrative cash retains applied/tendered/change amounts and net cash.
  Preserve positive balance-bounded partial payments, one-sale application,
  pending-versus-delivered positions and no duplicate advances. Electronic
  confirmation is manual, not inferred from proof or bank integration.
- Evidence: `app/Http/Requests/SalesOrders/PaySalesOrderRequest.php:25–32`
  accepts method/amount/reference only. The payment migration already declares
  tendered/change and POS tests use them; administrative request/panel do not.
  `SalesOrderPayment.php` has timestamps but no independent effective date or
  inspected proof association. Existing charge/payment creation at
  `SalesOrderService.php:535–598,762–773` is favorable evidence to preserve.
- Dependencies/investigation: SAL-01/#44 for access/current receiving shift;
  COL-02 for valid-versus-annulled amounts; COL-03 for received/applied excess
  separation; Cash/Shift discovery for historical cash and accounting
  attribution. Investigate precision, date boundaries, file association/access
  and legacy records without invented dates or cleanup.
- Focused regression: 200/50/150/60 leaves 90; full prepayment creates no debt;
  past/current/future effective dates; delayed manual electronic entry;
  optional/invalid evidence; 90 applied/100 tendered/10 change; partial, zero,
  negative and excessive applied amounts; one-sale-only application; duplicate
  submission safety under later authorized isolated checks.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; `medialibrary-development`
  for proof; mandatory UI/design/styling skills when triggered.
- Priority rationale: P2 new record/evidence capability and administrative
  parity; existing partial payments already exist. Investigation is not execution.

### G-COL-02 — Annul erroneous collections with traceable post-close corrections

- Outcome: **COL-02**.
- Classification: **New functionality plus financial-integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Execution: **Backlog**, `execution:on-hold`.
- Acceptance: additional annulment authority, mandatory reason, retained visibly
  annulled original, exclusion from valid totals and linked replacement. Resolve
  identified errors before close and permit later-discovered correction.
  Preserve delivery/commercial conditions and original closes with explicit
  later evidence. No duplicated physical receipts, fictitious refunds,
  automatic cross-customer reassignment, POS debt conversion or commercial
  guard unlocking. Review discrepancies and preserve real explained differences.
- Evidence: payment model/migration lack per-payment annulment state.
  `SalesOrderService.php:939–942` and `SalesOrderResource.php:35–37` sum all
  payments. Payment entry rejects completed sales and finalizes fulfilled sales
  when paid; financial-state compatibility after annulment needs review.
  `CashRegisterShiftService.php:131–159,240–295` already stores closes and permits
  explained discrepancies. Both close dialogs distinguish counted/expected
  cash. No corrective workflow was located in inspected routes.
- Dependencies/investigation: COL-01, SAL-01/#44; SAL-03/#46 and SAL-04/#47
  retain commercial-floor/snapshot ownership. Complete Cash/Shift discovery for
  historical replacement attribution and reconciliation/reporting, including
  POS/payment-error boundaries. Investigate collection/annulment/close races,
  retries, actor/grant representation and historical compatibility. Do not
  duplicate INV-05 stock research or claim a demonstrated race.
- Focused regression: erroneous 60 replaced with 40 against 150 leaves 110;
  real cash applied to wrong same-customer sale; own/colleague records; missing
  reason/authority; no deletion; balance after full-payment annulment without
  commercial reopening; before/after-close corrections; preserved close;
  shortage never creates customer debt; duplicate/competing correction checks
  only under later isolated-test authorization.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.
- Priority rationale: P1 financial balances, correction authority and retained
  history; not a generic testing issue or complete Cash redesign.

### G-COL-03 — Preserve electronic excess receipts and traceable returns

- Outcome: **COL-03**.
- Classification: **New functionality plus financial-integrity safeguards**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Execution: **Backlog**, `execution:on-hold`.
- Acceptance: actual electronic receipt, applied amount and pending excess are
  distinct. 100/90/10 settles the sale with 90 and retains 10 pending return.
  No automatic credit, other-sale allocation, disappearance or annulment of the
  valid 90. Record actual return separately, preferably via original method,
  with specific authority, original access and responsible actor's current
  authorized active-store shift for every method. Preserve links/closes; no
  electronic-as-cash exit or automatic bank operation. Request is not return.
- Evidence: `SalesOrderService.php:542–547` rejects applied amounts above
  remaining balance and stores a single applied amount. Payment/receivable
  models and declared schema do not represent actual excess receipts, pending
  returns or specific return authority. No matching return route was located.
  Historical product-return plans are not this exception. This is missing
  functionality, not a reproduced loss of real funds.
- Dependencies/investigation: COL-01/COL-02, SAL-01/#44 and Cash/Shift discovery.
  Investigate receipt/application/return representation, exact amount bounds,
  duplicate returns, return-record corrections, partial/failed-return cases,
  evidence and exceptional method changes. No invented automatic bank refunds,
  legacy balances or complete product-return policy.
- Focused regression: 100/90/10 conservation; settled sale with pending excess;
  requested versus real return; isolated collection/annulment/return grants;
  missing/closed turn and foreign store; current return shift versus original
  closed shift; no duplicate return or second debt reduction; retained
  customer/origin/receiving identities. Unresolved cases stay explicit until
  Cash integration is reviewed.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; media skill only if approved
  return evidence uses media; mandatory UI/styling skills.
- Priority rationale: P1 conservation of real received money and distinct
  outgoing-money authority, without unsupported incident claims.

### G-COL-04 — Show scoped debt positions and company-wide customer warnings

- Outcome: **COL-04**.
- Classification: **New visibility functionality plus payment-history improvement**.
- Priority: **P2**; Preparation: **Needs investigation**.
- Execution: **Backlog**, `execution:on-hold`.
- Acceptance: extend administrative Sales, not a new Collections/customer-account
  application. Show total, valid paid, remaining, customer/name/identification
  search and date/actor/shift/evidence/annulment history. Keep scoped detail and
  consultation without a shift. Warn with company-wide debt at customer
  selection in both channels as an aggregate-only exception. No foreign-sale
  detail access, automatic block, extra continuation grant, credit limit,
  overdue inference, forgiveness or separate receipt feature.
- Evidence: `SalesOrderService.php:92–99` filters delivered debt; list columns
  show total/status, not remaining amount. Search at `:77–84` omits required
  customer identification/business-name fields. `OrderPaymentsTable.vue` shows
  method/amount/reference, not complete date/actor/shift/correction history.
  Payment resource/type/table field coverage differs. Scoped receivable
  references did not locate a company-wide customer warning path.
- Dependencies/investigation: COL-01–03 for valid balances/history; SAL-01/#44
  for scoped detail; CUS-02/#42 retired identities and CUS-03/#43 buyer
  eligibility. Investigate endpoint/grant boundaries for the aggregate exception,
  complete coverage, response shape, refresh semantics, query efficiency and
  no detailed information leakage. The company-wide amount is approved
  disclosure, not automatically a vulnerability.
- Focused regression: scoped lists/details; name/CI/NIT search; valid/annulled
  payments; undelivered versus delivered debt; company-wide warning without
  foreign detail access; zero/partial/full debt; customer changes/anonymous
  selection; both channels; no POS unpaid completion or administrative credit
  block; retired-customer consultation under its applicable authority.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`, `impeccable`,
  `ui-ux-pro-max`, `tailwindcss-development`.
- Priority rationale: P2 new visibility/history and selling information, not a
  reproduced incorrect-balance/access incident. Investigation precedes tasks.

## Approved existing-outcome refinements

### R-SAL-01 — Collection authority and receiving-shift boundary

- Existing outcome: **SAL-01/#44**; authorization/collaboration correction.
- Keep **P1 / Needs investigation / Backlog / execution:on-hold** unchanged.
- Resolve the previously deferred collection interface: `sales.manage`,
  applicable consultation including `sales.view_all`, original-sale scope plus
  receiving-location authority, retained creator and each collector identified.
  Require the collector's own current open shift for all methods; allow an
  authorized colleague and another active receiving store.
- Preserve POS-origin original-cashier/current-original-shift continuation:
  administrative collection does not authorize POS takeover or credit conversion.
  The global warning grants an aggregate only, not sale-detail/mutation access.
  COL-02/COL-03 own their additional annulment/return authorities.
- Evidence: `PaySalesOrderRequest.php:15–17`,
  `SalesOrderController.php:203–211`, `SalesOrderService.php:535–598,925–929`,
  `ReportingScopeService.php:18–48`. Cash checks creator/matching original shift
  while noncash uses another path.
- Dependencies/regression: AUTH-01/#35 retains shared next-request enforcement.
  Test isolated grants, own/colleague sales, zero/revoked assignments, both store
  scopes, all methods, current/closed/original shifts and POS-origin boundaries.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI skills if triggered.
- Append only; preserve title, labels and all existing Project fields. Do not
  create a duplicate collection-access issue.

### R-STO-02 — Collection after origin-store retirement

- Existing outcome: **STO-02/#39**; lifecycle/integrity refinement.
- Keep **P1 / Needs investigation / Backlog / execution:on-hold** unchanged.
- Delivered debt survives origin-store retirement and may be collected through
  another authorized active receiving store/current collector shift, preserving
  sale/customer/origin-store history. No restoration, new shift in the retired
  store, sale relocation, automatic settlement or refund. Preserve all existing
  retirement blockers, including unfinished sales.
- Evidence: `SalesOrder.php:63–67` and serialization normally omit archived
  stores; `StoreService.php:113–155` and collection shift selection need the
  original-versus-receiving distinction. Static interfaces are not live-data
  loss evidence.
- Dependencies/regression: SAL-01/#44, COL-01–03 and Cash/Shift discovery;
  CUS-02/#42 retains customer-retirement history. Test retired origin/active
  receiver, retained labels/links, no prohibited reopening and no financial
  effect of retirement itself.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI skills if triggered.
- Append only; preserve title, labels and existing Project fields.

## Shared ownership and existing regression

AUTH-01/#35, CUS-02/#42, CUS-03/#43, SAL-03/#46 and SAL-04/#47 remain coordination
references with unchanged bodies and fields. PO-04/#20 is supplier-payable work,
not customer-collection ownership. INV-05/#32 remains cross-stock-movement
research, not a generic payment-ledger investigation.

Existing aligned partial collections, charge-on-handover, stored cash-change
fields, manual confirmed POS QR, explained differences and count-before-expected
receive regression within bounded outcomes, not standalone duplicate issues.
The read debt test covers a 200 charge and later full transfer; it does not
establish all advance, correction, retirement or concurrency guarantees.
Current POS tests expect electronic payment shift IDs to be null; that is
static evidence to reconcile with the all-method collection contract, not an
executed failure or automatic approval of a full POS redesign.

The nine close/correction criteria are approved bounded interfaces and inputs
to the next Cash/Shift discovery. They do not complete that module or create a
general Cash backlog item now.

## Explicit deferrals

1. Complete Cash/Shift scope, grants, opening/closing/forced closure, disposition
   of POS drafts, operational receipt custody and financial reporting.
2. Historical erroneous-record replacement versus ordinary new-collection shift
   attribution; close corrections and reporting; omitted historical cash.
3. Detailed excess-return evidence, exceptional method changes, partial/failed
   returns and return-record correction. The actual separate-return business
   principle and specific authority/current-shift requirement are settled.
4. Provider-specific pending/approved/settled states, fees and dates; no automatic
   bank import, refund execution or gateway integration.
5. Technical identifiers for new authorities, endpoint compatibility, monetary
   precision, legacy effective-date/payment/state recovery and real constraints.
   No access, backfill, cleanup or fabricated historical date is authorized.
6. Concurrent payment/correction/return/close, duplicate submission and retry
   guarantees. Existing transactions/row locks are favorable, not proof.
7. Full product returns, fiscal documents, unrestricted customer credits and
   complete security/accessibility/performance/browser review.

No due-date, credit-limit, write-off, separate receipt or customer-account feature
is silently deferred as required functionality: the owner expressly excluded
those from this bounded flow. Independent future discovery may revisit scope.

## Publication tracking

Subsequent owner-approved [Cash/Shift discovery](../cash-registers-shifts/discovery.md)
resolves the bounded integrations above. New Sales/POS collections are cash/QR
only, not transfers/cards; Purchases and old financial evidence remain independent.
Pure documentary same-customer application correction retains original receiving
custody without a current personal shift; verified omitted cash instead requires
additional correction authority and a current personal registration shift, without
fresh cash or an assumed opening carryover. Preserve original closes and show
later clarification separately. COL-01/#48 and COL-02/#49 retain their fields.

The final Cash decision removes the initially discussed Bs 5 tolerance: any
unresolved cash difference or QR incident requires explicit explained
`shift.manage` exceptional closure in the day, including one's own turn without
a mandatory second approver. This refines the earlier no-electronic-gate boundary.
COL-02 retains financial correction ownership; CSH-03 owns closure implementation.

COL-03/#50 is narrowed to real QR excess, including a distinct second receipt
rather than a duplicate notice, and complete confirmed QR-only repayment, with
no voluntary partial/cash alternative. Pending/failed attempts do not complete
repayment; verify before retry. Specific authority/current personal shift and
no physical-cash/second-debt effect remain. QR-01 owns fixed-amount per-operation
QR feasibility; no provider/integration, anomalous-result handling or
return-record correction is fabricated. These are approved intent, not verified
behavior. Only #48/#49/#50 receive bounded append-only refinements; #51 is unchanged.

GitHub Issues owns bounded outcomes/acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live priority, preparation and execution. The repository and issues
are public.

Immediately before publication, readback found 46 open issues and 46 Project
items, all Backlog with `execution:on-hold`. Complete returned issue objects,
including closed issues for preservation, complete Project item objects,
metadata/privacy, all field/options and label definitions, and all 53 prior
external ADR hashes were saved outside the repository for exact comparison.

Approved publication adds four COL outcomes and appends the two refinements
above. It changes no prior issue title/state/labels or existing Project fields.
Use existing labels and Project configuration. No change/design/tasks, duplicate
backlog, agent, application implementation, commit, push, closure or archive.

### Publication results

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| COL-01 — Payment dates, cash details and supporting evidence | [#48](https://github.com/crcesar15/sales-management/issues/48) | P2 | Needs investigation |
| COL-02 — Erroneous collections and traceable post-close corrections | [#49](https://github.com/crcesar15/sales-management/issues/49) | P1 | Needs investigation |
| COL-03 — Electronic excess receipts and traceable returns | [#50](https://github.com/crcesar15/sales-management/issues/50) | P1 | Needs investigation |
| COL-04 — Scoped debt positions and company-wide customer warnings | [#51](https://github.com/crcesar15/sales-management/issues/51) | P2 | Needs investigation |
| SAL-01 — Existing collection-access/shift boundary refined | [#44](https://github.com/crcesar15/sales-management/issues/44) | P1 unchanged | Needs investigation unchanged |
| STO-02 — Existing retired-origin collection boundary refined | [#39](https://github.com/crcesar15/sales-management/issues/39) | P1 unchanged | Needs investigation unchanged |

All four new public issues were added to the existing private Project as
**Backlog** with `execution:on-hold`, two P1 and two P2, all Needs investigation.
Existing sales/type/on-hold labels were reused; no label definition was created
or changed. The Project now contains 50 items, all Backlog/on hold.

Each issue retains acceptance, evidence, dependencies/investigation, required
skills, focused regression and verification limits. The two existing bodies
contain exactly their former text plus one approved dated Collections addition.
All 46 previous issue IDs/URLs/titles/states/labels are unchanged; 44 prior bodies
are exact and two match precisely the approved additions. All 46 previous
complete Project objects are unchanged except the corresponding two content-body
additions. No prior Project field changed.

The existing Project remains private with its configuration and all 15 field
definitions/options preserved apart from the expected item-count increase.
All 21 label definitions and all 53 previous ADR content hashes are preserved.
Only ADRs 0054–0060 were added; no previous decision or extension was changed.
This is a publication snapshot, not a second live backlog or automatic
dependency/execution sequence.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` confirmed the existing nearest root
  and no active changes; no change, design or `tasks.md` was scaffolded.
- Initial strict validation identified four new requirement paragraphs missing
  normative SHALL/MUST wording. Their wording was corrected without changing
  the approved business rules.
- Final `npx --no-install openspec validate --all --strict --no-interactive`
  passed: **ten specifications, zero failures**. Long-requirement information
  in older specifications is not a validation failure.
- `npx --no-install openspec list --specs --json` recognizes Collections/Debt
  with **34 requirements**, alongside catalog 30, supplier 18, purchase 25,
  reception 16, inventory 26, Users/Roles 20, Stores 18, Customers 15 and Sales 33.
- `git diff --check` passed; the eight authorized repository files and seven
  external ADRs were checked for final newlines/trailing whitespace, applicable
  local links and requirement/scenario or decision structure.
- Exact issue readback compared all 46 previous returned objects, allowing only
  the two approved body additions. All four new titles/bodies/label sets matched
  the prepared inputs; all four are open.
- Exact complete Project item readback compared all 46 old objects with only
  those two approved content-body differences. The four new item bodies,
  identifiers, labels and approved priority/preparation/Backlog values matched.
- Project metadata/privacy, all field/options, all label definitions and all
  previous ADR hashes matched the pre-publication snapshot exactly, apart from
  the explicitly permitted new items/count and additions.
- These checks verify document/backlog publication, not application conformance.
  No application test, browser transaction, operational query, migration,
  account/stock/payment mutation, commit, push, issue closure or archive occurred.

Repository publication consists of the two new Collections files, bounded
paragraphs in Sales/Stores/Customers/Users discovery records, AI setup context
and the descriptive capability list in `openspec/config.yaml`. No workflow rule
or application code/configuration was changed. External ADRs 0054–0060 are not
repository commit content. Repository edits remain uncommitted and unpushed;
implementation remains on hold. The next owner-led module is Cash/Shifts.

## Settings discovery refinement — 2026-11-28

Owner-approved `../settings/spec.md` and its discovery record establish current
precision for new collections without repricing old sale amounts. Collection
rounding is upward whenever discarded fractional digits remain: 10.121 becomes
10.13 at two decimals, while exact 10.120 stays 10.12. An old 10.125 debt
collected as 10.13 is settled with an identifiable 0.005 rounding difference,
not actual QR excess awaiting return. Preserve actual receipt/application evidence
and original closes; this is not closure tolerance or a general supplier-payment/
internal-cost rule. Partial-payment representation and reconciliation remain
investigation, not an inferred amount-allocation algorithm.

COL-01/#48 remains P2 / Needs investigation; COL-03/#50 remains P1 /
Needs investigation. Both receive append-only refinements without title, label
or Project field changes. CFG-04 owns shared precision/rounding investigation;
COL-02 retains payment corrections and historical attribution, CSH-03 closure,
CSH-05 shared serialization and QR-01 provider capability.
Regress new collection after precision increase/reduction, exact/fractional values,
settled old balance with retained difference and a distinct true excess subject
to complete QR-only return. No ordinary application above debt is thereby
approved; distinguish application, rounding and actual excess.
Audit, complete Dashboard and cross-module review remain separate discovery.
No application behavior was executed or verified by this publication.

## Dashboard/Reports discovery interface — 2026-11-28

Owner-approved [Dashboard/Reports](../dashboard-reports/spec.md) and its
[discovery record](../dashboard-reports/discovery.md) select valid applied amounts
as the principal collection measure, effective date for periods, receiving store
and original collector for attribution. Preserve actual receipt, registration/
correction actors, rounding, excess and confirmed returns independently; no
new cash from documentary correction or replacement of original close snapshots.

RPT-01 owns report consumption, not duplicate COL-01/#48 or COL-02/#49 workflows.
COL-03/#50 receives only an append-only current-pending interface refinement:
older unresolved QR excess remains visible independently of the selected period,
not erased by a pending/failed return or confused with settlement rounding.
Keep P1 / Needs investigation / Backlog / execution:on-hold, title, labels and
all Project fields. COL-04/#51 retains debt consultation in Sales; the owner chose
no Dashboard debt total and no new customer account or downloads. Regress
effective-versus-registration periods, cross-store/collector attribution,
100/90/10, older pending, return state, rounding and retained closes.
Representation and return-date evidence remain investigation. No application
tests, operational access, implementation, commit or push. Audit and cross-module
review remain pending; other deferrals survive.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Collections/Debt agreements and
Audit interfaces without altering prior specifications or execution status:

- **Confirmed Collections/Debt scope and Punto 33 alignment:** Per-sale cash/QR
  collections under the collector's open shift with effective date, receiving
  store, cash tendered/change, current precision, and upward rounding
  (`COL-01/#48`, `CFG-04/#61`); reasoned annulments and post-close documentary
  corrections preserving original close snapshots (`COL-02/#49`, `CSH-04/#55`);
  electronic QR excess retention and complete QR-only returns distinct from
  settlement rounding (`COL-03/#50`); and scoped debt positions with the
  nonblocking company-wide aggregate debt warning for active customers
  (Punto 33, `COL-04/#51`, `CUS-03/#43`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** Audit logs retain
  event-time actor, customer, and sale labels, collection/annulment/return
  reasons, and independent authority rechecks on audit subject links without
  duplicating collection workflows.

All Collections/Debt outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
