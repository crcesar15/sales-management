# Proposal

## Why

Catalog writes do not consistently enforce the minimum product information and unique identities already approved for [CAT-01 (#2)](https://github.com/crcesar15/sales-management/issues/2). Ambiguous identities make it harder to distinguish products and variants without compromising historical references.

## What Changes

### Owner-confirmed outcome

- Require a valid name, brand, at least one category, and base unit after registration or any applicable product edit. An incomplete existing product must be completed before an ordinary edit can save, even if the requested change only corrects the description. Preserve historical brand and base-unit protections.
- Enforce name-and-brand uniqueness across active and recoverably deleted products. Ignore case, accents, surrounding whitespace and repeated internal whitespace for comparison only; preserve display spelling.
- Keep identifier and barcode optional and enforce global uniqueness independently per field, including archived variants. Ignore only letter case when comparing codes; preserve stored and displayed values. Cover simple/default, selected multi-variant, manual, generated and existing variant code-edit paths where applicable. Reject conflicts without a partial save.
- In configurable product Create, define options and select only the combinations to register in one editor, then save once. Defer per-variant identifiers (SKUs), barcodes and image assignments to existing authorized configuration paths. Keep general product images and the simple-product flow, including optional default codes.
- After a configurable product saves, keep the original redirect when the creator can open its destination. Otherwise return to a fresh Create form and confirm once that the product was saved and variant configuration is not accessible. Permission to edit variant details is not required to follow an otherwise authorized redirect.
- **BREAKING (validation):** previously accepted incomplete registrations, edits leaving required information incomplete, and duplicate identities will be rejected. No route or response-shape retirement is proposed.

### Evidence and rollout questions

- **Observed in source:** product requests allow missing references and category removal; the original product migration indexes name without enforcing the approved composite identity. The original variant migration uniquely constrains the identifier but only indexes barcode. Barcode checks are absent on the manual creation and variant overview edit boundaries.
- **Previously reproduced, not rerun:** the [CAT-11 evidence on #2](https://github.com/crcesar15/sales-management/issues/2#issuecomment-7397474425) reports missing expected archived-barcode errors on creation and editing using synthetic in-memory SQLite. Omitted codes and the duplicate-identifier control passed. Persistence and deployed constraints were not established.
- **Observed in the Create draft and current controller:** option confirmation, opening the map and transferring marked rows separate choices from the submitted draft. The uncommitted prototype is design evidence, not acceptance. The current redirect depends on the saved row count, not the creator's permissions, so saving can be followed by access denial.
- **Unknown:** compatibility of existing data and deployed schema. CAT-11 or an equivalent separately authorized assessment must establish both before constraints are enforced. If it finds conflicts, obtain an owner decision on their disposition; this proposal approves none. See Catalog discovery G-CAT-02, G-CAT-07 and the 2026-11-28 cross-module review.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: make the existing minimum-registration, normalized product identity and optional variant code rules explicit across applicable writes and failure paths, and streamline combination selection and post-save confirmation in configurable product Create.

## Non-Goals / Exclusions

- No legacy cleanup, record merges, automatic backfills of business fields, rewriting of stored or displayed codes for comparison, or change to historical identities or operational eligibility. Code uniqueness does not ignore accents, spaces, leading zeros, or other differences beyond letter case.
- The confirmation changes only successful configurable product Create when the original destination is not authorized. It does not change simple-product Create, rejected saves, route definitions or URLs, roles, grants, store scopes, or global UI or flash behavior. The original CAT-01 identity checks still apply.
- No changes to server-side option/generation rules, variant state/deletion, units, pricing, media ownership, audit, supplier, purchasing, inventory or POS workflows. Deferring details in Create does not remove existing code-bearing or media operations. No API changes or endpoint retirement.
- No list, detail, reference-catalog or application-wide redesign. This delivery is planning only; implementation, application/test/browser execution, operational data access and deployment are not authorized.

## Impact

- Existing Inertia product Create/Edit and their affected variant panels/dialogs; the Catalog code edit served through the Inventory variant Overview web route is included only for code validation and feedback. Existing lookup and auxiliary APIs are retained.
- The registration refinement touches configurable product Create and its local components and labels, plus `ProductController` for success routing and a Create-only notice. Edit and Inventory remain unchanged by this refinement; later configuration is a verification dependency, not new work on those screens.
- **Progressive Module Standardization acceptance:** align the touched Catalog forms, localized Create notice and code feedback with `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md`; align the touched requests, controller actions (including the permission-aware Create success response), services, model persistence and incremental schema work with `.opencode/rules/laravel-backend.md`. Keep adjacent screens, collection delivery and unrelated backend operations untouched.
- Acceptance example: if an archived variant holds `ABC123` as a barcode, another variant cannot save `abc123` as its barcode; the archived value remains `ABC123`. The same rule applies independently to identifiers, and otherwise valid variants can still omit both codes. Verify through the real create/edit HTTP paths and an atomic multi-variant save in an authorized isolated environment.
- Create example: for Color Rojo/Gris × Talla S/M/L, select Rojo/S and Gris/M and save exactly two variants, with their codes and image assignments unset. A creator who can open Product Edit still goes there; a creator who cannot sees one success notice on a fresh Create form. Verify that a rejected save keeps both choices and that a separately authorized user can configure the saved variants later without expanding access.
