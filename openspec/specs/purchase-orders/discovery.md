# Purchase Orders Discovery Record

## Approval, publication, and authority

- Date: 2026-11-21.
- Session: `ses_dffc39072ffeykSMOb7q3pHP2B`.
- The owner approved the consolidated English baseline, then the five outcomes
  and initial priority/preparation classification, and subsequently explicitly
  authorized publication of the baseline, decisions, and deduplicated backlog.
- [spec.md](spec.md) is approved intent, not a report of delivered functionality.
- Interview language: Spanish. Specifications, decisions, and public issues are
  English and do not reproduce private interview transcripts.
- Publication does not authorize application changes, operational-data access,
  cleanup, migrations, test resets, mutating tests, commits, pushes, issue closure,
  automatic agents, or OpenSpec archive.
- Whole-system discovery, cross-module review, and later explicit execution
  authorization remain required. All improvement execution remains on hold.

## Evidence vocabulary and verification limits

- **Confirmed requirement:** owner-approved intent in `spec.md`.
- **Observed implementation:** repository-reading evidence, not automatically
  approved or reproduced as a runtime incident.
- **Executed verification:** an explicitly reported command/result. No
  application behavior was verified by execution in this discovery.
- **Open question:** unresolved detail, not permission to invent requirements.
- **Gap:** a static difference from approved intent or missing approved capability.

No application tests, browser transactions, migrations, or operational database
queries were run. Migrations are declared-schema evidence, not verification of
deployed constraints. Confirm an isolated environment before future application
tests.

Preflight reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel 2.0.24,
Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5, and Tailwind 3.4.19.
The checkout was clean on `chore/opencode-setup`, four commits ahead of upstream
at `1fc3d0e`. Publication does not commit or push those commits or these files.

## Static coverage

| Area | Evidence read | Limits |
| --- | --- | --- |
| Lifecycle and authorization | `routes/web.php:276–285`; `routes/api.php:123–129`; web/API `PurchaseOrdersController.php`; store/update/approve/close/cancel/pay requests; `PermissionsEnum.php:79–82` | Web transitions and API surface traced; no executed requests |
| Creation, correction, cancellation, closure | `PurchaseOrderService.php`; `PurchaseOrder.php`; `PurchaseOrderProduct.php`; purchase migrations | Transactions, line replacement, original amounts, receipt/payment guards read; no actual constraint assessment |
| Offers and original terms | `ValidatesPurchaseOrderItems.php`; web/API store/update requests; `VariantService.php:216–268`; edit/show scripts and purchase types | Offer/minimum matching and current-term reads reviewed; no real historical records queried |
| Discounts and preview | `PurchaseOrderTotalsService.php`; `AmountAllocationService.php`; `ValidatesPurchaseDiscounts.php`; preview request/controller; `usePurchaseOrderPreview.ts`; create/edit/line-item scripts | Calculations, validation and payload traced; exact rounding remains observed rather than approved |
| Catalog/reference boundary | `ReplacementCostService.php`; complete approved catalog/supplier specs and discovery records; replacement-pricing tests | Publication, conflict grouping, fallback and reference contract reviewed; clock/alerts remain Inventory work |
| Purchase UI behavior | create/edit/show scripts; transition/cancel/payment dialogs; line-item/product-search scripts; list script; client composable and types | Mutations, permissions, duplicates and binary payment representation; not browser, visual, accessibility or exhaustive template audit |
| Receipt interface | `ReceptionOrderService.php`; `InventoryCostService.php:17–32`; `ReceptionOrderProduct.php` | Approved-state guard, store-specific reception, quantity claims, conversion and cost interface; full receipt/batch/stock workflow deferred |
| Payments | payment request/controller/service/model/migration/resource/types/modal | Binary paid flag and single proof path read; no purchase-payment ledger located in inspected models/migrations |
| Tests | Four `tests/Feature/PurchaseOrders/*` files; `tests/Unit/PurchaseOrderTotalsTest.php`; `ReplacementPricingTest.php:78–120` | Assertions read, not executed or treated as proof |
| Historical documents | `docs/phase-4-purchasing/04-purchase-orders/overview.md`; `docs/phase-4-purchasing/po-discounts.md`; targeted purchasing-document searches | Longer status sequence and immutable-approved-order assumptions are historical, not this baseline |

Paths are repository-relative. Bare names refer to corresponding `app/` files;
Vue paths are under `resources/js/Pages/PurchaseOrders/`. Coverage is bounded,
not exhaustive security, performance, API-consumer, or historical-record review.

## Confirmed decisions and reconciliation

1. Direct approved-order correction replaces the current draft-only restriction.
   The owner rejected proposal/reapproval and a dedicated before/after feature.
   Existing audit records need not be removed.
2. Correction requires approval and catalog-edit grants, a reason, fixed supplier,
   no completed receipts, no payment ever recorded and no pending receptions.
   All-voided payment history still permanently blocks correction.
3. Deactivation is allowed despite open purchases; it blocks commercial correction
   of the referencing order, not completion under original conditions. Blocking
   deactivation until purchases finish was rejected.
4. Saved orders preserve original conditions/minima. There is no direct MOQ
   exception: change the supplier catalog rule first. One row per offer applies
   to server and browser.
5. Normal negotiated prices are positive; discounts may produce free goods.
   Line discounts precede general discounts; fixed line discounts cover the row.
6. CAT-06 is refined, not duplicated: publish pre-discount prices on approval or
   authorized approved-order correction, using the optional default-checked choice.
7. Checked publication renews validity at unchanged prices; unchecked publication
   does not. Intervening catalog edits require warning and express confirmation.
8. Cancellation/removal never undo published prices or later updates. No automatic
   reference selection or selling-price change is introduced.
9. Closure ends delivery, not necessarily debt. Full receipt closes automatically;
   early closure needs a reason, cancelled pending receptions and no later receipt.
10. Preserve the original agreement and distinguish final payable value for
    actual receipts at agreed effective unit costs with proportional original
    discounts. Valid payments determine balance/excess, without automatic refunds.
11. Partial payments are new functionality. Require positive amounts bounded by
    balance, individual dates/methods and optional proof/reference. Purchase
    editors record payments and void erroneous entries with a mandatory void reason.
12. Voids retain history, remove valid paid amounts and are not refunds. They may
    unblock cancellation, never correction. Zero totals need no fictitious payments.
13. Terminal orders cannot reopen or be commercially corrected; closed-order
    payments remain separate. Saved orders cannot be physically deleted.
    Closing/cancelling approved orders requires approval authority.

External Worktree Decisions 0014–0018 retain reasons and rejected alternatives.
They refine the purchasing interfaces of 0004–0007 and 0010–0013, without
superseding manual reference selection, freshness, or retirement/completion.

## Gap register and approved initial outcomes

Initial priorities remain globally revisitable and are not a delivery schedule.
Preparation never authorizes execution. Regression accompanies each result,
not a separate generic testing issue.

### G-PO-01 — Preserve purchase conditions and enforce offer eligibility

- Outcome: **PO-01**; commercial-condition and validation correction.
- Priority: **P1**; preparation: **Needs investigation**.
- `ValidatesPurchaseOrderItems.php:21–49` re-reads current MOQ and active offer
  identity but does not select catalog price for a positive-price check. Store
  requests validate supplier existence rather than active state. The line model
  and migration lack original MOQ/payment terms; edit initialization reads
  current terms/units. Server item rules lack explicit offer distinctness.
- Acceptance: positive offer/normal prices, whole units, coherent eligibility,
  one row per offer, fixed saved supplier and original commercial terms/minima.
- Dependencies: CAT-02/#3, CAT-03/#4, CAT-04/#5 and SUP-02/#14; do not duplicate
  product/offer/unit identity protections. Investigate legacy terms, intentional
  refresh/reselection, constraints and retained historical references.

### G-PO-02 — Allow guarded direct corrections of approved purchases

- Outcome: **PO-02**; deliberate business change.
- Priority: **P2**; preparation: **Ready for proposal**, not implementation readiness.
- `PurchaseOrderService.php:99–145` restricts edits to drafts and deletes/recreates
  submitted lines. Requests and edit/show UI also restrict to drafts.
- Acceptance: direct correction with both grants and reason, fixed supplier, no
  dedicated revision workflow; whole-order guards for completed receipts, any
  payment history, inactive references and pending receptions.
- Dependencies: PO-01, PO-04 and CAT-06/#7. Review line identity for cancelled
  receptions/other history. A clear outcome does not resolve its dependencies.

### G-PO-03 — Enforce terminal history and lifecycle authorization

- Outcome: **PO-03**; historical-integrity and permission correction.
- Priority: **P1**; preparation: **Needs investigation**.
- Close/cancel requests authorize editing; cancellation reason is optional.
  `PurchaseOrderService.php:166–193` uses binary paid/reception guards.
  `routes/api.php:129` targets `delete`, while
  `Api/PurchaseOrdersController.php:94–100` declares `destroy` with direct deletion
  under edit permission. This is a static route/method mismatch, not proof that
  the destructive method is reachable as configured.
- Acceptance: terminal non-deletable history, mandatory cancellation reason,
  approval authority for approved-order close/cancel, valid-payment/completed-
  receipt guards and coherent web/API behavior.
- Dependencies: PO-02/PO-04, SUP-02/#14 and reference review. Draft cancellation's
  exact grant and exhaustive API compatibility need design review.

### G-PO-04 — Record partial payments and auditable voids

- Outcome: **PO-04**; new functionality.
- Priority: **P2**; preparation: **Needs investigation**.
- `PurchaseOrderService.php:199–227`, model/migration/resource and payment modal
  provide a paid flag and one method/proof, not payment amounts/effective dates.
  The listing exposes only paid/unpaid positions.
- Acceptance: positive payments bounded by balance; unpaid/partial/paid/no-payable
  positions; individual details/proof; editor-authorized entries and reasoned
  voids; retained history; no fictitious payments; correction/cancellation asymmetry.
- Dependencies: PO-03/PO-05 as reciprocal interface coordination, not an automatic
  blocking cycle. Investigate legacy paid flags, proof association and precision.
  Actual refunds, cash/accounting and credit remain deferred.

### G-PO-05 — Settle early closures against actual receipts

- Outcome: **PO-05**; deliberate business change.
- Priority: **P1**; preparation: **Needs investigation**.
- `PurchaseOrderService.php:267–284` changes status/notes without separate final
  payable value. `InventoryCostService.php:17–32` already calculates receipt cost
  from original net lines, allocated general discounts, ordered quantity and
  receiving conversion.
- Acceptance: retained agreement, actual-receipt final payable amount, original
  proportional discounts, valid-payment balance/excess visibility, unchanged
  catalog and no automatic refund.
- Dependencies: PO-01, PO-04 and receipt-boundary review. Resolve deterministic
  cent allocation and settlement precision before detailed tasks.

### G-PO-06 — Purchasing/catalog publication, reused in CAT-06

- Existing outcome: **CAT-06/#7**, not a sixth new issue.
- Priority: **P1**; approved preparation moves from **Needs discovery** to
  **Needs investigation**. Execution remains Backlog/on hold.
- `ReplacementCostService.php:44–64` groups by variant, publishes line price and
  switches reference; `:67–82` restores prior events on cancellation. Approval
  request checks only approval; the transition dialog lacks publication choice
  or intervening-price confirmation.
- Acceptance refinement: pre-discount publication, same-price validity renewal,
  unchecked non-confirmation, correction publication, no cancellation/removal
  reversal, and express confirmation before overwriting intervening edits.
- Dependencies: PO-01/PO-02 and SUP-03/#15. Concurrency/idempotency guarantees and
  retry behavior need investigation. No duplicate reference-selection/alert work.

## Existing tests and verification needs

- `PurchaseOrderWorkflowTest.php`: direct approval, early-close reason and paid
  cancellation, but not the new ledger or corrections.
- `PurchaseOrderValidationTest.php`: whole units, MOQ and offer/unit matching, but
  not frozen original conditions or new positive-price guards.
- `PurchaseOrderDiscountTest.php`: preview/save parity, discount preservation,
  proportional receipt cost and zero-net stock. Approved-immutability and
  zero-normal-price assumptions require review against the new baseline.
- `PurchaseOrderTotalsTest.php`: sequential calculations, half-up rounding and
  cent allocation; exact rounding is observed, not approved policy.
- `ReplacementPricingTest.php:78–120`: approval-driven reference switching,
  cancellation fallback and variant-level reference-line conflict resolution,
  contrary to manual selection, no reversal and per-offer uniqueness.
- `PurchaseOrderIndexTest.php`: only binary paid-filter assertions.
- None was executed. Future regression must cover permission combinations,
  all-voided versus valid payments, cancelled-reception references, retirement
  completion, multi-store receipts, stale catalog confirmation, settlement and
  public API compatibility in an isolated environment.

Required future skills: `spec-miner` for investigation,
`laravel-best-practices`, `pest-testing`, `vue-best-practices`, and
`inertia-vue-development`; `medialibrary-development` for payment proof/media;
`impeccable`, `ui-ux-pro-max`, and `tailwindcss-development` when UI/styling
triggers apply. No implementation skill activation bypasses execution gates.

## Open questions and explicit deferrals

1. **Precision:** exact rounding, cent remainders across lines and repeated partial
   deliveries, internal versus displayed costs. The proportional principle is
   settled, not a particular current algorithm.
2. **Saved terms:** exact preserved fields, archived-reference correction edges,
   and how intentional offer replacement/reselection adopts revised minima.
   Do not silently refresh unchanged saved agreements.
3. **Concurrency/retries:** confirmation lifetime, stale detection, concurrent
   receipts/corrections/payments/voids, duplicate submissions and idempotency.
   Current row locks are evidence, not complete verified guarantees.
4. **Payments:** legacy paid flags without amounts/effective dates/proofs,
   effective-date validation, metadata amendment and overpaid presentation.
   Do not fabricate backfills or actual refund procedures.
5. **Authorization/API:** draft-cancellation grant, compatibility, payment endpoints
   and permission-only visibility. The approved-order and payment grants are
   settled; unreviewed authorization details are not.
6. **Other modules:** complete receptions, lots, movements, returns, physical
   refunds, cash shifts, credit schedules, supplier accounts, accounting, reports,
   and exhaustive UI/security/performance review remain deferred.
7. **Freshness:** exact sixty-day clock, timezone, transition policy and Inventory
   alert lifecycle remain SUP-03/Inventory work.
8. **Actual data:** deployed constraints, legacy balances and historical references
   were not queried. Real-data access and cleanup/migration need separate consent.

## Publication tracking

Subsequent owner-approved [Inventory discovery](../inventory-lots/discovery.md)
defines independent adjustments for excess goods and post-receipt errors without
rewriting the original purchase or its settlement. Opening and found lots remain
separate from receipt provenance; transfers preserve historical lot costs.
PO-05/#21 retains settlement precision ownership; no duplicate purchase outcome
or automatic financial correction is introduced.

Subsequent owner-approved [purchase-reception discovery](../purchase-receptions/discovery.md)
resolves actual receipt in whole base pieces, incomplete packages and selected
products, cross-store pending reservations, optional-reason cancellation,
assigned-store access and terminal receipt preservation. PO-02 retains the
cancelled-reception line-history integration; PO-05 retains final settlement and
proportional original costs. Exact piece/monetary precision and concurrency still
require investigation. Automatic full-receipt closure does not require the
reception manager to hold purchase approval/catalog-edit grants; deliberate
purchase closure/cancellation retains its separate approval authority.
This refinement authorizes neither execution nor a duplicate purchase outcome.

GitHub Issues owns outcomes/acceptance; the private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live priority/preparation/execution. Issues are public. Publication
links and executed checks below are a snapshot, not a duplicate live backlog.

### Approved backlog publication snapshot

All five outcomes were created as public issues and added to the existing
private owner Project, initially **Backlog** with `execution:on-hold`.

| Outcome | Public issue | Gap | Initial priority | Initial preparation |
| --- | --- | --- | --- | --- |
| PO-01 — Preserve purchase conditions and enforce offer eligibility | [#17](https://github.com/crcesar15/sales-management/issues/17) | G-PO-01 | P1 | Needs investigation |
| PO-02 — Allow guarded direct corrections of approved purchases | [#18](https://github.com/crcesar15/sales-management/issues/18) | G-PO-02 | P2 | Ready for proposal |
| PO-03 — Enforce terminal history and lifecycle authorization | [#19](https://github.com/crcesar15/sales-management/issues/19) | G-PO-03 | P1 | Needs investigation |
| PO-04 — Record partial payments and auditable voids | [#20](https://github.com/crcesar15/sales-management/issues/20) | G-PO-04 | P2 | Needs investigation |
| PO-05 — Settle early closures against actual receipts | [#21](https://github.com/crcesar15/sales-management/issues/21) | G-PO-05 | P1 | Needs investigation |
| CAT-06 — Existing purchasing/catalog integration, refined rather than duplicated | [#7](https://github.com/crcesar15/sales-management/issues/7) | G-PO-06 | P1 | Needs investigation |

The five new outcomes comprise three P1 and two P2 issues, with one Ready for
proposal and four Needs investigation. CAT-06 keeps P1 and Backlog/on hold,
advancing only preparation from Needs discovery to Needs investigation and
receiving the approved acceptance refinements.

SUP-02/#14 remains P1 / Needs investigation with no new issue or field changes;
SUP-03/#15 retains freshness-clock/Inventory alert ownership and is not
duplicated. Related outcomes are coordination references, not automatically
enforced GitHub dependencies. The Project contains 20 items after publication.

Each issue includes outcome, classification, acceptance, source evidence,
verification limits, dependencies, required skills, and baseline references.
No detailed tasks were copied into issues; no OpenSpec change or `tasks.md` was
created. No duplicate Kanban or OpenChamber implementation todos were added.

### Executed publication checks

- `npx --no-install openspec list --json` confirmed the existing local root and
  no active changes; no root or change was scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  three specifications, zero failures. Long-requirement messages are informational.
- `npx --no-install openspec list --specs --json` recognizes product-catalog
  (30 requirements), supplier-offers (18), and purchase-orders (25).
- `git diff --check` passed. Newly created purchase Markdown and external
  decision files were separately checked for whitespace and scenario structure.
- GitHub issue readback confirmed #17–#21 are open, have expected bodies and
  labels, and #7 has one purchase-discovery refinement with expected preparation.
- Project readback confirmed #7 and #17–#21 are Backlog/on hold with approved
  priority/preparation values; the Project remains private and has 20 items.
- These checks verify documentation/backlog publication, not application
  conformance. No application tests or operational-data queries were executed.

Repository publication consists of the two purchase baseline files, reconciled
catalog/supplier discovery references, and documentation/OpenSpec context.
Decisions 0014–0018 remain in external Worktree Decisions storage. All repository
edits remain uncommitted and unpushed; no application implementation occurred.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Purchase Order agreements and Audit
interfaces without altering prior specifications or execution status:

- **Confirmed Purchase Order scope and boundaries:** Preserved agreed purchase
  conditions and positive-price offer eligibility (`PO-01/#17`); guarded direct
  corrections of approved purchases retaining cancelled reception history
  (`PO-02/#18`); terminal non-deletable history and approval authority for
  close/cancel (`PO-03/#19`); partial supplier payments and reasoned voids
  independent of sales cash shifts (`PO-04/#20`); early-close settlement against
  actual receipts with proportional original discounts (`PO-05/#21`); and
  pre-discount catalog publication at approval (`CAT-06/#7`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** Unified audit recording
  retains purchase action context (cancellation, close, and void reasons)
  alongside field diffs without redundant manual CRUD duplicates, while keeping
  purchase workflows and permissions unchanged.

All Purchase Order outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
