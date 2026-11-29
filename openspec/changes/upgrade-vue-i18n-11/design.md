# Design

## Context

`resources/js/app.ts` initializes Composition API mode, loads English and Spanish messages, and connects `i18n.global.t` to Yup. `useUserPreferences.ts` switches the global locale. The code falls back to `VITE_APP_FALLBACK_LOCALE` or `en`; preserve this observed behavior rather than assuming the project instruction's stated fallback.

## Goals / Non-Goals

Upgrade the translation library while preserving localized output, configured fallback, user preferences and validation behavior. Do not alter the visual design, approved business behavior, database, PrimeVue 4, or other framework major versions.

## Decisions

- Use patched Vue I18n 11 with existing Composition API and message files. Compare English and Spanish interpolation, pluralization, fallback and Yup errors to the v9 baseline; do not infer these outcomes from package documentation alone.
- The prior dependency refresh is uncommitted and must remain intact. Resolve and verify in an isolated copy first; update only the necessary manifest, lockfile, and shared i18n integration files. Do not modify screens or backend module layers without additional approval.
- Verify against `DESIGN.md`, `PRODUCT.md`, `.opencode/rules/vue-frontend.md`, and `.opencode/rules/laravel-backend.md` within this boundary. Representative login, admin and POS browser checks are regression evidence, not proof of full homologation.

## Risks / Trade-offs

- Translation compiler or TypeScript differences may alter rendering → compare outputs and compile before shipping.
- Audit may still report disabled PrimeVue MCP tooling findings → identify remaining findings rather than altering that pin.
- Global integration regressions can cross modules → browser-test representative workflows using isolated synthetic data and report unverified flows.

## Migration Plan

Install from the current approved lockfile in a disposable copy, compare behavior before and after, and retain matching prior manifest and assets for rollback. Deployment and production access are excluded.
