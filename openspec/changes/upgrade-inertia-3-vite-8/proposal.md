# Proposal

## Why

Inertia 2 approaches the end of security support, and Vite 8 is the next supported build major. Upgrade them together while preserving existing application behavior.

## What Changes

- **BREAKING dependency upgrades:** Inertia Laravel and Vue adapters 2 to 3, Vite 7 to 8, and Laravel Vite plugin 2 to 3.
- Stage Vite first inside the same change, then both Inertia adapters, verifying each stage in an isolated copy.
- Migrate affected global event handling and compatibility configuration without changing the product's business requirements.
- Retain PrimeVue 4 (ADR 0101), Tailwind CSS 3, Axios application clients, existing app bootstrap and prior uncommitted dependency upgrades.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

None; approved specifications remain unchanged.

## Impact

Dependency manifests and lockfiles, build configuration, Inertia integration, and Dashboard refresh handling may require changes. The user authorized this coordinated upgrade, not redesign or new business features. Existing `useDashboard.ts` handles renamed `invalid` and `exception` events; ADR 0085 and `openspec/specs/dashboard-reports/spec.md` govern stale results and authority. Visual (`DESIGN.md`, `PRODUCT.md`) and structural (`.opencode/rules/vue-frontend.md`, `.opencode/rules/laravel-backend.md`) homologation applies to authorized touched screens and backend layers; preserve existing functionality and do not broaden into unrelated modules. No production access, deployment, database resets, pushes, merges, issue closure, or archive.
