# Settings Discovery Record

## Approval, publication and authority

- Discovery/publication date: 2026-11-28.
- Independent owner-facing session: `ses_dddb9da36ffeFIfNk7yySaEuxk`.
- Spanish interview; English baseline, external ADRs and public backlog content.
- The owner approved consolidated content, separately approved five new outcomes
  and five existing-outcome refinements, requested publication, then explicitly
  authorized its enumerated paths, ADRs, GitHub writes and verification.
- Preflight matched `/var/www/html/sales-management`, branch
  `chore/opencode-setup`, clean HEAD `af4baeba622823d45a683886ecc23a8528affad8`,
  one commit ahead of origin. No branch change or push was performed.
- Publication is documentation/backlog maintenance, not application execution.
  Whole-system discovery and cross-module review remain incomplete. No application
  edits, operational-data/log access, mutating tests, migrations, integrations,
  agents, sessions/worktrees, commit, push, closure or archive are authorized.
- [spec.md](spec.md) records approved intent, not delivered behavior or fiscal
  compliance. No private transcript or identifiable operational data is published.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved business intent.
- **Observed:** static source behavior, not a reproduced operational incident.
- **Executed verification:** explicitly reported documentation/publication checks.
- **Gap:** missing approved capability or static divergence from approved intent.
- **Research:** an unresolved guarantee or representation, not an assumed bug.
- **Deferred:** unbaselined business or technical detail.

No application tests or browser submissions were executed. No operational database,
logs, deployed constraints or provider accounts were inspected. Read tests are
not conformance proof. Future executable checks require separate authorization
and an isolated synthetic environment.

## Static coverage and evidence

| Area | Sources read | Scope and limits |
| --- | --- | --- |
| Instructions/context | `AGENTS.md`, all `.opencode/rules/*.md`, `docs/ai-setup.md`, `openspec/config.yaml`; prior capability coverage/deferrals and relevant settings requirements; originating-checkout ADR titles and relevant 0027/0028, 0043–0046, 0051/0052/0055/0058/0059 and 0060–0069 | Required sources inspected, not assumed inherited; not a new full verification of all prior modules |
| Routes and authority | `routes/web.php:99–102,318–322`, `routes/api.php:29,131–133`; `SettingController.php`, API `SettingsController.php`; Settings Form Requests; enum/seeder references and menu entry | Web/API management entry points traced; no Settings-specific policy located in scoped policy search |
| Persistence and defaults | Full `Setting.php`, `SettingsService.php`, settings migration, `SettingsSeeder.php`, `InitialData/PharmacySpanishSeeder.php`, `InstallationService.php`, `InstallCommand.php` | Global key/group storage, helper casts, different initial profiles and initialization paths; no current values queried |
| Shared reads/cache | `HandleInertiaRequests.php`, `useAuth.ts`, currency/date formatter composables | Separate per-key, per-group and shared caches; API/helper invalidation differs from web; source trace only |
| Settings UI/client/types | Full `Pages/Settings/Index.vue`, `useSettingClient.ts`, `Types/setting-types.ts`; consumer references in layouts, Inventory and Sales/POS | Fields, form payloads, defaults and grouped consumers read; no browser, visual/accessibility or application-wide design audit |
| Personal preferences | `UserPreferenceController.php`, `UpdateUserPreferencesRequest.php`, `UserPreferenceService.php`, preference tests | Own-user language/theme remains separate; no complete profile/bootstrap baseline |
| Monetary interface | Formatter; fixed-rounding/scales in `SalesOrderService.php` and migrations; full `PurchaseOrderTotalsService.php` and `AmountAllocationService.php`; approved Sales/Collections contracts | Configurable display does not establish calculation support; higher internal cost precision differs; no blanket supplier/cost algorithm approved |
| Business-date interface | `Batch.php`, `StockAlertService.php`, `PriceReviewService.php`, `ReportingPeriodService.php`; timezone consumers located in sales, shifts and Dashboard request | Expiration, offer-date, reporting and shift interfaces identified; no complete Dashboard baseline or executed timezone transition |
| Tests | Full `tests/Feature/Settings/SettingsTest.php`, `SettingsCacheTest.php`, `InstallationTest.php`, `UserPreferencesTest.php`; related alert tests located | Read/located only; no comprehensive finance/API-cache/transition guarantees inferred |
| Live deduplication | All 56 open issue titles/bodies available in inventory; complete relevant #11/#15/#17/#21/#35/#37/#46–#50/#54/#56/#57 bodies and returned Project items; Project metadata and 15 field definitions | Bounded ownership comparison, not automatic execution ordering or unseen GitHub configuration verification |

Bare PHP names refer to their corresponding `app/` locations. Vue paths are
under `resources/js/`, migrations/seeders under `database/`. Source searches
excluded runtime storage, logs and secrets. Coverage is bounded.

## Confirmed decisions and reconciliation

1. One global settings-management permission and four functional groups; no
   per-field grants or unrelated financial powers. Required name, optional
   business contact; store details remain independent.
2. BOB initially, other supported initial choices, no conversion feature.
   Symbol automatic. Lock currency/symbol after monetary use, not merely first
   configuration save; genuine transition is separate discovery.
3. Two decimals initially, adjustable for future requirements, affecting new
   calculations/collections rather than presentation alone.
4. Precision changes alone do not recalculate saved operations. Contrary to an
   earlier interview recommendation, permitted element modifications requiring
   recalculation use current precision. Saved tax rate/prices and lifecycle
   protections remain independent. New collections use current precision without
   repricing the sale: 10.12 can be collected as 10.120.
5. Upward collection rounding is explicit, including 10.121 to 10.13 rather than
   nearest rounding. Exact 10.120 stays 10.12. An old 10.125 balance collected as
   10.13 is settled with a distinct 0.005 rounding difference, not returnable QR
   excess, hidden debt or cash-close tolerance.
6. Tax initially zero; retain additional-tax order and first-save rate. Precision
   changes do not refresh that rate. No blanket upward supplier-payment,
   stock-cost or proportional-allocation policy was approved.
7. One common timezone initially Bolivia, but configurable, independent of browser
   location. Initial DD/MM/YYYY and DD/MM/YYYY HH:mm, 24-hour time; formats remain
   configurable and do not change recorded moments.
8. Global anticipation initially thirty days, whole days from zero without a
   business-defined maximum. Zero leaves today/past notices. CAT-10 retains its
   field/behavior ownership and no automatic stock loss/closure.
9. Language/theme remain personal. Sixty-day offer validity, saved-rate protection,
   no ordinary cash tolerance and complete QR-only real-excess return are not new
   configurable switches.

External ADRs 0070–0075 record reasons/rejected alternatives. No previous ADR
Status or body is changed. The initial BOB-only and free historical re-labelling
interpretations were clarified during interview before final baseline approval;
they are not competing requirements.

## Approved new outcomes

All start **Backlog**, `execution:on-hold`. Priority remains globally revisitable;
Preparation is not implementation authorization. Every outcome owns regression,
not a generic final testing issue.

### G-CFG-01 — Reorganize settings and align initial values

- **CFG-01 / Improvement / P2 / Ready for proposal.**
- Acceptance: four approved groups, one permission, required name/optional
  contact and independent preferences; consistent approved initial values and
  fallbacks without overwriting existing configuration; no global redesign.
- Evidence: Settings Vue page, both default seeders, Settings requests and
  formatter fallbacks. Generic seeder uses UTC/USD/ISO formats while the pharmacy
  profile already uses Bolivia/BOB/local formats; this is not a claim that every
  installation has wrong values.
- Dependencies: CFG-02–05. CAT-10/#11 owns editable anticipation and its behavior;
  CFG-01 supplies grouping rather than a second alert implementation.
- Regression: groups, initial values, existing-value preservation, contact
  optionality, single authority and independent preferences.
- Rationale: P2 bounded organization/default alignment; sufficient for proposal,
  not implementation readiness or a financial-loss claim.

### G-CFG-02 — Make settings writes and reads consistent

- **CFG-02 / Validation and consistency fix / P1 / Needs investigation.**
- Acceptance: corresponding web/API validation and authorization; no alternate
  path bypass of parameter-specific protections; coherent per-key/group/shared
  reads after saving.
- Evidence: API `SettingsController.php:31–45` uses raw keys/values without a
  Settings Form Request and omits shared `settings` invalidation; web controller
  does invalidate it. `Setting::set()` also omits that shared cache. Web
  `SettingsService::updateGroup()` performs bulk updates, bypassing model-event
  activity logging; complete audit requirements remain deferred.
- Investigate admitted keys, invalid values, partial failure, cache, reattempts
  and update consistency. AUTH-01/#35 retains shared current-account authority.
- Regression: direct requests, missing/revoked permission, invalid payloads,
  parameter-guard bypass attempts and coherent reads after each write path.
- Rationale: P1 settings affect money/dates; no reproduced exploitation or
  universal audit workflow is claimed.

### G-CFG-03 — Protect used currency and derive its symbol

- **CFG-03 / Business change plus historical-integrity protection / P1 /
  Needs investigation.**
- Acceptance: BOB initial reference, supported pre-use alternatives, automatic
  symbol, post-monetary-use currency/symbol lock even for settings managers;
  no conversion or routine history relabelling.
- Evidence: finance request/page expose both editable fields with no usage guard;
  formatter reads current reference for old and new amounts.
- Investigate exact usage trigger, initialization, relevant monetary references,
  historical compatibility and concurrent first use. Coordinate CFG-02 and
  CSH-05/#56 without duplicating shared shift serialization.
- Regression: initial selection/correction, post-use web/API rejection,
  symbol consistency and unchanged old amounts.
- Rationale: P1 prevents financial-history reinterpretation.

### G-CFG-04 — Apply current precision and upward collection rounding

- **CFG-04 / Business change plus financial-integrity functionality / P1 /
  Needs investigation.**
- Acceptance: the confirmed precision/recalculation/current-collection rules,
  upward collection rounding and identifiable settlement differences.
- Evidence: fixed two-decimal sales/Purchase/allocation paths and monetary
  columns versus configurable formatting; UI initialization `parseInt(...) || 2`
  also replaces configured zero with two. These are static mismatches, not
  executed charging or balance incidents.
- Investigate precision representation/limits, rounding stages, partial payments,
  balances, allocations, corrections, cash/QR, closes and legacy compatibility.
  Do not prescribe one upward algorithm for internal costs or supplier payments.
- Dependencies: SAL-03/#46 commercial correction; SAL-04/#47 tax/preview/snapshot;
  COL-01/#48 collection records; COL-02/#49 correction history; COL-03/#50 real
  excess; QR-01/#57 provider amounts; CSH-03/#54 close evidence. PO-01/#17 and
  PO-05/#21 retain Purchase agreements/settlement, not duplicated here.
- Regression: increased/reduced precision, exact/fractional values, unchanged
  history versus permitted recalculation, old-sale new collection,
  10.125/10.13/0.005 settlement and distinct real QR excess.
- Rationale: P1 amount conservation and reconciliation.

### G-CFG-05 — Assess safe business-timezone changes

- **CFG-05 / Bounded technical research / P1 / Needs investigation.**
- Research acceptance: map configurable common-timezone effects on business
  dates, expiration, offer validity and ongoing shifts; establish a compatible
  transition recommendation and identify remaining owner decisions.
- Evidence: Batch/alert/sales/shift consumers, reporting-period service and
  date formatter; formats and operational clock are distinct.
- Dependencies: SUP-03/#15 retains sixty-day freshness; CAT-10/#11 alerts;
  CSH-03/#54 daily close. Dashboard/Reports discovery remains separate.
- Scenarios: midnight boundaries, open shifts, date-only values and historical
  moments; no automatic/backdated close or inferred transition cutoff.
- Rationale: P1 operational boundaries, not a reproduced timezone defect.

## Approved refinements without duplicate outcomes

Append-only additions to these five issues preserve existing titles, labels and
all Project fields:

- **CAT-10/#11 — P2 / Needs investigation:** anticipation accepts nonnegative
  whole days without a business cap; integrate in Inventory alerts. Preserve
  today's/past notices and existing scope/stock rules.
- **SAL-03/#46 — P2 / Needs investigation:** permitted commercial modifications
  requiring recalculation use current precision while retaining advance floors,
  state restrictions and collected amounts.
- **SAL-04/#47 — P1 / Needs investigation:** current precision is independent of
  retained tax rate and unchanged saved prices; no recalculation from a settings
  change alone. Its existing calculation/preview/snapshot ownership remains.
- **COL-01/#48 — P2 / Needs investigation:** new collection uses current precision
  without repricing old commercial amounts; coordinate upward rounding and
  identifiable debt-settlement difference with CFG-04.
- **COL-03/#50 — P1 / Needs investigation:** distinguish approved rounding
  difference from actual QR excess; preserve complete real QR-only return.

No expansion of AUTH-03/#37 (credential-specific research) into general Settings
audit. SUP-03, AUTH-01, Purchase, COL-02, CSH-03/05 and QR-01 retain existing
ownership and fields; references are coordination, not automatic blocking edges.

## Skills and future verification

Use `spec-miner` for evidence, `laravel-best-practices` and `pest-testing`.
Affected Vue/Inertia work also requires `vue-best-practices` and
`inertia-vue-development`. Actual design/review requires `impeccable` and
`ui-ux-pro-max`; styling requires `tailwindcss-development`. Media skill applies
only if an independently authorized evidence/media interface is affected.

Maintain compatible regression and replace incompatible expectations deliberately
under future authorization. No new generic testing issue, scoped OpenSpec change,
design or tasks is created. Future implementation details belong in a scoped
change's `tasks.md`, not duplicated issue checklists.

## Explicit deferrals

1. Exact currency-use trigger, legacy reference/scale compatibility and safe
   concurrent first use; no operational inventory or fabricated backfill.
2. Supported precision limits, internal cost/stock precision, rounding stages and
   proportional allocation. Upward customer collection is not a universal
   supplier-payment or valuation policy.
3. Representation of receipt/application/rounding differences, partial payments,
   corrections and reconciliation across cash, QR, debt and retained closes.
4. Safe timezone transition, ongoing operations, stored-date semantics and future
   Dashboard/reporting interfaces. No invented cutoff policy.
5. Complete Audit presentation/retention and settings change-event contract,
   bootstrap policy, fiscal compliance, exhaustive UI/accessibility/security/
   performance/API-consumer review and actual deployed constraints.
6. A genuine currency transition/conversion workflow, complete Dashboard/Reports,
   Audit and the final cross-module review. These remain discovery, not execution.

## Publication tracking

Pre-publication live readback: 56 open issues and 56 Project items, all Backlog
with `execution:on-hold`; Project private, 15 existing field definitions/options.
CFG-01–05 are approved for creation; the five named refinements are append-only.
Only `module:settings` may be added if absent; other label definitions and all
existing item fields are preserved.

This record does not claim commit/push or new remote document availability.

### Published backlog snapshot

| Outcome | Issue | Priority | Preparation | Execution |
| --- | --- | --- | --- | --- |
| CFG-01 — Reorganize settings and align initial values | [#58](https://github.com/crcesar15/sales-management/issues/58) | P2 | Ready for proposal | Backlog / on hold |
| CFG-02 — Make settings writes and reads consistent | [#59](https://github.com/crcesar15/sales-management/issues/59) | P1 | Needs investigation | Backlog / on hold |
| CFG-03 — Protect used currency and derive its symbol | [#60](https://github.com/crcesar15/sales-management/issues/60) | P1 | Needs investigation | Backlog / on hold |
| CFG-04 — Apply current precision and upward collection rounding | [#61](https://github.com/crcesar15/sales-management/issues/61) | P1 | Needs investigation | Backlog / on hold |
| CFG-05 — Assess safe business-timezone changes | [#62](https://github.com/crcesar15/sales-management/issues/62) | P1 | Needs investigation | Backlog / on hold |

Append-only refinements were published once each to
[CAT-10/#11](https://github.com/crcesar15/sales-management/issues/11),
[SAL-03/#46](https://github.com/crcesar15/sales-management/issues/46),
[SAL-04/#47](https://github.com/crcesar15/sales-management/issues/47),
[COL-01/#48](https://github.com/crcesar15/sales-management/issues/48) and
[COL-03/#50](https://github.com/crcesar15/sales-management/issues/50).
Their previous content, titles, labels and Project fields were preserved.

The only new label is `module:settings`. No previous label definition was changed.
Project remains private with the same 15 field definitions/options and 61 items;
all 61 open outcomes remain Backlog with `execution:on-hold`. No assignee,
milestone, automatic blocking edge, closure or execution workflow was introduced.

### Executed documentation and publication checks

- `npx --no-install openspec validate --all --strict --no-interactive`:
  **12 specifications passed, 0 failed**; long-requirement notices are
  informational, not application checks.
- `git diff --check`, authorized-path/new-file-whitespace checks, requirement/
  scenario checks, local Markdown links and six new ADR structure checks passed.
- `openspec list --specs --json` recognized twelve capabilities, including
  Settings with fifteen requirements; `openspec list --json` returned no active
  changes. No implementation planning artifacts were generated.
- Exact issue readback compared every pre-existing issue object returned by the
  snapshot: only the five prepared body additions differ. Five new titles,
  bodies, label sets, open state, empty assignees and absent milestones matched.
- Exact Project item readback compared all 56 old returned objects: only the
  five corresponding content-body additions differ. New item bodies/IDs and
  priority/preparation/Backlog fields match the prepared payloads.
- Project metadata/privacy and 15 field definitions/options match the snapshot
  apart from the expected item-count increase. All 22 previous label definitions
  are unchanged; `module:settings` is the only addition.
- All 69 pre-existing external ADR content hashes match the preservation snapshot.
  Only 0070–0075 were added; no old Status/body or extension metadata was changed.
- Snapshots, intended payloads, publication journal and comparison results are
  stored outside the repository under
  `/tmp/opencode/settings-publication-ses-dddb9da3/`, not as a plan or tracker.
  Verification is limited to returned GitHub fields and inspected source; it
  does not claim hidden configuration or deployed-system conformance.

Repository publication contains eleven documentation/context files: the new
Settings pair, spec/discovery refinements in Sales/POS, Collections and Inventory,
the Cash discovery interface, `docs/ai-setup.md` and the descriptive capability
list in `openspec/config.yaml`. No workflow rules or application configuration/code
were changed. External ADRs are not repository commit content.
Changes remain uncommitted and unpushed; HEAD remains the preflight commit.

No application tests, operational queries/log reads, browser submissions,
integrations, migrations or financial/stock/account changes were executed.
Dashboard/Reports, Audit and the cross-module review remain pending before later
explicit implementation authorization.

## Dashboard/Reports discovery interface — 2026-11-28

Owner-approved [Dashboard/Reports](../dashboard-reports/spec.md) and its
[discovery record](../dashboard-reports/discovery.md) retain one common business
timezone, preserved moments and historical monetary evidence. They distinguish
net sales, applied collections, actual receipts, settlement rounding and actual
QR excess without repricing transactions or universally rounding profit/cost upward.

CFG-04/#61 receives an append-only report aggregation/presentation interface:
include historical cost fractions and reconciled subtotal/total display.
Evidence: `DashboardService.php:105–129,300–303` and declared two-/twelve-decimal
scales. Regress precision increase/reduction, unknown/zero costs, incomplete profit,
historical amounts and distinct 10.125/10.13/0.005 evidence.

CFG-05/#62 receives an append-only period/comparison interface to safe timezone
change research. Evidence: `ReportingPeriodService.php`, custom-range validation
and Sales/Shift detail cutoffs. Regress midnight, shorter prior month, yearly
query boundaries, effective/registration dates, ongoing operations and format-only
changes. No transition cutoff, automatic/backdated closure or historical rewrite.
Both retain P1 / Needs investigation / Backlog / execution:on-hold, title, labels
and every Project field. RPT-01 consumes collection sources; existing financial/
alert/closure outcomes retain delivery ownership. No application tests, operational
access, implementation, commit or push. Audit and cross-module review remain
pending; legacy representation and prior deferrals are not eliminated.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Settings agreements (Puntos 42–46)
and Audit interfaces without altering prior specifications or execution status:

- **Confirmed Settings scope and boundaries:** Four functional groups under one
  `setting.manage` permission and Bolivia initial defaults without overwriting
  existing settings (Punto 42, `CFG-01/#58`); consistent web/API validation and
  shared-cache invalidation (Punto 43, `CFG-02/#59`); initial BOB with automatic
  symbol and post-monetary-use lock (Punto 44, `CFG-03/#60`); configurable
  decimal precision (initial 2, preserving 0) and upward collection rounding
  with identifiable settlement differences (Punto 45, `CFG-04/#61`); and safe
  common-business-timezone transition research (Punto 46, `CFG-05/#62`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** `CFG-02/#59` coordinates with
  `AUD-04/#68` so bulk/group settings updates (`SettingsService::updateGroup()`)
  produce coherent audit evidence. `CFG-05/#62` coordinates with `AUD-03/#67`
  so `/activity-logs` formats timestamps in the configured business timezone and
  date/time format.

All Settings outcomes remain `Backlog` with `execution:on-hold`; this review
does not authorize application edits, operational data/log access, mutating
tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
