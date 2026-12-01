# Tasks

## 1. Authorization and baseline — the-boss

- [ ] 1.1 Keep execution on hold until the owner approves the plan, bounded implementation and permitted verification. Record exact revision, checkout, clean/index state, approved paths and disposable test environment; seal the approved spec before test work.
- [ ] 1.2 Before edits, capture non-fixing PHP formatting, PHPStan and ESLint baselines (commands, dependencies, configuration, revision, exit codes and diagnostics). Reuse comparable evidence for subsequent stages. Require passing checks on changed paths and zero new repository diagnostics if pre-existing debt prevents a global pass; resolve changed-path debt or stop on an incomparable baseline.

## 2. Seal scenarios — @murphy-tester (`pest-testing`)

- [ ] 2.1 Cover direct model and service creation, ordinary update, password-only and mixed replacement with synthetic values. Inspect every persisted automatic/manual entry, including full descriptions, top-level and nested properties, old/new diffs and actual generated hashes. Check event presence, replacement fact, safe siblings and absence of secrets without printing values in reports.
- [ ] 2.2 Exercise authorized initial Web HTML, subsequent Inertia responses and rendered screen with synthetic new and legacy entries. Mix credentials into descriptions, custom properties, objects/lists and both diff sides; include malformed text. Assert no secrets in complete page data or display, safe status and costs across stores, Web denial without `activity_log.view`, and unchanged historical rows. Do not require display of previously unexposed fields.
- [ ] 2.3 Map writer and Web scenarios to functional assertions and the retirement scenario to the static review in 3.5. Confirm the effective disposable connection before any Pest/browser run. Record expected pre-fix failures or explicitly unexecuted checks.
- [ ] 2.4 Before sealing, move applicable consultation assertions to the Web contract and remove obsolete audit API contract tests. Test initial and subsequent page rows/meta, applied search/event/sort and allowed pagination through the Web screen. Preserve writer and unrelated API coverage. Have the-boss seal the complete contract; implementation owners must not edit tests.

## 3. Protect writers and reader — after test seal

- [ ] 3.1 @edgar-codd-db (`laravel-best-practices`): constrain User automatic logging as in design decision 1, retaining `casts()`, safe dirty fields and a value-free replacement fact. Verify the model subset of 2.1; no schema/data changes.
- [ ] 3.2 @alan-turing-backend (`laravel-best-practices`): align manual create/update logging in the final user service with the model policy; remove raw change-set logging without broadening CRUD or password rules. Verify the service cases in 2.1.
- [ ] 3.3 @alan-turing-backend: deliver protected Web list props via the authorized final controller, validated request, final list service and paginated collection in design decision 3. Preserve the shared resource and protect the interim API. Verify 2.2 and Web contract cases; do not remove the route yet.
- [ ] 3.4 @picasso-frontend (`vue-best-practices`, `inertia-vue-development`): migrate `ActivityLogs/Index.vue` and its typed props; remove its dependency on the API client. Verify design decisions 4–5 through the Web interactions in 2.4, including loading, initial empty, no matches and Retry. Run ESLint per 1.2 and `npm run type-check`.
- [ ] 3.5 After the migrated screen passes, @alan-turing-backend and @picasso-frontend remove the retired route and only their layer's proven exclusive code. Verify retirement statically: inspect route declarations for absence of the former name and path; search active consumers for references to the name, path or retired client. Record both results. Preserve shared resources, helpers and types. Recheck Web consultation after removal. At each checkpoint verify applicable 1.2 checks and unchanged sealed tests.

## 4. Independent verification — @dr-house-verifier (`openspec-verify-change`)

- [ ] 4.1 Independently verify both storage and HTTP/display boundaries against sealed scenarios and synthetic evidence, including the password-only case and legacy consultation without cleanup. Run missing or invalidated checks; record revision, environment, commands, exit codes, coverage and limitations. Do not infer historical exposure from a synthetic case.
- [ ] 4.2 @anton-ego-critic (`web-design-guidelines`): independently check the scoped read-only list against `DESIGN.md`, `PRODUCT.md` and the Vue rules. Verify keyboard access, labeled controls and diffs, four result states and usable layout in both themes at desktop, tablet and phone widths; report evidence and unexecuted checks.
- [ ] 4.3 @dr-house-verifier: independently verify the retained Web workflow and review both static retirement checks in 3.5. No legacy API contract test or deleted-URL request, blocking, simulation or traffic monitoring. Verify scoped backend/UI standardization, final PHP lint, static analysis and ESLint per 1.2, type-check, test seal and both reviewers' verdicts. Confirm no schema, permission, operational-data or unrelated endpoint changes. Return PASS or the exact failing check to the-boss; do not sync, archive or close the issue.
