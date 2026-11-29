# Proposal

## Why

Vue I18n 9 is end-of-life and its dependency tree has four npm runtime audit findings. Upgrade to the supported v11 line without changing product behavior.

## What Changes

- Upgrade `vue-i18n` and its lockfile dependencies to a patched 11.x release, preserving the uncommitted dependency refresh.
- Preserve locale selection, configured fallback, translations and Yup validation messages; make only compatibility changes needed for the upgrade.
- Keep PrimeVue 4 and the existing Inertia, Tailwind, and UI theme versions.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

None. This change preserves existing behavior rather than defining new business requirements.

## Impact

The integration in `resources/js/app.ts` and `resources/js/validations/yupLocale.ts` serves authentication, admin and POS screens; avoid modifying screens and backend layers. Option A acceptance: preserve the visual baseline in `DESIGN.md` and `PRODUCT.md` and structural rules in `.opencode/rules/vue-frontend.md` and `.opencode/rules/laravel-backend.md`; any needed screen or backend changes require separate authorization. Test on isolated synthetic data, without production access, database resets, deployment, commits, or pushes.
