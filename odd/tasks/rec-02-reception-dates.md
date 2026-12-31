# REC-02 — Reception dates (#23)

Worktree: `/var/www/html/sales-management.worktrees/rec-02`; branch: `feat/rec-02-reception-dates`; base: `48db77398d082b76fdbafd06d1f44b24606d79af` (`development`).
Sources: [#23](https://github.com/crcesar15/sales-management/issues/23), `openspec/specs/purchase-receptions/spec.md:119–174`, and `openspec/specs/purchase-receptions/discovery.md` G-REC-02. Backend only: preserve Form Request structure, controller channels and existing transactions. Independent inventory review required.

## Specs

- S1 — «usa BusinessClock existente para resolver una fecha local de negocio del servidor por operación y vuelve a obtenerla al completar; no uses UTC, navegador ni fecha efectiva como sustituto y no cambies la zona global ni la auditoría.»
- S2 — «Al crear/editar, conserva Form Requests para formato y concentra el criterio de negocio en ReceptionOrderService: fecha efectiva pasada/actual se acepta, futura se rechaza, omitida al crear usa hoy y omitida al editar conserva la guardada.»
- S3 — «Todo vencimiento informado, aun opcional, debe ser posterior a hoy; faltar una fecha requerida se rechaza; el identificador del fabricante es opcional. Una fecha efectiva pasada no evita la validación vigente.»
- S4 — «Al completar, revalida todas las asignaciones y la obligatoriedad vigente en la transacción existente antes de crear lotes o cambiar stock y estados. Un fallo deja todo intacto: lotes, movimientos, stock, estado, reservas y progreso de compra; alta/edición rechazada sin cambios parciales. Usa el canal de errores actual, sin rediseño.»
- S5 — «Verificación: rutas públicas y tests/Feature/ReceptionOrderTest.php; RED/GREEN con reloj controlado y entorno sintético aislado verificado antes de Pest. Abarca ayer/hoy/mañana, fechas opcionales/requeridas, cambio de obligatoriedad, medianoche local distinta de UTC, retrofecha, futuro, valor omitido, rechazo atómico entre varias asignaciones y finalización válida; checks aplicables y revisión independiente según riesgo.»
- S6 — «No tocar datos operativos, #11 (política global, incluidas ventas en el día de vencimiento) ni #27 (metadatos y cierre posterior del lote), otros issues, permisos ni migraciones. Sin push, merge ni cierre.» «mantén GitHub en solo lectura salvo instrucción específica en la nueva sesión.»

## Tasks

- T1 [S1–S6] In progress — Verify synthetic environment and seal public-route regression tests with observed RED; parent; commit pending.
- T2 [S1–S4, S6] Pending — Implement transactional date guards and observe GREEN with the test seal intact; parent; commit pending. Risk: item 1 (completion controls irreversible inventory entry).
- T3 [S1–S6] Pending — Run lint, applicable suite and independent review; parent + read-only verifier; commit pending.

## Log

L1 — Original request:

> Registra el asunto «Implementación #23 — Fechas de recepción». Eres la única sesión ejecutora. El dueño dijo: «Levanto el on hold y apruebo la implementacion en un nuevo worktree, abre una nueva sesion en gentle shell gpui en ese worktree para la implementacion». El plan fue aprobado previamente. Trabaja solo en #23 (REC-02) dentro de /var/www/html/sales-management.worktrees/rec-02, rama feat/rec-02-reception-dates desde development, HEAD inicial 48db77398d082b76fdbafd06d1f44b24606d79af. Se reutilizaron las habilidades; no se instalaron dependencias. Verifica la raíz, rama, HEAD y limpieza antes de escribir. Lee AGENTS.md y aplica ODD, incluida la creación de tus propios artefactos y verificación. Fuentes: https://github.com/crcesar15/sales-management/issues/23, openspec/specs/purchase-receptions/spec.md y discovery.md G-REC-02. El descubrimiento y la revisión transversal de 49 puntos están confirmados en openspec/specs/audit-activity-logs/discovery.md:331 y purchase-receptions/discovery.md:337. No repitas descubrimiento general.
>
> Plan aprobado: usa BusinessClock existente para resolver una fecha local de negocio del servidor por operación y vuelve a obtenerla al completar; no uses UTC, navegador ni fecha efectiva como sustituto y no cambies la zona global ni la auditoría. Al crear/editar, conserva Form Requests para formato y concentra el criterio de negocio en ReceptionOrderService: fecha efectiva pasada/actual se acepta, futura se rechaza, omitida al crear usa hoy y omitida al editar conserva la guardada. Todo vencimiento informado, aun opcional, debe ser posterior a hoy; faltar una fecha requerida se rechaza; el identificador del fabricante es opcional. Una fecha efectiva pasada no evita la validación vigente. Al completar, revalida todas las asignaciones y la obligatoriedad vigente en la transacción existente antes de crear lotes o cambiar stock y estados. Un fallo deja todo intacto: lotes, movimientos, stock, estado, reservas y progreso de compra; alta/edición rechazada sin cambios parciales. Usa el canal de errores actual, sin rediseño.
>
> Verificación: rutas públicas y tests/Feature/ReceptionOrderTest.php; RED/GREEN con reloj controlado y entorno sintético aislado verificado antes de Pest. Abarca ayer/hoy/mañana, fechas opcionales/requeridas, cambio de obligatoriedad, medianoche local distinta de UTC, retrofecha, futuro, valor omitido, rechazo atómico entre varias asignaciones y finalización válida; checks aplicables y revisión independiente según riesgo. No tocar datos operativos, #11 (política global, incluidas ventas en el día de vencimiento) ni #27 (metadatos y cierre posterior del lote), otros issues, permisos ni migraciones. Sin push, merge ni cierre. El último tablero leído antes de la autorización: Backlog / Ready for proposal / execution:on-hold; el dueño levantó la pausa para ejecutar localmente, no se actualizó GitHub; mantén GitHub en solo lectura salvo instrucción específica en la nueva sesión. Confirma recepción visible del encargo y comienza.

L2 — Confirmed exact root, branch and base, clean Git status, issue read-only, and existing 49-point review evidence. Installed locked PHP dependencies into this worktree from cache (no scripts or network) for verification; no frontend change or browser redesign.
