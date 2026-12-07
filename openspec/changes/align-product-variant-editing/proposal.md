# Align product variant editing

## Why

Product Create already lets catalog editors define options inline and pick the combinations they actually sell. Edit should feel familiar without making an editor guess whether a checkmark stages a value or saves it immediately.

## What Changes

**Owner-confirmed outcome**

- Align **Add option**, inline value ✓/×, and the combination picker across the dedicated Product Create and Edit pages. Create remains draft-only until final **Save**; preserve its sparse/manual fallback, draft retention, errors and redirects as verified for CAT-01.
- Keep Edit save-per-action. On a new eligible option, ✓ only stages an initial value and **Save option** persists the option and its initial values. On a saved eligible option, ✓ explicitly saves one appended value. Label the difference where the editor acts. The inline × only cancels the pending input.
- In Edit, show saved combinations as **Already exists**, not selectable. An editor can select one missing complete combination and explicitly add it through existing manual add. The saved variant table remains the management surface.
- Example: with Rojo/S already saved, append M to Talla if needed, without creating a variant. Select Rojo/M and explicitly add it. Check persisted data: only Rojo/M is new; Rojo/S keeps its ID, values and existing data.

**Code observations, not acceptance evidence**

- Create already uses inline option/value entry and a bounded map with manual fallback. Edit currently stages and saves new options, but its saved-option value field does not wire a persistent append. Edit provides manual variant entry and a separate generation action.
- The existing stores are reusable only where their server contracts are established. In particular, the inspected saved-value route does not establish option-to-product ownership, and the option store does not establish eligibility against the approved structure and conversion locks. See the activation gates in `design.md`.

**Open acceptance evidence**

- Before enabling each proposed Edit action, verify its existing permissions, scope, state guards, error handling and destination through the actual Web path on disposable data. Missing guards are prerequisites, not approval to change the store. Defer the affected activation and return the smallest proposed prerequisite for owner approval if required; no new product choice is assumed.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `product-catalog`: Add an Edit-specific requirement that applies the existing combination completeness, variant identity and used-option protection rules. Do not modify the requirement also amended by the open CAT-01 Create delta.

## Non-Goals / Exclusions

No batch submission, generate-all substitute, unified Edit Save, automatic generation, map deletion, existing generation removal or redefinition, new permission or mutation/redirect semantics, API migration, schema/data work, or unrelated redesign or restructuring. No operational rollout or live data access. This is a CAT-01 #2 follow-up for review only, not a readiness or status change or authorization to publish or implement.

## Impact

**Progressive Module Standardization acceptance:** Apply `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md` to the touched product option editor and combination picker in Create/Edit, and to the saved-variant panel or contextual manual add only where integrated. Preserve the dedicated form layout and existing management controls; do not impose the standalone Catalog list blueprint on an embedded table. Apply `.opencode/rules/laravel-backend.md` to any separately authorized, strictly required Web store-layer hardening only; retain current channels, consumers and contracts. No backend changes are presumed. Local Create regression and route qualification use verified disposable fixtures and do not depend on MariaDB rollout.
