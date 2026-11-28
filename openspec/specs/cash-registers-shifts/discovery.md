# Cash Registers and Shifts Discovery Record

## Approval, publication and authority

- Publication date: 2026-11-27.
- Independent owner-facing session: `ses_dea1252bfffe4kSo4t7A3tWkeR`, not delegated
  work for the preceding Collections session. No agents, sessions or worktrees
  were created.
- Spanish interview; English specifications, external ADRs and public issues.
- The owner approved the consolidated content, separately approved six new
  outcomes and four refinements with classification/priority/preparation, then
  explicitly authorized ten documentation files, nine external ADRs and three
  bounded old Status-line updates, six new issues and four append-only refinements.
- [spec.md](spec.md) records intended behavior, not implementation acceptance.
- Publication does not authorize application changes, operational-data/log access,
  migrations, mutating tests, integrations, commit, push, closure or archive.
  Whole-system discovery, cross-module review and separate execution approval
  remain required. No private transcript or operational data is published.

## Evidence vocabulary and limits

- **Confirmed:** owner-approved intent, not automatic code acceptance.
- **Observed:** static source evidence, not a reproduced production incident.
- **Executed verification:** an explicitly reported command/result; no application
  behavior was verified by execution.
- **Gap:** missing approved functionality or a static difference from intent.
- **Research:** an unresolved guarantee, not an assumed defect.
- **Deferred:** explicitly unbaselined business/technical detail.

No application tests, browser transactions, operational queries/log reads,
migrations, financial operations or resets were executed. Declared migrations
are not deployed-schema verification. Future executable checks require separate
authorization and an isolated synthetic environment.

Preflight confirmed `/var/www/html/sales-management`, branch
`chore/opencode-setup`, clean at `a753478`, matching the local upstream. Installed
information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia server 2.0.24/client
2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19. Historical references to
Inertia server v1/Pest 3 do not establish installed versions.

## Static coverage

| Area | Evidence read | Limits |
| --- | --- | --- |
| Required context | `AGENTS.md`, all seven `.opencode/rules/*.md`, `docs/ai-setup.md`, `openspec/config.yaml`; all ten prior full spec/discovery pairs; actual originating-checkout ADR 0001 and 0004–0060 | Not assumed inherited; no competing specification store or active change |
| Routes/controllers | `routes/web.php:107–140`; POS API declarations; full `CashRegisterController.php`, `CashRegisterShiftController.php`, `Api/PosSessionController.php` | Configuration, opening, closing, forced close, summary, discard and movements traced; no requests executed |
| Requests/grants | Both CashRegisters requests; four CashRegisterShifts requests; StoreMovementRequest; five POS session requests; discard request; enum/seeder entries | Different web/API grant/scope behavior observed; UI visibility is not authority |
| Register lifecycle | Full `CashRegisterService.php`, `CashRegister.php`; declared register migration | Defaults, store mutation, deletion protection and missing deactivation guard; no actual constraints/records queried |
| Shift/movement services | Full `CashRegisterShiftService.php`, `PosSessionService.php`, `ReportingScopeService.php` | Register locking, cashier occupancy, terminal transitions, cash formula, draft guard and scope precedent; no concurrency execution |
| Models/schema/resources | CashRegisterShift, CashRegisterMovement, SalesOrderPayment, SalesOrder, Store, User; declared register/shift/movement/payment migrations; CashRegister/Shift resources | Historical links, fields, timestamps, nullable/cascading references and missing correction representation; not a deployed-data audit |
| Frontend | Full register selection/editor/list, shift list/detail/open/movement forms, both full close dialogs, POS movement dialog/shift bar, POS client, relevant POS state and both type files | Behavioral source trace only; no browser, visual or accessibility audit |
| Collections interface | `SalesOrderService.php:241–354,535–598,908–1013`; approved Collections baseline | Original cashier/current shift, ordinary versus historical attribution and draft-discard distinctions; no financial mutation executed |
| Reporting boundary | `DashboardService.php:238–276` | Original-sale-store/registration-time collection sums and stored-versus-dynamic cash components; not a full Dashboard baseline |
| Tests | Full `CashRegisterShiftTransitionsTest.php`, `PosSessionApiTest.php`; cash/QR/split/rollback/draft-close assertions in `PosCheckoutTest.php:278–393` | Read, never executed; no assertion treated as conformance proof |
| Historical documentation | All six files in `docs/phase-5-pos-and-sales/01b-cash-registers-and-shifts/`; relevant PRD passages | Old default, scope, notes, API and permission descriptions are evidence only |
| Live deduplication | All issue inventory/Project item fields; full #35/#39/#40/#44/#48–#51 bodies; full relevant Project items | Existing ownership retained; no publication inferred from classification approval |

Bare PHP names refer to corresponding `app/` paths. Vue paths are under
`resources/js/`, migrations/seeders under `database/`, tests under
`tests/Feature/`. Searches excluded runtime storage/logs/secrets. Coverage is
bounded, not exhaustive security, API-consumer, performance or historical-data
verification.

## Final decisions and superseded interview alternatives

1. Keep global configuration administration separate from operational scope and
   financial data. Own-shift reading does not expose colleagues; add explicit
   colleague consultation authority. Grant identifiers remain design work.
2. One open shift per register and one per cashier company-wide. Relief requires
   separate closed/opened records, not reassignment.
3. Opening uses actual cashier-entered cash. No automatic prior-close carryover.
   Owner pickup occurs after close externally; no delivery record or verified
   receipt assertion is introduced.
4. Remove the default-register field. Preselect only the sole eligible register;
   otherwise choose explicitly. Always confirm amount/opening and recheck
   eligibility. An existing personal turn is not a second opening.
5. Close before deactivation; any shift protects deletion; store fixed from first
   shift. Used physical equipment may move only with a separate destination
   register record, without relocating history or funds.
6. Own movements require cash_movement.create; other-drawer movements additionally
   require shift.manage/scope. The latter need no separate personal shift solely
   to document that actual drawer movement. Collection/return guards remain
   independent.
7. Opening corrections require shift.manage; movement annulment/replacement also
   requires cash_movement.create. Retain original/corrected evidence, reason and
   actors. No fake entry/exit to correct an input.
8. Count first, review every discrepancy, correct identified errors and review
   QR independently. Physical equality does not confirm QR.
9. **The final owner decision removes Bs 5 tolerance.** Ordinary closure requires
   no unresolved cash difference or QR incident; all remaining differences use
   explicit explained exceptional closure under shift.manage, even tiny amounts.
   Holding the grant does not silently bypass the ordinary path.
10. Exceptional close needs reason even at equality for absent/blocked cashiers.
    A manager may exceptionally close their own turn; no compulsory second person.
    Preserve cashier, closer, actual dates and differences without fault, payroll
    or customer-debt inference.
11. Close in the day. The owner guarantees authorized-superior availability.
    The earlier offered next-day deferral was not approved after that condition.
    No automatic/backdated close is invented.
12. Both closure paths resolve POS drafts first. Authorized responsible actors may
    expressly cancel absent-cashier unpaid/undelivered drafts with reason,
    consultation/scope and retained actors. No checkout takeover, paid-sale
    discard, automatic cancellation on Close or shift relocation.
13. Later opening/movement errors allow documentary clarification linked to the
    unchanged original close. No current personal turn or today's fresh cash is
    required for purely documentary correction.
14. Same-customer historical wrong-sale collection correction retains original
    physical receiving attribution and requires additional annulment authority,
    not a new receipt/current personal turn. No unrestricted cross-customer move.
15. Omitted historical cash is different: verify receipt/inclusion in count,
    preserve original close and link clarification, require sales.manage plus
    additional financial-correction authority/access and an actual current
    personal registration turn, but do not add fresh drawer cash. Today's opening
    is independent; do not assert verified owner pickup.
16. New Sales/POS collections use only cash and QR. Purchases remain independent;
    old financial evidence is not erased.
17. Desired QR has fixed payer-noneditable amount per operation, including partial
    collection/QR component. Provider feasibility is unresolved. Confirmation
    remains manual; no procurement/integration/automatic bank action is authorized.
18. Distinguish duplicate notices from actual second receipts. Preserve real
    excess and return the whole outstanding excess in one confirmed QR operation,
    no voluntary partial/cash alternative. Failed/pending requests do not complete
    repayment; verify prior result before retry. Preserve specific return
    authority, original access/current personal shift and no physical cash effect.

External ADRs 0061–0069 retain reasons and rejected alternatives. Only Status
lines of 0055/0058/0059 are authorized for their partial supersession; other old
ADR bodies and extension metadata remain untouched.

## Approved new outcomes

The owner separately approved these initial classifications, priorities and
Preparation. All stay Backlog with `execution:on-hold`, globally revisitable.
Each owns focused regression, not a final testing catch-all.

### G-CSH-01 — Protect register lifecycle and remove default selection

- Outcome: **CSH-01**; **Fix + business change**; **P1 / Needs investigation**.
- Acceptance: first-shift store protection, pre-use correction, close before
  deactivation, preserved any-shift deletion guard, no is_default, eligible
  availability-based selection and explicit independent cashier-entered opening.
  No owner-custody tracking feature.
- Evidence: `CashRegisterService.php:52–117`; UpdateCashRegisterRequest;
  `CashRegister.php:36–51`; RegisterEditor and RegisterSelectDialog.
- Dependencies/investigation: CSH-02/03, STO-02/#39. Check form/route compatibility,
  store/code/default paths and historical relations without unauthorized data
  inventory or cleanup.
- Regression: used/unused deletion, open/closed deactivation, store correction
  before/after first shift, no default field, zero/one/multiple choices, stale
  occupancy and no opening carryover.
- Rationale: P1 protects historical location/retirement; default removal is a
  bounded lifecycle simplification, not a separate cosmetic issue.

### G-CSH-02 — Enforce scoped shift access and actual-action authority

- Outcome: **CSH-02**; **Authorization fix + business change**;
  **P1 / Needs investigation**.
- Acceptance: global configuration without global finance, own versus explicitly
  authorized colleague consultation, current scope/eligibility on all web/API
  actions, eligible administrator exception, isolated action grants and original/
  registering actors, blocked-cashier resolution without reactivation.
- Evidence: CashRegisterShiftController, PosSessionService, ReportingScopeService,
  open/movement requests and `CashRegisterResource.php:21–29`. Current asymmetries
  are static differences, not reproduced security incidents.
- Dependencies: AUTH-01/#35 keeps shared next-request enforcement; STO-03/#40
  keeps assignment removal; SAL-01/#44 keeps sale access/ordinary collections.
  Investigate new grant identifiers and every selector/serializer/entry point.
- Regression: isolated grants; own/colleague/foreign history; zero/revoked stores;
  retired store; administrator without assignment; global config without amounts;
  own/other movements; blocked original cashier and authorized closer.

### G-CSH-03 — Enforce daily ordinary and exceptional closure

- Outcome: **CSH-03**; **Fix + business change**;
  **P1 / Needs investigation**.
- Acceptance: count-first interaction, real cash/QR review, no tolerance, explicit
  explained exceptional closure for any persistent difference/QR incident, own
  exceptional close without compulsory second approver, absent/blocked cashier
  reason at equality, same-day escalation and limited explicit draft resolution.
  Preserve actual figures and no fake zero/debt/payroll deduction.
- Evidence: `CashRegisterShiftService.php:131–203,266–295`; controller close
  paths/requests; both full CloseShiftDialog files; `SalesOrderService.php:327–354`.
  Existing close fields, terminal/draft guards are favorable evidence to preserve.
- Dependencies: CSH-02/04; COL-02/#49; COL-03/#50; SAL-01/#44 discard exception.
  A pending excess return is not automatically an unresolved QR-receipt incident.
  Investigate business-date boundary, review/incident state, snapshot/response
  consistency and minimum presentation, not full Dashboard redesign.
- Regression: equality and 0.10 difference, no old tolerance, QR mismatch despite
  cash equality, own/other/blocked cashier, mandatory exceptional reason, eligible
  versus paid/delivered drafts, isolated authority, real dates and original figures.

### G-CSH-04 — Correct opening and cash movements with retained closes

- Outcome: **CSH-04**; **Improvement + integrity fix**;
  **P1 / Needs investigation**.
- Acceptance: auditable opening correction, reasoned movement annulment/linked
  replacement, valid open-shift calculation and post-close documentary
  clarification, no silent original rewrite or fake physical movement. Preserve
  original opening/close, cashier, store, actor/reason/actual date and scope.
- Evidence: movement model/declared migration; requests/routes;
  `CashRegisterShiftService.php:210–263`; both close display paths. A specific
  correction operation/representation was not located.
- Dependencies: CSH-02/03/05. COL-02/#49 independently owns customer payment
  correction/omitted-cash regularization. Investigate frozen/corrected views,
  correction-of-correction, precision/retries and legacy compatibility.
- Regression: opening 300 corrected to 30, exit 200 corrected to 20 while open,
  nonexistent movement annulled without fake replacement, small post-close error,
  original close intact, no today's fictitious cash, unauthorized/silent edits.

### G-CSH-05 — Assess shift and financial-operation concurrency

- Outcome: **CSH-05**; **Bounded technical research**;
  **P1 / Needs investigation**. Not a demonstrated race or generic testing issue.
- Research acceptance: map invariant authority and lock order for register/cashier
  opening, register/store/membership lifecycle, close versus cash/collection
  writes and shared correction/regularization/return retry boundaries. Establish
  justified guarantees/recommendations without duplicating functional outcomes.
- Evidence: `CashRegisterShiftService.php:84–105` locks the register and checks
  cashier occupancy; declared migration has indexes, not a unique-open-cashier
  declaration. Shift close/movement locks and `SalesOrderService.php:535–598`
  order/payment locks require assessment; no concurrent runs were executed.
- Dependencies: CSH-01–04, SAL-01/#44, COL-01–03, STO-02/#39 and STO-03/#40.
  COL-02/03 retain payment/return invariants; INV-05/#32 remains stock research,
  REC-04/#25 receiving research. This owns shared shift/lifecycle serialization.
- Focused scenarios: same cashier/two registers, same register/two cashiers,
  opening versus retirement/removal, close versus collection/movement, duplicate
  correction/regularization/return and consistent frozen figures.
- Executable research requires later explicit permission and isolated synthetic
  data; no operational queries or demonstrated-defect claims.

### G-QR-01 — Provide fixed-amount QR per collection

- Outcome: **QR-01**; **New functionality with provider-feasibility prerequisite**;
  **P2 / Needs investigation**.
- Acceptance: per-operation payer-noneditable amount for actual collection/QR
  component; establish documented provider generation, identity, expiry,
  repeated-payment and complete-return capabilities before implementation tasks.
  Preserve manual confirmation unless separately changed.
- Evidence: PosPaymentForm and `SalesOrderService.php:284–325` establish expected
  QR amounts/manual confirmed payloads, not provider-generated locked QR or
  actual provider guarantees. No provider was selected or behavior-tested.
- Dependencies: COL-01/#48 method eligibility/records, COL-03/#50 excess/returns,
  SAL-01/#44 authority/origin/shift, CSH-03 QR closing incidents.
- Investigation/regression: exact amount/identity binding, partial component,
  changed/stale QR, pending versus confirmed state, repeated notice versus actual
  second receipt, expiry/retry/single-success behavior only where supported.
- Rationale: P2 new capability, not a reproduced financial loss. Provider choice,
  procurement, credentials or production connection are not authorized.

## Approved existing-outcome refinements

All four retain their current title, labels, state and Project fields. Append
only the approved additions; no duplicate outcome or automatic dependency edge.

- **COL-01/#48 — P2 / Needs investigation:** new Sales/POS cash/QR-only methods,
  Purchases unaffected, preserve historical evidence; coordinate fixed QR with
  QR-01 without duplicating dates/evidence/tendered/change or receiving authority.
  Regress unsupported direct-method requests, both channels and independent
  Purchases behavior.
- **COL-02/#49 — P1 / Needs investigation:** historical same-customer application
  retains custody with no new current-shift/physical receipt; omitted cash uses
  the separately authorized verified regularization/current registration shift
  without fresh cash. Distinguish original close, later clarification and actual
  flows in representations/reporting. Coordinate final no-tolerance/exceptional
  policy with CSH-03, not duplicate closure or opening/movement correction.
  Evidence: payment model/schema, `SalesOrderService.php:535–598,939–946`,
  stored/dynamic close paths and `DashboardService.php:238–276`. Regress both
  correction types, actors/dates/stores/shifts, no double cash/debt and unchanged
  original figures.
- **COL-03/#50 — P1 / Needs investigation:** real second QR receipt versus repeated
  notice, complete QR-only confirmed return, no voluntary partial/cash conversion,
  failed/pending not completed and verified retry. Keep independent authority,
  actual current personal shift, bounds and no second debt reduction/cash exit.
  Provider anomalies and erroneous return-record corrections remain investigation.
- **SAL-01/#44 — P1 / Needs investigation:** limited express absent-cashier
  unpaid/undelivered draft cancellation under shift.manage, consultation/scope,
  mandatory reason and retained actors. No ordinary POS takeover/collection/
  delivery, shift relocation or credit conversion. Regress original/absent actor,
  isolated grants, scope and paid/delivered exclusion.

AUTH-01/#35, STO-02/#39, STO-03/#40 and COL-04/#51 remain coordination references
without body/field edits. SAL-03/#46, SAL-04/#47, Customer/Inventory/Purchase
outcomes retain their independent ownership.

## Skills, regression and deferrals

Functional outcomes/refinements require `spec-miner` for evidence,
`laravel-best-practices`, `pest-testing`, `vue-best-practices` and
`inertia-vue-development` where affected. Actual UI review/design requires
`impeccable` and `ui-ux-pro-max`; styling requires `tailwindcss-development`.
COL-01 retains `medialibrary-development` when proof/media is affected.
CSH-05 requires Spec Miner, Laravel and Pest; add frontend skills only where
justified. Skill activation never authorizes execution.

Existing tests assert useful terminal transitions, personal POS session,
assigned available registers, occupancy guards, cash formula, explained
differences, movements and retained draft discard. Some assertions differ from
final intent: ordinary explained-difference closure and null QR shift links.
Preserve useful safeguards while replacing incompatible expectations only during
later authorized implementation. A scoped filename search found no additional
cash-register-named tests; this does not establish absence of indirect coverage.

Remaining investigation includes provider feasibility and unsupported/anomalous
results, technical authorities and route/resource compatibility, monetary/date
precision, concurrency/idempotency, historical methods and actual legacy
constraints without fabricated backfills, return-record correction, and full
security/performance/accessibility/API coverage. Count-first UI is not proof of a
server-enforced blind count: administrative page props already contain expected
values. Full Dashboard, owner-custody handover, payroll, fiscal receipts, product
returns and supplier-payable policy are not added.

## Publication preservation and results

Immediately before authorized writes, readback found fifty open issues and fifty
Project items, all Backlog/on hold, the existing private Project with fifteen
field definitions and twenty-one labels, and sixty external ADRs. Complete prior
returned issue/item objects, Project metadata/fields/options, labels and ADR
bodies/hashes were snapshotted outside the repository for exact comparison.

The authorized publication adds six outcomes and only four dated append-only
refinements. Existing fields/titles/labels/states remain unchanged. Only
`module:cash` may be added as a label. No duplicate tracker, Project, workflow
automation, change/design/tasks, commit, push or archive is created.

### Published outcome map

| Outcome | Issue | Initial Priority / Preparation |
| --- | --- | --- |
| CSH-01 | [#52](https://github.com/crcesar15/sales-management/issues/52) | P1 / Needs investigation |
| CSH-02 | [#53](https://github.com/crcesar15/sales-management/issues/53) | P1 / Needs investigation |
| CSH-03 | [#54](https://github.com/crcesar15/sales-management/issues/54) | P1 / Needs investigation |
| CSH-04 | [#55](https://github.com/crcesar15/sales-management/issues/55) | P1 / Needs investigation |
| CSH-05 | [#56](https://github.com/crcesar15/sales-management/issues/56) | P1 / Needs investigation |
| QR-01 | [#57](https://github.com/crcesar15/sales-management/issues/57) | P2 / Needs investigation |

Only [#44](https://github.com/crcesar15/sales-management/issues/44),
[#48](https://github.com/crcesar15/sales-management/issues/48),
[#49](https://github.com/crcesar15/sales-management/issues/49) and
[#50](https://github.com/crcesar15/sales-management/issues/50) received approved
dated append-only body refinements, preserving their prior text. Their fields
remain unchanged. All six new issues are linked to the originating session.

### Executed publication verification

- Live readback: **56 open issues / 56 Project items**, all Backlog/on hold.
  Six new complete issue bodies/labels and corresponding Project
  identity/body/status/priority/preparation were checked against intended payloads.
- Compared all **50 complete prior returned issue objects** and **50 complete
  prior returned Project item objects**, allowing only the four exact approved
  body suffixes. Titles, labels, states, prior content and all returned Project
  fields were otherwise identical, not merely equal counts.
- The Project remains private; full returned metadata is unchanged except the
  expected item count. All **15 field definitions/options** and **21 prior label
  definitions** are unchanged. Only `module:cash` was added.
- All **57 unaffected prior ADR hashes** match; 0055/0058/0059 differ only in
  their authorized Status lines. Exactly nine new structured ADRs, 0061–0069,
  were added in the originating checkout's external decision log.
- Repository inspection contains only the ten authorized documentation files.
  HEAD/branch/local-upstream relationship remain unchanged; no staged files,
  commit or push. Documentation remains local and uncommitted; public issues
  referencing it do not establish new remote document availability.
- `npx --no-install openspec list --specs`: eleven specifications;
  `openspec list`: no active changes.
- `npx --no-install openspec validate --all --strict`: **11 passed, 0 failed**,
  with informational long-requirement notices. An initial missing SHALL/MUST
  warning in the new opening-correction requirement was corrected before
  publication and strict validation repeated successfully.
- `git diff --check`, authorized-path/whitespace/local-Markdown-link checks,
  requirement/scenario structure and new-ADR structure checks passed.

External preservation snapshots, intended payloads, publication journal and
exact-comparison results are under the task-specific
`/tmp/opencode/cash-shifts-publication-ses-dea1252b/`, not a repository plan or
alternative backlog. Comparison is limited to returned tool fields and declared
source content; it does not claim hidden GitHub settings or deployed behavior.
No application behavior tests, operational queries, provider checks or
implementation were executed. Whole-system discovery and cross-module review
remain incomplete; execution stays on hold.

## Settings discovery interface — 2026-11-28

Owner-approved `../settings/spec.md` and its discovery record establish configurable
precision and common timezone, initially two decimals and Bolivia. CFG-05 studies
safe timezone changes; CSH-03 retains same-day close and the unresolved transition
mechanics. No automatic/backdated close, prior-close rewrite or currency conversion.

CFG-04/COL-01 coordinate current-precision upward collection rounding, including
settlement of 10.125 with 10.13 and a distinct 0.005 rounding difference.
That difference is not actual QR excess or ordinary cash-close tolerance;
real unexplained physical differences and QR incidents keep all closure guards.
Cash/QR/application/rounding representation and frozen-close compatibility remain
investigation. COL-03 retains true excess return, CSH-05 shared serialization.
No Cash issue or Project field is changed by this interface reference.
Full Dashboard/Reports, Audit and cross-module review remain next discovery work;
no application tests, data access or implementation were authorized.

## Dashboard/Reports discovery interface — 2026-11-28

Owner-approved [Dashboard/Reports](../dashboard-reports/spec.md) and its
[discovery record](../dashboard-reports/discovery.md) keep open shifts current
and closed-shift results period-based, with original shortages/overages separate
from later corrected evidence. Collection reporting follows effective date,
receiving store and original collector without fresh cash from historical correction.
Pending QR return is current and is not automatically a QR-receipt incident.

CSH-02/#53 receives only an append-only Dashboard-consumer refinement: apply
own/explicit-colleague consultation and current store authority to aggregates,
amounts/names, truncated lists and detail links, not just the shift page. Neither
Dashboard entry nor register configuration grants global finance. Evidence:
`DashboardService.php:38–39,256–276` lacks the own/colleague distinction.
Keep P1 / Needs investigation / Backlog / execution:on-hold and all existing
title/label/Project fields. Regress isolated authority, revocation, no assignments,
aggregate/list/link coverage and no independent sale access.
RPT-01 consumes financial sources; CSH-03/04/05 retain closure/clarification/
serialization, without duplicate outcomes. No implementation, application tests,
operational access, commit or push. Audit and cross-module review remain pending.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Cash Registers/Shifts/QR
agreements and Audit interfaces without altering prior specifications or
execution status:

- **Confirmed Cash/Shifts/QR scope and boundaries:** Protected register
  lifecycle without a default flag (`CSH-01/#52`); scoped shift access and
  explicit colleague consultation applied across Shifts and Dashboard
  (`CSH-02/#53`); daily ordinary and explained exceptional closure under
  `shift.manage` with zero tolerance (`CSH-03/#54`); opening and movement
  corrections preserving original close snapshots (`CSH-04/#55`);
  shift/financial concurrency research coordinated with currency lock
  (`CSH-05/#56`, `CFG-03/#60`); and fixed-amount QR feasibility (`QR-01/#57`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** Audit logs retain
  event-time cashier and closer identities, exceptional-close and correction
  reasons, and independent shift-consultation authority on audit subject links.

All Cash/Shifts/QR outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
