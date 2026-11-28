# Product Catalog Discovery Record

## Approval and publication

- Publication date: 2026-11-21.
- Approval: the owner confirmed that the consolidated English baseline reflected
  the interview, then authorized documentation and follow-up publication after
  leaving Plan mode.
- Discovery session: `ses_e03a5126cffeRx7hldnzwiBdKL`.
- Normative baseline: [spec.md](spec.md).
- Interview language: Spanish. Project code, specifications, and records remain
  in English.
- Authority: owner-confirmed requirements, not automatic acceptance of current
  implementation or historic plans.
- Authorization boundary: documentation and follow-up only. No application
  implementation, migrations, database resets, data mutations, commits, or
  OpenSpec archive actions were authorized.

The baseline is published as intended behavior. It is not an implementation
completion report. No application tests or browser transactions were executed
during this discovery.

## Evidence vocabulary

- **Confirmed requirement:** explicitly accepted by the owner and captured in
  `spec.md`.
- **Observed implementation:** supported by reading the cited repository files;
  not automatically approved or proven to execute successfully.
- **Executed verification:** a result obtained by running a check. None of the
  application rules below have this status.
- **Open question:** a material detail not settled by the interview.
- **Gap:** a confirmed requirement for which inspected code differs or lacks a
  corresponding implementation. Gap classifications below are static findings,
  not reproduced production incidents.

## Coverage and evidence map

| Area | Read evidence | Existing tests inspected or located | Coverage status |
| --- | --- | --- | --- |
| Product creation, editing, deletion, restoration | `routes/web.php`; `app/Http/Controllers/ProductController.php`; `app/Services/ProductService.php`; `app/Models/Product.php`; product Form Requests; product migration; create/edit/list Vue pages and product resources | Media-upload tests and related variant tests; targeted test searches did not locate route-level product CRUD or conversion assertions | Substantial static review; direct baseline regression coverage unestablished |
| Variants, options, combinations, identity | `ProductVariantController.php`, `ProductOptionController.php`, `OptionValueController.php`; `ProductVariantService.php`; `StoreVariantRequest.php`, `GenerateVariantsRequest.php`; option/variant models and migrations; create/edit option and variant panels | `tests/Feature/Inventory/VariantManagementTest.php` | Read assertions for identifier uniqueness, complete option selection, scoped binding, configuration, and replication; not executed |
| Units and replication | `ProductVariantUnitController.php`; `ProductVariantUnitService.php`; unit Form Requests, model, migration, and `UnitsTab.vue` | `VariantManagementTest.php`; `ReplacementPricingTest.php` | Read unit creation/replication/conflict assertions; protected-use behavior still requires dedicated coverage |
| Images | `PendingMediaService.php`; image association/read methods; media Form Requests; `ImagesTab.vue`; media model relationships | `ProductMediaUploadTest.php`; variant image assertions | Upload and association paths reviewed; no executed verification of approved inheritance policy |
| Pricing and supplier offers | `PricingRecommendationService.php`, `ReplacementCostService.php`, `PriceReviewService.php`, `InventoryCostService.php`, `CatalogService.php`; pricing Vue components; catalog/unit migrations | `ReplacementPricingTest.php`; `CatalogTest.php` | Formula, references, preview, independent prices, and cost visibility reviewed; supplier lifecycle not fully discovered |
| Inventory policy | `UpdateVariantDetailRequest.php`; `ProductVariantService.php`; `StockAlertService.php`; `Batch.php`; overview UI; relevant receiving/adjustment/batch validations | `StockAlertTest.php` and policy assertions in variant/pricing tests | Static review of thresholds and date eligibility; receiving/adjustment workflows deferred |
| States, permissions, cost visibility | `PermissionsEnum.php`; `PermissionSeeder.php`; product/unit/variant/Inventory controllers and requests; gallery/search filters; state and pricing UI | Variant permission assertions; `ReplacementPricingTest.php:226`; gallery/search tests | Current multi-permission and dual-state behavior observed; approved replacement not implemented |
| Purchase integration boundary | `ValidatesPurchaseOrderItems.php`; purchase Form Requests and totals service; order creation; reception conversion normalization; replacement publication | Purchase workflow/validation/discount test files located; relevant pricing assertions read | Catalog interface reviewed; purchasing baseline not published |
| POS integration boundary | `SalesOrderService.php` item normalization/conversion; product gallery/search services | POS checkout/search/gallery tests located | Catalog eligibility and pricing implications reviewed; payment, discount allocation, fulfillment, and accounting remain deferred |

Locations above are repository-relative. Controller names refer to
`app/Http/Controllers/`, services to `app/Services/`, and Form Requests to
`app/Http/Requests/`. Vue evidence is under `resources/js/Pages/`.

This is a bounded coverage map, not a statement that every line, API consumer,
historical record, or permission combination has been reviewed.

## Historic documentation comparison

- `docs/PRD.md` and `docs/phase-2-product-catalog/` describe useful concepts, but
  remain historical evidence rather than the approved baseline.
- Product-management and variant plans expose initial stock and price during
  creation. The current product form does not submit those fields; the service
  defaults newly created variant prices to zero, and stock defaults to zero.
- Historic product documents and the implementation both use a product state.
  The approved baseline replaces dual state authorities with variant-only state.
- Historic unit documents describe the base unit as optional/derived with UI
  fallbacks. The owner requires an explicit base unit at registration.
- `docs/phase-5-pos-and-sales/02-sales-orders/overview.md` describes
  `draft/sent/held/paid`, while `SalesOrderStatus.php` defines
  `draft/validated/fulfilled/completed/cancelled`.
- Purchase-order phase plans describe a longer approval/sent/paid sequence than
  the current `PurchaseOrderStatus.php` states. Neither version was adopted as a
  full purchasing requirement during catalog discovery.
- Receipt, return, and standalone report plans are not imported as requirements.
  Dedicated receipt/return routes, models, and tests were not located in the
  initial scan; these areas remain unexplored rather than declared approved gaps.

## Static gap register

The gap groups below were initially proposed during publication. In step 7 the
owner approved eleven bounded backlog outcomes and their initial P1/P2 priorities;
the mapping is recorded below. This is not an authorized delivery schedule.
Priorities may be reassessed as global discovery progresses. Group outcomes into
scoped future OpenSpec changes; do not duplicate detailed `tasks.md` steps in
GitHub issues.

### G-CAT-01 — Protect catalog identity and historical references

- Proposed priority: **P1**.
- Classification: observed behavior deviation / data-integrity risk.
- Required outcome: protect brand/base-unit edits, option structure, variant
  deletion, simple-to-configurable conversion, and used-unit conversions/deletion
  according to saved dependencies.
- Evidence: `ProductService.php:128–164` updates brand/base unit without an
  operation-history guard; `ProductVariantService.php:50–60` checks only the
  default variant shape before generation; `:251–257` checks catalog associations
  before physical variant deletion; `:324–358` permits option creation/deletion
  without the approved structure/use restrictions. `ProductVariantUnitService.php`
  updates/deletes units without checking referencing operations.
- Data-loss risk evidence: variant foreign keys in the sales-item, purchase-line,
  and batch migrations declare cascading deletion. Actual stored constraints and
  impact have not been tested.
- Preserve existing aligned behavior: used individual option values already have
  a service-level deletion check; product soft deletion already requires no
  non-archived variants.
- Acceptance focus: drafts and cancelled operations establish protection; unused
  sibling units remain independent; conflicting replication rolls back entirely.

### G-CAT-02 — Enforce approved registration and uniqueness rules

- Proposed priority: **P1**.
- Classification: observed validation/schema deviation.
- Required outcome: mandatory brand/category/base unit; normalized name-and-brand
  uniqueness including recoverably deleted products; optional globally unique
  barcodes and identifiers, including archived variants.
- Evidence: `StoreProductRequest.php:27–49` permits nullable brand/base unit and
  categories, and does not validate barcode uniqueness. `UpdateProductRequest.php`
  permits nullable references and category removal. Product migration only
  indexes name; variant migration makes identifier unique but only indexes barcode.
- Partial alignment: product create UI requires a category; manual variant
  creation and variant editing validate identifier uniqueness.
- Acceptance focus: enforce rules consistently across create/edit/batch creation
  paths and storage constraints; assess existing records before any authorized
  enforcement. No data cleanup is authorized by this register.

### G-CAT-03 — Establish one state authority and unified authorization

- Proposed priority: **P1**.
- Classification: missing approved workflow and observed authorization deviation.
- Required outcome: variant-only operational state; radio-button table with
  explicit atomic save; one product/variant permission including cost visibility;
  independent reference-catalog and supplier/stock/report permissions.
- Evidence: product and variant models, migrations, requests, and UI still expose
  independent states; `ProductGalleryService.php:86–92` and
  `SalesOrderService.php:1023–1027` require active parent products.
  `VariantService.php:152–159` uses a different state predicate.
  `PermissionsEnum.php` retains granular product and inventory grants;
  `InventoryController.php:75,128,189–197` separately gates workspace access,
  stock-cost visibility, and mutations.
- Test implications: current inventory-permission assertions intentionally cover
  the old grant model. Do not remove them without replacement scenarios for the
  approved model.
- Acceptance focus: inactive variants remain purchasable; archived variants are
  reversible; restoration does not reactivate; forbidden inline catalog creation
  remains forbidden; business guards survive the broader grant.

### G-CAT-04 — Preserve catalog replacement references and pricing eligibility

- Proposed priority: **P1**, coordinated with purchase/POS discovery.
- Classification: observed behavior deviation plus missing approved exception flow.
- Required outcome: replacement cost from the selected catalog price, independent
  of negotiated order price unless catalog update is explicitly selected and
  authorized; zero-price operation guards; POS below-cost warnings and one
  mandatory sale-level comment after discounts.
- Evidence: `ReplacementCostService.php:44–64` records an approved order line's
  price as the replacement reference. `StorePurchaseOrderRequest.php:39` permits
  zero prices; catalog-item validation matches offer identity but does not apply
  the approved positive catalog-price readiness rule. POS item normalization
  accepts variant/unit prices without enforcing the approved zero-price rule.
  Existing pricing UI displays below-cost messages; the approved POS exception
  workflow was not located in the reviewed paths.
- Partial alignment: percentage suggestions use gross-margin math, margin is
  optional, prices remain explicitly saved, and package prices are independent.
- Acceptance focus: a one-off order price does not change reference cost; missing
  references do not block selling; zero prices and expired lots cannot use the
  below-cost exception; catalog-update checkbox respects separate authorization.
- Deferred: full purchasing/checkout acceptance coverage is not established here.

### G-CAT-05 — Implement approved image and label-edit behavior

- Proposed priority: **P2**.
- Classification: observed behavior deviation / missing functionality.
- Required outcome: inheritance with one variant only; manual image assignment
  with multiple variants counting archived variants; no-image placeholder for an
  unassigned multi-variant item; text correction preserving option/value identity
  and updating historical display.
- Evidence: `ProductVariantService.php:306–316` falls back to product images
  whenever no images are assigned without counting variants.
  `OptionValueController.php` and `routes/web.php` provide value creation/deletion
  but no value-text update action. Current saved-option UI disables direct edits.
- Acceptance focus: archiving a sibling does not unexpectedly expose its images;
  renaming values preserves relationships; product image deletion removes only
  media and associations.
- Open control issue: do not invent an automatic spelling-versus-identity test.

### G-CAT-06 — Apply inventory-policy transitions safely

- Proposed priority: **P2**, coordinated with inventory discovery.
- Classification: observed missing transition guard / consistency review.
- Required outcome: enable required expiration only after all stocked lots have
  dates; keep historic depleted lots out of that precondition; preserve dates and
  expired-stock blocks when disabled; consistently apply optional per-store
  minimums over saleable quantities.
- Evidence: `UpdateVariantDetailRequest.php` validates `has_expiration` as a boolean;
  `ProductVariantService.php:200–244` updates or replicates the flag without
  checking stocked lots. Receipt/batch/adjustment requests already require dates
  for configured variants. `Batch.php:92–99` permits the expiration date itself.
  `StockAlertService.php` has multiple aggregation paths; per-store positions
  exclude expired stock, while other paths differ.
- Acceptance focus: a protected sibling cannot receive an invalid policy through
  replication; threshold equality is not low stock; never-stocked stores are
  excluded and depleted historically stocked stores remain eligible.
- Boundary: stock movement algorithms and lot reconciliation are not fully reviewed.

### G-CAT-07 — Establish regression evidence for the approved baseline

- Proposed priority: accompany each implementation group, not a final cleanup.
- Classification: unverified/missing baseline test coverage.
- Existing evidence: `VariantManagementTest.php` includes identifier uniqueness,
  exact option selection, scoped bindings, unit creation, and replication rollback.
  `ReplacementPricingTest.php` covers formula/preview/reference history,
  independent prices, and the current visibility model.
  `ProductMediaUploadTest.php` covers upload authorization/formats/size.
  `StockAlertTest.php` includes null minimums and threshold equality.
- Limits: targeted searches did not locate direct product-create/update/delete/
  restore or generate-variant route assertions. This is not proof that no indirect
  test exercises those behaviors. No application test was executed.
- Acceptance focus: cover confirmed failure cases as well as success, review
  fixtures that omit newly required references, and run only in a confirmed
  isolated test environment.
- Required implementation/test skills: `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`, and `medialibrary-development`
  where applicable; preserve all mandatory UI/styling skill triggers.

## Open questions and explicit deferrals

1. **Label correction controls:** correcting text must update historical display,
   but an automatic or authorization-based distinction between spelling
   correction and semantic replacement has not been approved.
2. **Pricing reference selection — resolved in supplier discovery:** initial
   selection and subsequent switches are manual, even with one eligible offer;
   approval does not switch suppliers. Retirement and 60-day price expiration
   clear the current reference/cost and create an inventory alert without
   substitution. The catalog-update option is now checked by default and applies
   at approval, requiring approval and catalog-edit grants even if unchecked.
   See [supplier-offers/spec.md](../supplier-offers/spec.md) and its discovery
   record for the approved refinement and remaining purchasing details.
3. **Calculation details:** the percentage formula is confirmed; fixed-amount
   margin modes, precision, and rounding policies are observed code behavior
   only, not newly approved requirements.
4. **Below-cost integration:** non-POS behavior, order-level discount allocation,
   detailed comment persistence/audit presentation, and stale/missing-reference
   comparison details remain for sales discovery.
5. **Cross-module completion:** retirement must not prevent completing existing
   operations, but individual approval, receipt, fulfillment, stock, payment,
   and accounting transitions still need workflow-level review.
6. **Existing records:** duplicates, missing required references, dangling
   associations, and actual database constraints were not inventoried against
   live data. Migration/cleanup strategy requires separate authorization.
7. **Implementation details:** exact unified permission identifier, safe removal
   of product operational state, bulk error presentation, API compatibility,
   and rollback strategy belong to scoped proposals, not inferred requirements.
8. **Remaining product coverage:** store-location configuration, search ranking,
   media processing limits/retention, auxiliary catalog lifecycles, deployment,
   concurrency, and exhaustive API/UI security paths are not business-baselined
   by this interview.

Subsequent [purchase-order discovery](../purchase-orders/discovery.md) approves
guarded correction, original offer conditions, pre-discount catalog publication,
no cancellation/removal price reversal, partial payments and separate early-close
settlement. It resolves the purchasing business questions recorded in that module,
not full receipt, inventory, cash or accounting behavior. CAT-06 is reused for
publication/reference integration; unit and identity protections remain their
existing outcomes.

## Approved step-7 backlog publication

The owner approved the eleven outcomes and priorities in the conversation, then
explicitly approved a private GitHub Project, eleven public repository issues,
related labels and fields through the confirmation form.

- Project: [Sales Management — Improvements](https://github.com/users/crcesar15/projects/1).
- Repository: `crcesar15/sales-management` (public).
- Initial execution status: **Backlog** for every outcome, with `execution:on-hold`.
- Implementation remains suspended until whole-system discovery, cross-module
  review, and later explicit owner authorization.
- `Ready for proposal` means enough information to prepare a proposal, not that
  a change or implementation is authorized.
- Publication verified eight P1 and three P2 issues, with four Ready for proposal,
  six Needs discovery, and one Needs investigation.

| Outcome | GitHub issue | Gap references | Approved initial priority | Initial preparation |
| --- | --- | --- | --- | --- |
| CAT-01 — Registration and normalized identity | [#2](https://github.com/crcesar15/sales-management/issues/2) | G-CAT-02 | P1 | Ready for proposal |
| CAT-02 — Product identity and deletion history | [#3](https://github.com/crcesar15/sales-management/issues/3) | G-CAT-01 | P1 | Needs discovery |
| CAT-03 — Used units and atomic replication | [#4](https://github.com/crcesar15/sales-management/issues/4) | G-CAT-01 | P1 | Needs discovery |
| CAT-04 — Variant-only states and atomic editing | [#5](https://github.com/crcesar15/sales-management/issues/5) | G-CAT-03 | P1 | Needs discovery |
| CAT-05 — Unified authorization and cost visibility | [#6](https://github.com/crcesar15/sales-management/issues/6) | G-CAT-03 | P1 | Ready for proposal |
| CAT-06 — Catalog replacement references | [#7](https://github.com/crcesar15/sales-management/issues/7) | G-CAT-04 | P1 | Needs discovery |
| CAT-07 — Sales-price eligibility and POS exceptions | [#8](https://github.com/crcesar15/sales-management/issues/8) | G-CAT-04 | P1 | Needs discovery |
| CAT-08 — Cardinality-based image inheritance | [#9](https://github.com/crcesar15/sales-management/issues/9) | G-CAT-05 | P2 | Ready for proposal |
| CAT-09 — Option protection and label correction | [#10](https://github.com/crcesar15/sales-management/issues/10) | G-CAT-01, G-CAT-05 | P2 | Needs investigation |
| CAT-10 — Stock and expiration policies | [#11](https://github.com/crcesar15/sales-management/issues/11) | G-CAT-06 | P2 | Needs discovery |
| CAT-11 — Read-only compatibility assessment | [#12](https://github.com/crcesar15/sales-management/issues/12) | G-CAT-01–03, G-CAT-07 | P1 | Ready for proposal |

This table is a publication snapshot and traceability index, not a second live
backlog. GitHub owns subsequent priority/preparation/status tracking. Issues
contain acceptance, evidence, skills and planning references; related links are
not claimed to establish automatic GitHub blocking relationships. G-CAT-07
accompanies each outcome rather than creating a standalone final testing issue.
No scoped change, design, `tasks.md` or implementation was created in step 7.

At publication, baseline files remain in the local working tree: this operation
did not authorize their commit or push. Issue paths therefore do not pretend
that remote baseline document links already exist.

## Follow-up and tool boundaries

Subsequent owner-approved [Users/Roles discovery](../users-roles/discovery.md)
retains multiple global roles and broad delegated administration with protected
administrator authority and next-request changes. CAT-05/#6 retains the unified
catalog permission/cost boundary and its existing priority/preparation; no generic
Users outcome duplicates that redesign or grants ordinary users global stock access.

Subsequent owner-approved [Inventory discovery](../inventory-lots/discovery.md)
refines minimums to eligible quantities free of transfer reservations, limits
minimum/stockout/reference alerts to active variants, and preserves expiration
notices for retired variants with remnant. CAT-10/#11 retains policy/alert
ownership; CAT-05/#6 and CAT-06/#7 retain cost-visibility and reference boundaries.
Closed lots are immutable; explained found items use independent new lots.
Opening/found entries may record past/today expiration without relaxing sale or
strict supplier-reception boundaries. No duplicate catalog outcome is created.

Subsequent owner-approved [purchase-reception discovery](../purchase-receptions/discovery.md)
defines whole-piece partial deliveries, pending reservations, assigned-store
access, immutable reception history, and strict receiving expiration dates.
Receiving goods expiring today is prohibited; this deliberately does not change
the catalog rule allowing sale of existing stock on its expiration date.
CAT-02/CAT-03/CAT-10 retain identity, conversion, and global inventory-policy
ownership; reception results coordinate those contracts without duplicating them.
Full Inventory adjustment/transfer/return behavior remains deferred.

- No implementation change, detailed task list, or archive was created.
- A future scoped proposal should reference the applicable requirements and gap
  IDs rather than copy this entire discovery record.
- The original Kanban-transfer follow-up is superseded: the owner selected GitHub
  Issues/Projects and approved publication of the eleven outcomes. No Kanban
  cards or duplicate OpenChamber implementation todos were created.
- Worktree Decisions records 0004 through 0007 retain the reasons for variant-only
  states, historical protection, catalog replacement pricing/POS exceptions, and
  unified product/variant authorization. They reference this baseline without
  duplicating every business rule.
- Decisions 0008 and 0009 record GitHub backlog ownership and the whole-system
  discovery gate. The local Kanban extension was not disabled or removed.
- Relevant package versions at preflight: Laravel 13.20.0, Inertia server 2.0.24,
  Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5, and OpenSpec pinned to 1.13.1.
  Old descriptions of Inertia server v1 or Pest 3 are not evidence of the installed
  versions.

Subsequent owner-approved [Sales/POS discovery](../sales-pos/discovery.md) resolves
administrative as well as POS pricing exceptions, proportional general-discount
allocation before additional tax, retained saved prices/rates, persisted
sale-level justification and no selling-screen missing-reference notices.
CAT-07/#8 retains this pricing outcome, advancing only preparation to Needs
investigation. CAT-02/#3 refines saved-sale retirement continuity: retain/reduce
saved retired lines, not increase or newly select them, under remaining guards.
Its P1 / Needs discovery stays unchanged. CAT-03/CAT-04/CAT-05 retain unit,
state-model and cost-authority ownership without body/field changes. This is
approved intent, not verified implementation or execution permission.

## Executed documentation/setup checks

The checks in this section describe the original catalog publication. Subsequent
supplier-offer publication and its reconciliation checks are recorded in
[supplier-offers/discovery.md](../supplier-offers/discovery.md); the old one-spec
count below is historical, not the current specification inventory.

- Spec Miner was installed from `Jeffallan/claude-skills`, only the selected
  `spec-miner` skill, pinned by commit/hash in `skills-lock.json`.
- Frozen-lockfile forced restoration and `npm run ai:setup` succeeded.
- `npm run ai:doctor` succeeded after restoration.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  one specification, zero failures. The validator emitted informational
  long-requirement suggestions, not validation failures.
- `npx --no-install openspec list --specs --json` recognized `product-catalog`
  with 30 requirements. `git diff --check` reported no tracked-diff errors.
- These checks validate tooling/document structure, not the business behavior.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Catalog agreements and Audit
interfaces without altering prior specifications or execution status:

- **Confirmed Catalog scope and boundaries:** Normalized registration and
  read-only compatibility assessment (`CAT-01/#2`, `CAT-11/#12`); historical
  reference and saved-sale retirement protection (`CAT-02/#3`); used-unit
  conversion protection and atomic replication (`CAT-03/#4`); variant-only
  operational state without parent-product state contradiction or automatic
  reactivation (Punto 28, `CAT-04/#5`); unified product/variant management and
  stock-cost visibility distinct from stock movements, offer editing, auxiliary
  catalog creation, profitability reporting, and `activity_log.view` (Punto 29,
  `CAT-05/#6`); manual replacement-cost references (`CAT-06/#7`); sale-level
  below-cost justifications (`CAT-07/#8`); single-variant image inheritance
  (`CAT-08/#9`); option/value label correction (`CAT-09/#10`); and per-store
  minimum stock and expiration anticipation alerts (`CAT-10/#11`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** `AUD-04/#68` owns audit
  coverage for `ProductOption`, `ProductOptionValue`, and
  `ProductVariantOptionValue` across actual bulk/pivot paths
  (`ProductVariantService.php:85,96,148,188`; `ProductVariant.php:104–112`),
  exclusion of temporary `PendingMediaUpload` staging, and deduplication of
  redundant manual CRUD copies without changing Catalog permissions or
  workflows. `AUD-03/#67` retains event-time labels on new audit entries.

All Catalog outcomes remain `Backlog` with `execution:on-hold`; this review
does not authorize application edits, operational data/log access, mutating
tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
