# #48 COL-01 | Collection evidence for Administration and POS
`issue-48-collections`, proposal baseline: local `development` `51b317b5`. S1–S7 are owner-agreed behavior; the implementation proposal below is pending approval. P2 / Needs investigation / Backlog / `execution:on-hold`.
For #54 read S1–S3 first. Sources: [#48](https://github.com/crcesar15/sales-management/issues/48), including the Cash/Shift and Settings refinements, [approved baseline](../../openspec/specs/collections-debt/spec.md) and [discovery evidence](../../openspec/specs/collections-debt/discovery.md).

## Specs

### S1 — What #54 counts and freezes

Use [#54 S2, S3 and S9](issue-54-shift-closure.md). Select actual receipts by receiving shift, not sale creator, original store, sale shift, effective day, delivery or final payment timestamp. One receipt counts once even if its application changes. Each POS component has its own method and evidence. Logical evidence below is not a promise of new column names.

| Evidence from #48 | Use by #54 |
| --- | --- |
| Stable receipt identity, sale/application link, method, original collector, receiving shift/store, registration instant and effective business date, optional proven effective time | Identify custody and review details; show late receipts with both dates. Preserve the reviewed set and original close. |
| Exact net `received_amount`, applied `amount`, settlement rounding, actual QR excess, recorded precision, cash tender and change where applicable | Count net cash once, never subtract change again. Compare actual gross QR receipts separately, not merely amounts applied to debt. |
| Confirmation actor/time, reference and protected evidence when provided, application validity and linked corrections, known evidence gaps | Distinguish verified receipt, incomplete history, disputed receipt and corrected allocation. A file is not confirmation. #50 supplies confirmed returns separately. |

Expected cash = valid opening + net new cash receipts (advances and later collections included) + valid cash entries − valid cash exits. Exclude QR, unpaid balances, documentary reallocations and previously counted money. Opening 50 + cash 100 + QR 80 + cash collection 40 − exit 10 gives **180** physical expected, QR **80** separately.

Registration requires individual manual QR confirmation. Closure requires review of the set and details of incidents, not reconfirming every correct receipt or attesting to an empty set. A confirmed excess awaiting return is not itself an incident. An unresolved QR discrepancy blocks ordinary close even at cash equality. Exceptional closure does not resolve it. Coordinate with #54/#56 so a receipt either enters the reviewed set or invalidates stale review; no posting after close, no silent change to frozen figures. Verify both write/close orders before claiming integration.

### S2 — Effective date, registration and historical evidence

Use [#62 S2](issue-62-timezone.md). Require the civil effective date, defaulting to today in the effective business zone. Allow earlier dates, reject future dates/times. Time is optional; do not invent midnight or substitute registration time for unknown receipt time. Keep actual system registration instant, actor and shift independently. Preserve recorded business dates across zone changes.

- Monday QR confirmed and entered Tuesday: retain Monday effective date, Tuesday registration and collector shift. Reconcile once in Tuesday's QR set, visibly dated Monday. Never reopen Monday. Effective-date reporting and shift reconciliation answer different questions.
- Ordinary cash follows actual custody, including a shift crossing midnight. Money received by a previous shift, even earlier today, is not new cash. Omitted historical cash requires separate authorized regularization, confirmed original receipt and inclusion in the historical count, original shift/close links and current registration context. No new drawer increase.
- Historical QR 100 with no proven receiving shift stays in payment history and retains its valid application. Do not assign by date, actor or sale shift, invent evidence, rewrite closes or include it in attributed shift totals. Flag incomplete evidence. Review only if it affects a specific reconciliation; an unresolved discrepancy is an incident. No new historical matching workflow. Preserve #54's legacy cash fallback to `amount` with `has_missing_receipt_evidence` through review, frozen evidence, POS and history; fallback is not proof.

### S3 — Amounts, actual QR and retries

Reuse [#61 S3](issue-61-rounding.md) and `app/Services/MonetaryPrecisionService.php`. Use exact decimal strings, current precision for new collections, original evidence for corrections. Never reprice the sale. Round upward only when discarded digits are nonzero: 10.12 → 10.120 at three places; 10.121 → 10.13 and 10.120 → 10.12 at two. No closure tolerance.

For an ordinary confirmed receipt, net cash retained or actual QR received = valid initial sale application + settlement rounding + real QR excess. Preserve the original breakdown separately from subsequent corrections and returns.

| Case | Required outcome |
| --- | --- |
| Historical debt 10.125, receive 10.13 | Apply 10.125, rounding 0.005, debt zero, no excess. Cash tender 20 gives 9.87 change and 10.13 net. |
| QR expected 90, confirmed 80 | Apply 80, leave 10. Administration records the partial. POS retains the verified 80 without charging twice; no completion or handover until fully paid. Include the real receipt even while the sale is incomplete. |
| QR confirmed 100 against 90 | #48 records 100 received, 90 applied, 10 pending return linked to the receipt. #54 reviews 100 QR, zero cash. No credit or allocation to another sale. |
| Repeated submission or notice | No second receipt, application, excess or drawer effect. Reconcile uncertain results before retry. Distinct legitimate partial payments remain possible. |
| Second real identical QR, including after settlement | Explicitly verify and confirm a different successful receipt even without a bank reference. Retain its separate identity. With zero balance the full receipt is excess, **not** a zero-value sale payment. |

#50 owns the separate complete, confirmed QR-only return, independent authority, original access and current responsible shift. Requests, failures and pending attempts do not clear excess. Link the return without changing the original receipt/close, reducing debt twice or moving cash. Verify prior attempts before retry. No automatic provider integration or assumed single-success guarantee (QR-01).

### S4 — Collection authority and method scope

Consume #44's authorized sale access and current receiving-shift decision, not a second access policy. Administration requires `sales.manage`, applicable consultation and `sales.view_all` for colleagues' sales. Preserve applicable account, assignment, scope and superadministrator rules without bypassing business guards or POS draft ownership. Viewing history needs scoped consultation, not an open shift; consultation alone cannot collect.

Both cash and QR require the actual collector's own current open shift in an authorized active store. Ana's sale stays in A when authorized Bruno receives in B; preserve both identities. Original shift need not be open. Preserve collection of eligible delivered debt after customer/origin-store retirement without restoring either. An open shift alone grants no sale access.

Restrict **new** administrative and POS collections to cash and QR in both UI and direct requests. Reject cards and transfers without side effects. Preserve historical method readability and independent Purchase policy; do not narrow the shared enum globally.

### S5 — Partials, delivery and cash entry

One sale per application, positive and no more than remaining balance. Exclude annulled applications, rounding and unapplied excess from valid paid amounts. Keep delivery independent: 200 validated, 50 advance, 150 pending before delivery, 150 debt on handover, 60 collected leaves 90. Full prepayment creates no debt and does not itself deliver. No anonymous debt, POS credit, grouped allocation or automatic forgiveness.

Administration records cash and QR as separate collections with independent evidence. POS keeps mixed payment with per-component evidence and full settlement before completion. Prefill cash tender with the rounded amount to collect; allow editing and require confirmation. Calculate change against that amount. Do not silently reduce the requested application if tender is insufficient. Against 90, tender 100 gives 10 change and 90 net. For a partial 40 tendered as 50, return 10, count 40 and leave 50. For 80 tendered against requested 90, explicitly revise to 80 or complete tender before posting.

### S6 — Confirmation, proof and history

Every QR component requires explicit operator confirmation of actual successful receipt and amount in the account/provider. Keep actor and confirmation time. Neither a claim, reference nor screenshot suffices. No mandatory second entry of the amount.

Reference and one file are independently optional per receipt in both channels. Accept JPG, PNG or PDF up to and including 5 MiB, validating content. No public link. Only authorized sale-history readers may retrieve it, including after annulment. Preserve the original. If supplied proof is invalid or cannot be retained, do not complete registration. Allow retry or explicit removal without collecting again; verify uncertain outcomes first. No partial financial posting on rejection. Verify missing, invalid, oversized, unauthorized, failed and retried cases.

Use existing Sales history, showing dates, identities, shift, method, amounts, reference, evidence and correction links within scope. No separate customer receipt application.

### S7 — Correction compatibility and delivery boundary

#49 owns reasoned annulment, additional authority and linked replacement. Preserve original collector, date, precision, custody and proof separately from correction actor/time. Recompute valid balances, not commercial delivery. A documentary same-customer correction with proper access does not require a new personal shift or create cash. Verify Monday QR registered Tuesday remains correctable on proven registration/custody, without requiring Monday's effective time to fall within Tuesday's shift. Address `app/Services/ReceiptReassignmentService.php:226–255`; do not weaken other evidence guards.

Existing evidence is partial: `SalesOrderService.php:502–576,1325–1376`, `CashRegisterShiftService.php:385–400`, `PaySalesOrderRequest.php:28–31`, `CompletePosSaleRequest.php:28–32`. #54 can use S1–S3 for design and acceptance now. Actual producer integration, concurrency, authorized file access, legacy behavior and isolated regression evidence remain unverified. No schema, provider capability or deployment is certified here.

## Tasks

- T1 · S1–S7 · Owner/coordinator · Complete: local contract and [verified #48 handoff](https://github.com/crcesar15/sales-management/issues/48#issuecomment-8014345971). Documentation only; no Git checkpoint authorized.
- T2 · S1–S4, S7 · #48 receipt foundation · Reuse #61/#62, establish persistence and retry boundaries, and prove receipt/application/closure compatibility. In progress: bounded execution authorized, test scope preflight; commit pending.
- T3 · S2–S6 · Administration · Adopt the agreed receipt flow, method checks, exact cash entry, manual QR, protected proof and scoped history. On hold; no commit.
- T4 · S1–S6 · POS · Adopt per-component evidence and durable confirmed QR while retaining full-payment completion and #44 ownership. On hold; no commit.
- T5 · S1–S4, S7 · #48 integration with #44/#49/#50/#54/#56 · Prove permissions, correction and excess handoffs, reviewed sets, legacy flags, concurrent close and immutable history. On hold; no commit.

### Proposed implementation order

1. **T2: Receipt boundary.** Start from existing storage and consumers. Keep identity of receipt and application distinguishable without requiring that they share a row: real QR may exist when no amount applies. Record date, custody, precision, original breakdown and registration evidence separately from later corrections. Bind retries to the submitted operation, not customer/amount/date or an optional reference. Establish the smallest forward-only schema change only if existing storage cannot represent the approved cases. Decide concrete keys, constraints and lock protocol before implementation; do not infer historical values.
2. **T3: Administration.** Keep each cash or QR collection independent. Use scoped authorization and current receiving shift from #44. At the server boundary reject unsupported methods and invalid amounts and dates; use the actual confirmed QR amount and #61 monetary rules. Persist accepted evidence with the collection, without allowing a failed supplied file to post money. Verify authorized read access in existing Sales history without requiring a shift. Preserve Purchase methods and historical sale methods.
3. **T4: POS.** Use the same financial rules with distinct evidence per component. Persist a verified QR even when insufficient for completion and make retries/resume see it without charging again. Completion still requires full payment and does not transfer draft ownership. Before delivering the cancellation or abandonment path, agree with #44 and #54 how to resolve a draft with confirmed money that will not be completed. Until then, the received amount remains in QR review, but an unresolved draft still blocks both ordinary and exceptional closure. #54's exceptional cancellation of another cashier's draft does not apply once any payment is confirmed. Do not discard the receipt, invent a return, create POS credit or bypass the close guard. This gate does not block T2. Design only the affected controls under the existing UI standards, not a redesign.
4. **T5: Integration.** Exercise real authorized producers against the #54 review and close path in isolated synthetic state. Coordinate the receive/close lock and stale-review boundary with #54/#56 before applying it. Follow #54 S9: lock receiving shift before sale, and refresh review when composition changes even if totals match. Verify that documentary correction and QR return links do not change the original frozen figures. Do not claim consumer readiness based only on fixtures or a new persistence field.

### Dependency gates

| Dependency | What is needed | First gate |
| --- | --- | --- |
| #61 and #62 | Existing arithmetic and recorded precision; business date, zone and receipt evidence. Preserve the original sale and historical classification. | T2: confirm reuse in the current checkout; no repeat of either feature. |
| #44 | A sale-access and current receiving-shift verdict for each channel, including cross-store collection and POS continuation/cancellation guards. No alternate policy in #48. | T2 can be planned now; T3/T4 permission integration and affected acceptance must wait for the relevant #44 interface, not closure of every #44 task. |
| #49 | Proven custody and registration for late QR correction, original identity and linked replacement. #48 does not own general annulment. | T2 compatibility design; end-to-end correction verification in T5 needs corresponding #49 behavior or must remain pending. |
| #50 | Recognize receipt identity and outstanding real excess produced by #48; own complete confirmed QR return. | Agree handoff in T2; T5 return proof depends on the #50 path. Do not block recording real receipt on the return flow. |
| #54 and #56 | Receiving-shift selection, separate QR review, legacy flags and receipt/close serialization. | #54 can work from S1–S3 now; T5 needs the actual review/close interface and verification of both operation orders. |
| QR-01 | Provider-side fixed-amount feasibility, if pursued separately. No automatic confirmation or provider integration assumed. | Not a prerequisite for the agreed manual flow. |

### Acceptance and evidence plan

Future execution only: use the project's documented isolated Pest setup and relevant Web/POS browser checks. Establish failing acceptance cases before behavior changes where applicable; apply the repository's test seal and independent sensitive-change review. Assert server and user-visible outcomes, with no writes on rejection. Preserve unrelated behavior. Do not use operational data.

| Task | Required acceptance evidence |
| --- | --- |
| T2 | Past/current/future dates including boundary in recorded business zone, missing time and historic unknown shift. New precision increase, reduction and exact amount: `10.125 / 10.13 / 0.005` settles with no excess or repricing. Preserve the historic cash fallback flag, not inferred evidence. Also verify the two receipt criteria below. |
| T3 | `200 → 50 advance → 150 delivered debt → 60 collection → 90`; full prepay leaves no debt without marking delivered. Reject zero, negative, over-application, unsupported sale methods and out-of-scope sale/shift without posting. `90/100/10` and partial `40/50/10`; insufficient tender does not silently reduce application. Compare Purchase methods and historical readability. Proof absent, valid at the 5 MiB limit, invalid, oversized, unavailable at write, unauthorized at read and retry after failure. An authorized reader can retrieve retained proof after annulment. |
| T4 | Cash/QR split retains separate evidence. Expected 90, confirmed QR 80 leaves 10 and keeps the receipt in receiving-shift review without handover or double charge. Receipt 100 against 90 separates real excess of 10. Reject a QR claim or attachment without manual actual-receipt confirmation. Preserve POS ownership, full payment and delivery guards. |
| T5 | Authorized Bruno in B receives Ana's sale from A without rewriting A, its closed shift or retired identities. Monday QR registered Tuesday appears once in Tuesday's QR set and remains correctable without fresh cash; unproven historical QR is not assigned. Opening 50 + cash 100 + cash collection 40 − exit 10 = 180; QR 80 separate. A verified second QR after settlement appears once in the shift's gross QR total, with its full amount as excess and no sale application. Real confirmed excess alone is not an incident; unresolved discrepancy blocks ordinary close. A receipt arriving before confirmation invalidates stale review even if totals match; close winning prevents a late write. Check both orders and rollback on a supported transactional database. Original figures and links survive correction and confirmed return. |

**T2 receipt acceptance criteria**

1. **A real QR receipt can exist without a sale application.** Against debt of 90, confirm a QR receipt of 100: retain one receipt of 100, one application of 90 and 10 of linked excess; #54's contract is 100 QR and zero physical cash. Once settled, explicitly verify a distinct successful QR receipt of 100 with the same apparent details: retain a second receipt with 100 of linked excess and no application, zero-value payment or debt change. T2 proves the evidence; T5 verifies its use by #54.
2. **A retry is not a new receipt.** Simulate a successful operation whose response is lost. Resubmit the same operation identity and unchanged payload: recover the original result even when the sale is now settled, with no additional receipt, application, excess or cash effect. Reject reuse of that identity with different collection data, without changing financial state. A verified distinct receipt is a new operation even if amount, date and optional reference match.

**Execution boundary:** The owner authorized local execution and isolated synthetic verification of T2 only (L10). T3–T5 and GitHub remain unchanged. No integration proof is claimed here.

## Log

- L1 · “Necesito que cerremos el contrato ODD para que 54 use el contrato en su implementación”
- L2 · “Necesito que acordemos todos los gaps de este issue, y lo dejemos documentado en ODD y en el github issue”
- L3 · Owner choices: “Fecha obligatoria, hora opcional”, “Por custodia del turno”, “Conciliar en el turno de registro”, “Importe real y confirmación explícita”. See S1–S3 and S6.
- L4 · Owner choices: “Un JPG, PNG o PDF de hasta 5 MiB”, “No completar hasta resolverlo”, “Registrar el desglose en #48”, “Verificar y confirmar que es otro ingreso”. See S3 and S6.
- L5 · “Vamos con la recomendación” for historical QR without proven shift (S2). “Dos cobros separados”, “Aplicar 80 y conservar 10 pendientes”, “Con el importe a cobrar, editable” (S3, S5).
- L6 · Documentation only. No implementation, operational access, application tests, board changes or release of the hold. Next evidence needed: authorized producer and consumer checks, not inferred from this agreement.
- L7 · “Quiero que avancemos en este issue”. Owner selected “Preparar la propuesta ODD (recomendado)”; proposal only, no implementation or GitHub change. Rebased checkout from contract baseline `0eb8e28a` to `51b317b5`; the intervening committed diff is workflow documentation only. S1–S7 unchanged.
- L8 · “Hagamoslo, revisemos T2”; then “Ajusta los dos criterios”. Clarified T2 acceptance for receipts without application and retries versus distinct receipts. No schema selected; no execution authorized.
- L9 · Cross-checked the current #49 and #54 ODD contracts with #48. T2 criteria stand: late QR retains original custody when its eligible application is corrected, and an excess-only receipt needs no sale application. Recorded the unresolved paid-draft handoff in T4 and explicit #54 consumption proof in T5. No changes to S1–S7 or other worktrees.
- L10 · “Autorizo T2”. Owner confirmed “Sí, revisión completa y pruebas aisladas autorizadas”. Scope: local receipt backend and only a necessary forward-only migration, isolated synthetic checks, no operational data, no T3–T5, no GitHub changes. Baseline: `issue-48-collections` at `51b317b5`, only this ODD file untracked before execution.
