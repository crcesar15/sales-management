# Tasks

Draft checklist only; do not execute while `execution:on-hold` remains. Dependencies follow the order below.

## 1. Scope and baseline — the-boss

- [ ] 1.1 Confirm plan acceptance, separate execution authorization for the exact cleanup paths and verification limits. Recheck the [design](design.md) consumer evidence (named routes, URLs, wrapper references, jobs/integrations and live contracts); stop and return to the owner before any execution phase if a required internal consumer appears. Record the Specification Seal only after review and authorization. Keep AUTH-01 and CFG-03/04/05 ownership and AUD-04 coordination as specified.
- [ ] 1.2 Record HEAD and staged, unstaged and untracked state before writes. Capture or reuse comparable pre-change repository-wide PHPStan and, for wrapper cleanup, ESLint baselines, including diagnostics on planned paths. Confirm the effective Pest environment, database connection and cache are disposable and isolated before any test execution; record checks not permitted or unavailable.

## 2. Scenario and regression tests — @murphy-tester (`pest-testing`)

- [ ] 2.1 Through the existing web HTTP routes, cover permission missing and revoked, business-wide rather than assigned-store authority, malformed payloads, mixed valid/unknown and valid/invalid entries with zero writes, out-of-group rejection, framework metadata handling and applicable parameter guards. Include a concrete enforceable rule (for example, the currency allowlist) without asserting CFG-03's deferred post-use trigger. Assert existing redirect, grouped props and applicable errors.
- [ ] 2.2 For every web group, warm key/group/shared caches and verify subsequent key, group, direct web and shared Inertia reads after success. Inject a persistence failure after an earlier write on multi-entry paths; verify no partial persisted or cached result and ordinary retry. Check single-entry failure where a group has one setting and setup/helper success and late rollback using actual outer transaction completion. Keep fixtures in the authorized test layer.
- [ ] 2.3 Add retirement coverage for absent route names and method/path registrations and for unavailable old GET and PUT URLs, even with credentials that previously authorized access; verify no management data or setting changes and continued authorized web management. In `tests/Feature/ApiSortDirectionTest.php`, remove only `api.v1.settings` from the two shared datasets; keep permissions, purchase orders and brands coverage and assertions intact. Run the permitted focused Pest suite and the remaining API sort regressions in the environment checked in 1.2. Report expected pre-fix failures and hand the test diff to the-boss for the Test Contract Seal before implementation; later agents do not edit tests.

## 3. Scoped backend — Alan (`laravel-best-practices`)

- [ ] 3.1 After the Test Contract Seal, enforce admission rules via authorized Form Requests, the thin final web controller and `SettingsService`. Preserve the existing web route, response and grouped prop contracts. Verify with 2.1; preserve all applicable account/parameter guards.
- [ ] 3.2 Implement the shared transaction and commit-aware key/group/shared cache invalidation; preserve direct reads and internal setup/helper behavior. Document the handoff point for AUD-04 group-write audit evidence without inventing its event contract. Verify with 2.2; no `database/`, unrelated modules or UI writes.
- [ ] 3.3 Remove only the Settings registrations/import in `routes/api.php` and their exclusive `app/Http/Controllers/Api/SettingsController.php`. Keep all other API routes, shared resources/services and existing API authorization until removal. Verify with 2.3 and an exact route-registry check; deliver both removals and the reliability fix together, without interim API exceptions.
- [ ] 3.4 After PHP changes, rerun the sealed suite and check exact authorized changed PHP paths with non-fixing `vendor/bin/pint --test` and `vendor/bin/phpstan analyse`, plus comparable repository-wide PHPStan. Verify the deleted controller and its references are gone rather than linting a nonexistent file. Apply the existing-lint-debt rule from the 1.2 baseline. Record command, revision/working state, environment, exit code and diagnostic delta for the Layer Implementation Seal.

## 4. Wrapper-only frontend cleanup — @picasso-frontend (`vue-best-practices`)

- [ ] 4.1 Once separately scoped at 1.1 and after the test seal, remove only the orphaned `resources/js/Composables/useSettingClient.ts`; verify no remaining imports or calls and no changes to the Settings screen, shared client or types. Stop if an active caller appears. Coordinate delivery with the API removal, not as a release that leaves a broken wrapper.
- [ ] 4.2 Run non-fixing ESLint for any authorized changed frontend files that still exist and comparable repository-wide ESLint against 1.2, plus `npm run type-check`. For the deleted file, verify removal and references instead of linting it. Apply the existing-lint-debt rule and record results as in 3.4. No screen change, visual redesign or independent visual gate for wrapper-only cleanup.

## 5. Independent verification — @dr-house-verifier (`openspec-verify-change`)

- [ ] 5.1 Independently verify both names and method/path registrations are absent and the old URLs are unavailable over HTTP to an otherwise eligible manager, with no settings disclosure or mutation. Verify unaffected API routes, preserved authorized Inertia behavior and the transaction/cache and setup checks; confirm the AUD-04 handoff and Progressive Module Standardization on scoped backend layers. Compare tracked, staged and untracked test paths with the Test Contract Seal. Confirm no database or Vue screen changes and no frontend changes beyond authorized wrapper cleanup.
- [ ] 5.2 Reuse comparable evidence from 1.2, 3.4 and 4.2; rerun only missing or affected checks where expressly permitted. Report verdict, commands, environment, exit codes and unexecuted checks. The-boss may seal final verification only on PASS with evidence-backed tasks; no push, merge, closure or archive by inference.
