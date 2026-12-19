# AUTH-01 / AUTH-02 — Recover account access and temporary passwords (#35, #36)
Target: `/var/www/html/sales-management.worktrees/issue-35-36-auth`, branch `issue-35-36-auth`, local `development` 87d83b5686445a4b2f081936008516abcc5d911a.
**Owner lifted both holds.** Local recovery, isolated verification, dependencies, local checkpoints and GitHub tracking authorized. No operational access, publishing code, merging, closing issues, changing source worktrees or cleanup.

## Specs

S1. “consolidar el trabajo anterior sin duplicarlo ni perderlo.” Recover by content, not by merging entire historical branches. Keep all sources intact. Recheck the inventory below before any recovery. “Si el estado cambió, reportalo antes de continuar.”

S2. “La implementación de #35 tiene un parche equivalente c393d480 en la integración, pero verificá las pruebas por separado.” Preserve one generation marker and one next-request implementation. Recover missing #35 tests independently of #36 fixtures. Historical plans are evidence, not approved requirements. Use [Users and roles](../../openspec/specs/users-roles/spec.md#requirement-block-retired-accounts-from-the-next-request) (lines 178–267) and [audit protections](../../openspec/specs/audit-activity-logs/spec.md).

S3. #35 — “sesiones y accesos Web/API.” Inactivation or archiving blocks the next protected request, including remembered and API access. Role membership, permissions and store assignments apply on the next request without relogin; a stale screen cannot authorize a write. Preserve existing store exceptions and business guards. Check rejected operations leave protected records unchanged and unaffected accounts retain access.

S4. #35 + #36 — “la verificación conjunta de ambas opciones de cambio de contraseña, sesiones y accesos Web/API.” Separate prior authentication from a fresh login. Verify through the HTTP pipeline, not just a model or service. Check account eligibility before the mandatory-change restriction.

| Administrative action | Previously authenticated client | Fresh eligible login |
| --- | --- | --- |
| Create user | Not applicable | Require own replacement before normal use. |
| Replace password, option unchecked (default) | Reject previous authentication on next request. | No forced change solely because of replacement. |
| Replace password, option checked | Reject previous authentication on next request. | Require own replacement before normal use. |

Exercise Web sessions, Remember Me and Sanctum API access, including applicable bound/unbound sessions and bearer credentials. Establish positive controls before rejection. Distinguish direct HTTP observations from layered evidence; a denial alone does not identify the rejected authentication channel.

S5. #36 — “contraseñas temporales.” Keep username login and registered-email recovery. Pending users can change their own password or log out, not use normal protected Web/API operations. After successful replacement verify restored eligible access. Email recovery yields a definitive password without reactivating inactive or archived users. Verify credential audit events without exposing secrets.

S6. “Falta precisar el ajuste visual de #36”. Owner input pending; do not infer acceptance from screenshots. Limit UI recovery to Users Create/Edit, Auth RequiredPasswordChange and EN/ES translations. Preserve the explicit translated “Require password change at next login” choice, initially unchecked on edit only. Apply [PRODUCT.md](../../PRODUCT.md), [DESIGN.md](../../DESIGN.md) and [Vue conventions](../../docs/workflow/vue-frontend.md): current navigation, in-flow Save on dedicated admin forms, accessible labels, errors, keyboard focus, mobile and desktop reflow, applicable themes. No global redesign.

## Tasks

Follow the [workflow](../../docs/workflow/product-workflow.md). Risk: items 1, 2, 3 (schema, authentication, shared request pipeline). Forecast >5,000 lines including recovered tests; separate local checkpoints by task and test family. Delivery: ask-on-risk, no publishing.

- [x] T1 · S1–S2 · Coordinator · Inventory confirmed. Reconcile HEADs, staged/unstaged/untracked files and baseline drift; account for each unique draft and capture before recovery. Commit: none (inventory).
- [ ] T2 · S2–S5 · Test owner · Reconcile #35 contracts and corrected #36 scenarios; adapt browser support to current tooling. Establish safe isolated fixtures, record baseline failures and seal test paths. Commit: pending.
- [ ] T3 · S1–S5 · Database owner · Reconcile the two distinct incremental user migrations once each; verify compatibility for existing users without rewriting deployed migrations. Commit: pending.
- [ ] T4 · S2–S5 · Backend owner · Reconcile account access first, then temporary-password enforcement, recovery, audit and locale. Preserve current Web/API endpoints and check middleware order, user state and session invalidation against sealed tests. Commit: pending.
- [ ] T5 · S1, S5–S6 · Frontend owner · Obtain the precise visual adjustment before refinement. Reconcile all five UI/translation files against current pages and locale keys. Validate both languages, responsive states and accessibility; retain previews uncommitted until acceptance. Commit: pending.
- [ ] T6 · S1–S6 · Coordinator + independent security and UI reviewers · Verify the combined matrix on isolated synthetic data; run applicable Pest, browser/axe, PHP, ESLint and type checks per [testing](../../docs/workflow/testing.md) and [commands](../../docs/workflow/commands.md). Record revision, dirty state, environment, commands, exits, gaps and verdict per issue. Check the test seal and source inventory before owner review. Commit: pending.

## Log

L1. Issues #35 y #36 — Autenticación y contraseñas temporales. Respondé en español. Primera fase: diagnóstico de solo lectura para consolidar el trabajo anterior sin duplicarlo ni perderlo. Confirmá raíz /var/www/html/sales-management.worktrees/issue-35-36-auth, rama issue-35-36-auth, base development local 87d83b56 y estado limpio. Skills reutilizadas, sin dependencias instaladas. Seguí AGENTS.md, docs/workflow, ODD, PRODUCT.md, DESIGN.md y skills actuales de esta base. Localizá con git worktree list las tres fuentes, solo lectura: issue-35 a6e778c1 limpio, issue-36 60843906 con diseño y capturas pendientes e issue-36-auth-integration 7548c100 con seis entradas pendientes, incluida RequiredPasswordChange.vue sin seguimiento. Si el estado cambió, reportalo antes de continuar. Compará commits por contenido, pruebas, borradores y documentación contra development y entre sí. La implementación de #35 tiene un parche equivalente c393d480 en la integración, pero verificá las pruebas por separado. Identificá qué conservar, qué ya está integrado, conflictos y orden de recuperación. Ambos issues siguen en pausa. Falta precisar el ajuste visual de #36 y la verificación conjunta de ambas opciones de cambio de contraseña, sesiones y accesos Web/API. Presentá un resumen y recomendación; no implementes, copies, instales, ejecutes pruebas, alteres Git o GitHub, consultes datos operativos ni retires worktrees. Esperá autorización antes de cualquier cambio.

L2. “Estoy de acuerdo con tu plan, continua” → “Preparar el documento ODD y mantener la pausa”. Only this document is authorized. Target clean before drafting; skills present, no vendor or node_modules. Source states reconfirmed via local Git. Locate by branch with `git worktree list`; exclude stale detached entries.

L3. Recovery inventory (static evidence only):

| Source | Preserve | Do not duplicate |
| --- | --- | --- |
| `issue-35` `a6e778c1` clean | `openspec/changes/enforce-next-request-account-access/`; test seal `a6864855`, fixes `e24e9c29`, `ac4a1968`, `acec8cd2` | Stable patch IDs match `aa36e7ca` → `4a0b2f72` and `a6e778c1` → `c393d480` in integration, not in target. |
| `issue-36` `60843906` | Modified `openspec/changes/support-temporary-passwords/design.md` and four untracked `.openchamber/screenshots/auth36-*` PNGs (edit checkbox mobile, edit final, required mobile/tablet). | Integration already includes `a0f93135`, `2d657477`, `60843906` and the same pending design additions. |
| `issue-36-auth-integration` `7548c100` | Corrected fixtures `d26cb37e`, enforcement `24e35e21`, locale `7548c100`, plus six pending entries below. | Do not replay #35 implementation or replace current routes, dependencies or locale files wholesale. |

L4. Six integration entries: modified `openspec/changes/support-temporary-passwords/design.md`, `resources/js/Pages/Users/Create/Index.vue`, `resources/js/Pages/Users/Edit/Index.vue`, `resources/lang/en.json`, `resources/lang/es.json`; **untracked** `resources/js/Pages/Auth/RequiredPasswordChange.vue` (not recoverable from HEAD). Historical design additions describe GET/PATCH `password.change-required.show` / `password.change-required.update`, API 403 `password_change_required` and `auth` / `password_changed` audit events. Reconcile with approved behavior; do not promote drafts to baseline.

L5. Missing from integration: `tests/Feature/Auth/{NextRequestAccountAccess,CurrentAccountAuthority,AdministrativeSessionInvalidation}Test.php`, `tests/Unit/AccountAccessGenerationTest.php`, `tests/Browser/account-access.spec.cjs`, `tests/Support/auth01-*`. Compare historical `playwright` 1.65.2 with current `@playwright/test` 1.66.1 rather than replaying `ad703232`. Preserve all five `tests/Feature/TemporaryPassword*Test.php` files from integration, including corrections to Audit, Session and the main test. No passing execution inferred. Owner visual decision still open.

L6. “Autorizo levantar la pausa” → “Iniciar la recuperación y actualizar GitHub”. Supersedes L2. Discovery: 14 approved module baselines including 43ea4dfe; cross-module review 681575bc. T1: local HEAD and development match, only this document untracked, all three source inventories match L3–L4. Among integrated backend/test/migration paths only routes/web.php drifted since ba29024b; translations also drifted. #35 and #36 add 2,674 and 1,374 test lines respectively. Historical GitHub checkpoints 7677135044 and 7677135038 are not joint passes; reception previously needed #24. Next: T2.
