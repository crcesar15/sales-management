# Dashboard and Reports Discovery Record

## Approval, publication and authority

- Date: 2026-11-28.
- Independent owner-facing session: `ses_ddd3957d5ffenrKJURdDW0nkVi`.
- Spanish interview; English baseline, external decisions and public issue content.
- The owner approved consolidated content, separately approved three outcomes and
  five refinements with classification/priority/Preparation, then explicitly
  authorized nine documentation paths, eleven new external ADRs, bounded GitHub
  publication and documentation/publication verification after leaving Plan mode.
- Agreements stayed in conversation until that bounded publication authorization.
- [spec.md](spec.md) is approved intent, not delivered or tested conformance.
- No implementation, operational-data/log access, mutating tests, migrations,
  integrations, agents/sessions/worktrees, commit, push, closure or archive.
  Whole-system discovery and cross-module review remain incomplete.
- Do not publish private transcripts, credentials or identifiable operational data.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intention.
- **Observed:** static source evidence, not a reproduced operational incident.
- **Executed verification:** explicitly reported documentation/publication checks.
- **Gap:** missing approved capability or a static difference from approved intent.
- **Research:** unresolved evidence/representation, not an assumed demonstrated bug.
- **Deferred:** unbaselined detail or separately owned remaining work.

No application tests, operational database/log queries, browser submissions or
provider checks were performed. Declared migrations are not deployed-schema
verification. Read tests are not executed behavior. Later executable checks need
separate approval and isolated synthetic data.

Preflight and publication preflight matched `/var/www/html/sales-management`,
branch `chore/opencode-setup`, HEAD
`af4baeba622823d45a683886ecc23a8528affad8`, one commit ahead of local origin.
Eleven known Settings documentation/context changes were present and preserved,
including untracked Settings baseline files. They are approved prior work, not
cleanup targets. No branch change, commit or push is part of this publication.

Installed information reported PHP 8.5, Laravel 13.20.0, Inertia server
2.0.24/client 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.

## Static coverage and evidence

| Area | Sources read | Limits |
| --- | --- | --- |
| Required context | `AGENTS.md`, all seven `.opencode/rules/*.md`, `docs/ai-setup.md`, `openspec/config.yaml`; all twelve approved spec/discovery pairs; originating-checkout ADR titles and relevant cost, stock, authority, workflow, Sales/Collections/Cash and Settings decisions | Working-tree intention read, not assumed inherited; prior deferrals retained |
| Entry points and grants | Complete web/API routes; `HomeController.php`, `IndexDashboardRequest.php`, `DashboardResource.php`; full PermissionsEnum and relevant seeder/menu entries | One in-app Dashboard; no separate report/export route found; no executed requests |
| Metrics and queries | Complete `DashboardService.php`, `ReportingPeriodService.php`, `ReportingScopeService.php` | Sales, cost completeness, rankings, collection/shift aggregates, dates, scope and fixed scales traced; not query-plan or isolation-level proof |
| Frontend | Full Dashboard page, all seven components, `useDashboard.ts`, `dashboard-types.ts` | Filters, metrics, chart data, links, polling, stale/access-loss behavior read; no visual/accessibility/browser audit |
| Sales and detail context | Sales controller list/show entry, Sales list service and request, resource/model; handover/allocation/revenue snapshot path | Creator versus actors, date basis, cutoff, payment/delivery positions and saved conversions traced; complete operational mutations remain prior module ownership |
| Costs and declared schema | `InventoryCostService.php`, stock-allocation model, sales/order/item/payment/allocation and batch migrations | Saved net revenue and nullable twelve-decimal costs distinguished; not a live legacy-data inventory |
| Inventory interface | Complete `StockAlertService.php`; Dashboard inventory query; Inventory approved contracts | Free/registered/reserved rules and zero-window/today gap identified; no stock changes or full new alert engine |
| Shift interface | Full shift controller; list/request/resource, reconciliation excerpt and declared shift/movement migrations | Scope, stored closes, dynamic cash and cutoff traced; no new blind-count or closure policy inferred |
| Shared reads | `HandleInertiaRequests.php`; current Settings contracts | Shared permission/settings consumption read; no universal cache/access guarantee inferred |
| Tests | Full `tests/Feature/Dashboard/DashboardTest.php` and `tests/Feature/Inventory/InventoryCostTest.php`; scoped reporting/cutoff searches in tests | Read only, not exhaustive indirect coverage or executed conformance |
| Historical documents | Reporting passages in `docs/PRD.md` | Broad report permissions/filters, exports and real-time plans are historical evidence, not imported requirements |
| Live deduplication | All 61 issue titles/states/labels and Project items; full returned bodies/items for #3/#4/#6/#11/#12/#26/#29/#35/#44/#46–#51/#53–#57/#59–#62; Project metadata, 15 field definitions and labels | Current ownership compared, not titles/snapshot alone; hidden GitHub configuration not claimed verified |

Bare PHP names resolve under their corresponding `app/` locations; Vue under
`resources/js/`, migrations/seeders under `database/`. Source searches excluded
runtime storage, secrets and logs. Coverage is bounded.

## Confirmed decisions

1. Recognize net delivered sales once at complete handover; collections are
   separate. Preserve original creator for personal sales.
2. Net sales are after discounts and before additional tax; distinguish payable
   total, tax and received/applied money. Retain count, average, trend, authorized
   store comparison and meaningful unavailable values.
3. Historical gross profit uses actual delivered lot cost, not replacement cost
   or expense-adjusted net earnings. Unknown is not zero; withhold incomplete
   total profit and identify known-line partial profit and missing coverage.
4. Provide both net-amount and base-piece-volume rankings, with separate identifiable
   variants and saved conversions.
5. Principal collections are valid applied amounts. Period attribution uses
   effective date; store and personal attribution use receiver and collector,
   not sale origin/creator. Registration and correction actors remain distinct.
6. Distinguish actual receipt, applied amount, rounding, real QR excess and actual
   confirmed returns; current pending excess includes older unresolved receipts.
   Preserve original closes separately from subsequent correction and real flows.
7. Period sales/profit/rankings/flows/closed shifts remain distinct from current
   alerts, open shifts, pending QR return and collected-undelivered commitments.
8. Add current administrative collected-but-undelivered count/applied amount with
   authorized Sales detail. Include partial/full prepayment and permitted reopened
   correction, not unpaid quotations, POS or completed delivery. No stock reservation.
9. Keep Dashboard entry for eligible users, no new blanket permission, relevant
   current module/store/own/colleague restrictions and independent profit authority.
10. Retain presets/default Today and one year per historical query; older years
    remain separately consultable and future reporting dates are excluded.
11. Today compares with same weekday last week through equivalent time; 7/30 days
    with preceding intervals; month-to-date with equivalent prior-month day/time,
    capped at its end; custom with preceding equivalent duration. Allow comparison off.
12. Retain five-minute visible refresh, manual retry/update time and honest stale
    state. A failed refresh is not zero activity or retained revoked authority.
13. Use in-app existing consultation, no downloads or separate generator. Keep
    delivered debt only in Sales, without a Dashboard debt indicator.
14. Preserve prior cost/stock/collection/cash/Settings contracts and historical
    identities; no fabricated missing evidence or broad inherited implementation grant.

External ADRs 0076–0086 retain reasons/rejected alternatives. No earlier ADR,
Status line or decision-log metadata is modified.

## Approved new outcomes

All start **Backlog / execution:on-hold**. Priority is globally revisitable;
Preparation never means execution authority. Each outcome owns focused regression.

### G-RPT-01 — Report collections by effective date, receiver and collector

- **RPT-01 / Financial-reporting correction plus new visibility / P1 /
  Needs investigation.**
- Acceptance: report valid applied collections by effective date, receiving store
  and original collector; distinguish actual receipts, application, rounding,
  real QR excess, confirmed period returns and current pending returns. Preserve
  applicable consultation/scope and relevant detail context. No duplicate money
  from annulment, replacement or historical regularization; original close
  snapshots remain distinct from later corrected evidence.
- Evidence: `DashboardService.php:238–276` uses registration and sale store/creator;
  `CashShiftPanel.vue` shows one aggregate applied amount. Payment model/migration
  do not represent all approved dates/correction/excess distinctions.
- Dependencies: COL-01/#48 source dates/records; COL-02/#49 correction;
  COL-03/#50 receipt/excess/returns; SAL-01/#44 and CSH-02/#53 consultation;
  CFG-04/#61 precision; CSH-04/#55 retained closes. This owns **report consumption**,
  not duplicate collection, correction, return or shift workflows.
- Investigation: representation, historical compatibility, return-date evidence,
  corrected-versus-original views, aggregate/detail reconciliation and query scope.
  No original dates, costs or attribution backfill is fabricated.
- Regression: origin A/receiver B; creator versus collector; Monday-effective
  Tuesday-registration; 100/90/10; rounding versus actual excess; pending/failed/
  confirmed return; older current pending; documentary correction without fresh
  cash; original closes; current own/colleague/store authority and detail context.
- Rationale: P1 economic attribution/reading correction, not reproduced money loss.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; Dashboard/UI skills below.

### G-RPT-02 — Provide distinct variant rankings by sales amount and base-piece quantity

- **RPT-02 / Consultation and identification improvement / P2 / Ready for proposal.**
- Acceptance: distinct net-delivered-value and delivered-base-piece consultations;
  identify each variant, retain historical conversions, handover period and
  authorized sales scope. Do not confuse value with quantity or add exports/
  unapproved commercial filters.
- Evidence: `DashboardService.php:133–150` ranks revenue only and projects product
  name/optional identifier without variant values; `ProductPerformanceTable.vue`
  lacks quantity ranking. Sale lines already retain quantity/conversion.
- Dependencies: CAT-02/#3 identities; CAT-03/#4 conversions; SAL-01/#44 access;
  CFG-04/#61 precision. Review legacy line-revenue completeness without invented
  allocations. Functional definition and known fields suffice for proposal
  preparation; dependencies are not presumed delivered.
- Regression: Fresa/Menta without codes, expensive-low-volume versus inexpensive-
  high-volume goods, boxes plus pieces, historical conversions, discounts,
  retired/corrected labels, store/creator/period scope and authorized links.
- Rationale: P2 new analysis, not a reproduced financial loss or implementation readiness.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; Dashboard/UI skills below.

### G-RPT-03 — Show collected administrative sales awaiting handover

- **RPT-03 / New operational visibility / P2 / Needs investigation.**
- Acceptance: current authorized administrative-sale count and valid applied
  amount before complete handover, linking to Sales. Include advances/full
  prepayment and permitted reopened corrections; exclude unpaid quotations,
  handed-over records, annulled applications and POS. No customer-debt,
  delivered-sales or stock-reservation interpretation.
- Evidence: `DashboardService::snapshot()` lacks this summary and `orders()`
  selects delivered states only. Sales/Collections distinguish payment/delivery;
  the current sale model/schema has no explicit administrative/POS origin field.
- Dependencies: SAL-01/#44 origin/access, SAL-03/#46 paid reopening and
  COL-01/#48/COL-02/#49 valid amounts. Investigate origin, states and legacy
  compatibility; do not infer channel merely from an attached shift.
- Regression: partial/full prepayment, unpaid quotation, correction/reopening,
  subsequent handover, annulment/replacement, POS exclusion, own/colleague/store
  scope and a period change that does not turn the current summary historical.
- Rationale: P2 new operational assistance, not a verified undelivered commitment incident.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; Dashboard/UI skills below.

## Approved append-only refinements

Preserve titles, labels and **all existing Project fields**, including these
priorities/Preparation. No earlier body text is replaced.

| Existing outcome | Unchanged Priority / Preparation | Bounded addition |
| --- | --- | --- |
| CAT-10/#11 | P2 / Needs investigation | Explicit Dashboard consumer of current free/reservation-aware alerts and persistent today/past notices at zero anticipation |
| CSH-02/#53 | P1 / Needs investigation | Apply own/colleague shift authority to Dashboard aggregates, lists and links; entry/configuration is not financial access |
| COL-03/#50 | P1 / Needs investigation | Supply current pending QR state independently of reporting period, distinct from rounding and actual completed return |
| CFG-04/#61 | P1 / Needs investigation | Include report aggregation/presentation and historical-cost fractions without repricing or universal upward rounding |
| CFG-05/#62 | P1 / Needs investigation | Include report period/comparison boundaries in safe business-timezone-change research, preserving moments/closes |

- **#11 evidence/regression:** `DashboardService.php:206–231`,
  `StockAlertService.php:22–37,89–109`; zero currently excludes today and available
  positions do not subtract planned reservations. Reuse CAT-10, not a new alert
  engine. Cover zero/today/past, retired remnants, reservations, scope and current
  versus selected period.
- **#53 evidence/regression:** `DashboardService.php:38–39,256–276` scopes stores
  without own/colleague cashier distinction. Reuse CSH-02 policy independently
  of sale-colleague authority. Cover aggregate amounts/names, truncated lists,
  links, revocation and no assignments.
- **#50 evidence/regression:** existing issue already owns receipt/application/
  excess/return; current payment structures lack this representation. Add only
  the current-state interface to RPT-01, not another return workflow. Cover older
  excess, pending/failed/confirmed return and non-excess settlement rounding.
- **#61 evidence/regression:** `DashboardService.php:105–129,300–303`, two-decimal
  money fields versus twelve-decimal historical costs. Investigate reconciled
  aggregation/display. Cover increased/reduced precision, unknown/zero costs,
  partial profit and distinct 10.125/10.13/0.005 evidence without a universal algorithm.
- **#62 evidence/regression:** `ReportingPeriodService.php`, range validation and
  Sales/Shift detail cutoffs. Cover midnight, shorter previous month, yearly-query
  boundary, effective versus registration dates, format-only changes and ongoing
  operations. No invented timezone transition cutoff.

## Ownership, skills and regression without duplicates

AUTH-01/#35 retains next-request authority; CAT-05/#6 catalog/profit separation;
INV-01/#26 and INV-04/#29 scope/positions; COL-01/#48 and COL-02/#49 records and
corrections; COL-04/#51 Sales-only debt; SAL-01/#44, SAL-03/#46 and SAL-04/#47
access/origin/correction/tax; CSH-03–05/#54–56 close/clarification/serialization;
CFG-02/03/#59–60 coherent settings/currency; QR-01/#57 provider feasibility.
These remain coordination references without additional body/field changes.
CAT-11/#12 remains catalog-specific assessment, not a catch-all reporting data audit.

Already-aligned delivery recognition, saved cost, unknown-versus-zero distinction,
comparison helpers, average and polling do not receive standalone issues merely
for being baselined. Their relevant regression accompanies bounded outcomes.
Do not create a generic testing issue or duplicate tracker.

Actual Dashboard building/review adds `creating-dashboards`, `impeccable` and
`ui-ux-pro-max`; styling adds `tailwindcss-development`. Media skill applies only
if another authorized scope changes evidence files. Refinements use these skills
as appropriate to their affected layers. No skill grants implementation authority.

## Explicit deferrals

1. Exact receipt/application/rounding/return representation, return-date evidence,
   partial-payment arithmetic and report reconciliation with preserved closes.
2. Financial/source grant mapping, current aggregate/detail compatibility and
   administrative/POS origin representation without fabricated historical origin.
3. Missing legacy costs, line-revenue allocations, dates and actors; real deployed
   constraints and any data inventory/backfill/cleanup require separate authorization.
4. Internal/displayed precision, cost fractions, calendar/leap-year bounds,
   safe timezone transition and query/refresh consistency. A read transaction
   comment or existing locks are not proof of every snapshot/concurrency guarantee.
5. Full security, accessibility, visual, performance and API-consumer verification;
   Audit discovery and the cross-module review. Other module deferrals survive.

Exports, multi-year query aggregation, a separate report generator and Dashboard
delivered-debt totals are not silently deferred as required features: the owner
chose not to add them in this bounded scope. No expenses/net-earnings, provider
integration, product-return or owner-custody system is introduced.

## Publication tracking

Before authorized publication, live readback found 61 open issues and 61 Project
items, all Backlog with `execution:on-hold`; the existing Project is private with
15 field definitions/options and 23 labels. Full returned issue/item objects,
Project/field/label metadata, repository preservation hashes, all 75 prior ADR
hashes and decision-log metadata hashes were snapshotted outside the repository.

Only `module:reporting` may be added as a new label. New types reuse existing
labels: RPT-01 fix/improvement, RPT-02/03 improvement. No previous label definition,
Project configuration/field, automation, assignment, milestone, closure or
automatic blocking relationship is changed.

Publication results and executed comparisons are recorded only after actual
readback. This is a traceability/publication record, not another live backlog.
No scoped OpenSpec change, proposal, design or tasks is created.

### Published outcome map

| Outcome | Public issue | Initial Priority / Preparation |
| --- | --- | --- |
| RPT-01 — Effective-date, receiving-store and collector reporting | [#63](https://github.com/crcesar15/sales-management/issues/63) | P1 / Needs investigation |
| RPT-02 — Distinct variant value and base-piece rankings | [#64](https://github.com/crcesar15/sales-management/issues/64) | P2 / Ready for proposal |
| RPT-03 — Collected administrative sales awaiting handover | [#65](https://github.com/crcesar15/sales-management/issues/65) | P2 / Needs investigation |

Exactly one approved append-only refinement was added to each of
[CAT-10/#11](https://github.com/crcesar15/sales-management/issues/11),
[CSH-02/#53](https://github.com/crcesar15/sales-management/issues/53),
[COL-03/#50](https://github.com/crcesar15/sales-management/issues/50),
[CFG-04/#61](https://github.com/crcesar15/sales-management/issues/61) and
[CFG-05/#62](https://github.com/crcesar15/sales-management/issues/62).
All previous body content, titles, labels and Project fields were preserved.
Other referenced outcomes received no GitHub modifications.

The only new label is `module:reporting`. All three new issues are open and
linked to this originating session, with the approved type labels, priority and
Preparation, empty assignees and no milestone. The private Project now contains
64 items; every open outcome remains Backlog with `execution:on-hold`.
No automatic blocking relationship, workflow, execution or closure was introduced.

### Executed documentation and publication verification

- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  **13 specifications, zero failures**. Long-requirement notices in earlier
  specifications are informational.
- `openspec list --specs --json` recognizes Dashboard/Reports with **25 requirements**
  and all twelve prior capabilities. `openspec list --json` reports no active
  changes; no proposal, design or tasks was scaffolded.
- `git diff --check`, new-file/ADR whitespace/final-newline checks, local Markdown
  links and requirement/scenario/ADR-structure checks passed.
- Exact readback compared all **61 prior complete returned issue objects**.
  Only the five bodies differ, each exactly its previous body plus its prepared
  suffix. All IDs, URLs, titles, states, labels, assignees and milestones are preserved.
- Exact readback compared all **61 prior complete returned Project item objects**,
  allowing only those five corresponding content-body additions. All previous
  item IDs, priority, Preparation, Status, labels and other returned fields are unchanged.
- The three new issue titles, full bodies, label sets, identity and open state
  match intended payloads. Their Project content/IDs and approved fields match.
- Project metadata/privacy and all **15 field definitions/options** match the
  preservation snapshot, except the expected item-count increase. All **23 prior
  label definitions** remain exact; `module:reporting` is the only addition.
- All **75 prior ADR content hashes** and decision-log metadata hashes match.
  Exactly eleven new records, 0076–0086, were added; no old Status/body changed.
- Repository preservation checks confirm the five existing discovery additions
  are append-only; AI/OpenSpec context contains only the bounded additions.
  The other **1,130 pre-existing repository files** retain their hashes,
  including the four prior modified normative specifications. The original
  eleven Settings documentation changes were not discarded or overwritten.
- Branch, HEAD, staging and local upstream reference remain unchanged. Nine
  repository documentation paths were touched by this publication; the new
  Dashboard pair joins the pre-existing dirty tree. No application files changed.

Preservation snapshots, intended public payloads, write journal and exact
comparison results are under
`/tmp/opencode/dashboard-reports-publication-ses-ddd3957d5/`, as technical evidence,
not another plan or backlog. Checks cover returned GitHub fields and inspected
source, not hidden configuration or deployed-system conformance.

Documentation remains local, uncommitted and unpushed. ADRs remain external to Git.
No application tests, browser transactions, operational data/log reads,
integrations, migrations or account/stock/payment operations were performed.
Audit discovery and cross-module review remain next; implementation is still on hold.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Dashboard/Reports agreements
(Puntos 47–49) and Audit interfaces without altering prior specifications or
execution status:

- **Confirmed Dashboard/Reports scope and boundaries:** Effective-date,
  receiving-store, and original-collector collection reporting with separated
  applied, received, rounding, QR excess, period return, and current pending
  return figures (Punto 47, `RPT-01/#63`); distinct net-amount and base-piece
  variant rankings using saved sale conversions (Punto 48, `RPT-02/#64`); and
  current collected administrative sales awaiting handover (Punto 49,
  `RPT-03/#65`).
- **Audit interface (`AUD-01/#37`–`AUD-04/#68`):** `activity_log.view` keeps
  `/activity-logs` global without granting Dashboard profitability or operational
  module access, and `AUD-03/#67`/`AUD-04/#68` remain independent of Dashboard
  reporting queries.

All Dashboard/Reports outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
