# Activity Logs — #37 visual alignment
issue-37-visual 8ccaf4cd, including prior uncommitted ActivityLogs Vue and smoke changes. Local visual round, no backend or shared design changes.

## Specs
S1. “Ok, ahora si te autorizo a que hagas los cambios considerando las nuevas reglas” — apply product-workflow.md:76, DESIGN.md §§8–16 and vue-frontend.md canonical list blueprint to Activity Logs using Measurement Units as reference.
S2. “lista, filtros, foco, legibilidad, acciones y paginación sin recortes en escritorio, tablet y teléfono, en ambos temas y con datos sintéticos” — preserve “la redacción de secretos y la autorización” and global read-only access (openspec/specs/audit-activity-logs/spec.md).

## Tasks
T1 [done] S1–S2 · Align and verify Activity Logs list, toolbar and navigation · inline · tests 80c06dfa, UI f005b8b6.

## Log
L1. Ok, ahora si te autorizo a que hagas los cambios considerando las nuevas reglas
L2. Owner authorized temporary isolated port substitution; restore launcher, config, helpers and smoke before delivery. Prior matrix predates this round. Forecast ~500 lines, ask-on-risk; review toolbar/query and presentation/test slices separately before publication.
L3. Before edits: compliant — Inertia 300ms search, flat card, desktop range, read-only detail dialog, no-match and retry UI. Non-compliant — contextual header, toolbar order, compact draft settings, visible compact action, stable updates, stale-page recovery and compact footer alignment. Not applicable — CRUD, secondary actions and initial deferred skeleton (synchronous props). Unverified — focus/escape, contrast, touch sizes, filtering and paging across themes. No visual exceptions identified. Additional backend filters, historical identity and timestamp contracts out of scope.
L4. Ahora si, todo perfecto. Acepto y apruebo los cambios
L5. 8ccaf4cd..f005b8b6: 196 test lines and 472 coupled UI/translation lines. RED on missing list patterns and blank event. Independent review found nonstandard sizes, pending filter loss, paging during sort and focus after reflow; reproduced all four, fixed and rechecked independently. Ten permanent regressions passed.
L6. Accepted build: npm run build, npm run type-check, scoped ESLint and git diff --check exit 0. npm run lint exit 1 before and after, identical 25 errors and 4 warnings. Isolated SQLite, synthetic Chromium on temporary 31857: npm run test:e2e -- --project=visual issue37.visual.spec.ts 11/11 (4.4m); npm run test:e2e 61/61 (5.8m), both exit 0. Temporary matrix removed and port files verified identical to HEAD.
L7. Compliant in tested states: heading, search/filter order, single draft settings submission, keyboard focus, visible actions, ranges, recovery and reflow at 320/390/768/1024/1280 in light and dark. No axe violations in list, filters or details. Physical devices and operational data not tested. No further rule change needed.
