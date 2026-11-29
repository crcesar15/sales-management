# Design

## Context

The build workflow (`.github/workflows/deploy.yml`) uses PHP 8.5 and Node 22. ADR 0100 establishes PHP 8.5 as the project baseline for this change; it does not attest to the production serving runtime.

## Goals / Non-Goals

- Resolve patched packages on the agreed runtimes and keep the dependency diff focused on affected packages and their dependency trees.
- Preserve existing app entry points, business rules, visual design, and module structure. Do not migrate frameworks or modify application code in this change.

## Decisions

- Retain current major versions and use targeted resolution. Cover Laravel and Guzzle first, including affected transitive PHP packages; on npm cover Axios, Vue, Vite 7, PostCSS, and other audited dependencies where a compatible resolution is available. A blanket major update would combine security remediation with unrelated migrations.
- `vite.config.ts` loads `tailwindcss`, whereas npm traces vulnerable Lodash versions through the unrelated `tailwind` package. Verify tracked consumers and build both Vue entries after removing only `tailwind`; do not change Tailwind CSS configuration.
- Separate runtime findings from build-only or disabled-tooling findings. Keep the PrimeVue MCP disabled and report its remaining advisories and pin constraints without changing that integration.
- Option A: preserve `DESIGN.md` and `PRODUCT.md` visual behavior and the layer boundaries in `.opencode/rules/vue-frontend.md` and `.opencode/rules/laravel-backend.md`. This dependency-only change does not directly touch any screen, controller, request, service, or resource; regressions requiring changes to those layers require an approved scope adjustment.

## Risks / Trade-offs

- A compatible version range does not prove application compatibility → check clean installs, the production asset build, static checks, and established regression scenarios.
- Tests may assume MySQL semantics → run only with a verified isolated database; report unsupported checks if only SQLite is available, without touching operational data.
- Advisories may require a later major → list remaining findings by package, context and remediation rather than using a forced update.

## Migration Plan

Verify in an isolated local environment. A future release should ship the matching PHP dependencies and built assets together. No schema change is expected; rollback is to the previous application release with its matching assets and dependency locks. Production release and access are outside this change.
