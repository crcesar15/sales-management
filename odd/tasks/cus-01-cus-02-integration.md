# CUS-01 + CUS-02 — Local integration
Worktree `cus-01`, local branch `integrate/cus-01-cus-02`, first parent `d60334d2251b1f6f2b1a13ecc7b23aff96b63133`, incoming `b352e25599b798e86885509c438388bac90b3fe3`. Shared base `53bd7878049cf20aa40a372e55ce744d8a54f34b`.
Limit delivery to the integration branch. Use test-first comparison and independent review; no changes to original feature branches, `development`, GitHub, production or operational configuration.

## Specs

- S1 — Owner selected «En el worktree `cus-01`, en una rama nueva»: «Usar ese mismo directorio para una rama de integración, sin mover la rama original de #41 ni tocar `development`.»
- S2 — Carry forward the two approved deliveries and the completed UI refactor. Preserve exact CUS-02 constraint: «Evitá pisar #41 (correo se implementa en su propio worktree) y documentá la prueba conjunta pendiente: correo reutilizable, tax_id no reutilizable, para un archivado.»
- S3 — Preserve the completed refactor's shared list, filters, responsive behavior, and form return navigation. Carry forward CUS-02 archive discovery and recovery, its sales/collection invariants, and owner-selected private availability: «Mantener el 404 público sin cambios, no mostrar datos del archivado y seguir ofreciendo alta rápida si el identificador no existe.» Preserve CUS-01 optional quick-create email and duplicate-email support, including the quick-create dialog on Admin/POS. Do not start #43 or change other flows.

## Tasks

- T1 — S1–S2 — Inline; confirm exact sources and isolated runner, author and observe joint HTTP case against separate source behavior before conflict resolution; in progress.
- T2 — S1–S3 — One worktree writer at a time; resolve the two UI conflict paths without changing sealed tests; run merged HTTP and frontend checks with synthetic state; pending.
- T3 — S1–S3 — Independent sensitive integration review, seal the local merge and record evidence; pending.

## Log

**L1 — Owner:** «41 ya se termino y mi idea era integrar lo que hicimos aca a su worktree, que piensas?» «Que tal cuando la refactorizacion este terminada?» «Ya esta el refactor completado». The owner then chose the integration in `cus-01` on a new branch; see S1.

**L2 — Preflight:** Both original worktrees clean. `git cherry` confirms both completed refactor changes are already present in #41. No active matching classified peer found in bounded catalog; coverage not exhaustive. Dry-run merge tree identified exactly two conflict paths: `resources/js/Pages/Customers/Components/CustomerList.vue` and `resources/js/Pages/SalesOrders/Components/CustomerSelect.vue`. Worktree registered; branch created at exact #41 tip without moving the feature branch. Existing `vendor` and `node_modules` appear as directories in `cus-01`; do not use dependencies or config from the other worktree.
