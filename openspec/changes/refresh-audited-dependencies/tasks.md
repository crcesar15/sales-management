# Tasks

## 1. Dependency resolution

- [x] 1.1 Declare PHP 8.5 as the Composer minimum, resolve the patched Laravel 13 and Guzzle 7 releases and affected transitive packages, then run `composer validate`, `composer check-platform-reqs`, and `composer audit --locked`. Record any remaining advisory and what blocks remediation.
- [x] 1.2 Confirm through tracked source and configuration that the unrelated `tailwind` package is unused. Remove it and update compatible audited npm packages under Node 22; use `npm ci`, `npm ls`, and `npm audit` to verify the resulting tree, including removal of the affected Lodash chain. Record what remains and distinguish app dependencies from build and disabled tooling.

## 2. Regression verification

- [x] 2.1 Verify a clean install of both lockfiles on PHP 8.5 and Node 22. Run `composer lint`, `npm run lint`, `npm run type-check`, and `npm run build`; confirm the manifest includes the app, login, and Sass entries.
- [x] 2.2 Use the Pest testing skill for database-backed or browser verification. Run existing checks for login, authorized admin lists, POS and API on an isolated test database; inspect failures against the pre-change baseline and document any checks the environment cannot support. Do not reset a database or use production data.
- [x] 2.3 Verify Option A acceptance: no application screens or controller, service, request, or resource layers were changed. Check representative admin, POS, and login behavior against `DESIGN.md`, `PRODUCT.md`, and the frontend and backend rules as the isolated environment permits. Report what was reproduced and what remains unverified.

## Verification results

- Composer: clean install, manifest validation, platform checks on PHP 8.5.4, and lockfile audit passed. No Composer advisories remain.
- npm: clean install and dependency tree verified on Node 22.22.2. `tailwind` and its Lodash chain are absent; Tailwind CSS remains at 3.4.19. The audit went from 60 to 16 findings, with none critical. The four non-dev findings are Vue I18n 9 and its Intlify packages; remediation requires the separately scoped Vue I18n upgrade. The other 12 trace to the disabled PrimeVue MCP dev dependency, whose pin and override were left intact.
- Build and static checks: type-check and production build passed. The build manifest includes the app, login, and Sass entries. `composer lint` and `npm run lint` still exit nonzero: PHPStan reports the same 1,425 diagnostics and ESLint reports the same 25 errors and 5 warnings as the pre-change baseline.
- Pest: the guest redirect, authorized admin list, authorized POS page, and POS session API checks exited successfully with deprecation notices (28 assertions) on in-memory SQLite. The three related test files produced the exact same results before and after: 35 tests reported deprecations, and one Brands soft-delete listing assertion failed (164 assertions). MySQL behavior was not exercised.
- Browser: the OpenChamber provider was unavailable. In headless Chrome against isolated SQLite with a synthetic user, login succeeded, the Brands table rendered at 1280 × 900, and the POS main region rendered at 1024 × 768 with reduced motion enabled. No uncaught page errors were reported. This was a smoke check; dark mode, additional layouts, and visual parity were not assessed. Application screens and backend layers are unchanged.
