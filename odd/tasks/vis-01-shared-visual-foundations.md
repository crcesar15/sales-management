# VIS-01 · Shared visual foundations (#69)
Base: development f4e9efb6. Local U0–U5 only. No GitHub/board, publishing, integration, operational data, login redesign, navigation or business changes.
Authority: approved proposal; PRODUCT.md:14-21,43-62; DESIGN.md:162-221,278-280,292-307; docs/workflow/testing.md:17-54.

## Specs
S1. “Configure the approved Operational Navy and Zinc palettes through shared semantic tokens.” “Correct primary button contrast across normal, hover, pressed, and focus states in both themes.” “Distinguish structural separators from editable control boundaries.” Aura, .app-dark, 4.5:1 text, 3:1 boundaries/focus.
S2. “Serve Atkinson Hyperlegible Next locally, including its license, without external font dependencies.” “Preserve the independent Noir login application.” Verify rendered weights 400–700, glyphs, tabular numerals and fallback.
S3. “Establish shared typography, density, geometry, and numeric alignment conventions.” “Preserve flat resting surfaces and reserve shadows for overlays.” “Resolve conflicting global CSS and Sass declarations within the authorized scope.” Admin 44/48 px, flexible rows, 16 px card padding, 6/8/12 px radii; POS 48/56 candidates only.
S4. “Position global toast notifications at the top center of the viewport while preserving notification groups.” Preserve pos, explicit lifetimes, default 3000 ms, safe area and shift bar. Check duplicates and obscured focus.
S5. “Verify representative shared-component consumers without introducing functional regressions.” Synthetic isolated Playwright, visual, axe, lint baseline, type-check, build, independent review. Light/dark, 390/768/1024/1280 px, keyboard, zoom, motion, long form, dialogs, POS and Noir. #70 pilot, Products exceptions, Activity Logs #37. Do not absorb #2/#24/#58/#71/#72.

S6. “Sí, agregar los nombres accesibles” — Editar, Restaurar, Eliminar on MeasurementUnits only, using existing translations without changing actions, visuals or permissions. Verify Playwright and axe.

S7. “Sí, corregir los nueve casos confirmables” — remove only redundant Toast hosts/imports under the same admin layout and group in CashRegisters, CashRegisterShifts, Vendors and Catalog. Preserve producers and lifetimes.

S8. “Acepto ambos, pero creo que vi un error similar en las cabeceras de las tablas, cuando el sort esta activado” — fix selected Inventory check contrast and SalesTrendChart legend family; inspect sorted headers in both themes.

## Tasks
T1 U0 [done] S1–S6 · Coordinator: GPUI isolation, baseline and test contract · d1845241, 0e63c302
T2 U1 [done] S1 · Frontend: Aura and semantic states · 9a09e888
T3 U2 [done] S2 · Frontend: local type and license · 9a09e888
T4 U3 [done] S3,S6 · Frontend: density, surfaces and cascade · 9a09e888, 83298470
T5 U4 [done] S4,S7 · Frontend: shared toast hosts · 8f647dce
T6 U5 [done] S1,S2,S5,S8 · Coordinator + independent verifier: regression matrix · 9a09e888, 8f647dce; evidence in this commit

## Log
L1. Apruebo la propuesta
L2. autorizo
L3. U0–U5 — Confirmar cumplidas la investigación general y la revisión transversal, levantar la pausa local y ejecutar la propuesta completa, incluidas las verificaciones aisladas y la revisión independiente.
L4. Cuando usabamos opencode, el worktree se creaba dentro de .opencode. Puedes buscar en la informacion de gentle-shell si hay alguna opcion similar, sino estoy de acuerdo en crearlo dentro de html'
L5. Scope boundary f4e9efb6..feature/vis-01 (not origin/master); plan d1845241. GPUI sibling registered. Composer install and npm ci passed. ai:doctor failed without local Boost commands, passed with APP_ENV=local DB_CONNECTION=sqlite DB_DATABASE=:memory:. No operational configuration copied.
L6. d1845241 frontend baseline: npm run lint 1 (25 errors/4 warnings outside target), npm run type-check 0, npm run build 0. Chromium missing initially; installed via npx playwright install chromium --only-shell in session temp. Isolated visual --update-snapshots 2 passed, audit 1 failed (critical button-name on existing icon buttons). Smoke RED: 5 passed, 6 intended failures (border contrast 1.48/2.29, primary dark, font, 42px controls/raised card, off-center toast), plus incorrect login assumption (/login renders Navy).
L7. Sí, agregar los nombres accesibles. Demonstrated three unnamed buttons in the synthetic browser. Preserve real Inertia Auth/Login Navy (routes/web.php:56-81), not just the separate Noir entry. Correct the unsealed baseline assumption.
L8. U0 completed: npm run test:e2e confirmed 7 RED cases including all three accessible names and 6 passing controls including actual login. Test seal 0e63c302; do not edit tests.
L9. U1 npm run build and scoped ESLint passed, Chromium Aura + Inertia login 5/5 passed; overall type and independent checks tracked in U5. Visual commits await owner acceptance.
L10. U1 type-check 0. U2 build passed, real Chromium CDP webfont and login 2/2. WOFF2 and OFL from googlefonts/atkinson-hyperlegible-next@7925f50f649b3813257faf2f4c0b381011f434f1, fonts/webfonts/AtkinsonHyperlegibleNext[wght].woff2 and OFL.txt; hashes matched after copy.
L11. Sí, corregir los nueve casos confirmables. One synthetic notification produced two simultaneous hosts on /vendors and /cash-registers; POS had one centered host at y=20 underneath the 56 px bar. Confirmed nine ungrouped page Toasts under @layouts/admin.vue.
L12. U3 npm run build, scoped ESLint, density/mobile/accessible names (3/3) and audit (1/1) passed. Pre-existing moderate landmark and heading findings remain.
L13. U4 build and real save toast passed (13/13 smoke, axe passed with moderate findings). Reviewer caught PrimeVue inline top; scoped !important correction rebuilt. 14 synthetic injections: one centered toast per route at 390/1280, y=64 on POS and compact admin, y=16 on desktop admin. 56 checks across seven pages x four widths x two modes: no document overflow. Type-check and exact ESLint clean, repo lint 1 identical diagnostics. Visual comparison exited 1 with expected appearance changes (2%, 3%); no baseline overwrite.
L14. Acepto ambos, pero creo que vi un error similar en las cabeceras de las tablas, cuando el sort esta activado. Review identified white check at 2.08:1, hardcoded Lato and Auth link lifecycle (reproduced: link still on home, missing after logout).
L15. Fixed app.ts Auth font lifecycle: intercepted external traffic, confirmed stylesheet absent on /home and restored on logout without reload. Inventory class pairs 7.75:1 light / 8.51:1 dark on rendered swatch (no actual inventory media). Chart.js fillText recorded Atkinson for both labels with simulated trend and store count in the browser. Sorted Unidades, Activity Logs and Products: 12.43:1 light / 14.82:1 dark, hover stable. Reproduced washed-out sorted headers when toggling theme (25 sampled states); scoped transition duration to 0s, two stable pairs only incl. icon. Build, type-check, diff check, test seal and scoped ESLint passed. Full lint diagnostics identical to baseline. No operational data.
L16. Revisar en el navegador antes de aceptar. Final smoke 13/13 and axe 1/1 passed, moderate findings remain. Independent recheck passed. Candidate open on isolated synthetic Unidades; visual acceptance pending, no implementation seals yet. No real soft keyboard, active shift or end-to-end inventory media fixture tested.
L17. Diria que se bien, continuemos — owner accepted the visual round. Local checkpoints only; no merge, push or GitHub changes.
L18. Acceptance stability on the final build: npm run test:e2e -- --project=visual --update-snapshots then npm run test:e2e -- --project=visual, both 2/2. OFL line 21 trailing space normalized, diff -Z identical. Scope f4e9efb6..8f647dce plus this record. Local only. No project-wide rule change needed.
