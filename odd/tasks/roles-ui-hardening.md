# Roles UI and server protections
Branch: `feat/roles-ui-hardening` in the existing CAT-05 worktree; base `39b706cf29f1904ad0c4b6d2d1bd6e7c2846a942` remains on the unchanged CAT-05 branch.
Scope: Roles only. Local implementation and synthetic checks; no merge, push, PR, GitHub, other worktrees, or operational data. Existing discovery/cross-module review is linked at `odd/tasks/cat-05-catalog-permissions.md` L3; approved Roles behavior is in `openspec/specs/users-roles/spec.md`.

## Specs

- **S1** — “Necesito que hagas los cambios para que la UI de roles este acorde a lo que se espera”
- **S2** — “UI y protecciones del servidor (recomendado)” — “Corrige la lista, los formularios y la matriz, y verifica que el servidor rechace eliminar un rol con miembros o incumplir las protecciones del superadministrador.”

Review S1–S2 against the delivered Roles audit, `DESIGN.md` §§8–15, `PRODUCT.md`, canonical admin list and dedicated form patterns in `docs/workflow/vue-frontend.md`, and the approved specification. Preserve existing authorized workflows and do not introduce catalog-specific list filters. Named acceptance checks:

- Forms/matrix: dedicated Create/Edit, one clear heading/back path, save after all sections, accessible labels and persistent announced validation with first-invalid focus and one count toast, draft preserved; responsive in both themes, selected permissions clear under filtering; global versus visible bulk scope explicit; `product.manage` distinct from legacy grants. No new permission identifiers or assignments introduced by this UI change.
- Server: reject occupied ordinary role deletion (all memberships, including inactive/archived), superadministrator deletion/rename/permission removal, and Roles membership edits that would remove the final active non-archived superadministrator; preserve ordinary and delegated operations through Web/API. Use isolated synthetic database and regression checks through public interfaces. Do not broaden into user lifecycle work.
- List: permission- and state-qualified actions with accessible names; compact stacked results without sideways scroll; query, sort, pagination and page sizes consistent; distinct no matches/empty/out-of-range/failure states; confirmation identifies the record. Integrate protected-role cues without blocking allowed membership management.

## Tasks

- **T1** — S1–S2 — Forms and permission matrix; browser regression. Risk: item 3 (Roles registrations in shared return registry). Commit: `5644b02a551b13c2a1332f6624f9fb0ae0591cb7`; shared registry independently verified structurally, browser spot check and differential passed.
- **T2** — S2 — Role guards across Web/API. Risk: item 2 (role-management authorization and protections); candidate this T2 commit, independent verification pending.
- **T3** — S1–S2 — List query, actions and responsive rendering; integrate protected-state presentation. Risk: item 2 (exposure of permitted role actions); bounded local implementation and browser verification. Commit: pending.
- **T4** — S1–S2 — Verify synthetic end-to-end flows, both themes and widths; close audit findings. Commit: pending.

## Log

- L1 — “Necesito que hagas los cambios para que la UI de roles este acorde a lo que se espera”
- L2 — Chose “UI y protecciones del servidor (recomendado)” after the audit. Created a separate local branch from the audited revision, in the same existing worktree. No integration or publication authorized. Prior discovery approvals: `openspec/specs/audit-activity-logs/discovery.md:22–28` (14 baselines) and `openspec/specs/product-catalog/discovery.md:379–383` (cross-module review).
- L3 — T1 self-review: disposable Playwright RED 3 failed (header, filter name, error focus), GREEN 3 passed in 27.5s; non-fixing scoped ESLint and `npm run type-check` exit 0; baseline type-check exit 0. Added only five Roles-specific entries in the shared return registry. Independent shared-navigation verification pending. T1 exceeded the advisory slice size because it replaces duplicated form pages with one shared editor and includes its browser regressions; keep it as a coherent local checkpoint. Delivery strategy: ask-on-risk only if publication is later requested.
- L4 — T1 close: verifier confirmed the five Roles-only additions and unchanged permission guards; its browser check could not launch from the private HOME, and preparation for a corrected retry detected concurrent T2 changes. Parent reran exact candidate in an isolated snapshot: 3 Playwright passes. Parent ran navigation-return differential: baseline 7 passed, candidate 7 passed (both exit 0); no regression observed on those shared flows. Browser coverage for an authorized editor without `role.view` remains to check in T4.
- L5 — T2 self-review: isolated HTTP RED 18 failed guard/archived-membership checks and two additional failures for nested membership payloads; GREEN 31 tests, 147 assertions, exit 0 with deprecation notices; lint and diff check clean. Protection is scoped to Roles mutations; no cross-writer guarantee for unrelated User lifecycle endpoints. Candidate queued for independent checks.
