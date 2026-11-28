# Purchase Receptions Discovery Record

## Approval, publication, and authority

- Date: 2026-11-21.
- Session: `ses_dff71ba00ffeYHXsDlZv0V4jd7`.
- The owner approved the consolidated English baseline, then the four bounded
  outcomes and their initial priority/preparation classification, and subsequently
  explicitly requested publication.
- [spec.md](spec.md) records approved intent, not verified implementation.
- Interview language: Spanish. Published documents, decisions, and public issues
  are English and do not reproduce private transcripts.
- Publication authorizes this documentation, short external decisions, and the
  deduplicated backlog, not application changes, real-data access, cleanup,
  migrations, mutating tests, commits, pushes, issue closure, or OpenSpec archive.
- Implementation remains on hold until whole-system discovery, cross-module plan
  review, and later separate explicit execution authorization.

## Evidence vocabulary and verification limits

- **Confirmed requirement:** owner-approved intent in `spec.md`.
- **Observed implementation:** supported by repository reading, not automatic
  business approval or a reproduced runtime incident.
- **Executed verification:** a reported command/result. No reception business
  behavior was verified by execution.
- **Open question:** unresolved technical or cross-module detail, not permission
  to invent a business rule.
- **Gap:** a static difference from approved intent or a missing approved feature.
- **Research:** an unresolved guarantee requiring evidence, not an assumed defect.

No application tests, browser transactions, operational database queries,
migrations, or stock changes were performed. Migrations describe declared schema,
not actual deployed constraints. Later application checks require explicit
authorization and an isolated environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5, and Tailwind 3.4.19.
The checkout was clean on `chore/opencode-setup` at `f3f035a`, five commits ahead
of upstream. This publication does not commit or push those commits or new files.

## Static coverage

| Area | Evidence read | Limits |
| --- | --- | --- |
| Routes and entry points | `routes/web.php:287–295`; reception search in `routes/`; `app/Http/Controllers/ReceptionOrderController.php` | Web list/create/show/edit/store/update/complete/cancel traced; no reception API routes or API counterpart located |
| Validation and permissions | Four `app/Http/Requests/ReceptionOrders/*ReceptionOrderRequest.php`; `PermissionsEnum.php:84–87`; reception seeder entries | Action grants, distinct purchase-line inputs, parent binding, quantity/date checks read; no executed authorization requests |
| Reservations and mutations | `app/Services/ReceptionOrderService.php` | Create/update/complete/cancel, row locks, claimed balances, normalization and stock creation traced; no concurrent execution |
| Reception and purchase history | `ReceptionOrder.php`; `ReceptionOrderProduct.php`; `ReceptionOrderBatchAllocation.php`; `PurchaseOrder.php`; `PurchaseOrderProduct.php`; `PurchaseOrderService.php:99–152,249–299` | Saved relationships, completed progress, line replacement and auto-close read; actual legacy records unexamined |
| Declared schema | `2026_01_18_212000_create_reception_orders_table.php`; `2026_01_18_212001_create_reception_order_product.php`; `2026_01_18_221900_create_batches_table.php`; nullable reception migration located | Unique reception/purchase-line and batch/allocation links and cascading references read; not deployed-schema verification |
| Store and inventory boundary | `Store.php`; `User.php:73–78`; `ReportingScopeService.php`; `Batch.php`; `InventoryCostService.php` | Store assignment/admin precedent, date eligibility and receipt cost traced; full inventory movement/store/user lifecycles deferred |
| Resources and frontend | Reception resource/collection and TypeScript types; create/edit/show/list scripts; create/edit/show templates; line-allocation component; complete/cancel dialogs | Submission, selection, lot display and grant gating read; not a browser, visual, accessibility or exhaustive template audit |
| Regression evidence | `tests/Feature/ReceptionOrderTest.php`; `tests/Feature/PurchaseOrders/PurchaseOrderDiscountTest.php`; other batch/transfer references located | Two direct reception tests and purchase-discount assertions read, never executed |
| Historical documents | `docs/phase-4-purchasing/05-reception-orders/{overview,backend,api}.md`; reception references in `docs/PRD.md` | Evidence only: old states, optional dates, catalog conversions and API descriptions do not define approved behavior |
| Approved interfaces | Full `spec.md` and `discovery.md` for product-catalog, supplier-offers, purchase-orders; external decisions 0001, 0004–0018 | Existing approved intent reused rather than inferred from code |

Bare model/service names above refer to their corresponding `app/` directories;
Vue paths are under `resources/js/Pages/ReceptionOrders/`. Migration names are
under `database/migrations/`. Coverage is bounded, not exhaustive security,
performance, stored-data, or API-consumer verification.

## Confirmed decisions and reconciliation

1. Receive actual whole base pieces, including incomplete purchase packages.
   A reception may include only selected products of the purchase.
2. Pending receptions reserve quantities across stores without increasing stock.
   Edits recalculate reservations; cancellation releases them.
3. No over-receipt against a purchase. Excess physical goods belong to stock
   adjustment discovery, not a receiving tolerance or automatic adjustment.
4. Pending records may be edited, including products, quantities, lots, dates,
   notes and destination, but not purchase binding.
5. Completed records are immutable. Later mistakes require separate inventory
   movements; cancelled records are terminal and retained without physical deletion.
6. Pending cancellation has an optional reason, not the mandatory reason required
   by purchase-order cancellation. Neither cancellation nor later delivery reopens
   an old reception.
7. Require every applicable lot's date but no manufacturer lot number. Preserve
   separate inventory records per delivery even with identical lot/date labels.
8. Reject supplied expiration dates on or before today, including optional dates.
   Recheck dates and required-date policy on completion; backdating does not bypass
   the check. This is deliberately stricter than the catalog's sale-on-expiry-day
   boundary, which is unchanged.
9. Permit past/current reception dates, reject future dates, and default omitted
   creation dates to today. Keep effective dates separate from audit timestamps.
10. Require active, non-deleted destinations. Block completion if the store became
    inactive until an authorized editor changes destination.
11. Ordinary-user consultation and operations, including history, are limited to
    assigned stores. Changing destination requires access to old and new stores.
    The superadministrator may consult all and operate in active stores without
    assignment. Assignment and eligibility must be checked on subsequent actions.
12. Preserve separate view/create/edit/manage grants. Completing the final reception
    may auto-close the purchase without approval/catalog-edit grants.
13. Preserve original agreements, conversions, proportional net receipt costs,
    retirement completion, and immutable provenance from the existing baselines.
    Never publish catalog/reference/selling prices or record payment on receipt.

External Worktree Decisions 0019–0022 retain reasons and rejected alternatives.
They do not supersede historical conversion protection, whole-unit purchase
ordering, manual catalog references, or the approved sales expiration boundary.

## Gap register and approved initial outcomes

Initial priority/preparation were owner-approved and remain globally revisitable.
Preparation is not execution authorization. Every result carries its own
regression expectations; there is no generic final testing outcome.

### G-REC-01 — Support piece-level partial and selective receipts

- Outcome: **REC-01**.
- Classification: business improvement plus pending-edit correction.
- Priority: **P2**; preparation: **Needs investigation**.
- Evidence: `ReceptionOrderService.php:183–213` and store/update requests reject
  allocations not totaling whole purchase packages. The allocation component
  removes lots but not entire product lines. `Edit/Index.vue:59–80` expects
  `batch_allocations`; `ReceptionOrderController.php:147–153` does not explicitly
  load them for editing. This is a static serialization/loading incompatibility
  to investigate, not an executed failure.
- Acceptance: receive 29 of 120 pieces and leave 91; select only delivered lines;
  add/remove purchase lines in pending edits; preserve allocations on edit/save;
  reject empty/zero allocations and over-receipt; keep reservations coherent
  across stores and after edit/cancel; preserve original purchase units, quantities
  and proportional costs without losing pieces through fractional-package storage.
- Dependencies: CAT-03/#4 conversion protection; PO-01/#17 original terms;
  PO-05/#21 proportional final settlement. Base-piece authority, package display
  precision, storage and allocation arithmetic require investigation before tasks.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; `impeccable`,
  `ui-ux-pro-max`, and `tailwindcss-development` for affected UI/styling.
- Regression: incomplete packages, selected products, add/remove/edit round trips,
  no-op editing of existing allocations, cross-store reservations, zero/negative/
  excessive quantities, repeated partial receipt and exact final closure.

### G-REC-02 — Enforce receiving expiration and effective-date rules

- Outcome: **REC-02**.
- Classification: validation correction plus deliberate receipt-date policy.
- Priority: **P1**; preparation: **Ready for proposal**, not permission to create
  a proposal or execute implementation.
- Evidence: store/update requests accept date values without current-date
  boundaries and require dates only under variant policy. The completion request
  has no data rules; `ReceptionOrderService.php:100–150` does not recheck lot
  expiration or the current required-date policy.
- Acceptance: every supplied expiration date must be strictly after current
  business date, including optional dates; today/expired goods are blocked;
  validate again on completion; past reception dates never bypass eligibility;
  past/current effective dates are allowed and future dates rejected; omitted
  creation date defaults to today; manufacturer lot number remains optional.
  A rejected receipt produces no partial stock entry.
- Dependencies: CAT-10/#11 owns global expiration-policy transitions and Inventory
  rules. Do not duplicate that work or change existing stock's expiration-day sale
  rule. Specify application of the existing timezone in proposal design.
- Skills: `laravel-best-practices`, `pest-testing`, `vue-best-practices`,
  `inertia-vue-development`; mandatory UI/styling skills when applicable.
- Regression: yesterday/today/tomorrow expiration, optional supplied dates,
  missing required dates, changed policy while pending, day rollover before
  completion, backdated receipt, future effective date, and atomic rejection.

### G-REC-03 — Enforce assigned-store access and active destinations

- Outcome: **REC-03**.
- Classification: authorization and eligibility correction.
- Priority: **P1**; preparation: **Needs investigation**.
- Evidence: service listing has no actor/store-assignment restriction; controller
  detail/edit loads bound receptions without assignment checks and offers all
  active stores. Requests check store existence rather than assignment/active
  state. Completion does not revalidate store eligibility. `ReportingScopeService`
  supplies a history/admin precedent, not automatic authorization to reuse its
  semantics without review.
- Acceptance: enforce action grants and store scope in list/filter/detail and all
  mutations, including direct URLs/payloads. Ordinary users with no assignments
  gain no global fallback. Destination changes require access to both stores;
  revoked assignment affects subsequent actions. Require active non-deleted
  destinations and block completion after deactivation until corrected.
  Preserve scoped history and global superadministrator consultation/operations.
  Do not require approval/catalog editing merely to receive or auto-close.
- Dependencies: Users/Stores discovery for shared compatibility. Review exposure
  from global purchase selectors/serialization without inventing a new commercial
  scope or silently broadening reception access.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.
- Regression: ordinary/admin roles, zero/one/multiple assignments, each action
  grant in isolation, direct requests, foreign-store IDs and filters, changed
  assignments, inactive/deleted destinations and historical consultation.

### G-REC-04 — Assess concurrent receipt execution and retry safety

- Outcome: **REC-04**.
- Classification: bounded technical research, not a demonstrated concurrency bug.
- Priority: **P1**; preparation: **Needs investigation**.
- Favorable evidence: service transactions and purchase/reception row locks,
  state checks, distinct web input rules, unique reception/purchase-line
  declarations and unique batch/allocation declarations.
- Research acceptance: trace lock ordering and coverage; establish behavior for
  duplicate completion, competing reservations, edit/cancel/complete races and
  purchase close/correction competition; determine whether extra idempotency is
  necessary. Produce evidence, bounded correction/design recommendations only
  where justified, and regression scenarios. Do not duplicate REC-01–03 tasks.
- Dependencies: PO-02/#18 corrections and PO-03/#19 lifecycle contracts.
  Coordinate purchase/reception guarantees without duplicating outcomes or
  assuming automatic blocking relationships.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`.
- Verification: any later executable concurrency/retry checks need separate
  authorization and an isolated environment. Existing row locks/constraints are
  evidence to evaluate, not proof of correctness or failure.

## Shared findings without duplicate outcomes

- **Cancelled receipt preservation — PO-02/#18:** current purchase editing
  deletes/recreates lines (`PurchaseOrderService.php:113–131`). The reception
  migration declares cascading deletion from purchase lines to receipt lines and
  allocations. The approved future correction path must preserve cancelled
  reception history. Current edits only permit drafts; this is a future
  integration risk, not a reproduced reachable deletion in a normally approved
  reception workflow. Reuse PO-02 rather than create a second history outcome.
- **Identity and units:** CAT-02/#3, CAT-03/#4 and SUP-02/#14 retain saved-operation
  identity, protected conversions and offer references. Current reception
  normalization reads current units; do not treat that as permission to
  reinterpret history or silently fall back to a new presentation.
- **Costs and final settlement:** PO-05/#21 owns early-close settlement and exact
  monetary allocation questions. REC-01 coordinates actual base-piece quantities.
  `InventoryCostService.php:17–32` already derives receipt costs from original
  net purchase lines, general discount allocation and receiving conversion.
- **Catalog:** CAT-06/#7 retains publication/reference ownership; no receiving
  publication or selection is introduced.
- **Adjustments:** overdelivery and errors found after immutable completion are
  Inventory discovery inputs, not approval of adjustment grants or algorithms.

## Existing regression and remaining coverage

`ReceptionOrderTest.php` has two tests: purchase-unit display/binding, and mixed
lots plus an over-receipt rejection and full-receipt auto-close. They are not
exhaustive receiving workflow, assignment, expiration or permission coverage.
`PurchaseOrderDiscountTest.php` checks proportional net costs over repeated
receipts and free discounted goods; whole-package fixtures do not establish
piece-level precision. Neither file was executed.

Historical reception docs describe older statuses, optional expiration and
catalog-derived conversion, and list endpoints absent from current API routes.
They do not authorize creating a new reception API.

Open/deferred matters include exact arithmetic/cent allocation, business-date
timezone application, concurrency/idempotency design, historical-reference and
serialization compatibility, real deployed constraints and legacy records,
full Users/Stores scope, adjustment/return movements, and exhaustive UI/security/
performance/API-consumer review. Do not infer legacy data or clean it.

## Publication tracking

Subsequent owner-approved [Users/Roles discovery](../users-roles/discovery.md)
confirms global administration separately from operational assignments, immediate
account blocking and next-request assignment/authority changes. REC-03/#24 retains
its reception-specific scope, eligibility and action-grant enforcement unchanged;
AUTH-01 coordinates shared access lifecycle without duplicating that outcome.
Complete Stores discovery remains separate.

Subsequent owner-approved [Stores discovery](../stores/discovery.md) requires
every pending reception to be completed, cancelled or redirected by an authorized
actor before either store inactivation or archiving. STO-02 owns the retirement
guard; REC-03/#24 retains reception scope and defensive active/non-deleted
destination checks, including completion revalidation. The earlier inactive-
destination scenario remains a defensive rule for legacy or otherwise inconsistent
state, not permission to retire a store with pending receptions. This bounded
refinement does not duplicate reception authorization or authorize implementation.

Subsequent owner-approved [Inventory discovery](../inventory-lots/discovery.md)
defines explained independent adjustments for excess goods and completed-receipt
errors, found-item new lots instead of reopening closed lots, and scoped movement
authority. Found/opening stock may record past/today expiration; transfers may
record goods expiring in transit. Neither exception relaxes strict supplier
receiving eligibility or rewrites completed receipts or purchase settlement.
INV-05 research coordinates cross-movement stock authority without duplicating
REC-04/#25 purchase-reception concurrency research.

GitHub Issues owns bounded outcomes/acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns ongoing priority, preparation and execution. The repository and
issues are public; no operational data or private transcripts are published.

Before publication, readback found the twenty existing CAT/SUP/PO items, no
reception outcome duplicates, and all items Backlog/on hold. PO-02 remains the
shared cancelled-history result. The issue map and executed publication checks
below are recorded after readback, not assumed from successful write commands.

No scoped OpenSpec change, design, `tasks.md`, duplicate Kanban/Todo backlog,
application implementation, commit, push, or archive is created by publication.

### Published backlog snapshot

| Outcome | Public issue | Gap | Initial priority | Initial preparation |
| --- | --- | --- | --- | --- |
| REC-01 — Piece-level partial and selective receipts | [#22](https://github.com/crcesar15/sales-management/issues/22) | G-REC-01 | P2 | Needs investigation |
| REC-02 — Receiving expiration and effective dates | [#23](https://github.com/crcesar15/sales-management/issues/23) | G-REC-02 | P1 | Ready for proposal |
| REC-03 — Assigned-store access and active destinations | [#24](https://github.com/crcesar15/sales-management/issues/24) | G-REC-03 | P1 | Needs investigation |
| REC-04 — Concurrent receiving and retry research | [#25](https://github.com/crcesar15/sales-management/issues/25) | G-REC-04 | P1 | Needs investigation |
| PO-02 — Purchase-correction history, existing outcome refined | [#18](https://github.com/crcesar15/sales-management/issues/18) | Shared cancelled-history finding | P2 unchanged | Ready for proposal unchanged |

All four new outcomes were added to the existing private Project as Backlog with
`execution:on-hold`: three P1 and one P2; three Needs investigation and one Ready
for proposal. No new Project, labels, fields or workflow automation were created.
PO-02's body received the cancelled-reception preservation evidence without
changing its Project fields or labels. Other existing outcomes were referenced,
not edited or duplicated. The Project now contains 24 items.

This is a publication snapshot, not a second live backlog. Issue references
express coordination rather than automatic GitHub dependency edges. New baseline
paths refer to local files; remote document availability is not claimed without
a separately authorized push.

### Executed publication checks

- `npx --no-install openspec list --json` confirmed the existing local root and
  no active changes; no change was scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  four specifications, zero failures. Long-requirement suggestions were
  informational, not validation errors.
- `npx --no-install openspec list --specs --json` recognized product-catalog
  (30 requirements), supplier-offers (18), purchase-orders (25), and
  purchase-receptions (16).
- `git diff --check` passed; new baseline files and all four external ADRs
  separately passed whitespace, requirement/scenario and local-link checks.
- GitHub issue readback verified #22–#25 open with their baseline/gap references,
  expected bodies and on-hold labels. Project readback verified Backlog and the
  approved priority/preparation for each.
- PO-02/#18 has one reception-history refinement. All twenty existing Project
  items retained their IDs, labels, priority, preparation and execution status.
  The existing Project remains private and contains 24 items.
- These checks verify documentation/backlog publication, not application
  conformity. No application tests, real-data queries, stock movements, migrations,
  commits, pushes, issue closure, or archive were performed.

Repository publication includes the two reception baseline files, bounded
cross-module discovery references, and AI/OpenSpec documentation context.
Application configuration and code are unchanged; `openspec/config.yaml` only
adds the approved capability to its descriptive context, not workflow rules.
External ADRs 0019–0022 are not repository commit content. All repository changes
remain uncommitted and unpushed.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Purchase Reception agreements and
Audit interfaces without altering prior specifications or execution status:

- **Confirmed Purchase Reception scope and boundaries:** Piece-level partial and
  selective receipts (`REC-01/#22`); strict post-today supplier receiving
  expiration and effective-date rules (`REC-02/#23`); assigned-store access and
  active destination requirements (`REC-03/#24`, coordinated with `STO-02/#39`
  and `AUTH-01/#35`); and concurrent receipt/retry research (`REC-04/#25`).
- **Audit interface (`AUD-04/#68`):** `AUD-04/#68` owns audit coverage of
  `ReceptionOrderProduct` creation, replacement, and bulk line deletion
  (`ReceptionOrderService.php:84`) plus future received-lot `unit_cost` recording
  (`Batch.php:142`) through actual reception paths, without changing reception
  permissions or workflows.

All Purchase Reception outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
