# REC-03 — Store-scoped purchase receptions [#24](https://github.com/crcesar15/sales-management/issues/24)
Existing worktree `issue-24` at `21cd68f6`, based on local `development` `87d83b56`. Owner approved scoped local implementation and verification; visual acceptance pending.
Preserve the eight rebased commits and twelve uncommitted frontend files. No frontend commit before visual acceptance.

## Specs
S1. “#24 busca permisos por tienda y destinos activos manteniendo historial autorizado y totales globales.” Enforce current assignments and separate view/create/edit/manage grants on every reception HTTP entry point. Check origin and destination on reassignment; creation, retargeting and completion require active, non-deleted destinations. Preserve authorized inactive/archived history and cancellation. Denials must disclose no protected records or change stock, lots, reservations, status or progress.

S2. “revalidar permisos HTTP, visibilidad de compras y frontend según corresponda.” Purchase detail, selectors and existing API list/detail responses must separate visible history from global completed, remaining and available quantities. Test purchase-only access, default and supported includes, nested lines, pending reservations and edit exclusion. Preserve pagination and non-reception data. Align web resource names, optionality and numeric representations with TypeScript; retain the purchase action permission check.

S3. “necesitó que se evalúe con el nuevo set de reglas, skills y demás que se definieron en development” — apply [current workflow and skill matrix](../../docs/workflow/product-workflow.md), [PRODUCT](../../PRODUCT.md), [DESIGN](../../DESIGN.md) and applicable layer rules. For ReceptionOrders/Index use the Measurement Units reference, Inertia paginated data, authorized filters/actions, debounced search, compact draft settings with Apply/Clear, and distinct initial-empty, no-match, loading and recoverable error states. Preserve VIS-01 tokens and VIS-03 navigation conventions where applicable.

S4. “falta precisar pantalla y ajuste visual antes de commit” — review ReceptionOrders Create/Edit/Show, line items, completion/cancellation dialogs and only the reception integration on PurchaseOrders/Show. Preserve work on declined purchase switches, distinguish eligible choices from historical labels, handle no eligible stores, expose required fields and errors, preserve bilingual feedback, contextual navigation, flat surfaces and in-flow Save. Show global progress separately from authorized history. Obtain owner review of the actual screens; do not invent a visual fix.

S5. Verify the scoped changes against the current base, including [backend](../../docs/workflow/laravel-backend.md), [frontend](../../docs/workflow/vue-frontend.md), authorization and route conventions. Retain thin final controllers, Form Requests, service-level transaction checks and existing response contracts. Record actual commands, revisions, exit codes, unverified cases and independent findings. Static inspection is not runtime evidence.

References: [approved baseline](../../openspec/specs/purchase-receptions/spec.md), [historical design §§2–4](../../openspec/changes/enforce-reception-store-access/design.md), [resumption](https://github.com/crcesar15/sales-management/issues/24#issuecomment-7675506998), [UI follow-up](https://github.com/crcesar15/sales-management/issues/24#issuecomment-7675964721). Historical plans are references, not execution authority.

Excluded: global redesign, unrelated purchase actions, new grants, store lifecycle, schema or operational data changes, dependency upgrades, rewriting OpenSpec, publishing and GitHub changes. Record pre-existing repeated line totals per lot separately; no change to financial calculations inferred.

## Tasks
T1 [in progress] S1–S5 · Coordinator — confirm execution and verification limits, existing discovery and cross-module evidence, baseline, draft integrity and disposable test connection before any tests. Commit: none.
T2 [pending] S1–S2,S5 · QA + backend — reconcile existing ReceptionStoreAccessTest, PurchaseReceptionVisibilityTest, ReceptionOrderTest and purchase regressions; verify HTTP grants, zero/one/multiple stores, revoked access, cross-store edits, historical stores, superadministrator and aggregate/API boundaries. Add missing failing coverage before authorized fixes; independently review security and locking. Existing commits: 67bd2a87, e20e83c5, 4753a74c, a99e8413, 87abcf47, 21cd68f6. New commit: pending only if needed.
T3 [pending] S2,S4 · Frontend — reproduce missing `can` in purchase detail, reconcile TypeScript with web resources and preserve gated actions/history. Commit: pending acceptance.
T4 [pending] S3 · Frontend — reconcile reception list with VIS-01/02/03; check filtering, sorting, paging, recovery and authorized actions at compact and wide widths. Commit: pending acceptance.
T5 [pending] S4 · Frontend — protect edited lots on purchase change; verify cancel/confirm, validation, destinations, detail and dialogs with keyboard and touch. Commit: pending acceptance.
T6 [pending] S1–S5 · QA + independent reviewers — scoped Pest, applicable PHP lint/static analysis, non-fixing ESLint, type-check, build, isolated Playwright and accessibility checks. Compare existing lint debt; inspect phone, landscape tablet and desktop in both themes with synthetic data. Report blockers separately from existing debt. Commit: none for review.
T7 [pending] S4–S5 · Owner + coordinator — review visual evidence, identify any remaining adjustment, recheck affected paths and obtain acceptance before any authorized frontend checkpoint. Commit: pending approval.

## Log
L1. “Si, formalizemos primero en ODD”
L2. “Más allá de que pantalla requieres un ajuste, necesitó que se evalúe con el nuevo set de reglas, skills y demás que se definieron en development, que opinas?”
L3. Read-only issue lookup: Ready for implementation / In progress. This does not grant execution. Previous UI review predates the rebase. No current HTTP or rendered verification claimed.
L4. Eight equivalent patches verified by range-diff; historical docs eab4abcd, 88f181ca. Backup branch `backup/issue-24-pre-update` at cec48b4a, stash de663fb3 and administrative patch retained. Post-rebase `git diff --binary HEAD` SHA-256 before planning: b112761d4eca42308725e227e8fadea83ad9f464c29fdb4ca1e2b825cc24bea2. Skills 17/17 matched development; doctor passed with APP_ENV=local.
L5. Static leads: PurchaseOrders/Show:220 missing `can`; ReceptionOrders/Create:107–138 replaces edited lots; purchase-order-types.ts:71–78 vs PurchaseOrderWebResource.php:106–118; compact list settings and required-field semantics. Repeated total at ReceptionOrders/Show:225,257 also exists on development. Proposal submitted for review.
L6. “Apruebo el plan, vamos con la implementación” — T1 started. No publication or operational data.
