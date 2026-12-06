# Proposal

## Why

Catalog writes do not consistently enforce the minimum product information and unique identities already approved for [CAT-01 (#2)](https://github.com/crcesar15/sales-management/issues/2). Ambiguous identities make it harder to distinguish products and variants without compromising historical references.

## What Changes

### Owner-confirmed outcome

- Require a valid name, brand, at least one category, and base unit after registration or any applicable product edit. An incomplete existing product must be completed before an ordinary edit can save, even if the requested change only corrects the description. Preserve historical brand and base-unit protections.
- Enforce name-and-brand uniqueness across active and recoverably deleted products. Ignore case, accents, surrounding whitespace and repeated internal whitespace for comparison only; preserve display spelling.
- Keep identifier and barcode optional and enforce global uniqueness independently per field, including archived variants. Ignore only letter case when comparing codes; preserve stored and displayed values. Cover simple/default, selected multi-variant, manual, generated and existing variant code-edit paths where applicable. Reject conflicts without a partial save.
- In configurable product Create, define options and select only the combinations to register in one editor, then save once. Neither simple nor configurable Create offers interactive SKU or barcode fields or submits populated codes. Defer those details, and configurable per-variant image assignments, to existing authorized configuration paths. Keep general product images in both modes.
- After a simple product saves, keep the Inventory variant detail redirect when the creator has `inventory.view`. Otherwise return to a fresh Create form with the same one-time, localized, accessible confirmation used for configurable Create when its destination is denied. Do not require `inventory.edit` to view the detail or change any configurable destination.
- Before CAT-01 constraints are activated, require an operator-controlled, read-only health check under a verified catalog writer fence that remains in place through migration and schema verification. Block activation when a product lacks a live brand, base unit, or category. Report mixed live and soft-deleted category links separately as a warning, preserve both links, and allow activation to proceed only if there is no other blocker and the rollout prerequisites are met. This historical-data rule does not relax Create or ordinary-edit validation.
- Design the writer fence before implementing activation: a trusted database/release supervisor controls MySQL's instance-wide read-only mode, and a temporary activation account is the only permitted catalog writer during the window. The supported command checks the fence but cannot change server mode or grants. A target that cannot prove this isolation is not eligible for activation.
- **BREAKING (validation):** previously accepted incomplete registrations, edits leaving required information incomplete, and duplicate identities will be rejected. No route or response-shape retirement is proposed.

### Evidence and rollout questions

- **Observed in source:** product requests allow missing references and category removal; the original product migration indexes name without enforcing the approved composite identity. The original variant migration uniquely constrains the identifier but only indexes barcode. Barcode checks are absent on the manual creation and variant overview edit boundaries.
- **Previously reproduced, not rerun:** the [CAT-11 evidence on #2](https://github.com/crcesar15/sales-management/issues/2#issuecomment-7397474425) reports missing expected archived-barcode errors on creation and editing using synthetic in-memory SQLite. Omitted codes and the duplicate-identifier control passed. Persistence and deployed constraints were not established.
- **Observed before the simple-Create increment:** the earlier Create draft displayed and could submit simple-mode codes, and `ProductController::store` used a permission-aware Inertia flash fallback only for configurable Create, so a simple save could still be followed by access denial. This observation predates the backend (`2108b25`) and UI (`ae3cdea`) changes and their follow-ups; it does not describe this checkout or establish full CAT-01 verification.
- **Reproduced on disposable MySQL 8.4.13 at `5d6ee937`:** fresh and compatible legacy activation passed, and the concurrency suite exited 0 (7 tests, 106 assertions; deprecations reported). Direct legacy activation incorrectly accepted a product linked only to a soft-deleted category. The legacy migration also lacks live-row checks for brand and unit in source; those cases were not exercised. See the evidence and remaining checks in `design.md`.
- **Sealed, not passing:** the 20-case disposable activation contract reached its expected missing-command failures. It does not establish that MySQL denies ordinary writes during activation or that any deployed host can support the fence.
- **Unknown:** compatibility of existing data and deployed schema. CAT-11 or an equivalent separately authorized assessment must establish both before constraints are enforced. If it finds conflicts, obtain an owner decision on their disposition; this proposal approves none. See Catalog discovery G-CAT-02, G-CAT-07 and the 2026-11-28 cross-module review.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: make the existing minimum-registration, normalized product identity and optional variant code rules explicit across applicable writes and failure paths; require a catalog health check for supported constraint activation; streamline configurable combination selection, defer codes in both Create modes, and confirm a successful save when the existing destination is not authorized.

## Non-Goals / Exclusions

- No legacy cleanup, record merges, automatic backfills of business fields, rewriting of stored or displayed codes for comparison, or change to historical identities or operational eligibility. Code uniqueness does not ignore accents, spaces, leading zeros, or other differences beyond letter case.
- The simple-Create refinement changes only code entry and submission on the form, and the successful redirect when the creator lacks `inventory.view`. It does not change configurable destinations, rejected saves, route definitions or URLs, roles, grants, store scopes, global UI or flash behavior, or the original CAT-01 identity checks.
- No changes to server-side option/generation rules, variant state/deletion, units, pricing, media ownership, audit, supplier, purchasing, inventory or POS workflows. Deferring details in Create does not remove existing code-bearing or media operations. No API changes or endpoint retirement.
- No list, detail, reference-catalog or application-wide redesign. The owner approved this bounded simple-Create refinement in **Plan del alta simple · CAT-01**. This artifact revision is planning only; it does not itself authorize broader CAT-01 work, operational data access or deployment.
- The activation refinement does not change any existing migration, HTTP channel, screen, permission, assigned-store scope, or reference retirement policy. It authorizes no implementation, repair, live assessment, or rollout.
- This plan update does not authorize test edits or runs, database account or mode changes, or release configuration. The deployed host and provider controls are unverified; CAT-11 or equivalent deployed compatibility and separate rollout authorization remain required.

## Impact

- Existing Inertia product Create/Edit and their affected variant panels/dialogs; the Catalog code edit served through the Inventory variant Overview web route is included only for code validation and feedback. Existing lookup and auxiliary APIs are retained.
- The registration refinement touches product Create and its local components and labels, plus `ProductController` for success routing and a Create-only notice. The simple-Create increment needs no schema or data migration and leaves API contracts and existing HTTP acceptance of explicit valid codes unchanged. Edit and Inventory remain unchanged by this refinement; later configuration is a verification dependency, not new work on those screens.
- **Progressive Module Standardization acceptance:** align the touched Catalog forms, localized Create notice and code feedback with `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md`; align the touched requests, controller actions (including the permission-aware Create success response), services, model persistence and incremental schema work with `.opencode/rules/laravel-backend.md`. Keep adjacent screens, collection delivery and unrelated backend operations untouched.
- **Activation-only standardization acceptance:** align the scoped Laravel operator entrypoint and read-only Catalog health service with `.opencode/rules/laravel-backend.md`, preserving the existing migration and writer contracts. No UI or API layer is touched by this refinement.
- Activation example: a historical product linked to one live and one retired category produces a warning and keeps both links; a product linked only to a retired category stops activation before reconciliation or index changes. Verify both outcomes through the supported path on disposable MySQL.
- Fence example: a normal writer can change a synthetic row before the fence, but MySQL rejects the same writer during the scan, migration, and verification. Only the temporary activation account can apply the planned migration while the fence is in force.
- Acceptance example: if an archived variant holds `ABC123` as a barcode, another variant cannot save `abc123` as its barcode; the archived value remains `ABC123`. The same rule applies independently to identifiers, and otherwise valid variants can still omit both codes. Verify through the real create/edit HTTP paths and an atomic multi-variant save in an authorized isolated environment.
- Create example: for Color Rojo/Gris × Talla S/M/L, select Rojo/S and Gris/M and save exactly two variants, with their codes and image assignments unset. A creator who can open Product Edit still goes there; a creator who cannot sees one success notice on a fresh Create form. Verify that a rejected save keeps both choices and that a separately authorized user can configure the saved variants later without expanding access.
- Simple example: save a valid simple product with a general image and no codes. The creator with `inventory.view` reaches the single saved variant's detail even without `inventory.edit`; a creator without `inventory.view` sees one success notice on a fresh Create form rather than a denial. Verify the saved variant has no codes and that an authorized actor can assign them later.
