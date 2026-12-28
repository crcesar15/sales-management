# Issue #49 — Sales QR documentary integration candidate
Local branch `candidate/issue-49-qr-documentary`, base `53721d801b44776075909c91776337a5e3c5e0b3`. Separate checkout; protected worktrees and notes remain read-only.

## Specs

- S1 — “El objetivo es preparar un candidato local que combine el flujo de Ventas ya aceptado con la migración corregida. No amplíes el alcance a todo #49 ni incluyas #50.”
- S2 — “Confirmá el HEAD y el estado del worktree, preservá la nota sin rastrear `odd/tasks/issue-49-collection-corrections.md` y reconciliá estas referencias” · “Verificá que la migración de `sales_receipts` ya existe en la base y no la dupliques.”
- S3 — “Usalo como referencia para portar servicio, permisos, historial, descarga privada del comprobante e interfaz de Ventas. **No incorpores la migración defectuosa de `b6118054`** ni apliques ese commit entero.”
- S4 — “Si el recorte puede construirse sin perder trabajo ni reescribir ramas, preparalo en una rama local separada desde `53721d80`. Dejá intactos el worktree compartido y sus tres notas. Si aparece una dependencia que amplía el alcance, explicá cuál es antes de incorporarla.”
- S5 — “Verificá el resultado en datos sintéticos aislados: instalación limpia y recuperación del esquema parcial en MySQL, corrección documental autorizada sin alterar importes, custodia ni el cierre original, y rechazo de accesos no autorizados al historial y al comprobante.”
- S6 — “Reutilizá la evidencia previa donde siga aplicando y no repitas los controles T5 agotados de #44/#48. Registrá qué se verificó en el SHA candidato y qué quedó fuera.”
- S7 — “**Sin push, merge a `development`, despliegue, cambios en GitHub ni acceso a bases operativas.**”

## Tasks

- [x] T1 · S1–S4, S7 · Parent: exact migration, backend/HTTP and Vue port verified by Git path and blob comparisons · `b8163415`, `08cc031f`, `b3f4dad6`, `f50b350c` · Risk: item 1 (schema and financial history), item 2 (private evidence), item 3 (shared Sales detail and routes).
- [x] T2 · S5–S7 · Parent plus independent verifier: isolated MySQL, focused public checks, scoped static checks and historical reuse · Verified code commit `09050d706c7835287aa51cc1ce82c571bdd9cd7c`.
- [x] T3 · S2, S4, S6–S7 · Parent: compare protected state and seal results · Commit containing this evidence file only.

## Log

### L1 — Owner request (verbatim)

Pegá este prompt en la sesión del worktree **`/var/www/html/sales-management.worktrees/issue-49-collection-corrections`**:

> Continuá **#49: corrección documental de cobros QR**. El objetivo es preparar un candidato local que combine el flujo de Ventas ya aceptado con la migración corregida. No amplíes el alcance a todo #49 ni incluyas #50.
>
> Empezá en solo lectura. Confirmá el HEAD y el estado del worktree, preservá la nota sin rastrear `odd/tasks/issue-49-collection-corrections.md` y reconciliá estas referencias:
>
> - **Base de integración:** `development` en `53721d80`.
> - **Esquema corregido:** `ffc28092`, con evidencia en `odd/tasks/issue-49-mysql-migration-candidate.md`. Verificá que la migración de `sales_receipts` ya existe en la base y no la dupliques.
> - **Flujo documental aceptado:** `942e3aba`, disponible en `closure-44-48`. Usalo como referencia para portar servicio, permisos, historial, descarga privada del comprobante e interfaz de Ventas. **No incorpores la migración defectuosa de `b6118054`** ni apliques ese commit entero.
>
> Si el recorte puede construirse sin perder trabajo ni reescribir ramas, preparalo en una rama local separada desde `53721d80`. Dejá intactos el worktree compartido y sus tres notas. Si aparece una dependencia que amplía el alcance, explicá cuál es antes de incorporarla.
>
> Verificá el resultado en datos sintéticos aislados: instalación limpia y recuperación del esquema parcial en MySQL, corrección documental autorizada sin alterar importes, custodia ni el cierre original, y rechazo de accesos no autorizados al historial y al comprobante. Reutilizá la evidencia previa donde siga aplicando y no repitas los controles T5 agotados de #44/#48. Registrá qué se verificó en el SHA candidato y qué quedó fuera.
>
> **Sin push, merge a `development`, despliegue, cambios en GitHub ni acceso a bases operativas.**

### L2 — Read-only reconciliation

`issue-49-collection-corrections` HEAD `cf0dadcc3ccde928bdd5e34097445bcffc4081f2`, clean index and sole untracked original note. `closure-44-48` HEAD `97b4b546` and three unstaged notes captured with content hashes. `development` at the named base. `sales_receipts` migration has identical blob `4c340b1c454f00def02e89f04ed8e7044bfaae1f` at both base and `ffc28092`. Port only corrected schema and test from `ffc28092`; backend code and test from `b6118054` without its migration; accepted HTTP and Vue snapshots from `ddbd27d7` and `12c96ace`, respectively. No broader dependency identified. Previous RED, rendered Level 2 acceptance and independent reviews are in the archived documentary seal `942e3aba:odd/tasks/qr-documentary-correction-49.md`; schema evidence is in `cf0dadcc:odd/tasks/issue-49-mysql-migration-candidate.md`. Prior reviews do not substitute for reviewing the assembled candidate. Existing Sales detail composition, contextual dialog, accessibility, responsive reflow and private-download behavior are the accepted comparison, not a redesign.

### L3 — Assembled code checkpoint

Code and tests at `f50b350c63d4676d3379451551c558b2bb74dcfa`; candidate diff starts at `53721d80`, not `origin/master`. `git diff --check` passed for each slice. All copied blobs equal their selected reference, including all three tests. Compared with the `942e3aba` tree, the only changes are substitution of the DDL, addition of the migration test, and omission of the historical evidence file; protected notes were not imported. Prior RED applies to unchanged test/feature pairs; integration checks run at the assembled SHA. Locked dependency installs succeeded; baseline PHPStan exit 1 (3 file diagnostics), repository-source ESLint exit 1 (24 errors, 3 warnings; no diagnostic on affected existing Vue/TS paths).

### L4 — Executed synthetic verification

At `f50b350c63d4676d3379451551c558b2bb74dcfa` with tracked code clean, each Pest process verified its default disposable SQLite `:memory:` connection before the run. The schema harness separately verified a fresh root-owned-by-session socket path, private scratch datadir, MySQL 8.4.13/InnoDB and network disabled; the server stopped after the probe. `XDEBUG_MODE=off php artisan test --compact tests/Feature/SalesReceiptDocumentCorrectionsMigrationTest.php` exited 0 (8 tests, 428 assertions): clean MySQL installation, compatible partial and complete tables, repeat migrate, preservation and incompatible fixtures (including ASCII), plus clean SQLite. Service and Sales HTTP tests exited 0 (2 tests, 140 assertions): actual closure before documentation, preservation of amounts, custody and original closed shift, append-only proof/history, unauthorized and revoked access denied. Adjacent `ReceiptCorrectionProjectionTest.php` and `SalesAccessTest.php` exited 0 (35 tests, 438 assertions). All three runs flagged the pre-existing PHP runner deprecation; no failures or skips. Transcripts: `pest-migration.log`, `pest-sales.log`, `pest-adjacent.log` under the candidate scratch parent. No #44/#48 T5 reruns.

### L5 — Static gate blocked on the assembled code

PHP syntax, scoped ESLint, Vue type-check and build exited 0. Repository-source ESLint exit 1 matched the exact baseline (24 errors, 3 warnings, zero delta). Pint `--test` exit 1 on the ported MySQL migration and its sealed Pest file. PHPStan scoped and repository checks exit 1. Repository baseline had 3 file diagnostics; the assembled result had 27 (24 added, none removed: 7 correction-service, 8 service-test and 9 migration-test diagnostics). The initial delta command misparsed merged PHPStan stdout and stderr; extracting the emitted JSON and diffing normalized diagnostics returned the confirmed counts above. Candidate SHA, accepted test blobs, and protected notes remain unchanged. Independent final review has not run. Do not present this checkpoint as statically verified or issue a final verification seal.

### L6 — Owner authorized the bounded correction

Owner selected “Corregir y volver a verificar (recomendado)” after seeing the static failures: “Autorizá sólo los ajustes necesarios de formato y tipado en este recorte, incluido el test sellado. Conservá sus comprobaciones y repetí las pruebas afectadas y la revisión independiente en el nuevo SHA.” Preserve the original test blobs in `f50b350c`; reseal only after checking assertions, fixture coverage and behavior. No feature or configuration changes.

### L7 — Bounded PHP correction

New code checkpoint `09050d706c7835287aa51cc1ce82c571bdd9cd7c`. The model declares persisted fields and cast for Larastan; the DDL's SQL and messages are unchanged, formatting now passes and the partial-schema column map is compared strictly after sorting to keep metadata row order immaterial. The migration test has typed setup and explicit fixture setup errors; preserved all eight cases, isolation guards, checks, fixture contents and exact MySQL codes. Original migration test `bc5bedb448c8552dc8a9e97aa41089e9e0da02cf` remains at `f50b350c`; new blob `4be4388c19d252111a7c2e0b8dc9b030e60529e0`; service and HTTP test seals are unchanged. Parent observed PHP lint and Pint on the three corrected files exit 0 before commit. Exact-SHA PHP verification (job-6) passed: all changed PHP syntax, Pint and scoped PHPStan exited 0; repository PHPStan exited 1 with only the same 3 baseline diagnostics, zero additions or removals. Logs: `php-09050d706c7835287aa51cc1ce82c571bdd9cd7c/` under the candidate scratch parent. Frontend inputs, routes, controllers, service and Sales tests match `f50b350c` byte for byte. Its scoped ESLint, zero lint delta (24 errors/3 warnings pre-existing), Vue type-check and build evidence still applies. Reuse the historical browser result (`942e3aba`, L12) for the unchanged Vue action and assets; exact-candidate HTTP and schema reruns cover the changed seam, not a new device/theme matrix.

### L8 — Exact corrected code runtime verification

Job-5 ran `check-pest.sh 09050d706c7835287aa51cc1ce82c571bdd9cd7c` with a clean tracked code tree. PHP default preflight verified Laravel `testing` and SQLite `:memory:` with no backing file. MySQL preflight verified 8.4.13/InnoDB, private socket/datadir and networking disabled. The isolated schema suite exited 0 (8 tests, 428 assertions); the documentary service and Sales HTTP suite exited 0 (2 tests, 140 assertions). PHP runner deprecation remains, no failures or skips. Existing adjacent Sales test sources and their controller/service/routing paths are unchanged since L4, which remains historical adjacent regression evidence. Independent review `my7mx0qd-3-08f7` did not start probes: the handoff did not enumerate exact authorized commands. Corrected handoff `my7mxwyw-4-uu3i` includes the command list.

### L9 — Independent verdict and local evidence seal

`my7mxwyw-4-uu3i`: S1–S7 met, no blocking findings, at code SHA `09050d706c7835287aa51cc1ce82c571bdd9cd7c`. The reviewer independently checked the diff, exact source/test boundaries, unchanged sibling and frontend inputs, no fixture/assertion weakening, schema recovery safeguards, financial/custody preservation and private proof scope against exact-SHA executed evidence. Reviewer reused runtime logs rather than rerunning the matrix. Parent spot checks: `git diff --check 53721d80 09050d70` and socket absence both succeeded; final snapshot equals preflight (refs, tracked/untracked statuses, SHA-256 of four notes). This seal adds documentation only; it does not modify the verified code/test tree.

Out of scope and not claimed: all of #49, #50, #44/#48 T5 repeats, a fresh browser/device matrix, the full app suite or operational migration recovery, pushes, merge, deployment, GitHub updates, or operational database access. No project workflow rule change is needed.
