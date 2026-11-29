# Design

## Context

`vite.config.ts` builds the application, login, and Sass entries with local TLS/HMR options. `resources/js/Composables/useDashboard.ts` uses Inertia 2 global failure events and an XHR response URL to identify loss of access. No project `config/inertia.php` is present. The upgrade guide changes those events and the server config shape; the built-in transport also changes from Axios. Existing manifests and lockfiles include uncommitted approved upgrades.

## Goals / Non-Goals

Maintain behavior across navigation, authorization, errors, validation, uploads and current design. Preserve prior uncommitted work, PrimeVue 4, Tailwind 3, the existing bootstrap and Axios API clients. Do not add SSR, rewrite screens, modify business rules, or publish vendor files blindly.

## Decisions

- Verify Vite 8 with Laravel Vite plugin 3 in a disposable copy first, retaining Inertia 2; then upgrade both Inertia adapters together and rerun verification. This helps locate regressions without splitting the owner-approved outcome.
- Inspect new Inertia HTTP response and event contracts empirically. Replace Dashboard failure listeners with v3 equivalents while preserving five-minute visible-tab polling, manual refresh, stale-result signaling, and non-disclosure on lost authority or redirects to login. Follow ADR 0085 and `openspec/specs/dashboard-reports/spec.md`; a name-only rename is insufficient if response objects differ.
- Preserve API Axios clients and their interceptors. Inspect v3 defaults and application transport handling; verify CSRF, 401/403, redirects, validation errors, request cancellation, partial reloads and multipart uploads.
- Inspect root Blade and v3 defaults before adding config; use isolated publishing or vendor source review, never `--force` over existing files. Preserve build entries and relevant Vite aliases and local development behavior.
- Progressive Module Standardization: changes to Dashboard's shared integration are limited to migration compatibility; verify authorized touched screens against `DESIGN.md`, `PRODUCT.md` and `.opencode/rules/vue-frontend.md`, and touched backend layers against `.opencode/rules/laravel-backend.md`. If homologation needs additional module changes, stop and seek bounded authorization rather than expanding scope.

## Risks / Trade-offs

- Vite 8 changes bundler and browser targets; Inertia 3 targets ES2022 → report compatibility requirements and test production assets and supported browsers; do not infer the owner's browser floor.
- Inertia v3 may expose auth failures differently → test 401, 403, login redirects, offline and server errors with synthetic data, confirming protected data is not retained visibly after access loss.
- Tests and lint already have known failures in the prior refresh → compare clean baselines; do not adjust tests to hide regressions.
- Hostinger serving PHP version is unverified → do not deploy or claim production compatibility.

## Migration Plan

Use isolated synthetic data and Node 22 / PHP 8.5. Preserve prior locks and assets as a release rollback point. Deliver matching server dependencies and frontend assets together; production deployment, live data and database resets are excluded.
