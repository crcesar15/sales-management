# CodeGraph checkout isolation
Base 56447298 → tooling/codegraph-index. Local delivery only. Checks: npm run ai:test, sandbox and index inventory.

## Specs
S1 “Versionar las exclusiones en codegraph.json, aislar el acceso a archivos y red, crear el índice local y verificar su contenido.”
S2 “Sin tocar otros worktrees ni publicar cambios.”
S3 “Sí, configurar e indexar este checkout” — app, routes, database sources, resources, tests, config, lang, bootstrap, scripts and first-party root sources. Exclude dependencies, generated files, private/operational data, Git metadata, skills and external links. Preserve Code Mode, automatic synchronization and telemetry opt-out.

## Tasks
T1 S1–S3 | worker: sandbox, configuration and regression checks; parent: initialize and audit local inventory | in progress | commit pending

## Log
L1 Ok, quisiera indexar todo el proyecto, que piensas?
L2 Ok, estoy de acuerdo
L3 Sí, configurar e indexar este checkout
L4 Versionar las exclusiones en codegraph.json, aislar el acceso a archivos y red, crear el índice local y verificar su contenido. Sin tocar otros worktrees ni publicar cambios.
L5 Initial status: only .pi/mcp.json modified by the prior authorized CodeGraph step. No index. Risk: items 2 and 5 (sandbox and tooling).
