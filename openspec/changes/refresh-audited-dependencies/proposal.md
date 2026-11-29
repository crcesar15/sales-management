# Proposal

## Why

The committed dependency locks include versions flagged by Composer and npm audits. The PHP requirement also advertises 8.3 even though the existing Composer lock cannot install on it.

## What Changes

- **BREAKING (runtime declaration):** Set PHP 8.5 as the supported minimum for this refresh, as selected by the owner. Verify assets with Node 22, matching the deployment build workflow.
- Refresh the audited runtime and build dependencies within existing major versions and constraints where compatible.
- Remove the unrelated npm `tailwind` library if source inspection and the clean build confirm it is unused. Keep the `tailwindcss` framework and its configuration.
- Report remaining audit findings and compatibility blockers. Separate Vue I18n, Inertia, Vite, PrimeVue, and Tailwind CSS major migrations from this change.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

None. Application behavior and approved business requirements are unchanged.

## Impact

Scope: `composer.json`, `composer.lock`, `package.json`, and `package-lock.json`. Existing login, admin, POS, and API paths receive regression verification through the current entry points. Option A acceptance: preserve the visual baseline (`DESIGN.md`, `PRODUCT.md`) and structural conventions (`.opencode/rules/vue-frontend.md`, `.opencode/rules/laravel-backend.md`); no screens or module layers are authorized for direct edits or refactoring.

The build workflow declares PHP 8.5 and Node 22; Hostinger's serving runtime remains unverified. No production access, deployment, database reset, commit, or push is in scope.
