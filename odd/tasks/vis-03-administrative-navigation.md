# VIS-03 — Adaptive administrative navigation (#71)
Base development 2d3d8b0aac7b7d632ed28dad0079975d4d76b4d2; feat/vis-03-administrative-navigation. Local checkpoints only.
Owner approved global discovery, cross-module review, execution and isolated synthetic checks; hold lifted for #71 only. Playwright/axe; no operational data or servers.

## Specs
S1. “Support persistent labeled navigation on wide workspaces.” One persistent admin layout. Start expanded without a preference; preserve app-sidebar-collapsed only for wide mode. No global top bar. Preserve VIS-01 and VIS-02, existing account/profile/theme/language/logout, POS access, no POS shell changes.
S2. “Support compact, expandable navigation on intermediate workspaces without resetting the current task.” Compact rail, tooltips on hover/focus, click/tap group opens it in an overlay, direct links navigate, explicit toggle; close on Escape, outside, selection or close control; restore focus. No task resize or remount. Clear transient states on resize. Validate provisional <768, 768–1279, >=1280 against actual content.
S3. “Orden común para todos” — use one filtered catalog, not roles. First four authorized: Inicio (Dashboard), Ventas (Sales Orders), Inventario (Stock Overview), Productos (All Products), Compras (Purchase Orders), Clientes, Recepciones, Proveedores, Transferencias, Ajustes. Equal mobile slots with icons and labels, always “Más” even alone (approved exception to DESIGN.md minimum). No disabled placeholders. Keep form/transaction actions out. Active leaf including nested routes, More active for remaining destinations, visible non-color cue.
S4. “Solo los destinos restantes” — Más bottom sheet, sticky heading, explicit close, inner scroll, safe areas, accessible keyboard and focus restoration, one accordion group open at a time; initially only active remaining group open. No duplicates or empty groups. Account options always reachable. Do not obscure last actions, keyboard, paginator or dialogs.
S5. “adopción progresiva” — global shell; shared contextual header only for Dashboard, MeasurementUnits, Products (index/create/edit), Inventory (index/alerts/show), PurchaseOrders (index/create/edit/show), 12 pages. One visible semantic title, sticky mobile, local actions/permissions, Save after form. Preserve all other page contracts.
S6. “Volver” returns to known authorized internal origin with available store, query, pagination and scroll; “Ver listado” separately if permitted and not redundant. Dashboard → variant must return to Dashboard; filtered list → record → list; direct entry no Back, only authorized list. No arbitrary redirect or parallel history. Preserve native browser back. “Respetar las protecciones existentes”: keep dirty prompts on explicit navigation, cancel retains task, opening menus never prompts. Report missing protections separately.
S7. Preserve effective permissions and store scope per openspec/specs/users-roles/spec.md, coordinate #6/#35 without changing grants, backend, data or business rules. Synthetic checks full, restricted, zero shortcuts, direct access, revoked authority; independent review. Both themes, keyboard, zoom, orientation, widths 320/360/390/430, boundaries ±1, 820/1024/1366/1440/1920. Scoped ESLint and baseline comparison, type-check, build, smoke, visual and axe. Preserve approved references; report gaps. No unrelated redesign or publication.

## Tasks
T0 [in progress] S1–S7 — parent baseline and isolated setup; test writer RED contracts, seal before frontend. Commit pending.
T1 [pending] S1–S2,S7 — frontend writer responsive shell, desktop and intermediate. Commit pending.
T2 [pending] S3–S4,S7 — frontend writer mobile bar and More. Commit pending.
T3 [pending] S5,S7 — frontend writer contextual headers in pilot. Commit pending.
T4 [pending] S6,S7 — frontend writer contextual return and guard integration. Commit pending.
T5 [pending] S1–S7 — coordinator verification, independent review and owner visual acceptance before implementation seal. Commit pending.

## Log
L1. Actualiza el issue en github y autorizo la implementacion
L2. “Sí, iniciar VIS-03”; “Sí, crear ahí desde 2d3d8b0a”; direct tracking “Sí, hasta Review”. Worktree /var/www/html/sales-management.worktrees/feat-vis-03-administrative-navigation. GitHub #71 comment 7852802402, Ready for implementation, In progress, hold removed and read back. No merge, push, deployment or closure.
