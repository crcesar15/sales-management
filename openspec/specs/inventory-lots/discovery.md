# Inventory and Lots Discovery Record

## Approval, publication and authority

- Date: 2026-11-21.
- Session: `ses_dff4abf6affe21nFioPGybTsdf`.
- The owner approved the consolidated English baseline, then separately approved
  seven new outcomes and refinements to CAT-10 and SUP-03 with initial
  classification/priority/preparation. A subsequent explicit request authorized
  publication of documentation, external decisions and deduplicated backlog.
- [spec.md](spec.md) is intended behavior, not implementation acceptance.
- Interview language: Spanish. Specifications, decisions and public issues are
  English; no private transcripts or identifiable operational records are published.
- No implementation, operational-data access, cleanup, migrations, mutating tests,
  commit, push, closure or archive is authorized. Whole-system discovery,
  cross-module plan review and later separate execution authorization remain required.

## Evidence vocabulary and verification limits

- **Confirmed requirement:** owner-approved intent in `spec.md`.
- **Observed implementation:** static repository evidence, not automatic business
  approval or a reproduced production incident.
- **Executed verification:** a specifically reported executed result; no application
  behavior was verified by execution.
- **Gap:** missing approved behavior or a static deviation from it.
- **Research:** an unresolved guarantee, not a presumed defect.
- **Deferred:** an explicitly unbaselined business or technical detail.

No application tests, browser transactions, operational database queries, migrations
or stock changes were executed. Declared migrations are schema evidence, not
verification of deployed constraints. Future executable checks need separate
authorization and an isolated environment. Source searches must remain narrowed to
repository code/docs/tests, avoiding runtime storage and logs as business evidence.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
Preflight and pre-publication Git checks found `chore/opencode-setup` clean at
`8ff5c13`, six commits ahead of upstream. Publication does not commit or push.

## Static coverage and evidence

| Area | Evidence read | Limits |
| --- | --- | --- |
| Approved interfaces | Complete `spec.md` and `discovery.md` for product-catalog, supplier-offers, purchase-orders and purchase-receptions; external ADR 0001, 0004–0022 | Approved intent reused; no conformance inferred |
| Stock consultation and totals | `routes/web.php:173–204`; `InventoryController.php`; `StockService.php`; `ProductVariant.php:189–194`; `StockOverviewCollection.php`; inventory list script | Store/global totals, filtering, serialization and permission split traced; not exhaustive UI/security review |
| Lots and API selector | `BatchController.php`; `Api/BatchesController.php`; `BatchService.php`; `Batch.php`; batch requests/resource; batch migration and nullable reception migration | Detail, list, close, edit, eligibility, date state and API selection read; no deployed-data checks |
| Lot frontend | `Pages/Batches/Index.vue` script; complete show/edit/close components; batch types and `useBatchClient.ts` | Mutations and displayed quantities traced; not browser/design/accessibility verification |
| Adjustments and opening | `StockAdjustmentController.php`; `StockAdjustmentService.php`; `CreateAdjustmentRequest.php`; `FinalizeOpeningInventoryRequest.php`; `StockAdjustment.php`; `StockAdjustmentPolicy.php`; adjustment migration/resource/types | Positive/negative changes, explicit lot selection, opening/finalization, history ownership and cost inputs traced |
| Adjustment/opening frontend | Complete adjustment create/show pages; product picker script; Stores edit finalization handler/template; `Store.php` and opening-finalization reference search in `app/` | Origin selection and finalization integration traced; complete Stores lifecycle deferred |
| Alerts and reference cost | `StockAlertController.php`; `IndexStockAlertRequest.php`; complete `StockAlertService.php`, `PriceReviewService.php`, `ReplacementCostService.php`; `ReportingScopeService.php`; `InventoryCostService.php`; `Catalog.php` | Multiple aggregation paths, freshness/review distinction, historical versus replacement cost traced; no scheduler/data assessment |
| Alert/settings frontend | Alerts index, price-review component excerpt; `Settings/Index.vue` general schema and template; `Setting.php`; `SettingController.php`; general-settings request and seeder | Anticipation storage/default versus missing editable field established; complete Settings baseline deferred |
| Transfers | Complete transfer controller/service, three requests, models, resources and migrations; `FifoStockDeductionService.php`; web/API route search | Request/progression/cancel, quantities, completion-time lots/costs and scope traced; no transfer API located in route search |
| Transfer frontend | Create/show scripts and templates, advance/cancel dialogs, line-item component and types | Base-piece inputs, sent/received prefills and progression read; no browser transactions |
| Sales boundary | `VariantService.php:131–174`; `Api/VariantsController.php`; fulfillment scope/FEFO reference search in `SalesOrderService.php` | Availability interface only; complete Sales/POS allocation, discounts, payments and returns remain deferred |
| Tests read | `BatchModelTest.php`, `BatchTrackingTest.php`, `StockAdjustmentTest.php`, `InventoryCostTest.php`, `StockOverviewTest.php`, `StockAlertTest.php`, `StockTransferTest.php` | Inspected assertions, never executed; other related tests located but not exhaustively read |
| Historic docs | Inventory overview, batch tracking, stock adjustments, transfers and replacement-cost pricing docs; targeted PRD inventory references | Historical evidence only; FIFO, immutable dates, automatic reference selection and alert-zero descriptions conflict with approved intent/current code |

Bare service/model/controller names are under their corresponding `app/` paths;
requests are under `app/Http/Requests/Inventory/` or `Batches/`, resources under
`app/Http/Resources/`, and Vue paths under `resources/js/Pages/`. Test names above
refer to their corresponding located `tests/Feature/` files. Coverage is bounded,
not an exhaustive security, API-consumer, performance or stored-data assessment.

## Confirmed decisions and integration

1. Separate registered, date-eligible, expired, reserved and free quantities.
   Transfer reservations affect sale availability and per-store minimums, not
   physical presence. Only active variants produce minimum/stockout/reference
   alerts; retired variants retain expiration notices and movement eligibility.
2. Ordinary stock/lot/movement consultation respects assignments; administrators
   have the exception. Colleagues' adjustments are visible within assigned scope.
   Transfer endpoint consultation does not grant unrelated other-store lot access.
3. Active-lot identifier/date corrections require explanation, even after sales.
   Closed lots are wholly immutable and never reopen. Depletion closes; do not
   close with remnant to conceal stock. Expiration does not post an automatic loss.
4. Every adjustment requires category and explanation. Correct mistakes with
   linked compensating movements, not rewritten originals.
5. Positive adjustments may use the actual active lot or a distinct new lot.
   Found untracked items always create an independent new lot, including after
   opening finalization or prior-lot closure. Past and today dates are admitted,
   without making past-expiry goods sellable or relaxing supplier receiving.
6. New opening/found lots have optional historical per-piece cost. Unknown is not
   zero; do not substitute replacement cost or inherit a closed lot's cost.
7. Opening inventory allows multiple immediate entries, including expired stock,
   until definitive per-store finalization by an assigned adjustment user/admin.
   Sales and purchase receptions may operate during loading with separate origins.
8. Expiration anticipation is global, initially thirty days, editable in system
   settings. Zero disables only advance warnings, not today/expired notices with
   remnant. Retired-variant expiration notices remain.
9. Offer prices expire at the start of confirmation-date-plus-sixty-days in the
   business timezone. Missing-reference scope uses store stock history, with new
   active variants additionally visible to administrators. Notices persist until
   manual valid selection. Reviewed applies only to cost-change notices.
10. Transfer requests reserve; confirmed dispatch deducts actual sent lots into
    transit. One dispatch per transfer; requested-but-unsent stock is released.
    Confirm actual lots with earliest-expiration suggestions; preserve lineage,
    dates and historical cost. This is not universal sales FIFO/FEFO approval.
11. Receive partial arrivals, including goods expiring in transit as non-sellable.
    Missing pieces stay pending until arrival or explained loss with adjustment
    permission and access. Complete automatically once all sent pieces reconcile.
12. Origin staff may prepare/dispatch without destination assignment; destination
    staff receive. Preserve action grants/admin exception. Pre-dispatch cancellation
    requires reason/releases reservations. No post-dispatch automatic restoration;
    terminal transfers cannot be rewritten, reopened or physically deleted.

External decisions 0023–0029 retain these reasons and rejected alternatives.
Earlier ADRs are not rewritten: these refinements preserve their identity,
purchase-reception, catalog and manual-reference contracts.

## Approved outcomes and static gaps

Initial classifications/priorities/preparation were approved separately from
baseline content and publication. Every outcome stays Backlog with
`execution:on-hold`. Dependencies express coordination, not an automatic execution
sequence. Regression belongs to each outcome; there is no final testing catch-all.

### G-INV-01 — Scoped stock/lot access and movement authority

- Backlog ID: **INV-01**.
- Classification: **Authorization correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Evidence: `BatchController.php:27–66` and `BatchService.php:23–52` do not restrict
  list/detail by actor assignment. `InventoryController.php:39–85` scopes detail
  but not its general list path. `Api/BatchesController.php:15–38` accepts arbitrary
  store inputs under movement permission. Adjustment listing/policy uses author
  ownership (`StockAdjustmentService.php:25–40`, `StockAdjustmentPolicy.php:14–17`).
  Transfer list scopes either endpoint, but detail/transitions do not enforce
  corresponding endpoint responsibilities.
- Acceptance: consistent assigned-store list/filter/detail/API/selector and
  mutation access; colleague adjustment history; admin without assignment; no
  global fallback for no assignments; source dispatch/destination receipt; extra
  adjustment permission for transit loss; no unrelated counterparty lot exposure.
- Dependencies: Users/Stores discovery, CAT-05/#6 for catalog/cost boundary and
  REC-03/#24 for shared scope interfaces without duplicating receipt correction.
  Investigate compatibility and historical-cost entry authorization.
- Regression: zero/one/multiple/revoked assignments, each action grant isolated,
  direct foreign IDs/URLs, inactive destinations, admin and source/destination
  asymmetry, colleagues' versus outside-scope records.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-INV-02 — Auditable lot metadata and depletion-only closure

- Backlog ID: **INV-02**.
- Classification: **Correction plus deliberate lifecycle change**.
- Priority: **P1**; Preparation: **Ready for proposal**.
- Evidence: `BatchService.php:55–103` closes with remaining quantity and edits
  active metadata without a required explanation. `UpdateBatchRequest.php:24–27`
  lacks a reason; close request/UI permit optional notes. Closed-lot edit rejection
  is already present and must be preserved.
- Acceptance: explained active identifier/date correction after sales without
  rewriting receipt/movements; closed metadata fully immutable; no reopening or
  manual closure to exclude remnant; documented depletion to zero closes the lot.
- Dependencies: INV-01/INV-03 and transfer movement contracts. Existing closed
  lots with remnant require separately authorized compatibility review, not an
  automatic cleanup. Readiness does not establish dependencies delivered.
- Regression: no reason, post-sale correction, closed correction/reopening,
  remnant closure, depletion, receipt preservation and audit retention.
- Skills: `laravel-best-practices`, `pest-testing`, `vue-best-practices`,
  `inertia-vue-development`; mandatory UI/styling skills.

### G-INV-03 — Reasoned adjustments, independent found lots and compensations

- Backlog ID: **INV-03**.
- Classification: **New functionality plus integrity correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Evidence: `StockAdjustmentService.php:46–118,155–203` creates new lots only for
  initial stock and otherwise alters an existing active lot; no compensating-link
  storage is declared. `CreateAdjustmentRequest.php` leaves notes optional and
  restricts lot/date/cost fields to initial stock. `AdjustmentReason.php` lacks
  found items. Opening/finalization already exists; preserve it rather than
  creating an issue solely for already aligned baseline behavior.
- Acceptance: category plus written reason; linked compensation without edits or
  deletion; independent found lots after finalization/closure admitting past/today
  dates under sale guards; actual active-lot versus distinct-lot positive entry;
  optional cost unknown versus zero; no negative stock, purchase over-receipt or
  settlement rewrite; stock movements allowed for retired variants.
- Dependencies: INV-01/INV-02, CAT-10/#11 dates/policies, CAT-05/#6 cost boundary,
  REC-01/#22 and PO-05/#21 as interfaces. Investigate cost/lineage representation
  and compensations affecting depleted lots; no fabricated accounting/backfill.
- Regression: negative limits; mandatory reason; correction -5/+2; found stock
  after closure/finalization; dates missing/past/today; zero/unknown cost; initial
  entries until irreversible finalization with sales/purchases during loading;
  retired variants and purchase independence.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-INV-04 — Distinct registered, expired, reserved and freely available positions

- Backlog ID: **INV-04**.
- Classification: **Inventory visibility improvement**.
- Priority: **P2**; Preparation: **Needs investigation**.
- Evidence: `ProductVariant.php:189–194`, `StockService.php:89–110,128–132` and
  `StockOverviewCollection.php` aggregate active remnants into one stock number
  without expired/reserved/transit separation. Transfer reservations/transit
  representations do not exist in the inspected models.
- Acceptance: distinguish registered/date-eligible/expired/reserved/free positions
  by variant/store and scoped aggregation; do not present expired/transit stock as
  sellable. Preserve commercial eligibility distinctions and history.
- Dependencies: TRF-01 for reservations/transit, INV-01 scope and CAT-10/#11 for
  alert evaluation. CAT-10 owns alert rules/calculation; do not duplicate them.
- Regression: twelve valid/eight expired, twenty valid/fifteen reserved/five free,
  aggregate/filter scope, reservation release, day rollover and retired variants.
- Skills: `laravel-best-practices`, `pest-testing`, `vue-best-practices`,
  `inertia-vue-development`, `impeccable`, `ui-ux-pro-max`,
  `tailwindcss-development`.

### G-TRF-01 — Reserve and dispatch actual source lots into transit

- Backlog ID: **TRF-01**.
- Classification: **Deliberate business change**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Evidence: `StockTransferService.php:62–125` does not reserve or deduct at dispatch;
  `:137–165` selects/deducts lots on final completion using received quantity.
  `FifoStockDeductionService.php:104–108` orders transfer source lots by creation.
  Create/advance forms contain variant totals, not confirmed physical source lots.
- Acceptance: reservation from request, actual lot confirmation with expiration
  suggestions, one dispatch, sent quantities removed into transit, release of
  unsent balance, no sale/competing promise of reserved pieces, explained real loss
  despite reservation followed by preparation correction, no negative stock.
- Dependencies: INV-01–INV-04, TRF-02 and INV-05. Complete Sales/POS availability
  discovery before final shared-reservation design. No universal FIFO/FEFO policy
  is inferred from current helper names.
- Regression: competing reservations and sales, partial dispatch release, cancellation
  release, actual-lot identity/cost/date lineage, pre-dispatch physical discrepancy,
  one shipment and no phantom source stock during transit.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-TRF-02 — Reconcile partial arrivals and reasoned transit losses

- Backlog ID: **TRF-02**.
- Classification: **New functionality plus lifecycle change**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Evidence: `StockTransferService.php:128–209` moves both stores at completion and
  permits cancellation before completion; there are no cumulative partial-arrival
  or reconciled transit-loss records in inspected models/migrations.
  `UpdateTransferStatusRequest.php` and show/advance UI require a separate completed
  transition. `CancelTransferRequest.php:23–24` makes reason optional.
- Acceptance: actual partial entries with preserved lot lineage/cost; pending
  outstanding pieces; arrival of in-transit expired goods as non-sellable; explained
  loss under adjustment permission and transfer scope; exact automatic closure;
  explained pre-dispatch cancellation, no post-dispatch automatic restoration,
  immutable non-deletable/non-reopenable terminal history.
- Dependencies: TRF-01, INV-01/INV-03/INV-05. Return-after-dispatch mechanics and
  store deactivation in flight need further discovery, not silent reversal design.
- Regression: ten sent/eight received/two pending, later arrival or reasoned loss,
  expiration in transit, endpoint grants, closure exactly once, cancellation
  reasons and terminal protection.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-INV-05 — Assess cross-movement concurrency and retry safety

- Backlog ID: **INV-05**.
- Classification: **Bounded technical research, not a demonstrated defect**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Favorable evidence: transaction wrappers and locked batches already exist in
  movement services. Limits: new reservations/transit do not exist, some transfer
  state checks precede the transaction, and no concurrent runs were executed.
- Research acceptance: map operations, invariant authority and lock order across
  sales, adjustments, reservation/dispatch, partial arrival and loss; determine
  justified retry/idempotency requirements without assuming every path is broken.
  Produce bounded recommendations and focused regression evidence only under
  separate test authorization. This is not the generic testing work for the other
  outcomes.
- Dependencies: INV-03, TRF-01/TRF-02 and Sales/POS discovery. REC-04/#25 retains
  purchase-reception concurrency; coordinate only the stock-creation boundary.
- Regression/research scenarios: competing use of one remnant, reservation
  protection, physical loss versus dispatch, repeated partial arrival/loss requests,
  compensation races and no duplicate stock or closure.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`.

## Existing outcomes refined without duplication

### CAT-10/#11 — Stock and expiration policies

- Keep priority **P2**; approved preparation changes from **Needs discovery** to
  **Needs investigation**. Status remains Backlog/on hold.
- Add free-of-transfer-reservation minimum evaluation, active-only minimum/stockout
  alerts, and coordination with INV-04's position presentation.
- Add global editable thirty-day anticipation and zero meaning no advance warnings
  while today/expired remnant notices persist; retired variants retain expiry notices.
- Preserve required-date transitions and the different purchase/opening/found/transit
  boundaries. Do not duplicate receipt-specific validation in REC-02/#23.
- Evidence: `StockAlertService.php` differs by aggregation path; global/store stock
  includes expired pieces in some paths. `Setting.php`/`SettingsSeeder.php` store and
  default `expiry_alert_days`, but `Settings/Index.vue` general schema and
  `UpdateGeneralSettingsRequest.php` do not expose/accept it. Batch expiry scope
  includes past dates; zero handling in alert paths differs.
- Regressions add twenty eligible/fifteen reserved, state-specific notices,
  scope/history/equality, settings authorization, zero window and date rollover.
- Dependencies: TRF-01, INV-01/INV-04, CAT-04/#5 and compatibility investigation.

### SUP-03/#15 — Freshness and missing-reference alerts

- Keep priority **P1**; approved preparation changes from **Needs discovery** to
  **Needs investigation**. Status remains Backlog/on hold.
- Add start-of-date-plus-sixty business-timezone boundary, active-variant alert
  scope using stock history/admin new variants, grouping by variant and persistent
  manual resolution. Reviewed only applies to cost-change notices.
- Preserve offer-specific confirmation, clearing both selected reference and usable
  cost, no substitute or price changes, manual selection after renewed freshness.
- Evidence: `Catalog.php`/declared catalog schema lack a dedicated confirmation
  date; `ReplacementCostService.php:105–117` separates reviewed changes and manual
  freshness but supplies no sixty-day process. `PriceReviewService.php:112–145`
  and the price-review frontend provide existing grouping/review behavior to retain
  where compatible rather than replace indiscriminately.
- Regressions add midnight/timezone boundary, same-price versus note-only change,
  depleted/never-stocked scoped readers/admin, active-only missing references,
  reviewed-versus-resolved and renewal without automatic selection.
- Dependencies: CAT-06/#7, SUP-02/#14, INV-01 and separately authorized legacy
  compatibility. Confirmation authorization/presentation and offers lacking dates
  still require investigation; do not infer backfill dates.

CAT-05/#6 and CAT-06/#7 retain their fields and ownership. CAT-02/#3, CAT-03/#4,
CAT-04/#5, CAT-11/#12, PO and REC outcomes remain coordination references unless
separately approved for refinement. No generic cost-visibility or reference issue
is recreated here.

## Existing tests and remaining decisions

- Batch tests cover date status, filters and old manual-close behavior, not required
  correction explanations or full assignment scope. One availability test names
  creation-order behavior without establishing a universal allocation policy.
- Adjustment tests cover nonnegative remnants, explicit lot selection, opening
  entries/finalization and old own-author history. Tests expect expired active lots
  to remain available for adjustment selection. None was run.
- Stock overview tests expect a single active-batch total; stock alerts tests
  include threshold equality, null minimum, scope and old zero-disables-all behavior.
- Transfer tests expect completion-time movement of received quantity: twenty at
  source, ten sent/eight received leaves twelve at source. That conflicts with the
  newly approved dispatched/transit accounting, but is not an executed incident.
- Cost tests cover discount-based receipt snapshots, transfer lineage and
  unknown/zero opening cost; their profitability-only visibility assumption differs
  from CAT-05. Historical snapshots and unknown-versus-zero behavior must survive.

Explicit deferrals:

1. Full Sales/POS reservation, fulfillment and allocation strategy; do not infer
   universal FIFO or FEFO from code. Cross-movement authority is INV-05 research.
2. Return-after-dispatch procedures remain deferred. Subsequent
   [Stores discovery](../stores/discovery.md) resolves normal retirement in
   flight: both endpoints must remain eligible until transfers are reconciled
   or validly cancelled. Legacy/inconsistent retired endpoints still require
   investigation; do not invent a stock restoration.
3. Detailed compensation representation for exhausted history and historical-cost
   entry/correction authorization; no blanket catalog/movement/report grant.
4. Exact internal/displayed cost precision, cent allocation and profitability
   calculations. PO-05 owns original purchase settlement arithmetic.
5. Legacy closed lots with remnant, missing dates/costs and offers without price
   confirmation dates; deployed constraints, backfills and cleanup remain unauthorized.
6. Freshness scheduling/read-time safeguards and retry semantics, exhaustive
   security/API/performance/UI coverage, complete auxiliary catalog/store locations.

Historical documents are not approved requirements. No automatic workflow-state
synchronization, issue closure or OpenSpec archive was established.

Subsequent owner-approved [Sales/POS discovery](../sales-pos/discovery.md) chooses
no sale reservation at save, validation, advance or preview, while preserving
transfer reservations. Sales require one complete handover using mandatory
nearest-expiration-priority proposed lots; a stale list is regenerated/reviewed,
not silently substituted. INV-05/#32 retains delivery-time competition and
retirement concurrency research with unchanged fields. This Sales allocation
choice does not replace transfer-lot confirmation or approve post-sale returns.
Delivered-sale debt alone does not block store retirement; unhanded-over sales,
including quotations, do. STO-02 owns that lifecycle refinement. No duplicate
inventory or generic testing outcome is created.

## Publication tracking

Subsequent owner-approved [Users/Roles discovery](../users-roles/discovery.md)
confirms global cumulative roles, delegated administration, protected active
administrator authority and next-request access changes. INV-01/#26 retains stock,
lot, adjustment and transfer-endpoint scope enforcement without field/body changes.
Global Users/Roles administration is not an ordinary-user global inventory grant.
Complete Stores discovery remains separate.

Subsequent owner-approved [Stores discovery](../stores/discovery.md) requires
zero registered pieces of every kind, no pending receptions, no unresolved
transfers and no open shifts before either inactivation or archive. STO-02 owns
those retirement guards and state-preserving restoration. INV-01/#26 retains
active-store movement enforcement: reactivate the store first, not commercially
retired variants. TRF-02/#31 refines its deferred store-lifecycle boundary to
block either endpoint's retirement until reconciliation or valid cancellation,
without automatic post-dispatch stock restoration. INV-05/#32 includes the
retirement/movement concurrency boundary in its existing research, not a new
generic testing outcome. Post-dispatch returns remain deferred; assignments,
history and definitive opening finalization are preserved.

GitHub Issues owns bounded outcomes and acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live status, priority and preparation. Repository issues are public.
The tables/checks below are publication snapshots, not a duplicate live backlog.

Pre-publication readback found twenty-four existing open issues, all Project items
Backlog/on hold, no independent inventory/transfer outcome duplicates, CAT-10 P2 /
Needs discovery and SUP-03 P1 / Needs discovery. No labels, project fields or
automation need creation. CAT-05 and CAT-06 are reused without field changes.

No scoped OpenSpec change, design/tasks, duplicate Kanban/Todo backlog,
implementation, commit, push, issue closure or archive is created by publication.

### Publication results

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| INV-01 — Scoped stock/lot access and movement authority | [#26](https://github.com/crcesar15/sales-management/issues/26) | P1 | Needs investigation |
| INV-02 — Auditable lot metadata and depletion-only closure | [#27](https://github.com/crcesar15/sales-management/issues/27) | P1 | Ready for proposal |
| INV-03 — Reasoned adjustments, independent found lots and compensations | [#28](https://github.com/crcesar15/sales-management/issues/28) | P1 | Needs investigation |
| INV-04 — Distinct registered, expired, reserved and freely available positions | [#29](https://github.com/crcesar15/sales-management/issues/29) | P2 | Needs investigation |
| TRF-01 — Reserve and dispatch actual source lots into transit | [#30](https://github.com/crcesar15/sales-management/issues/30) | P1 | Needs investigation |
| TRF-02 — Reconcile partial arrivals and reasoned transit losses | [#31](https://github.com/crcesar15/sales-management/issues/31) | P1 | Needs investigation |
| INV-05 — Assess cross-movement concurrency and retry safety | [#32](https://github.com/crcesar15/sales-management/issues/32) | P1 | Needs investigation |
| CAT-10 — Existing stock/expiration outcome refined | [#11](https://github.com/crcesar15/sales-management/issues/11) | P2 unchanged | Needs investigation |
| SUP-03 — Existing freshness/alert outcome refined | [#15](https://github.com/crcesar15/sales-management/issues/15) | P1 unchanged | Needs investigation |

The seven new issues comprise six P1 and one P2, with one Ready for proposal
and six Needs investigation. Every new issue was added to the existing Project
as Backlog with `execution:on-hold`. No labels, Project fields, other Project or
automation were created.

CAT-10 and SUP-03 each received one Inventory refinement and the approved
Preparation change from Needs discovery to Needs investigation. Their titles,
labels, priority and status were preserved. All other existing issue bodies and
fields were preserved; CAT-05 and CAT-06 received no edits.

Readback compared all twenty-four prior issue titles/states/labels and Project
item IDs/labels/priorities/status. Only the two approved preparation fields and
two approved body additions changed. New issue bodies and labels, all seven
priorities/preparation/status values and the private Project's thirty-one-item
count were checked against the publication inputs.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` found the existing local root and no
  active changes; no change was scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  five specifications, zero failures. Long-requirement messages are informational.
- `npx --no-install openspec list --specs --json` recognized inventory-lots with
  26 requirements, alongside catalog 30, supplier 18, purchase 25 and reception 16.
- `git diff --check` passed; new Markdown/external ADR whitespace,
  requirement/scenario structure and local discovery links were checked separately.
- GitHub readback verified #26–#32 open with expected bodies/labels; #11/#15 each
  contain exactly one Inventory refinement. The existing Project remains private,
  with all thirty-one outcomes Backlog/on hold and the approved fields.
- These checks verify document/backlog publication, not application conformance.
  No application test, browser transaction, operational database query, migration,
  stock mutation, commit, push, issue closure or archive was performed.

Repository publication contains the two new baseline files, bounded follow-up
references in four earlier discovery records, `docs/ai-setup.md` and the
descriptive capability list in `openspec/config.yaml` (no workflow-rule change).
External ADRs 0023–0029 are not repository commit content. Repository changes
remain uncommitted and unpushed.

## Settings discovery refinement — 2026-11-28

Owner-approved `../settings/spec.md` and its discovery record place global
expiration anticipation in Inventory alerts under one settings-management
permission. Initially thirty days, it accepts whole days from zero without a
business-defined maximum. Zero still preserves today/past remnant notices and
never posts loss or closes lots. The fixed sixty-day offer clock is unchanged.

CAT-10/#11 retains field/behavior ownership with a bounded append-only refinement,
P2 / Needs investigation / Backlog / execution:on-hold and unchanged title,
labels and fields. CFG-01 supplies grouping, CFG-02 consistent writes/reads and
CFG-05 common-timezone transition research; SUP-03/#15 keeps offer-clock ownership.
Regress nonnegative integers, larger windows, invalid fractional/negative input,
zero/today/past boundaries and current settings authority. Technical numeric/date
limits require investigation without inventing a business cap. No operational
inspection, alert tests or mutations were executed.

## Dashboard/Reports discovery interface — 2026-11-28

Owner-approved [Dashboard/Reports](../dashboard-reports/spec.md) and its
[discovery record](../dashboard-reports/discovery.md) retain current inventory
alerts independently of the reporting period, not reconstructed historical stock.
Historical gross profit consumes actual delivered lot costs, with unknown versus
zero and incomplete total coverage retained. RPT-02 uses historical saved
conversions in distinct variant value/volume rankings.

CAT-10/#11 receives only an append-only Dashboard-consumer refinement: reuse
free/reservation-aware scoped alert rules, active-only replenishment conditions
and persistent retired-remnant expiration notices, including today/past at zero.
Evidence: `DashboardService.php:206–231` and `StockAlertService.php:22–37,89–109`;
the zero path excludes today and reservations are not subtracted. Do not create
a second alert engine or duplicate INV-04/TRF-01 scope. Keep P2 /
Needs investigation / Backlog / execution:on-hold, title, labels and all Project
fields unchanged. Regress reservations, zero/today/past, state/scope and current
versus period labels. CFG-04 owns exact report/cost precision investigation.
No application tests, operational access, implementation, commit or push.
Audit and cross-module review remain pending; previous deferrals survive.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Inventory/Lot/Transfer agreements
and Audit interfaces without altering prior specifications or execution status:

- **Confirmed Inventory/Transfer scope and boundaries:** Scoped stock/lot access
  and active-store movement authority (`INV-01/#26`); auditable lot metadata and
  depletion-only closure (`INV-02/#27`); reasoned adjustments, independent found
  lots, and linked compensations (`INV-03/#28`); distinct registered, expired,
  reserved, and free stock positions (`INV-04/#29`); source-lot reservation and
  dispatch into transit (`TRF-01/#30`); partial arrival and reasoned
  transit-loss reconciliation blocking endpoint store retirement (`TRF-02/#31`,
  `STO-02/#39`); and cross-movement concurrency research (`INV-05/#32`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** `AUD-04/#68` owns audit
  coverage of `StockTransferItem` mutations and future `Batch` `unit_cost`
  recording (`Batch.php:142`) under `activity_log.view`, distinct from
  `CAT-05/#6` operational stock-cost visibility and Dashboard profitability
  authority. `AUD-03/#67` retains event-time identities and independent
  permission rechecks on audit subject links.

All Inventory and Transfer outcomes remain `Backlog` with `execution:on-hold`;
this review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
