# Supplier and Offer Discovery Record

## Approval, publication, and authority

- Date: 2026-11-21.
- Session: `ses_e00146569ffeRawEtsZfeY7WA7`.
- The owner approved the English baseline draft, payment-default refinements,
  used-offer identity protection, historical corrected names, granular permissions,
  and the proposed initial classification/priority/preparation snapshot.
- After leaving Plan, the owner explicitly requested publication. Authorization
  covers these documents, decisions, and the deduplicated improvement backlog,
  not implementation, live-data access, cleanup, migrations, mutating tests,
  commits, pushes, issue closure, or OpenSpec archive.
- The repository and its issues are public. No private interview transcripts,
  credentials, or identifiable operational records are included.
- [spec.md](spec.md) is approved intent, not verified implementation.
- Whole-system discovery, cross-module plan review, and later explicit execution
  authorization remain required.

## Evidence vocabulary and verification limits

- **Confirmed requirement:** an owner-approved rule in `spec.md`.
- **Observed implementation:** a finding from repository reading, not automatic
  business approval or a reproduced production incident.
- **Executed verification:** a command/result explicitly reported as executed.
  No application tests, browser transactions, or data-changing checks were run.
- **Open question:** an unresolved business or transition detail, not permission
  to invent a rule while planning.
- **Gap:** an observed difference from confirmed intent, including missing
  behavior or incompatible regression assumptions.

No operational database was queried. Schema evidence is declared migrations,
not verification of deployed constraints or existing records. An isolated test
environment must be confirmed before later application tests are executed.

Installed application information reported PHP 8.5, Laravel 13.20.0, MySQL,
Inertia Laravel 2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, and Pest 4.7.5.
The checkout began clean on `chore/opencode-setup`, three commits ahead of its
upstream; this publication does not commit or push either those commits or the
new documents.

## Static coverage

| Area | Evidence inspected | Coverage and limits |
| --- | --- | --- |
| Supplier lifecycle, identity, validation | `app/Services/VendorService.php`; `app/Models/Vendor.php`; web/API `VendorsController.php`; web/API supplier requests; supplier migration | CRUD and deletion paths read; no live-record or actual-constraint assessment |
| Supplier UI | `resources/js/Pages/Vendors/Create/Index.vue`; edit form and list excerpts; contacts component located | Registration fields, state choices, and form submissions traced; no browser/design audit |
| Offer identity, mutations, and permissions | `app/Services/CatalogService.php`; `app/Models/Catalog.php`; `CatalogController.php`; catalog and API requests; `Api/VariantsController.php`; `PermissionsEnum.php`; web/API routes | Web/API asymmetries and list synchronization traced; not an exhaustive security assessment |
| Offer units and representation | Catalog migration; `CatalogResource.php`, `CatalogVariantResource.php`, `VendorCatalogResource.php`; `VariantService.php` vendor-catalog query | Base-unit/null representation and per-unit offers reviewed; existing stored constraints not checked |
| Offer UI and comparison | `CatalogEntryForm.vue`; product-picker logic; catalog list/show excerpts; `VendorComparisonRow.vue` | Commercial fields, immutable UI selection on edit, and API search traced; UI-disabled inputs are not backend guards |
| Replacement references and history | `ReplacementCostService.php`; `PriceReviewService.php`; `PurchasePriceHistoryService.php`; `PricingRecommendationService.php`; `ProductVariantService.php:200–244`; inventory pricing components | Selection, refresh, outdated flags, history names, and pricing suggestions traced; full alerts/store policy deferred |
| Purchase boundary | Purchase store/update/approval requests; `ValidatesPurchaseOrderItems.php`; `PurchaseOrderService.php` creation/approval/closure excerpts; purchase-line model and migration; purchase resource | Offer references, MOQ, approval publication, and current-name display reviewed; not a complete purchase baseline |
| Tests | `tests/Feature/Vendors/VendorCrudTest.php`; `VendorDeletionGuardTest.php`; `tests/Unit/Models/VendorTest.php`; `tests/Feature/CatalogTest.php`; replacement-pricing excerpts; purchase-validation assertions located | Read or located only; several assumptions are stale, and none were executed |
| Historic documents | Phase-4 supplier/offer/catalog overviews and PRD purchasing excerpts | Evidence only; hard/soft deletion, permission names, and listing descriptions conflict with current code |

Unless otherwise qualified, paths above are repository-relative. Coverage is
bounded; reading a file or locating a test does not establish complete behavior
or successful execution.

## Owner decisions and catalog reconciliation

1. Supplier inactivity is temporary; archiving is permanent commercial retirement
   with audit retention. Delete only when no offers or operations exist.
2. Supplier normalized-name reservation includes inactive/archived records.
   Email remains optional and unique. Historical queries show corrected names,
   with an audit trail rather than replacement supplier identities.
3. Saved referencing operations, including drafts/cancelled records, protect
   offer existence and supplier/variant/unit identity. Commercial edits apply to
   future operations without rewriting previous conditions.
4. Reference selection is always manual, even with one available offer. Approval
   does not switch the reference. A selected valid catalog-price change refreshes
   cost automatically, never selling price.
5. Supplier retirement, offer/unit deactivation, and 60-day price expiration clear
   the current reference and usable cost and generate an inventory alert. Do not
   retain the old amount as a usable reference or pick a substitute automatically.
6. Explicit same-price confirmation renews validity per offer. Editing notes or
   another offer does not. Outdated prices alone do not block initiating purchases;
   zero catalog prices remain ineligible under the product-catalog baseline.
7. Supplier defaults for payment are mandatory, initialize new offers only, and
   remain overridable per offer. MOQ is expressed in purchase units; delivery
   lead time is advisory.
8. The owner deliberately revised the old **default-unchecked** catalog-update
   option to **default-checked**. Updating remains optional and occurs on approval.
   Both approval and catalog-edit permissions are required even when unchecked.
9. Supplier/offer CRUD permissions remain separate. Creation must not silently
   edit, and list editing must not silently delete without the respective grants.

The product-catalog baseline and CAT-06 are reconciled in this publication;
their old checkbox default and unresolved initial-selection statement are not
parallel competing requirements. Decisions 0010–0013 record these choices in
Worktree Decisions without rewriting prior decision histories.

## Gap register and approved initial outcomes

These are bounded outcomes, not implementation steps or an authorized schedule.
Initial priority and preparation were approved in the interview and may be
revisited during whole-system discovery. All execution remains on hold.

### G-SUP-01 — Supplier normalized identity and corrected historical names

- Priority: **P1**; preparation: **Ready for proposal**.
- Classification: identity/validation correction.
- `app/Http/Requests/Vendors/StoreVendorRequest.php:24–25` validates required
  name without uniqueness and optional unique email; update and API requests
  have the same name gap. The supplier migration indexes name without uniqueness.
- Purchase resources use current supplier names (`PurchaseOrderResource.php:48–50`);
  `PurchasePriceHistoryService.php:15–18` and
  `PriceReviewService.php:65,80–83` display stored event names.
- Acceptance: normalization and reservations on all write paths, unchanged
  optional-email uniqueness, auditable correction and consistent historical
  display. Do not erase original audit evidence to change presentation.
- Dependencies: preserve historical relationships from G-SUP-02. Assess existing
  records only under separately authorized access; no cleanup is authorized.

### G-SUP-02 — Supplier and offer historical protection and actual-action grants

- Priority: **P1**; preparation: **Needs investigation**.
- Classification: historical-integrity and authorization correction.
- Web supplier deletion uses `VendorService.php:76–86`; API deletion calls the
  model directly (`Api/VendorsController.php:82–88`). Declared purchase/reception
  foreign keys may block some deletions; this was not reproduced.
- `CatalogService.php:270–275` deletes offers without referencing-operation guards.
  `UpdateCatalogRequest.php:30–44` accepts identity changes without historical
  checks. UI-disabled selection does not protect alternate clients.
- `CatalogService.php:51–80` can update via a create/upsert path or remove offers
  omitted from edited lists. The create request grants creation, and variant-list
  synchronization grants editing, without requiring all actual-action grants.
- Nested vendor/catalog routes (`routes/web.php:264–269`) and controller
  methods (`CatalogController.php:120–151`) have no explicit parent-offer
  consistency check in the inspected paths. This is a consistency/security
  investigation, not evidence of tenant isolation failure.
- Web catalog requests check unit existence only; the API save request additionally
  checks variant ownership, purchase type, and active unit status
  (`Api/Vendors/SaveVendorCatalogRequest.php:47–64`).
- Acceptance: preserve used offers and supplier identity, reject historically
  protected reassignment/deletion on every entry point, require actual-action
  permissions, and keep route/payload/unit identities consistent. Permissions
  never override history guards.
- Dependencies: purchasing, receipt, inventory, and catalog-unit reference
  inventory; actual constraints and concurrent writes require investigation.
  Coordinate with CAT-02/#3 and CAT-03/#4 without duplicating unit-conversion work.

### G-SUP-03 — Offer freshness and invalid-reference clearing

- Priority: **P1**; preparation: **Needs discovery**.
- Classification: missing freshness/alert functionality and reference correction.
- Catalog storage has a manual `is_outdated` flag and general timestamps but no
  dedicated price-confirmation date. `ReplacementCostService.php:111–117` manages
  the manual flag; no 60-day process was found in inspected paths.
- `PriceReviewService.php:30–31` marks retired references outdated but evaluates
  the retained cost. `ReplacementCostService.php:96–102` retains cost for an
  inactive/outdated selected offer; catalog deletion clears the selected ID but
  retains the cost. Supplier update has no reference-clearing action.
- Acceptance: independent 60-day price confirmation, same-price renewal,
  retirement/expiry clearing both selected reference and usable current cost,
  retained audit history, inventory alert, no substitution, no selling-price
  mutation. A refreshed unselected offer is not automatically selected.
- Dependencies: CAT-06/#7 selection/catalog refresh boundary; complete Inventory
  discovery for alert visibility/store scope and time semantics.

### G-SUP-04 — Mandatory supplier default payment condition

- Priority: **P2**; preparation: **Ready for proposal**.
- Classification: commercial-configuration improvement.
- `Vendor.php:26–35`, supplier requests/migration, and create/edit forms do not
  define a supplier payment default. Offer requests/form already support
  immediate/credit/both, with offer-level optional values.
- Acceptance: mandatory supplier default and translated helper, editable
  initialization of new offers only, no propagation into existing offers.
- Dependencies: G-SUP-02 offer-write paths; existing-record strategy must be
  approved separately, not filled with an invented payment default.

### G-SUP-05 — Purchasing/catalog-reference integration, tracked in CAT-06

- Priority: **P1**; preparation: **Needs discovery**, retained from CAT-06/#7.
- Classification: pricing correction and purchasing improvement.
- Do not create another issue for this outcome.
- `CatalogService.php:157–169` auto-selects a sole offer; pricing-form initialization
  also preselects a sole eligible offer (`PricingTab.vue:34–42`).
- `ReplacementCostService.php:44–64` publishes the approved line price and
  changes the supplier reference. `ApprovePurchaseOrderRequest.php:15` checks
  only purchase approval, and contains no catalog-update choice.
- Acceptance extends CAT-06: manual selection, default-checked optional update
  at approval, both permissions even if unchecked, catalog-only replacement cost,
  unchanged selling prices and existing operation conditions.
- Dependencies: G-SUP-03; complete purchasing discovery for discounts,
  same-offer conflicting prices, cancellation, and approval concurrency.

## Regression evidence and missing verification

- Supplier tests cover CRUD, optional-email uniqueness, contact JSON, and web
  deletion guards. They do not establish the newly approved identity, default,
  reference, and actual-action authorization rules.
- `VendorCrudTest.php:117–148` expects creation to redirect to the supplier list;
  `VendorsController.php:60–64` currently redirects to its offer catalog.
- `CatalogTest.php:33–110` expects `catalog` props where the current controller
  returns `variants`; several mutations reference absent `catalog.store`,
  `catalog.update`, and `catalog.destroy` routes. This is static incompatibility,
  not a reported executed failure.
- `ReplacementPricingTest.php:78–107,245–256` expects approval/sole-offer automatic
  selection, which conflicts with approved manual selection. Other tests cover
  normalization and catalog refresh that should be preserved.
- Coverage must include create/edit-only/delete-only grant combinations, no
  history bypass via list synchronization, stale references and same-price
  confirmation, name corrections in historical views, and old operation
  completion. Actual execution requires an isolated test environment.
- Regression belongs to each bounded outcome, not a duplicate generic testing
  issue. Mandatory implementation skills: `laravel-best-practices`,
  `pest-testing`, `vue-best-practices`, and `inertia-vue-development`; for interface
  and styling changes also use `impeccable`, `ui-ux-pro-max`, and
  `tailwindcss-development` when their triggers apply.

## Open questions and deferred coverage

1. **Purchasing refinement:** subsequent owner-approved
   [purchase-order discovery](../purchase-orders/discovery.md) resolves publication
   before discounts, one row per offer, checked same-price renewal versus
   unchecked non-confirmation, no reversal on cancellation/removal, correction
   publication, and express confirmation before intervening catalog overwrites.
   Approval timing and dual permissions remain unchanged. Idempotency, retry
   mechanics and concurrency guarantees still need investigation. The PO-01–PO-05
   results own purchase-specific gaps; CAT-06 remains the shared publication outcome.
2. **Time and alerts:** exact 60-day clock/boundary and timezone, process timing,
   alert/store visibility and lifecycle, existing offers lacking confirmation
   dates, and permission/audit presentation for explicit confirmation. The
   business duration is fixed at 60 days, not an approved configurable setting.
3. **Existing records:** normalization collisions, missing payment defaults,
   duplicate base-unit offers, actual foreign keys, and transition policies.
   MySQL nullable compound uniqueness requires review; no deployed-data
   inventory, backfill, deletion, or default assignment was authorized.
4. **Remaining commercial/lifecycle edges:** purchase discovery confirms original
   saved MOQ/terms, no direct MOQ exception (change the supplier catalog first),
   positive negotiated normal prices and zero net amounts through discounts.
   Partial payments, erroneous-record voids and delivery settlement are now
   bounded purchase requirements, not a full accounting baseline. Archive reversal,
   unused-offer identity changes and detailed credit/accounting remain unresolved.
5. **Other modules:** complete receipts, lots, stock, sales/POS, returns,
   accounting, reporting, integrations, and exhaustive security/performance/UI
   review remain deferred.

## Backlog publication

Subsequent owner-approved [Inventory discovery](../inventory-lots/discovery.md)
resolves the sixty-day boundary as the start of confirmation-date-plus-sixty-days
in the business timezone, and missing-reference scope as active historically
stocked variants in assigned stores, with new active variants additionally visible
to administrators. Missing references persist until manual valid selection;
Reviewed is only for cost-change notices. SUP-03/#15 retains ownership, with
legacy confirmation dates and process/authorization mechanics still requiring
investigation. Renewing a cleared offer does not reselect it automatically.

Subsequent owner-approved [purchase-reception discovery](../purchase-receptions/discovery.md)
defines partial receiving, lot/date validation, store scope and terminal receipt
history. It preserves original-condition completion after supplier/offer/unit
retirement and introduces no catalog/reference publication on receipt. SUP-02
retains historical offer/identity protections; no duplicate supplier outcome is
created. Full stock adjustment, return and accounting workflows remain deferred.

The owner approved four new bounded outcomes and the extension of CAT-06.
GitHub Issues owns acceptance and dependencies; the private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns ongoing priority/preparation/status. Repository issues are public.
All outcomes remain Backlog with `execution:on-hold`.

| Outcome | Public issue | Gaps | Initial priority | Initial preparation |
| --- | --- | --- | --- | --- |
| SUP-01 — Supplier normalized identity and corrected historical names | [#13](https://github.com/crcesar15/sales-management/issues/13) | G-SUP-01 | P1 | Ready for proposal |
| SUP-02 — Supplier/offer history and actual-action authorization | [#14](https://github.com/crcesar15/sales-management/issues/14) | G-SUP-02 | P1 | Needs investigation |
| SUP-03 — Offer freshness and invalid-reference clearing | [#15](https://github.com/crcesar15/sales-management/issues/15) | G-SUP-03 | P1 | Needs discovery |
| SUP-04 — Required supplier payment default | [#16](https://github.com/crcesar15/sales-management/issues/16) | G-SUP-04 | P2 | Ready for proposal |
| CAT-06 — Purchasing/catalog-reference integration, existing issue updated | [#7](https://github.com/crcesar15/sales-management/issues/7) | G-SUP-05, G-CAT-04 | P1 | Needs discovery |

This is a publication snapshot, not a second live backlog. Issue deduplication
found the existing CAT-06 integration outcome and no pre-existing SUP outcomes.
The publication created four issues, added them to the existing private Project,
and updated CAT-06 without changing its execution/preparation/priority fields.
Three new outcomes are P1 and one is P2; two are Ready for proposal, one Needs
investigation, and one Needs discovery. All four and CAT-06 were read back as
Backlog with `execution:on-hold`; the Project now contains 15 items. References
express coordination, not automatically enforced GitHub blocking relationships.

No scoped OpenSpec change, `tasks.md`, duplicate Kanban/Todo items, implementation,
commit, push, or archive is created by this publication.

## Executed publication checks

- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  two specifications, zero failures. Long-requirement messages are informational.
- `npx --no-install openspec list --specs --json` recognized `product-catalog`
  with 30 requirements and `supplier-offers` with 18 requirements.
- `git diff --check` passed for tracked changes; newly created Markdown was also
  checked separately for whitespace and scenario structure.
- GitHub issue/Project readback confirmed the four new open issues, correct
  priority/preparation, on-hold labels, and Backlog status. CAT-06 retains P1 and
  Needs discovery and contains the revised checkbox/selection/authorization rules.
- These checks establish document/backlog publication, not application conformity.
  No application tests, browser transactions, migrations, or data access were run.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Supplier/Offer agreements and
Audit interfaces without altering prior specifications or execution status:

- **Confirmed Supplier/Offer scope and boundaries:** Normalized supplier
  identity and corrected historical display (`SUP-01/#13`); action-specific
  offer authorization across create, edit, and sync paths and protected offer
  history (Punto 30, `SUP-02/#14`); 60-day offer freshness in business timezone
  and invalid-reference clearing (`SUP-03/#15`, coordinated with `CFG-05/#62` and
  `CAT-06/#7`); and mandatory supplier default payment condition for new offers
  (`SUP-04/#16`).
- **Audit interface (`AUD-01/#37`–`AUD-04/#68`):** Auditors with
  `activity_log.view` retain visibility of recorded purchase-price/cost changes
  without separate cost masking, while new entries retain event-time supplier
  and offer labels (`AUD-03/#67`) and deduplicated CRUD/action recording
  (`AUD-04/#68`) without changing supplier permissions or workflows.

All Supplier/Offer outcomes remain `Backlog` with `execution:on-hold`; this
review does not authorize application edits, operational data/log access,
mutating tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
