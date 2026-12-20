# CodeGraph checkout isolation
Base 56447298 → tooling/codegraph-index. Local delivery only. Checks: npm run ai:test, sandbox and index inventory.

## Specs
S1 “Versionar las exclusiones en codegraph.json, aislar el acceso a archivos y red, crear el índice local y verificar su contenido.”
S2 “Sin tocar otros worktrees ni publicar cambios.”
S3 “Sí, configurar e indexar este checkout” — app, routes, database sources, resources, tests, config, lang, bootstrap, scripts and first-party root sources. Exclude dependencies, generated files, private/operational data, Git metadata, skills and external links. Preserve Code Mode, automatic synchronization and telemetry opt-out.

## Tasks
T1 S1–S3 | worker: sandbox, configuration and regression checks; parent: initialize and audit local inventory | done | b175d3fe

## Log
L1 Ok, quisiera indexar todo el proyecto, que piensas?
L2 Ok, estoy de acuerdo
L3 Sí, configurar e indexar este checkout
L4 Versionar las exclusiones en codegraph.json, aislar el acceso a archivos y red, crear el índice local y verificar su contenido. Sin tocar otros worktrees ni publicar cambios.
L5 Initial status: only .pi/mcp.json modified by the prior authorized CodeGraph step. No index. Risk: items 2 and 5 (sandbox and tooling).
L6 Local slice 56447298..b175d3fe: 7 paths, +228/-3. Older history against origin/master is outside this change. No push or merge.
L7 RED: missing launcher, shell interpreter, socket handling, Vendor coverage and daemon isolation. GREEN: npm run ai:test 9/9, bash syntax and diff checks passed. Live fixture: read-only sources, loopback only, external network unreachable, watcher updated a synthetic file and concurrent status passed.
L8 Initial inventory 882/885: default case-insensitive vendor exclusion hid first-party resources. The scoped ignore exception and sync recovered all three. Strict status and independent file comparison after local MCP query: 885/885, no unexpected paths or parser errors; 13,724 nodes and 25,602 edges. The direct server avoided the detached daemon writer lock. One writer per checkout.
L9 Independent review passed S1–S3. Confirmed init --local-only generates .codegraph/.gitignore; git check-ignore verifies the database and ignore file. No index files tracked. Current session reload is separate from the live local MCP check.
