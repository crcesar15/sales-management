# Tailwind 4 comparison
chore/tailwind4-migration from development d6a7a6554ed87c52ac70fe273c54851855cb3851
Bounded frontend tooling only. Preserve DESIGN.md, PRODUCT.md and the existing Vue/Laravel structure.

## Specs
S1. “Creá y registrá un worktree separado de development en una rama nueva; no cambies el checkout principal.”
S2. “Seguí AGENTS.md y ODD.”
S3. “Primero compará en aislamiento Tailwind 3 y 4; si es satisfactorio dejá la migración verificada y con commits en esa rama, sin push, PR ni merge.”
S4. “Mantené PrimeVue 4.5.5, MCP de v4, Aura, .app-dark, tokens y diseño sin cambios visuales intencionales.”
S5. “Evaluá @tailwindcss/vite y tailwindcss-primeui con entrada CSS v4, Sass separado.”
S6. “Verificá build, TypeScript, ESLint, pantallas de login, dashboard, listado, formulario, Dialog/Popover y POS en escritorio, móvil y oscuro donde aplique.”
S7. “Documentá diferencias y compatibilidad de navegadores POS; no asumas que las pruebas pasaron.”
S8. “Solo SQLite temporal verificado antes de escrituras, datos sintéticos y loopback; no leer .env ni secretos ni usar datos operativos.”
S9. “Limpiá servicios y temporales preservando la rama.”
S10. “No rediseñar ni instalar skills comunitarias ni pasar a PrimeVue 5.”
S11. “La otra sesión continúa evaluando herramientas por separado.”
S12. “Informá acá avances, bloqueos y resultado.”

## Tasks
T1 [done] S1–S3, S6, S8 — Coordinator: isolate and capture the v3 baseline; commit pending.
T2 [in progress] S3–S6, S8, S10 — Frontend worker: trial v4 against the baseline; commit conditional.
T3 [pending] S1–S12 — Coordinator + independent verifier: compare, document POS limits, decide, clean up and report; commit conditional.

## Log
L1 Prueba y migración de Tailwind 3.4 a Tailwind 4. El usuario autorizó «Quisiera prueba y migracion en una rama, pero que se levanta en una nueva sesion». Ejecutá acá esa tarea. Registrá al inicio el tema Tailwind 4 con work.area frontend y work.topic tailwind4-migration para coordinación. Creá y registrá un worktree separado de development en una rama nueva; no cambies el checkout principal. Seguí AGENTS.md y ODD. Primero compará en aislamiento Tailwind 3 y 4; si es satisfactorio dejá la migración verificada y con commits en esa rama, sin push, PR ni merge. Mantené PrimeVue 4.5.5, MCP de v4, Aura, .app-dark, tokens y diseño sin cambios visuales intencionales. Evaluá @tailwindcss/vite y tailwindcss-primeui con entrada CSS v4, Sass separado. Verificá build, TypeScript, ESLint, pantallas de login, dashboard, listado, formulario, Dialog/Popover y POS en escritorio, móvil y oscuro donde aplique. Documentá diferencias y compatibilidad de navegadores POS; no asumas que las pruebas pasaron. Solo SQLite temporal verificado antes de escrituras, datos sintéticos y loopback; no leer .env ni secretos ni usar datos operativos. Limpiá servicios y temporales preservando la rama. No rediseñar ni instalar skills comunitarias ni pasar a PrimeVue 5. La otra sesión continúa evaluando herramientas por separado. Informá acá avances, bloqueos y resultado.
L2 Registered isolated worktree; clean index and working tree at base. Risk: item 5 (build dependencies). No application behavior or business module changes authorized.
L3 Base d6a7a655, only this plan untracked. npm ci and composer install exited 0. Node 24.22.3, npm 11.19.1, PHP 8.5.4. Tailwind 3.4.19, PrimeUI 0.3.4, PrimeVue and MCP 4.5.5. npm run build (0, app CSS 145.25 kB / 34.53 gzip), npm run type-check (0), npm run lint (1, 25 errors + 4 warnings; retain full diagnostics for comparison).
L4 Verified Laravel testing, SQLite driver and PRAGMA database_list path in private temporary directory before php artisan migrate (0). DatabaseSeeder failed users.status CHECK after roles; used active synthetic User factory with admin role and SettingsSeeder, PermissionSeeder, DashboardDemoSeeder (0). No schema edits. Production assets via PHP loopback; Playwright Chromium 149.0.7827.22, external requests blocked, 1440×900 and 390×844 touch, 28 reference screenshots and geometry samples: /login, /home, /products plus filters and product viewer, /products/create, /pos. Both class states forced; not a test of preference persistence. No sale submitted.
