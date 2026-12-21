# CSH-04 · Correct openings and cash movements without rewriting closes
[Issue #55](https://github.com/crcesar15/sales-management/issues/55) · P1 · In progress · T2–T6 authorized, isolated verification only. Local checkpoints, no integration or closure.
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

Expected cash uses the valid opening plus valid physical cash receipts and entries minus valid exits, each once. Use the net `received_amount` when available: 20.00 tendered minus 9.87 change contributes 10.13, not the 10.125 applied plus another receipt. Do not add settlement rounding again. Preserve actual discrepancies. Do not generate balancing movements. Resolve known errors before closing; later clarification is not a deferral mechanism.

### S3. Historical clarification

- **D3 — “Cierre y comparación explicativa (recomendado)”**. Keep the original close, later linked evidence and actual new cash flows distinct. When evidence suffices, show corrected expected cash and the residual difference against the original count beside the original figures. Never relabel the comparison as the close.
- **D4 — “Sin vencimiento, con evidencia (recomendado)”**. No age cutoff. Require evidence, current authority and a reason. Preserve the original count, expected amount, difference, decision, closer and time. Never reopen, insert ordinary movements into a closed shift or change today's opening or expected cash.

If a legacy breakdown is incomplete, retain available original facts and identify what cannot be compared. Preserve the original `has_missing_receipt_evidence` warning independently of missing opening or movement precision. A linked clarification cannot turn an estimated receipt into verified cash. Do not manufacture a snapshot from today's aggregates or assume an unexplained difference is zero.

### S4. Precision at registration and correction

**D9 — “Deberia ser la precision configurada en el sistema, la que esta en configuraciones”**. For each new opening and physical movement, administration and POS must enforce the same system monetary precision (0–6) effective when the operation is saved. Validate on the server and persist the applied precision with that operation atomically. A movement can have a different precision from its shift opening. Do not change existing evidence when settings change.

**D7 — “Usar la precisión original (recomendado)”**. Use the original opening or movement precision throughout its chain, open or closed. Do not silently round an incompatible value. If missing historical precision changes the outcome, require evidence before applying the correction. Trace replacements and rectifications to the root operation, not the previous replacement. Accept only an explicit snapshot or unambiguous auditable evidence tied to that operation. Never infer precision from SQL scale, displayed digits, current settings or nearby payments. Leave unknown precision unknown; require documented clarification only when it affects admissibility or the result. Do not block consultation or independent actions.

Preserve exact decimal text across web, POS and API boundaries. Check significant fractional digits after removing trailing zeros. The six-place storage limit is not the business rule. Do not apply collection or commercial rounding to corrections.

### S5. Confirmation, retries and closure

**D8 — “Ok, vamos con tu recomendacion”** accepted “rechazar la confirmación obsoleta y exigir una nueva confirmación como aclaración histórica”. If closure wins before an open correction commits, reject the stale confirmation without applying it. Explain the changed effect, preserve the intended correction for review and require explicit historical confirmation with fresh authorization. Never automatically convert the request.

Proposed #56 contract: distinguish an already committed request from a new intent before applying stale-state rules. After checking current access, return the prior outcome for the same committed intent without creating a second correction, even after closure. Only an uncommitted stale intent requires D8 reconfirmation after closure. Competing edits against the same prior evidence cannot both take effect. If the correction wins, invalidate the earlier close review even when the net total is unchanged. Rolled-back changes must never enter the close.

### Execution clarifications and public contracts

- “Desde el detalle administrativo del turno (recomendado)”: corrections and history on the existing Web shift detail only. Use a contextual accessible dialog with reason, explicit impact, inline errors and retained input on stale confirmation; keep desktop/mobile layout, bilingual labels, dark/light, keyboard and authorized actions. POS retains creation and consumes corrected summaries without correction actions. Retain existing POS APIs; use Inertia for Web.
- “Sí, solo evidencia y revisión vigente (recomendado)”: #55 now supplies the cash snapshot and freshness check on both close paths for #54 to reuse. No `closed_by`, QR policy or new closure rules. Preserve unreviewed legacy read contracts without presenting recomputation as an original snapshot.
- “Pedir precisión y respaldo documental (recomendado)”: if a correction depends on unknown original precision, require documented precision and a verifiable evidence reference in addition to reason. Preserve that evidence for the entire chain. No invented legacy precision.
- Web POST `shifts.corrections.store` with `{shift}`, `request_id` UUID, `mode` (`open` or `historical`), `movement_id` (null = opening), `previous_id` (null = original, otherwise latest correction for this target), `action` (`replace` or `annul`), `amount` (decimal text for replacement), `type` (`cash_in` or `cash_out` for movement replacement), `reason`, optional `original_precision` and `precision_evidence`. Redirect back, session errors for validation or business conflict (`correction`), forbidden for unauthorized. Replay of identical intent is a no-op; reject key reuse with changed content.
- Detail props: `shift` retains original records, `reconciliation.exact` is valid while open and frozen for new closes, `corrections` is ordered oldest first with `id`, `movement_id`, `previous_id`, `action`, `amount`, `type`, `reason`, `mode`, `actor` (`id`, `full_name`), `created_at`, `original_precision`, `precision_evidence`. `comparison` is null if unavailable or an exact string pair `expected_closing`, `difference` for corrected historical cash. `reconciliation.review_token` also in POS summary; submit `review_token` on reviewed closes. Reject stale tokens even for net-zero changes, without breaking prior uncorrected, unreviewed client flows. Reject missing token after a correction. Compare composition including receipts, movements and correction identity. New entry checks lock the effective precision and save it alongside the amount; where no finance setting exists retain the pre-existing six-place acceptance, with no invented precision evidence.

### Interfaces and boundaries for review

| Owner | Agreement needed before the affected implementation or check |
| --- | --- |
| #53 · access | Reuse `ShiftAccessService` for visibility and the archived-actor lookup pattern. Ordinary movement creation and contextual close review do not authorize corrections. #55 enforces S1 and records each correction's reason, links, actor and time; #54 owns closer persistence. |
| #54 · closure | #55 supplies valid opening and movement evidence. #55 supplies the frozen cash breakdown and review freshness; #54 owns the close decision and single `closed_by` migration. Agree how history distinguishes unavailable legacy evidence from a complete comparison. |
| #56 · concurrency | V13 and V16 now cover #55. Before A8, confirm request identity, conflict response, lock ordering and review freshness. Coordinate A10 with V18 for configuration changes during registration. The research protocol is not execution evidence. |
| #61 · money | Reuse integrated `BigDecimal` and `decimal.js` support with decimal strings. #55 owns opening and movement precision evidence and channel parity (A6, A9–A10); #61 does not supply those snapshots. No bulk historical recalculation. |
| #49 · collections | Customer payment correction and omitted historical cash stay with #49. Its registration shift is not new cash. Consume valid physical receipt totals once; never alter sale or debt state here. |

Integrated references at `18ab3183`: [#53 access and actor evidence](issue-53-shift-access.md) and [#61 exact money](issue-61-rounding.md). See T1 below for remaining gaps. The sibling plans under `/var/www/html/sales-management.worktrees/<branch>/odd/tasks/<branch>.md` remain design references, not proof of integration: `issue-54-shift-closure` (`047375fe`):64–66,86–90 and `issue-56-shift-concurrency` (`963625d1`):85–90,110.

### Acceptance examples — not executed

Amounts in Bs. Unless stated otherwise, no other operations occur. Verify through authorized public flows and compare affected history, administration, POS and dashboard totals where exposed.

| Check | Expected evidence |
| --- | --- |
| A1 · Opening 300 → 30 | Original 300 retained, expected 30, no exit of 270. |
| A2 · Opening 300, exit 200 → 20 → 25 | Expected 100 → 280 → 275. Both obsolete exits visibly annulled; only 25 counts. Same and different authorized actors can correct. |
| A3 · Nonexistent exit 200, opening 300 | Expected returns to 300 without replacement. If later proven to be 20, linked rectification yields 280 while open; original stays annulled. |
| A4 · Entry 20 was an exit 20 | Expected falls by 40. No physical exit of 40. Replacement failure leaves the original valid and all totals unchanged. |
| A5 · Six months later, opening 30 → 35, unchanged net receipts 70 | Close remains expected 100, counted 105, difference +5. Separate comparison: expected 105, residual 0. Today's opening 30 stays 30. Separately, with no personal shift, clarify a closed exit 20 → 19: explanatory expected rises by 1, with no change to the close or today’s cash. |
| A6 · Historical evidence | Incomplete breakdown: no invented comparison. For a close with `has_missing_receipt_evidence` true, verify the original breakdown and warning survive both a later clarification and a precision change. Original precision 2, current 3: do not silently accept or round 20.125. If 20.00 is the only historical evidence, do not infer precision 2. Hold a precision-dependent correction for evidence without blocking history or an unrelated action. |
| A7 · Access and scope | Reject missing reason, missing authority, revoked access, unauthorized colleague/store and cross-shift targets. Preserve protected records, totals and correction chain. Authorized users can distinguish original, corrective and closing actors after archival. Deny correction with only own-movement creation or contextual close access. Check that register occupancy, nested sales and dashboard aggregates do not leak correction history, `exact` amounts or `has_missing_receipt_evidence` to unauthorized readers. |
| A8 · Competing writes | Exercise both close/correction orders, a net-zero composition change, rollback, competing corrections and lost-response replay before and after close. One effective result. A committed retry returns its prior outcome to an authorized actor. A pending correction overtaken by closure leaves the shift unchanged until explicit historical reconfirmation. |
| A9 · Channel parity and boundaries | For both openings and movements in administration and POS, precision 0 accepts 20.00 but rejects 20.1; 2 accepts 20.120 but rejects 20.125; 6 preserves 20.000001 and rejects 20.0000001. Verify exact readback and no new record or balance change on rejection. |
| A10 · Settings change within one shift | Open at precision 2, record an exit at 3, then switch to 2. Reject opening correction 30.125; accept exit corrections 20.125 → 20.126, even from the other channel. After close, a linked 20.127 clarification still uses 3 and changes only the comparison. Changing settings alone never changes totals. For a setting update racing registration, check both commit orders: the rule validated and the precision saved must agree, with no partial write. |

## Tasks

T1 is a static comparison. T4 in progress. Owner lifted the hold for T2–T6; discovery and cross-module review confirmed in `docs/ai-setup.md:300,349`. Use isolated synthetic data only after authorization. Preserve deployed migrations and require independent review of financial, access, persistence and concurrency changes.

- [x] T1 · S1–S5 · Coordinator: confirm the approved interfaces against integrated revisions before the affected checks; record unresolved dependencies. Static comparison refreshed at `d47fe1b7` (L14 onward); no runtime guarantees. Commit: 078b32c6.
- [x] T2 · S1–S5 · Test owner: establish the authorized regression contract for A1–A10, including rejected-state invariants and HTTP authorization. Commit: ad9ff168, 3c5c2061, a4d41cd3.
- [x] T3 · S1, S2, S4 · Backend/data: capture configured precision per operation and preserve linked evidence and exact valid amounts within one shift; verify A1–A4, A6–A7, A9–A10. Commit: 12f0b730, ec9d77ab.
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

L9. Owner: “Ok, has hasta el paso 3”. Local merge `d11cafca` preserves plan `860dab73` and includes `development` at `71148547`. T1 compares that revision with the sibling plans above. No implementation, tests, operational access or remote changes. The following observations supersede L5–L6 where the integrated revision differs.

L10. A1–A6: `app/Services/CashRegisterShiftService.php:248–291` uses `BigDecimal`, returns `exact` strings and counts net `received_amount` once. Missing receipt evidence falls back to `amount` with a warning, not proof of physical receipt. #54 still needs to preserve the reviewed breakdown and warning; #55 must keep later clarifications separate. #49 retains payment correction ownership. No valid correction chain or frozen breakdown proven.

L11. A7, A9–A10: `app/Http/Controllers/Api/PosSessionController.php:58,135` now passes validated values; the old POS input conversions and two-place limits in L6 are obsolete. Lines 99–106 still convert summary fields to floats. Use `CashRegisterShiftResource.php:32` exact values for monetary comparisons. `CashRegisterMovementResource.php:23` exposes a decimal string via `CashRegisterMovement.php:52` and `MonetaryAmount.php:20–23,50–63`, while `resources/js/Types/cash-register-types.ts:110–115` declares a number. Reconcile that mismatch before T5 and apply #53 access checks to both representations.

L12. A9–A10: Web and POS forms accept up to six places as text (`OpenShiftDialog.vue:48`, `RegisterSelectDialog.vue:36`, `MovementForm.vue:32`, `CashMovementDialog.vue:23`). `OpenShiftRequest.php:25`, `OpenPosShiftRequest.php:24`, `StoreMovementRequest.php:24` and `StorePosMovementRequest.php:23` validate numeric amounts and minima, not configured precision. Both movement requests require at least 0.01; D9 governs precision, not a lower minimum. Preserve that independent constraint unless separately approved. `CashRegisterShiftService.php:80–115,214–231` does not capture the effective precision per operation. T3 must address this, not infer it from the widened schema.

L13. A8, A10: #56 V13/V16 cover pending versus committed intents and retained evidence on paper only. Before concurrency checks, agree intent identity, conflict response and lock ordering with #56. Confirm V18 coverage for opening and movement registration: `app/Services/SettingsService.php:25–37` locks updates but `app/Models/Setting.php:43–51` reads without that lock. No race or serialization guarantee established. Recheck remaining #53/#54/#56 interfaces when integrated; no issue closure required for this comparison.

L14. Owner: “Corrigelo, necesito que se haga con rebase”, “53 se completo y los commits ya estan en development, volvamos a hacer el rebase”, “Ok, hagamoslo”. L9 describes a superseded merge, not the current branch history. The approved plan was rebased first to `1cbfb6dc`, then to `d47fe1b7` on `development` at `18ab3183`. The latter includes #53. Its integrated plan L35 reports independent review of S1–S7 within #53 only. This refresh is static; no #55 tests, implementation or change of hold.

L15. S1/A7 — `app/Services/ShiftAccessService.php:20–43,46–125` separates store-scoped history from actions. `ReportingScopeService.php:18–35` includes assigned archived stores and the administrative exception. Own movement creation needs `cash_movement.create` but not `shift.manage`; correcting it needs both. Colleague movement creation also requires both history grants and management. `PosSessionService.php:46–82` scopes POS to the operator's open shift. Contextual close review can work without history access; it must not unlock corrections or impose a personal shift on documentary clarification.

L16. S1/S3/A5–A7 — `CashRegisterShiftController.php:139–154` loads archived cashiers and movement authors. Preserve the existing boundaries: occupancy only in `CashRegisterResource.php:27–30`, `canViewShift` for nested sales in `SalesOrderResource.php:77–84`, and `visibleShifts` before dashboard aggregation in `DashboardService.php:376–414`. `CashRegisterShiftService.php:145–162,187–204` logs close activity but does not write `closed_by`. #54 still owns transactional closer attribution, post-count review and the frozen breakdown. Never substitute the cashier or reconstruct the closer from activity.

L17. S2/S4/A1–A6, A9–A10 — supersedes the L11 type mismatch: `resources/js/Types/cash-register-types.ts:114–119` now declares `amount: string`, matching `CashRegisterMovementResource.php:19–25`. No type repair needed. `CashRegisterShiftService.php:250–296` retains net receipts, fallback warning and exact strings. POS summary floats at `Api/PosSessionController.php:99–106` remain unsuitable for exact comparisons. The four requests in L12 still validate numeric amounts and minima, not configured precision. `CashRegisterShiftService.php:105–114,225–232` still lacks per-operation precision evidence. D7/D9 and the #56 coordination in L13 remain open for implementation and verification.

L18. Owner: “Levantar la pausa y avanzar de T2 a T6”, “Autorizar seguimiento directo de #55 (recomendado)”, “Desde el detalle administrativo del turno (recomendado)”, “Sí, solo evidencia y revisión vigente (recomendado)”, “Pedir precisión y respaldo documental (recomendado)”. GitHub confirmed Ready for implementation / In progress, hold removed. Supersedes earlier closure handoff only for cash evidence and freshness. No integration, push, operational data or closure. Local branch `issue-55-shift-corrections` at `d47fe1b7`. Pest isolated testing SQLite memory verified. Risk items 1–4: schema, authorization, shared reconciliation and concurrency.

L19. Owner: “Sí, autorizar MySQL temporal (recomendado)” for temporary local isolated MySQL without networking; dispose after verification. T2 test tree 7e5998dfb36ed347944392aeeaf67df04a0c1ffb. Baseline d47fe1b7: global PHPStan 3 errors; ESLint 25 errors and 4 warnings unrelated. SQLite in memory RED 19/21 (missing route, precision checks, review token); scoped Pint and PHPStan pass after adding Pest fixture types. Chromium RED at PW_TEST_PORT=31855: 6 missing correction/precision behaviors, 4 existing checks passed. UI verification level 4. No implementation success inferred.

L20. T3: MySQL 8.4 isolated socket, REPEATABLE READ, preexisting 300.123456/20.123456 retained with null evidence. Two roots supported; duplicate intent/predecessor rejected, rollback clean. Migration independent review passed (25 SQLite checks). Scoped PHPStan and Pint passed on 13 backend files after movement resource mixin; 40 SQLite cases with deprecations, 631 assertions, exit 0. Full ShiftCorrection intermediate run: seven T4 failures only (comparison and review token). T2 tree unchanged. No concurrency verdict yet.
