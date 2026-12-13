# GPUI ODD migration

Branch `tooling/gpui-odd`; clean starting point at `6942ac2585b8bb491316d498c6e8498c40ae4e1f` (also `development`). No commits in this scope.

## Specs

- S1: «Ajusta AGENTS.md y las reglas de trabajo para que ODD sea el flujo por defecto: cambios pequeños desde el issue o la solicitud; cambios sustanciales o que deban retomarse en otra sesión, con un único archivo odd/tasks/<cambio>.md. Conserva la autorización explícita, las verificaciones del repo y la revisión independiente para cambios sensibles.»
- S2: «Retira OpenSpec como herramienta activa: elimina su dependencia npm, los comandos /opsx-* y sus referencias en setup, doctor y preparación de worktrees. Conserva openspec/specs/ y los planes anteriores como Markdown de referencia. No cambies requisitos aprobados ni archives nada.»
- S3: «Documenta en docs/ai-setup.md cómo preparar un worktree para GPUI y comprueba que el diagnóstico detecta si faltan las skills de Laravel, Vue o Pest. Prueba el tooling en un entorno temporal, sin tocar otros worktrees, y confirma que la preparación ya no ejecuta OpenSpec.»
- S4: «Limita los cambios al tooling, las instrucciones y la documentación del flujo. No modifiques código de aplicación, GitHub ni los worktrees activos. No hagas commits ni pushes. Al terminar, indica qué cambió, qué comandos verificaste y qué queda pendiente.»

## Tasks

- T1 — S1/S4 — Done — Parent: migrated workflow instructions and checked rules/agent text for retired CLI and skill routing; `git diff --check` passed. No commit.
- T2 — S2/S3/S4 — Done — Retired CLI integration and documented GPUI setup; `npm run ai:test` and real skill reuse in a temporary fixture passed. No commit.
- T3 — S1–S4 — Done — Independent verification passed after one wording correction and targeted recheck; final scope checks passed. No commit. Risk: item 5 (dependency and environment setup).

## Log

L1 — Original request:

> Autorizo migrar el flujo de trabajo de sales-management a ODD en ~/sales-management-gpui, rama tooling/gpui-odd, basada en development. Confirma la rama, el commit base y el estado de Git antes de editar.
>
> 1. Ajusta AGENTS.md y las reglas de trabajo para que ODD sea el flujo por defecto: cambios pequeños desde el issue o la solicitud; cambios sustanciales o que deban retomarse en otra sesión, con un único archivo odd/tasks/<cambio>.md. Conserva la autorización explícita, las verificaciones del repo y la revisión independiente para cambios sensibles.
> 2. Retira OpenSpec como herramienta activa: elimina su dependencia npm, los comandos /opsx-* y sus referencias en setup, doctor y preparación de worktrees. Conserva openspec/specs/ y los planes anteriores como Markdown de referencia. No cambies requisitos aprobados ni archives nada.
> 3. Documenta en docs/ai-setup.md cómo preparar un worktree para GPUI y comprueba que el diagnóstico detecta si faltan las skills de Laravel, Vue o Pest. Prueba el tooling en un entorno temporal, sin tocar otros worktrees, y confirma que la preparación ya no ejecuta OpenSpec.
>
> Limita los cambios al tooling, las instrucciones y la documentación del flujo. No modifiques código de aplicación, GitHub ni los worktrees activos. No hagas commits ni pushes. Al terminar, indica qué cambió, qué comandos verificaste y qué queda pendiente.

L2 — RED: `node --test scripts/ai/setup.test.mjs` exited 1 on all three OpenSpec couplings. GREEN: `npm run ai:test` exited 0 (3 tests) after removal. Temporary smoke test reused the actual installed Laravel, Vue and Pest skill files; the preparation did not install dependencies or invoke OpenSpec. Full setup and doctor use simulated external installers in the regression tests.

L3 — Independent verification passed S2–S4 in scope and caught an S1 ambiguity about approved intent versus implemented behavior. Corrected and independently rechecked S1. `npm ci --dry-run --ignore-scripts --offline` and `git diff --check` passed. Full dependency-backed setup/doctor and application checks were not run. `HEAD` remains at the base, and the index, application paths and historical `openspec/` are unchanged.
