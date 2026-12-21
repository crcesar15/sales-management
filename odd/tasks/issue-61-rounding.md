# CFG-04 — Monetary precision and upward collection rounding ([#61](https://github.com/crcesar15/sales-management/issues/61))
Target: `/var/www/html/sales-management.worktrees/issue-61-rounding`, branch `issue-61-rounding`, local `development` at `39eba3599f9a8e00b3e05dd6ddaf30e726954e30`.
**Execution authorized for T1–T5.** Local dependencies and isolated synthetic verification only. No operational access, OpenSpec edits, publishing, merge or closure.

## Specs

**Separate the commercial total from the amount to collect.** Settling a historical debt of 10.125 at two decimals requires 10.13 received, 10.125 applied and 0.005 identifiable settlement rounding. The debt is zero. The difference is neither returnable QR excess nor a cash-close tolerance.

Approved baseline: [Settings](../../openspec/specs/settings/spec.md#requirement-configurable-monetary-precision-with-two-initial-decimals) (94–153, 213–219), [Sales/POS](../../openspec/specs/sales-pos/spec.md) (320–347), [Collections/debt](../../openspec/specs/collections-debt/spec.md) (181–220, 348–415), [Cash/shifts](../../openspec/specs/cash-registers-shifts/spec.md) (255–283, 414–418) and [Dashboard/reports](../../openspec/specs/dashboard-reports/spec.md) (173–176, 290–299). [Settings discovery](../../openspec/specs/settings/discovery.md) records evidence and ownership, not additional requirements.

### Decisions accepted for this proposal

The decisions below include owner refinements not yet incorporated into OpenSpec. They do not supersede lifecycle, authorization, fiscal or historical safeguards.

S1. **Configuration.** D01 — “De 0 a 6 (recomendado)”: accept integer precision 0–6, initially 2. Preserve zero. Apply changes to new calculations and collections, not to existing operations merely viewed or stored. Only permitted edits requiring recalculation use current precision; preserve the saved tax rate, protected prices and collected-amount floor. When a legacy rate is missing, block only edits that require tax recalculation. Leave consultation, collection and non-recalculating changes available. Rate recovery belongs to #47.

S2. **Commercial calculation.** D02 — “Al más cercano, empate hacia arriba (recomendado)”: use `HALF_UP` for positive commercial amounts. D03 — “Mantener el redondeo por línea (recomendado)”: round each line before summing. D04 — “Redondear el descuento antes de restarlo (recomendado)” for a global percentage discount. D05 — “Por subtotal de cada tasa (recomendado)”: round tax on each rate's aggregate taxable base when permitted by fiscal rules. New or changed manual fixed discounts, including line and header amounts in Sales and POS, must be representable at the current precision. Reject 1.234 at precision 2, accept at 3. Preserve unchanged historical discounts, without silently rounding user input. This does not restrict unit prices or percentages to current precision or define discount allocation across different tax rates.

S3. **Collection.** D06 — use current precision and `CEILING` for positive collection amounts with nonzero discarded fractions only. Never reprice the sale to collect it. D07 — “Conservar el saldo exacto (recomendado)” after partial payments. D08 — recognize the identifiable rounding difference on settlement, not on the first partial payment. Preserve actual receipt, valid application, settlement rounding and true excess separately. The existing payment amount remains the applied amount. Use actual net receipts for cash and valid applications for debt and the primary collection indicator. Do not fabricate missing historical evidence. Reject manual receipts with nonzero digits beyond current precision without recording movements (10.126 at two decimals); never round declared money. Provider evidence is separate. For historical cash payments without received_amount, keep the applied amount in the cash calculation, identify missing receipt evidence and preserve existing closes and payment records. Reject excess manual Sales receipts without altering the typed amount. Allow explicit remaining-balance fill. Send plain decimal strings. Actual provider excess remains with #50/#57.

S4. **Correction.** D09 — “Usar la precisión del cobro original (recomendado)” for documentary corrections. Annul the original application and its rounding effects without repricing; retain the original, reason, actors, dates and linked replacement. Do not infer a refund, new cash receipt or reopened close. An independent new collection uses current precision. D10 — “Exigir evidencia antes de clasificar (recomendado)” if unknown historical precision affects classification. Leave unresolved differences unclassified until supported; do not infer precision from column scale. Integration of this contract remains with #49 and the joint post-close scenario with #62, not a new lifecycle in #61.

S5. **Presentation.** D11 — “Mostrar los decimales necesarios (recomendado)” on historical sales and payment documents. D12 — “Ampliar los decimales de las filas (recomendado)” to reconcile displayed rows and totals without artificial adjustments. D13 — “Resumen con acceso al valor exacto (recomendado)” for Dashboard costs: aggregate before display rounding, identify approximations and distinguish unknown, zero and small positive costs. Do not present incomplete profit as definitive. The primary collection indicator measures valid application, not gross receipts.

### Technical direction and compatibility

S6. **Preserve exact values across boundaries.** Reuse `brick/math` `BigDecimal` in PHP. Keep intermediate precision until the applicable rounding stage. Avoid binary floating-point conversions in authoritative calculations. Preserve existing numeric response fields and add an `exact` block containing decimal strings for affected sales and POS consumers; do not remove legacy fields. Preserve nulls for missing evidence. Keep server results authoritative and previews consistent. Use owner-approved `decimal.js` for local monetary arithmetic, with explicit rounding modes and decimal strings at exact boundaries. Laravel remains authoritative.

- Candidate storage for affected amounts: `DECIMAL(10,2)` → `(14,6)`, `(12,2)` → `(16,6)`, `(14,2)` → `(18,6)`. Preserve integer capacity. Target MariaDB. Verify actual decimal storage and locking on isolated MariaDB before deployment; SQLite alone cannot establish them. Keep existing `(20,12)` and `(24,12)` costs. Storage scale does not dictate display precision.
- Retain evidence of precision at calculation, permitted recalculation and collection, including original precision for documentary corrections. Agree physical representation with Collections before changes. Do not invent historical precision, rates or settlement differences. No bulk historical recalculation. Future schema work requires new incremental migrations; never edit deployed migrations.
- No universal upward rounding for costs, profit, allocations or supplier payments. No new permission model, general redesign, provider integration, refund workflow, shift redesign or operational cleanup in this issue.

S7. “Seguridad financiera: invalidar la confirmación POS si cambia el comprador e impedir entregas con totales redondeados a cero.” Preserve zero drafts, not validation or handover. Example: 0.49 at precision 0.
S8. “Precisión e historial: corregir descuentos de filas repetidas, listados históricos y entradas de Caja desde POS.” Keep historical 0.125 and 0.345 with their unchanged prices 10 and 20 when swapping quantities 1 and 2. Show 10.125 in both lists. Keep opening and cash movements exact through POS, matching admin, without changing #55.
S9. “Límites monetarios: controlar el desbordamiento provocado por el redondeo ascendente.” A balance of 9999999999.999999 at precision 2 quotes 10000000000.00, beyond the supported amount. Do not truncate or reprice it.

### Acceptance checks

Isolated evidence: AC-01–15 and AC-19–21, including the current single-rate tax contract. AC-23 passed through synthetic SQLite and browser boundaries; AC-24 has structural and SQLite evidence only. Physical MariaDB scale, locks and interrupted migration recovery remain pre-deployment checks. AC-16–18 and AC-22 remain with the related workflows per L17.

Use isolated synthetic data only after separate authorization. Examples use two decimals unless stated otherwise. Check observable amounts, balances and unchanged protected history through the affected public interfaces.

| ID | Scenario | Expected result |
| --- | --- | --- |
| AC-01 | Configure 0 decimals | Zero survives save, reload and calculation. |
| AC-02 | Configure 6 decimals | Applicable new calculations retain six decimals. |
| AC-03 | Submit invalid precision outside 0–6 | Reject without changing the valid setting. |
| AC-04 | Commercial line 10.125 | 10.13. |
| AC-05 | Commercial line 10.124 | 10.12. |
| AC-06 | Lines 10.125, 6.125 and 8.125 | 10.13 + 6.13 + 8.13 = 24.39. |
| AC-07 | Global 10% discount on 10.05 | Discount 1.01; net 9.04. |
| AC-08 | Two taxable bases of 5.05 at the same 10% rate | Aggregate tax 1.01; total 11.11. |
| AC-09 | Increase or reduce precision; consult a saved operation | Historical prices, costs, tax and totals remain unchanged. |
| AC-10 | Permitted commercial correction requiring recalculation | Current precision, saved tax rate and existing commercial guards. |
| AC-11 | Collect old 10.12 balance at three decimals | 10.120 without repricing. |
| AC-12 | Collect 10.120 | 10.12 without increment. |
| AC-13 | Collect 10.121 | 10.13, not 10.12. |
| AC-14 | Settle 10.125 | Receive 10.13, apply 10.125, rounding 0.005, zero balance and zero true excess. |
| AC-15 | Pay 5.00 against 10.125 | Exact balance 5.125; final 5.13 settles it with 0.005 rounding. |
| AC-16 | Annul AC-14 after changing to three decimals | Restore debt 10.125 and reverse original application and rounding effects without inferring a refund. A new collection is 10.125. |
| AC-17 | Correct a historical receipt when unknown precision changes classification | Require evidence; no assumed rounding or automatic return. |
| AC-18 | Actual QR receipt exceeds valid application and approved rounding | Preserve the true excess separately. |
| AC-19 | Report two historical sales of 10.125 | Rows show 10.125 each; total 20.25, not 20.26. |
| AC-20 | Aggregate twelve-decimal historical costs | No premature truncation; exact detail accessible. |
| AC-21 | Compare unknown, explicit zero and small positive costs | Distinct results; incomplete profit is identifiable. |
| AC-22 | Correct a payment after close | Original close preserved; correction linked. Include the #62 scenario below. |
| AC-23 | Save and retrieve six-decimal amounts | Exact round trip through affected storage, server and client boundaries. |
| AC-24 | Widen monetary scale | Previously representable integer ranges and existing values remain supported. |

**Joint AC-22 scenario with [CFG-05/#62](https://github.com/crcesar15/sales-management/issues/62).** Use a synthetic receipt before both timezone and precision changes, corrected after its original shift closed. Preserve the original instant, business date, custody, close and monetary evidence. Distinguish effective date, registration times and actors for original and correction. No second income or shift of closed figures. Collections/Reports own the later integration evidence. Neither issue blocks the other's investigation; #61 does not choose a timezone transition cutoff.

## Tasks

T1 scoped checks passed. T2 isolated checks passed; T3 verified; T4 current flows verified; T5 verified within L17 scope; physical MariaDB checks outstanding. References identify contracts, not a requirement to close every linked issue first.

- [x] T1 — S1–S3, S6 · Shared monetary policy and configuration · Route: Settings/backend and configuration UI · AC-01–06, AC-11–14 (policy examples; see T4 for current integration) · Commits: `a7832abd`, `d9979e84`, `90fae963`.
- [x] T2 — S1, S3–S4, S6 · Persistence and compatibility · Route: schema, models, validation and transport; independent data/contract review · AC-09, AC-17, AC-23–24 · Commits: d1c4b910, f9c45683, c1176001, a2f77a3c, 06c54bb3, 211ddbe6.
- [x] T3 — S1–S2, S6 · Commercial calculation and previews · Route: Sales/POS with SAL-03/04 · AC-04–10, AC-23 · Commits: 942ecbb9, 087263ee, 22f62608, fd156aed, a79b2ad3.
- [x] T4 — S3–S4, S6 · Collection integration and reconciliation · Route: Collections with COL-01/02/03; independent financial and concurrency review · AC-11–18, AC-22–23 · Current flows per L17; commits: 4cc3da7a, fb1f2252, f2608549, 94c90a02, 0d27014e.
- [x] T5 — S3–S6 · Consumer reconciliation · Route: Cash, QR, Dashboard/Reports and affected allocation consumers · AC-14, AC-18–23 including #62 · Current flows per L17; commits: e47d7cda, 527b7fd5, 4e27961b, fff3e0ad, 5b5ec6c4, a9f8f723, 0f85df64, 43576494.

- [x] T6 — S6 · MariaDB smoke checks · ephemeral only, see L24.
- [ ] T7 — S7 · POS buyer and zero sale guards · PHP and review · Commit: pending.
- [ ] T8 — S8 · Historical row matching, both sales lists and POS cash inputs · PHP/Vue and review · Commit: pending.
- [ ] T9 — S9 · Collection range boundary · PHP/Vue and review · Commit: pending.

### Dependencies by first affected phase

| Phase | Owner / interface | Required decision or evidence |
| --- | --- | --- |
| T2 | CFG-04 and COL-01/#48 | Confirm database engine, safe widening, historical evidence model and receipt/application/rounding representation. Inventory API, Inertia and TypeScript consumers before changing numeric fields. |
| T3 | SAL-03/#46 and SAL-04/#47 | Confirm permitted corrections, paid floor, retained tax rate, preview parity and allocation of discounts across rates before the affected fiscal scenario. |
| T4 | COL-01/#48, COL-02/#49, COL-03/#50 | Agree payment records, reasoned annulment/replacement and true excess handling. Verify concurrent collections cannot apply the same debt twice. |
| T5 | QR-01/#57 and CSH-03/#54 | Provider-supported precision and receipt evidence for QR checks; original close and subsequent correction linkage for cash checks. |
| T5 | Dashboard/Reports and CFG-05/#62 | Reconcile exact historical aggregates and obtain the joint post-close scenario evidence. |
| Before touching Purchase allocations | PO-01/#17 and PO-05/#21 | Purchase retains agreement, allocation and settlement rules. Do not change them by inference. |

Ledger, schema and shared transport changes require independent review before acceptance. Passing policy examples alone does not verify integrated financial outcomes.

## Log

L1. Owner request for this document: “OK, crea el odd/task”. Original investigation: “Issue #61 — CFG-04 | Precisión monetaria y redondeo hacia arriba en cobranzas. Respondé en español. Sesión dedicada exclusivamente a investigación técnica de solo lectura. Confirmá raíz /var/www/html/sales-management.worktrees/issue-61-rounding, rama issue-61-rounding limpia y base development local 39eba359. Skills reutilizadas, sin dependencias instaladas. Leé AGENTS.md, docs/workflow y las skills aplicables. Revisá el alcance de crcesar15/sales-management #61 y los requisitos aprobados en openspec/specs. Estado al abrir: P1, Backlog, Needs investigation, execution:on-hold. Contrastá las reglas aprobadas con los cálculos actuales de precisión, recálculo y redondeo del importe a cobrar. Diferenciá el total comercial del importe de cobro, rastreá los puntos afectados, identificá dependencias reales por fase y decisiones pendientes, sin asumir reglas nuevas. Entregá hallazgos con referencias y próximo paso recomendado. No implementes, modifiques archivos, instales dependencias, ejecutes pruebas, accedas a datos operativos, alteres Git o GitHub ni levantes la pausa. No toques otros worktrees. Detenete al terminar el diagnóstico.”

L2. Static evidence at `39eba359`: `UpdateFinanceSettingsRequest.php:19` accepts 0–6; `resources/js/Pages/Settings/Index.vue:171–188` replaces zero via `|| 2`. `app/Services/SalesOrderService.php:194–211,380–382,535–590,604–662,941,1118–1158` shows current tax lookup, fixed two-decimal calculations, payment tolerances and QR remainder. `app/Http/Resources/SalesOrder/SalesOrderResource.php:30–37` and `app/Http/Resources/SalesOrderPayment/SalesOrderPaymentResource.php:25–27` convert amounts to floats. `resources/js/Types/sales-order-types.ts:15–19,83–85,99–102` expects numbers.

L3. `composer.json:12` declares `brick/math`. `app/Services/PurchaseOrderTotalsService.php:38–59` and `app/Services/InventoryCostService.php:31–32` provide decimal precedents. `app/Services/AmountAllocationService.php:14–51` allocates cents. `app/Services/CashRegisterShiftService.php:142,182,251–261` and `app/Services/DashboardService.php:84–129,300–303` are reconciliation boundaries. Static findings are not reproduced incidents.

L4. Owner accepted the proposal in conversation: “De acuerdo”. #62 coordination confirmed the joint scenario is future evidence, not a blocker. No application tests, operational inspection, board updates or implementation authorized. Next unverified step: confirm execution clearance and verification boundaries before T1; keep the hold in place meanwhile.

L5. “Ok, iniciemos con la implementacion” — “Sí, autorizar las cinco fases”. Owner confirmed discovery and cross-module review, lifted the hold and authorized local dependencies and isolated synthetic checks. Verified target branch and base; #61 is In progress / Ready for implementation without the hold.

L6. Owner decisions: “Bloquear solo el recálculo sin evidencia (recomendado)” and “Sí, conservar la aplicación separada (recomendado)”. S1 and S3 updated for legacy tax and receipt/application compatibility.

L7. Slice base `39eba359` (local development, not origin/master). Plan `4daf158c`, browser test `a7832abd`, PHP tests `d9979e84`. T1 RED: saved zero displayed two; six passed. Missing policy and boolean acceptance reproduced. GREEN: `npm run build`, `npm run test:e2e -- precision.smoke.spec.ts` (2 passed), `npm run type-check`, scoped ESLint, Pint and PHPStan passed. `XDEBUG_MODE=off php artisan test --compact --filter=MonetaryPrecision` on SQLite :memory: exit 0 (130 assertions; 6 deprecations). Independent PHP review accepted T1. Global `npm run lint` exit 1 on both base and T1 (identical 25 errors, 4 warnings); `vendor/bin/phpstan analyse` exit 1 on both (MeasurementUnitTest:120, ProductDescriptionValidationTest:17,27). Full Pest suite exit 2: 17 failures; the same 17 failures reproduced in BrandTest, CatalogTest, CategoryTest, MeasurementUnitTest and VendorCrudTest on isolated `39eba359` and T1 (both exit 2, 519 assertions, identical failure names and locations). No changes to unrelated tests.

L8. Owner: “MariaDB” and “Rechazar el ingreso manual y pedir corrección (recomendado)”. T1 sealed `90fae963`; PHP MySQL driver present but no local MariaDB server executable on PATH. Engine-specific validation remains pending.

L9. Owner: “Conservar los números y añadir importes exactos (recomendado)”. T2 schema slice: test `1998d47d`, migration `d1c4b910`. RED two missing-schema failures; GREEN `--filter=MonetaryPrecisionSchemaTest` 28 assertions, exit 0 with two deprecations. Scoped Pint/PHPStan clean. Independent structural review passed. Before deployment verify actual MariaDB precision, locks, constraints and recovery from interrupted ALTER statements in isolation.

L10. “Ok, lo entiendo y agreguemos tus sugerencias” — owner approved decimal.js. T2 model tests `65e34e4f`, transport tests `e02ee7ea`. Independent review found binary residuals in split-payment requests and Eloquent object caching before reload. Correction verified independently: five exact splits accepted by PHP; `BigDecimal` assignments now serialize before reload. Decimal.js pinned `f9c45683`, cache regression `8a0c65f4`, models and transport `c1176001`. Focused Pest 324 assertions with 19 deprecations, scoped Pint/PHPStan/ESLint and type-check passed. Browser submission is pending the dedicated Playwright port; T3 calculation work is independent.

L11. Owner: “Limitar los descuentos nuevos a la precisión vigente (recomendado)”. Keep the original POS rejection test; adjust only unsealed T3 fixtures for this new decision. No silent rounding of new manual discounts.

L12. “Sí, usar otro puerto local”. Owner authorized a test-only port override to resolve the shared 31847 conflict. Keep loopback-only isolation, no reuse of another server, and port 31847 by default. Use `PW_TEST_PORT=31861` in this checkout's browser commands.

L13. Browser infrastructure slice `a2f77a3c` (relative to `development`, not `origin/master`): port 80 origin normalization reproduced RED then GREEN via `node --test tests/Browser/origin.test.mjs`; independent recheck approved. Local process declaration avoids leaking Node timer types into Vue; `npm run type-check` passed. T3 preliminary regression: 1,376 assertions, 102 deprecations, exit 0; independent review identified tiny JSON numbers and repeated variants with omitted amounts, pending corrections.

L14. T2 split payment slice: browser test `06c54bb3`, fix `211ddbe6`. RED: 3 failed including 0.129999999999999 vs 0.13. GREEN: six Chromium checks passed on 31861, including the POST amounts 9.990001 and 0.133455 after explicit selection and blur; scoped ESLint clean. This verifies request contents, not settlement persistence. Physical MariaDB validation remains a separate pre-deployment blocker.

L15. Owner: “Conservar el cálculo histórico e identificarlo (recomendado)” — “Para esos cobros, mantener el importe aplicado en el cálculo de caja e indicar que falta evidencia de recepción. No completar ni modificar el registro original.” Existing closes remain unchanged.

L16. T3 backend `942ecbb9`, `087263ee`; browser tests `22f62608`, Sales `fd156aed`, POS `a79b2ad3`. Review slices separated by behavior (backend tests and implementation exceed 400 changed lines). Independent probes passed 16 tiny JSON cases and 26 repeated-row permutations. PHP regression 1,708 assertions, 90 deprecations. Chromium 4/4 after restoring explicit buyer selection, retaining discount mode and comparing subtotals numerically while typing. Scoped ESLint/Pint/PHPStan and type-check passed. Catalog lookup remains numeric; saved amounts use exact strings.

L17. “Mantener los flujos nuevos en sus issues (recomendado)” — “Completar y verificar lo que existe en #61. Dejar explícitamente pendientes la anulación y corrección posterior al cierre (#49/#62) y el exceso QR real (#50/#57), sin simular evidencia.” AC-16–18 and AC-22 remain cross-issue checks.

L18. “Rechazar el exceso sin cambiar lo escrito (recomendado)” — “Mantener el importe visible y exigir que se corrija o se use «Completar saldo». Actualizar la prueba de T2 que hoy espera un recorte automático.” Supersedes the T2 cap and numeric request expectations; decimal strings for manual Sales payments, unchanged numeric response compatibility. T4 tests `4cc3da7a`, implementation `fb1f2252`: initial 14 failures, 15 cases green; stale quote RED 4 then 347 assertions green, independent review approved. SQLite does not establish production concurrency.

L19. T4 current collection flows verified under L17–18. Browser tests `f2608549`, POS `94c90a02`, Sales `0d27014e`. Chromium: five Sales scenarios passed after replacing automatic caps; eight POS scenarios passed across two runs (corrected the fixture: 20.01 − 10.13 = 9.88). Independent review passed the 16-case decimal boundary probe and stale quote guard. Type-check and scoped lint passed. AC-16–18/22 are not closed by this evidence.

L20. Cash tests `e47d7cda`, server `527b7fd5`, presentation `4e27961b`. Independent review caught a JSON cast losing significant digits: RED three failures, GREEN eight cases/336 assertions, shift regression 352 assertions. Chromium confirmed the legacy evidence notice and a 0.000001 close difference. Allocation tests `fff3e0ad`, change `5b5ec6c4` preserve two 10.125 lines even when net is 20.25. Thirty default-scale comparisons against 39eba359 had identical output, errors and exit status.

L21. Dashboard tests `a9f8f723`, server `0f85df64`, presentation `43576494`. Independent review approved. Consumer regression 70 cases/634 assertions; final Dashboard precision check 45 assertions including a line spanning two batches. Keyboard and touch disclosed exact 0.000000000001. Legacy missing net allocations remain RPT-02; no inferred backfill. Full-year query performance has not been measured against MariaDB.

L22. Final Chromium regression: 22/22 passed using `PW_TEST_PORT=31861` with isolated fixtures. Production build passed with the chunk size warning. Type-check, scoped ESLint and non-fixing Pint passed. Repository ESLint output was byte-identical to baseline (25 errors and four warnings); PHPStan retained the three pre-existing diagnostics at MeasurementUnitTest.php:120 and ProductDescriptionValidationTest.php:17,27.

L23. Final full SQLite suite: exit 2, 10,759 assertions, 1,062 deprecations, 58 passed, 17 failed. Failure names, test locations and missing routes matched the previously verified baseline (Brand, Catalog, Category, MeasurementUnit, VendorCrud). The additional two-batch cost test was also run separately after it was added. No deployment or external publication. MariaDB verification remains mandatory before deployment.

L24. Temporary MariaDB 11.8.6 at b657c8fb: forward migration preserved 9999999999.99 and null evidence, exact 9999999999.999999 round trip, second connection blocked on FOR UPDATE and repeat rejected after commit. One receipt 10.13 = 10.125 applied + 0.005 rounding. Clean shutdown and disposal. No interrupted ALTER recovery test.

L25. “Ok, vamos con tu recomendacion” — owner authorized the six integrated review findings in S7–S9, minimal corrections and separate commits with focused tests and independent review. No #55 expansion, publication or merge.
