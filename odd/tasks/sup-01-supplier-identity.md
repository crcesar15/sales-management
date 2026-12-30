# SUP-01 — Supplier identity (#13)
Branch: `feat/sup-01-supplier-identity`; local `development` base: `53bd7878049cf20aa40a372e55ce744d8a54f34b`.
References: [Issue #13](https://github.com/crcesar15/sales-management/issues/13), `openspec/specs/supplier-offers/spec.md:26–59`, and `openspec/specs/supplier-offers/discovery.md:299–320` (cross-module review). The approved chat plan supersedes the issue body's API write-parity scope for the two routes only.

## Specs

- S1 — “Comparar nombres sin distinguir mayúsculas, acentos, espacios exteriores ni espacios internos repetidos, conservando la grafía elegida. Los proveedores inactivos y archivados siguen reservando su nombre. Un proveedor puede corregir su propia grafía sin colisionar consigo mismo. El email sigue siendo opcional y único si se informa.”
- S2 — “El cambio de nombre requiere permiso de edición y conserva el mismo identificador y sus vínculos. Las consultas históricas operativas muestran el nombre corregido; la auditoría conserva la evidencia del cambio. No se modifican precios ni condiciones originales.”
- S3 — “Eliminar `POST /api/v1/vendors` y `PUT /api/v1/vendors/{vendor}`, junto con el código exclusivo de esas dos operaciones que quede sin uso. **Se conservan** la consulta y la baja por API, y todas las rutas de productos y ofertas. La interfaz mantiene sus flujos actuales por Inertia.”
- S4 — “Cubrir colisiones con proveedores activos, inactivos y archivados; edición del propio nombre; email omitido o duplicado; rechazo sin permiso y sin cambios; e historial y auditoría tras una corrección. Comprobar que las dos rutas retiradas ya no aceptan escrituras, que el alta y la edición por Inertia siguen funcionando y que las rutas conservadas no sufren regresiones.”
- S5 — “**Fuera de alcance:** saneamiento de datos de producción, migración de la pantalla de ofertas a Inertia y cambios en las reglas de baja, reasignación o permisos de #14. #13 no depende del cierre de #14.”

## Tasks

- T1 · S1–S5 · Dedicated session: preflight and public test contract, report RED and stop for coordinator seal · Commit pending.
- T2 · S1–S2, S4–S5 · Dedicated session: implement identity and historical display after test seal; preserve audit snapshots · Commit pending.
- T3 · S3–S5 · Dedicated session: retire only the approved API write routes and their exclusive unused code · Commit pending.
- T4 · S1–S5 · Independent verifier (risk item 3, existing API contract and shared historical readers), isolated regression and final coordinator checkpoints · Commit pending.

## Log

- L1 — Owner: “Necesito que consideres aprobado el plan y autorizada la ejecución de 13 entonces crea un nuevo worktree y delega a una nueva sesión en ese worktree la ejecución del plan”
- L2 — Owner: “Considéralo aprobado”. Approval applies to the final plan in S1–S5; L1 separately authorizes local execution in the new worktree. Earlier request established #38 and #41 exclusions. Do not access operational databases/logs, reset operational data, publish, merge, or close issues.
- L3 — New worktree verified clean at base before this file was written. Project #1 pre-start snapshot: #13 open, `Backlog`, `Ready for proposal`, `execution:on-hold`; technical execution approval recorded in L1, not inferred from the board. Verification requires disposable test data and an effective environment/connection check before Pest.
