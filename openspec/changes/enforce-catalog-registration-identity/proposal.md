# Proposal

## Why

Catalog writes do not consistently enforce the minimum product information and unique identities already approved for [CAT-01 (#2)](https://github.com/crcesar15/sales-management/issues/2). Ambiguous identities make it harder to distinguish products and variants without compromising historical references.

## What Changes

### Owner-confirmed outcome

- Require a valid name, brand, at least one category, and base unit after registration or any applicable product edit. An incomplete existing product must be completed before an ordinary edit can save, even if the requested change only corrects the description. Preserve historical brand and base-unit protections.
- Enforce name-and-brand uniqueness across active and recoverably deleted products. Ignore case, accents, surrounding whitespace and repeated internal whitespace for comparison only; preserve display spelling.
- Keep identifier and barcode optional and enforce global uniqueness independently per field, including archived variants. Ignore only letter case when comparing codes; preserve stored and displayed values. Cover simple/default, selected multi-variant, manual, generated and existing variant code-edit paths where applicable. Reject conflicts without a partial save.
- **BREAKING (validation):** previously accepted incomplete registrations, edits leaving required information incomplete, and duplicate identities will be rejected. No route or response-shape retirement is proposed.

### Evidence and rollout questions

- **Observed in source:** product requests allow missing references and category removal; the original product migration indexes name without enforcing the approved composite identity. The original variant migration uniquely constrains the identifier but only indexes barcode. Barcode checks are absent on the manual creation and variant overview edit boundaries.
- **Previously reproduced, not rerun:** the [CAT-11 evidence on #2](https://github.com/crcesar15/sales-management/issues/2#issuecomment-7397474425) reports missing expected archived-barcode errors on creation and editing using synthetic in-memory SQLite. Omitted codes and the duplicate-identifier control passed. Persistence and deployed constraints were not established.
- **Unknown:** compatibility of existing data and deployed schema. CAT-11 or an equivalent separately authorized assessment must establish both before constraints are enforced. If it finds conflicts, obtain an owner decision on their disposition; this proposal approves none. See Catalog discovery G-CAT-02, G-CAT-07 and the 2026-11-28 cross-module review.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: make the existing minimum-registration, normalized product identity and optional variant code rules explicit across applicable writes and failure paths.

## Non-Goals / Exclusions

- No legacy cleanup, record merges, automatic backfills of business fields, rewriting of stored or displayed codes for comparison, or change to historical identities or operational eligibility. Code uniqueness does not ignore accents, spaces, leading zeros, or other differences beyond letter case.
- No redesign of authorization, store assignment, variant state/deletion, option generation, units, pricing, images, audit, supplier, purchasing, inventory or POS workflows. No new API or endpoint retirement.
- No list, detail, reference-catalog or application-wide redesign. This delivery is planning only; implementation, application/test/browser execution, operational data access and deployment are not authorized.

## Impact

- Existing Inertia product Create/Edit and their affected variant panels/dialogs; the Catalog code edit served through the Inventory variant Overview web route is included only for code validation and feedback. Existing lookup and auxiliary APIs are retained.
- **Progressive Module Standardization acceptance:** align the touched Catalog forms and code feedback with `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md`; align the touched requests, controller actions, services, model persistence and incremental schema work with `.opencode/rules/laravel-backend.md`. Keep adjacent screens, collection delivery and unrelated backend operations untouched.
- Acceptance example: if an archived variant holds `ABC123` as a barcode, another variant cannot save `abc123` as its barcode; the archived value remains `ABC123`. The same rule applies independently to identifiers, and otherwise valid variants can still omit both codes. Verify through the real create/edit HTTP paths and an atomic multi-variant save in an authorized isolated environment.
