# CSH-04 · Correct openings and cash movements without rewriting closes
[Issue #55](https://github.com/crcesar15/sales-management/issues/55) · P1 · Backlog · `execution:on-hold`. Owner-approved plan. Approval covers the local plan commit and the Preparation transition to Ready for implementation, not execution.
Checkout: `/var/www/html/sales-management.worktrees/issue-55-shift-corrections` · branch `issue-55-shift-corrections` · HEAD and local `development` at planning: `39eba3599f9a8e00b3e05dd6ddaf30e726954e30`.

## Specs

Correct evidence within one shift. While open, change the expected cash, not the physical cash. After closure, explain the discrepancy without changing the close or today's drawer.

Approved baseline: [Cash registers and shifts](../../openspec/specs/cash-registers-shifts/spec.md) §§90–145, 203–249, 265–312, 361–423 (line ranges); [discovery](../../openspec/specs/cash-registers-shifts/discovery.md), G-CSH-04. D1–D9 are owner decisions for this proposal. The integration details below are proposed, not verified behavior or edits to the baseline.

### S1. Authority and evidence

Apply current store and shift access to every read and confirmation, including historical corrections. Under #53, require `shift.view` for own history and additionally `shift.view_all` for colleagues. Opening corrections require `shift.manage`; movement corrections also require `cash_movement.create`, even for one's own error. Management alone never grants colleague consultation. A purely documentary correction needs no current personal shift.

Preserve the original shift, register, store, cashier, recording actor, amounts, dates and actual closer. Link each intervention to its target and retain the prior evidence, corrected evidence if applicable, mandatory reason, actual actor and actual time. Authorized history must identify archived actors under #53 without general audit access. Never infer missing identities.

### S2. Valid opening and movements while open

- **D1 — “Cualquier persona autorizada (recomendado)”**. The same or another authorized actor can correct the current evidence. Require a fresh reason each time. Preserve the whole chain; count only its valid result.
- **D2 — “Vincular una nueva rectificación (recomendado)”**. If an annulled movement proves real, link a new rectification to the annulment. Never silently reactivate the original or record a second physical event.
- **D5 — “Anular y reemplazar en una sola operación (recomendado)”**. Annulment and any applicable replacement succeed or fail together, including a change of direction. Retain the visibly annulled original. If nothing happened, annul without replacement.
- **D6 — “Separarla de #55 (recomendado)”**. No change of target shift, cross-drawer correction or simulated transfer. Do not substitute generic movements for collections, returns or debt adjustments.

Expected cash uses the valid opening plus valid physical cash receipts and entries minus valid exits, each once. Preserve actual discrepancies. Do not generate balancing movements. Resolve known errors before closing; later clarification is not a deferral mechanism.

### S3. Historical clarification

- **D3 — “Cierre y comparación explicativa (recomendado)”**. Keep the original close, later linked evidence and actual new cash flows distinct. When evidence suffices, show corrected expected cash and the residual difference against the original count beside the original figures. Never relabel the comparison as the close.
- **D4 — “Sin vencimiento, con evidencia (recomendado)”**. No age cutoff. Require evidence, current authority and a reason. Preserve the original count, expected amount, difference, decision, closer and time. Never reopen, insert ordinary movements into a closed shift or change today's opening or expected cash.

If a legacy breakdown is incomplete, retain available original facts and identify what cannot be compared. Do not manufacture a snapshot from today's aggregates or assume an unexplained difference is zero.

### S4. Precision at registration and correction

**D9 — “Deberia ser la precision configurada en el sistema, la que esta en configuraciones”**. For each new opening and physical movement, administration and POS must enforce the same system monetary precision (0–6) effective when the operation is saved. Validate on the server and persist the applied precision with that operation atomically. A movement can have a different precision from its shift opening. Do not change existing evidence when settings change.

**D7 — “Usar la precisión original (recomendado)”**. Use the original opening or movement precision throughout its chain, open or closed. Do not silently round an incompatible value. If missing historical precision changes the outcome, require evidence before applying the correction. Trace replacements and rectifications to the root operation, not the previous replacement. Accept only an explicit snapshot or unambiguous auditable evidence tied to that operation. Never infer precision from SQL scale, displayed digits, current settings or nearby payments. Leave unknown precision unknown; require documented clarification only when it affects admissibility or the result. Do not block consultation or independent actions.

Preserve exact decimal text across web, POS and API boundaries. Check significant fractional digits after removing trailing zeros. The six-place storage limit is not the business rule. Do not apply collection or commercial rounding to corrections.

### S5. Confirmation, retries and closure

**D8 — “Ok, vamos con tu recomendacion”** accepted “rechazar la confirmación obsoleta y exigir una nueva confirmación como aclaración histórica”. If closure wins before an open correction commits, reject the stale confirmation without applying it. Explain the changed effect, preserve the intended correction for review and require explicit historical confirmation with fresh authorization. Never automatically convert the request.

Proposed #56 contract: distinguish an already committed request from a new intent before applying stale-state rules. After checking current access, return the prior outcome for the same committed intent without creating a second correction, even after closure. Only an uncommitted stale intent requires D8 reconfirmation after closure. Competing edits against the same prior evidence cannot both take effect. If the correction wins, invalidate the earlier close review even when the net total is unchanged. Rolled-back changes must never enter the close.

### Interfaces and boundaries for review

| Owner | Agreement needed before the affected implementation or check |
| --- | --- |
| #53 · access | Reuse the current access matrix and actor lookup, including archived users. #55 owns the correction reason, links and actual actor/time, not new grants. |
| #54 · closure | #55 supplies valid opening and movement evidence. #54 owns the frozen breakdown, close decision and single `closed_by` migration. Agree how history distinguishes unavailable legacy evidence from a complete comparison. |
| #56 · concurrency | Agree request identity, conflict response, lock ordering and review freshness. Extend V13 explicitly to #55 rather than assuming collection coverage; coordinate V16 for retained closes. |
| #61 · money | Reuse exact decimal support after checking the integrated revision. #55 owns opening and movement precision evidence and channel parity (A6, A9–A10); #61 does not supply those snapshots. No bulk historical recalculation. |
| #49 · collections | Customer payment correction and omitted historical cash stay with #49. Its registration shift is not new cash. Consume valid physical receipt totals once; never alter sale or debt state here. |

Sibling evidence: under `/var/www/html/sales-management.worktrees/<branch>/odd/tasks/<branch>.md`, `issue-53-shift-access`:11,21,30–32,41; `issue-54-shift-closure`:64–66,86–90; `issue-56-shift-concurrency`:47–51,75–78,87–88; `issue-61-rounding`:21,30,57,66. These are planning references, not proof of integration. No dependency requires closing another issue merely to review this proposal.

### Acceptance examples — not executed

Amounts in Bs. Unless stated otherwise, no other operations occur. Verify through authorized public flows and compare affected history, administration, POS and dashboard totals where exposed.

| Check | Expected evidence |
| --- | --- |
| A1 · Opening 300 → 30 | Original 300 retained, expected 30, no exit of 270. |
| A2 · Opening 300, exit 200 → 20 → 25 | Expected 100 → 280 → 275. Both obsolete exits visibly annulled; only 25 counts. Same and different authorized actors can correct. |
| A3 · Nonexistent exit 200, opening 300 | Expected returns to 300 without replacement. If later proven to be 20, linked rectification yields 280 while open; original stays annulled. |
| A4 · Entry 20 was an exit 20 | Expected falls by 40. No physical exit of 40. Replacement failure leaves the original valid and all totals unchanged. |
| A5 · Six months later, opening 30 → 35, unchanged net receipts 70 | Close remains expected 100, counted 105, difference +5. Separate comparison: expected 105, residual 0. Today's opening 30 stays 30. Separately, with no personal shift, clarify a closed exit 20 → 19: explanatory expected rises by 1, with no change to the close or today’s cash. |
| A6 · Historical evidence | Incomplete breakdown: no invented comparison. Original precision 2, current 3: do not silently accept or round 20.125. If 20.00 is the only historical evidence, do not infer precision 2. Hold a precision-dependent correction for evidence without blocking history or an unrelated action. |
| A7 · Access and scope | Reject missing reason, missing authority, revoked access, unauthorized colleague/store and cross-shift targets. Preserve protected records, totals and correction chain. Authorized users can distinguish original, corrective and closing actors after archival. |
| A8 · Competing writes | Exercise both close/correction orders, a net-zero composition change, rollback, competing corrections and lost-response replay before and after close. One effective result; stale confirmation cannot mutate either shift or silently create a clarification. |
| A9 · Channel parity and boundaries | For both openings and movements in administration and POS, precision 0 accepts 20.00 but rejects 20.1; 2 accepts 20.120 but rejects 20.125; 6 preserves 20.000001 and rejects 20.0000001. Verify exact readback and no new record or balance change on rejection. |
| A10 · Settings change within one shift | Open at precision 2, record an exit at 3, then switch to 2. Reject opening correction 30.125; accept exit corrections 20.125 → 20.126, even from the other channel. After close, a linked 20.127 clarification still uses 3 and changes only the comparison. Changing settings alone never changes totals. |

## Tasks

All tasks pending. Future execution requires separate owner authorization, removal of the execution hold and the issue's discovery and cross-module review gates. Use isolated synthetic data only after authorization. Preserve deployed migrations and require independent review of financial, access, persistence and concurrency changes.

- [ ] T1 · S1–S5 · Coordinator: confirm the approved interfaces against integrated revisions before the affected checks; record unresolved dependencies. Commit: none.
- [ ] T2 · S1–S5 · Test owner: establish the authorized regression contract for A1–A10, including rejected-state invariants and HTTP authorization. Commit: none.
- [ ] T3 · S1, S2, S4 · Backend/data: capture configured precision per operation and preserve linked evidence and exact valid amounts within one shift; verify A1–A4, A6–A7, A9–A10. Commit: none.
- [ ] T4 · S1, S3–S5 · Backend with #54/#56: distinguish open correction, explicit historical confirmation and replay; verify A5–A8, A10. Commit: none.
- [ ] T5 · S1–S5 · Web/POS/reporting: align precision, stale confirmation, affected totals and authorized history without a wider redesign; verify A1–A10 across consumers. Commit: none.
- [ ] T6 · S1–S5 · Independent verifier: review A1–A10, affected repository checks and remaining integration gaps before acceptance. Commit: none.

## Log

L1. Original request: “Issue #55 — CSH-04 | Correcciones de apertura y movimientos de caja. Respondé en español. Primera fase: investigación técnica de solo lectura. Confirmá raíz /var/www/html/sales-management.worktrees/issue-55-shift-corrections, rama issue-55-shift-corrections limpia y base development local 39eba359. Skills reutilizadas sin instalar dependencias. Leé AGENTS.md, docs/workflow, las skills aplicables y los requisitos aprobados de openspec/specs/cash-registers-shifts. Contrastá el alcance de crcesar15/sales-management #55 (P1, Needs investigation, Backlog, execution:on-hold) con el código actual. Consultá sin copiar ni modificar los planes de /var/www/html/sales-management.worktrees/<rama>/odd/tasks/<rama>.md para issue-53-shift-access, issue-54-shift-closure, issue-56-shift-concurrency e issue-61-rounding. Diferenciá decisiones de comportamiento verificado. Investigá apertura corregida de 300 a 30, salida de 200 a 20, anulación sin reemplazo ficticio, recálculo con turno abierto y aclaraciones posteriores sin reescribir cierres ni afectar la caja actual. Revisá trazabilidad, permisos, precisión, reintentos, correcciones sucesivas y compatibilidad histórica. Delimitá responsabilidades con #49 sin abrir otros frentes. Entregá hallazgos con referencias, decisiones pendientes y recomendaciones para #54 y #56. No implementes, instales, ejecutes pruebas, consultes datos operativos, modifiques archivos, Git, GitHub u otros worktrees ni levantes la pausa. Detenete al entregar el diagnóstico.”

L2. Static evidence at the planning base: `routes/web.php:141–147`, `routes/api.php:32–36`, `app/Services/CashRegisterShiftService.php:105–115,131–153,210–261`, `app/Http/Controllers/CashRegisterShiftController.php:147–155`, `app/Services/PosSessionService.php:54–57`, `app/Services/DashboardService.php:264–276`. Stored closure figures coexist with recalculated detail and separate aggregation. No dedicated correction flow identified. No runtime, deployed-schema or operational-data claims.

L3. Owner selections D1–D7 recorded in S2–S4. D8 accepted in S5. Cross-check used sibling plans, not private session conversations. No implementation guarantees inferred.

L4. Owner: “Crear solo el documento local (recomendado)”. Only this draft is authorized. No commits, GitHub updates, tests or implementation. Next: owner review of scope, contracts and acceptance examples; keep execution on hold.

L5. #61 session report, local revision `b657c8fb`, not verified on this checkout. `database/migrations/2026_12_10_153017_widen_sales_monetary_precision.php:17–40,54–63` widens cash amounts but adds precision evidence to sales and payments only. `app/Casts/MonetaryAmount.php:50–63` normalizes trailing zeros; the exact amount cannot establish the original rule. Reported receipt tests and database checks do not demonstrate D7 or D9.

L6. Integration checks before T3/T5: confirm #61's `Brick\Math\BigDecimal` and `decimal.js` contracts, `CashRegisterShiftResource.php:32` and reconciliation exact fields. Check movement amount string vs `resources/js/Types/cash-register-types.ts:110–118` numeric declaration, POS two-place limits in `RegisterSelectDialog.vue:158` and `CashMovementDialog.vue:90`, and float conversions in `Api/PosSessionController.php:58,135`. These are reported sibling-revision references, not current line guarantees.

L7. Owner: “Deberia ser la precision configurada en el sistema, la que esta en configuraciones”. “OK, vamos con tu plan” authorized local document update and review only. S4 and A6, A9–A10 distinguish the original per-operation rule from current settings. Owner approval was pending at this review.

L8. Owner: “Apruebo el plan”. D1–D9 and A1–A10 approved for planning. Keep Backlog and `execution:on-hold`. No implementation, tests, push or closure authorized.
