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

- **T1** — S1–S2 — Forms and permission matrix; browser regression. Risk: item 3 (Roles registrations in shared return registry). Candidate: this document's first commit; independent verification pending.
- **T2** — S2 — Role guards across Web/API. Risk: item 2 (role-management authorization and protections); bounded worker, independent verification. Commit: pending.
- **T3** — S1–S2 — List query, actions and responsive rendering; integrate protected-state presentation. Risk: item 2 (exposure of permitted role actions); bounded local implementation and browser verification. Commit: pending.
- **T4** — S1–S2 — Verify synthetic end-to-end flows, both themes and widths; close audit findings. Commit: pending.

## Log

- L1 — “Necesito que hagas los cambios para que la UI de roles este acorde a lo que se espera”
- L2 — Chose “UI y protecciones del servidor (recomendado)” after the audit. Created a separate local branch from the audited revision, in the same existing worktree. No integration or publication authorized. Prior discovery approvals: `openspec/specs/audit-activity-logs/discovery.md:22–28` (14 baselines) and `openspec/specs/product-catalog/discovery.md:379–383` (cross-module review).
- L3 — T1 self-review: disposable Playwright RED 3 failed (header, filter name, error focus), GREEN 3 passed in 27.5s; non-fixing scoped ESLint and `npm run type-check` exit 0; baseline type-check exit 0. Added only five Roles-specific entries in the shared return registry. Independent shared-navigation verification pending.
