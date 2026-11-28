# Sales and POS Discovery Record

## Approval, publication and authority

- Date: 2026-11-22.
- Session: `ses_dfca86d7bffeqrS2Fcfmjgl8EO`.
- Independent owner-facing discovery; no child agents, delegation or new sessions.
- Spanish interview; English specifications, external decisions and public issues.
- The owner approved the consolidated English content, then separately approved
  four new outcomes and five refinements with classification, initial priority
  and preparation, then explicitly requested publication.
- [spec.md](spec.md) records intended behavior, not verified implementation.
- Decisions remained in conversation while discovery was read-only. Publication
  permits these documents, short external decisions and the bounded backlog work,
  not application implementation, operational access, cleanup, migrations,
  mutating tests, agents, commit, push, issue closure or OpenSpec archive.
- Whole-system discovery, cross-module review and separate later execution
  authorization remain required. No private transcript, credentials or
  identifiable operational records are published.

## Evidence vocabulary and verification limits

- **Confirmed:** owner-approved intent, not automatic acceptance of existing code.
- **Observed:** static repository evidence, not a reproduced runtime incident.
- **Executed verification:** a specifically reported command/result. No
  application business behavior was verified by execution.
- **Gap:** missing approved functionality or a static difference from intent.
- **Research:** an unresolved guarantee, not a presumed demonstrated defect.
- **Deferred:** an explicitly unbaselined business or technical detail.

No application tests, browser transactions, operational database queries,
migrations or data mutations were executed. Migrations describe declared schema,
not deployed constraints. Later executable checks require separate permission
and an isolated synthetic environment.

Application information reported PHP 8.5, Laravel 13.20.0, MySQL, Inertia Laravel
2.0.24, Inertia Vue 2.3.21, Vue 3.5.32, Pest 4.7.5 and Tailwind 3.4.19.
Initial discovery found `chore/opencode-setup` clean at `726e532`, one commit
ahead of upstream. Concurrent, separately authorized tooling/documentation
maintenance subsequently advanced it to `1c5af13`; publication preflight found
that checkout clean, six commits ahead of `origin/chore/opencode-setup`.
Read-only remote-head lookup returned `d1628dd`. This session does not commit,
push, revert or adopt unrelated maintenance as Sales implementation.

## Static coverage and evidence

| Area | Evidence read | Coverage and limits |
| --- | --- | --- |
| Approved interfaces | Full spec/discovery pairs for all eight prior capabilities; actual external ADR 0001, 0004–0041, relevant later workflow decisions | Approved intent reused, not conformance inferred; no standalone OpenSpec store or active change |
| Routes and controllers | `routes/web.php:107–124,305–316`; `routes/api.php:32–48`; full `PosController.php`, `SalesOrderController.php`, API `PosSaleHandoverController.php`, `SalesOrderHandoverController.php` | Preparation, editing, validation, reopening, payment, preview, handover, cancellation/discard and history entry points traced |
| Requests and permissions | POS store/update/complete/discard requests; administrative store/update/validate/reopen/fulfill/pay/cancel/index requests; both API preview requests; sales/POS enum and seeder entries | Actual reachable grants/inputs read; old Confirm/Deliver request names located but not imported as live workflow |
| Core service | `app/Services/SalesOrderService.php` creation/update/validation/reopening/payment/cancellation, totals, preview/allocation/fulfillment and POS helpers | Full bounded mutation paths, transactions, cashier/shift checks, availability, snapshots and fingerprints traced; no runtime or concurrency execution |
| Scope and shift interface | Full `ReportingScopeService.php`, `PosSessionService.php`; relevant sale requests/controllers | Consultation versus mutation, current assignment and cashier/shift origin traced; complete Cash rules deliberately deferred |
| Models and declared schema | `SalesOrder.php`, `SalesOrderItem.php`, `SalesOrderPayment.php`, `SalesOrderStockAllocation.php`, `CustomerReceivableEntry.php`; corresponding five migrations | Saved conditions, actors, payment/ledger links and lot allocations read; no tax-rate or explicit origin field declared; not deployed-data verification |
| Availability and lots | `Batch.php:83–120`; `VariantService.php:123–175`; `Api/VariantsController.php:87–101`; full `ProductGalleryService.php` | Eligibility differences, store inputs, nearest-expiration ordering, generic aggregate fallback and missing transfer-reservation subtraction traced; not exhaustive search/media audit |
| Financial calculations | Sale totals/line totals; full `InventoryCostService.php`, `AmountAllocationService.php`; relevant settings source references | Sequential discounts, added tax, proportional pre-tax revenue snapshot and historical-cost distinction read; precision is not newly approved from code |
| Serialization and clients | Sale and item resources; sale types; full `useSalesOrderClient.ts`; POS client route references; `usePosStore.ts:1–180` | Buyer state, saved versus catalog prices, quantities/conversions, actor/store/payment/lot fields traced; not exhaustive client-state verification |
| Administrative frontend | Full create page; edit script through principal actions; shared line table, discount field, fulfillment dialog | Initial buyer omission, stock caps, immutable store, save-then-validate, reopening and handover reviewed; no browser/design/accessibility audit |
| POS frontend | Preparation script through save/discard; full payment page, cart table/price dialog, handover panel; sales index script | Shared pricing controls, durable drafts, explicit buyer choice, payment/handover confirmation and read/resume separation traced; not exhaustive templates |
| Tests read | All five located `tests/Feature/SalesOrders/*` files; `PosCheckoutTest.php`, `PosHandoverPreviewTest.php`, `PosSalesIndexTest.php` | Assertions read only; no test execution or claim of exhaustive indirect coverage |
| Historical documents | `docs/phase-5-pos-and-sales/02-sales-orders/overview.md`; phase overview inventory; refund/return route search | Older sent/held/paid, paid-time FIFO and broad cancellation assumptions are evidence only; no dedicated refund/return route was located in that search |

Bare PHP names refer to their corresponding `app/` directories; Vue evidence
is under `resources/js/`, and migrations/seeders under `database/`. Searches
were limited to declared source, tests and docs, not operational logs/storage.
Coverage is bounded, not an exhaustive UI, API-consumer, security, performance
or legacy-data assessment.

## Confirmed decisions and reconciliation

1. Administrative quotations are drafts of the same sale. Buyer choice may
   follow the first save; undecided is not silently anonymous. POS requires an
   explicit buyer choice before saving.
2. Administrative quotations may exceed current stock, with insufficiency shown.
   Validation requires sufficient free stock, buyer choice and positive final
   total. Store stays fixed from first save.
3. Credit remains administrative. POS requires full payment and complete handover,
   but its saved draft need not already be paid. Anonymous handover requires
   full payment without a generic customer or anonymous debt.
4. Ordinary administrative operations follow current assignments/action grants;
   administrators have the eligible-store exception. Retain `sales.view_all`
   for colleagues' consultation, including POS drafts, without mutation authority.
5. Administrative colleagues may continue authorized sales while preserving
   creator/action actors. POS keeps its original cashier and currently open
   original shift; administrative entry points cannot silently take over.
6. Explicit reasoned reopening and renewed validation permit pre-handover
   administrative correction even after advances. Preserve payments; fix the
   paid customer and store; corrected final payable value cannot fall below
   collected money. No refund, payment deletion or automatic customer credit.
   This replaces the interview's initial suggestion to prohibit every paid
   correction; that suggestion was never approved as the final baseline.
7. Keep an existing retired customer without recovery; newly select only eligible
   customers. Saved retired variant quantities may stay/reduce or be removed,
   not increase or be newly added. Remaining guards still apply.
8. Any authorized seller may explicitly change sale-only prices and discounts
   without extra grants or commercial caps. Preserve saved prices otherwise;
   catalog changes do not silently refresh quotations.
9. Fixed line discount applies once per row; then general discount and additional
   tax. General discount is proportionally allocated to post-line-discount
   values before tax. Fully discounted positive-price lines are allowed in a
   positive sale; whole zero-total operations may remain drafts only.
10. Tax is additional after discounts. Retain the first-save rate through
    corrections/conversion; new settings affect new sales. Fiscal compliance
    and exact rounding are not verified by this agreement.
11. Extend valid-reference below-cost warnings to administration. Retain one
    persisted sale-level justification, reviewed after commercial correction,
    without extra exception authority or one comment per line.
12. Omit missing/outdated-reference notices in both selling interfaces; absence
    alone neither blocks nor requires a comment. Do not substitute stale or
    historical lot cost. Inventory keeps its own reference-alert responsibility.
    The owner rejected the earlier proposed extra absence message.
13. Sales never reserve on save, validation, advance or preview. Respect transfer
    reservations. Recheck stock/dates at complete handover; no guarantee from
    earlier validation/payment.
14. One complete handover uses mandatory nearest-expiration-priority proposed
    lots, not seller substitution. Invalid lists require regeneration/review,
    not silent replacement or partial deduction. Retain expiration-day eligibility.
15. Administrative cancellation requires no payments/no handover and a reason;
    retain history. Delivered sales cannot be commercially reopened. Full
    post-sale return and erroneous-payment correction procedures remain separate.
16. Both store retirement actions additionally require resolution of unhanded-
    over, uncancelled sales, including quotations. Delivered-sale debt alone
    does not block retirement and is not automatically settled.

External ADRs 0047–0053 retain reasons and rejected alternatives. They refine
prior bounded interfaces without superseding purchase-correction/payment rules,
transfer-lot responsibilities, catalog cost authority or customer lifecycle.
No earlier ADR is rewritten by this publication.

## Approved new outcomes and gaps

Priorities/preparation were separately owner-approved and remain globally
revisitable, not an execution sequence. Every outcome owns focused regression.
No generic final testing issue is created.

### G-SAL-01 — Enforce sale access and channel-specific continuation

- Outcome: **SAL-01**.
- Classification: **Authorization correction plus collaboration change**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: apply current consultation/action grants and assigned-store scope
  to lists/details, edits, transitions and sale-specific selectors/API inputs.
  No global fallback without assignments. Preserve eligible administrative
  superadministrator operations. Require `sales.view_all` for colleagues'
  consultation, including POS drafts, without broader scope or mutation.
  Allow authorized administrative collaboration with creator/action attribution.
  Enforce original cashier/current original shift for POS-origin continuation
  through every entry point; no silent takeover or credit conversion.
- Evidence: `SalesOrderController.php:96–217`;
  `ReportingScopeService.php:18–48`;
  `SalesOrderService.php:362–598,925–929,978–993,1066–1096`;
  administrative/POS requests; `Api/VariantsController.php:87–101`.
  Mutations do not uniformly apply consultation scope; administrative handover
  is creator-only; POS peer drafts lack the additional consultation grant.
  No explicit sale-origin field is declared. These are static differences,
  not an executed security incident.
- Dependencies/investigation: AUTH-01/#35 keeps shared next-request/account
  enforcement; INV-01/#26 keeps general inventory scope; CAT-05/#6 keeps catalog
  cost authority. Investigate complete entry-point coverage, origin
  representation and legacy compatibility without fabricated origin backfills.
  Collection authority and shift attribution remain for Collections/Cash.
- Regression: isolated grants; own/colleague records; zero/one/multiple/revoked
  assignments; direct foreign IDs and stale screens; active/retired stores;
  administrator without assignment; POS draft via administrative URLs;
  original/other/closed shifts; creator/action actor preservation.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### G-SAL-02 — Allow administrative quotations beyond current stock

- Outcome: **SAL-02**.
- Classification: **Deliberate quotation improvement**.
- Priority: **P2**; Preparation: **Ready for proposal**, not execution authority.
- Acceptance: retain the same-sale quotation draft, fixed store, optional initial
  buyer and saved conditions. Permit draft quantities beyond free stock with
  insufficiency shown, no reservation/deduction. Before validation require
  eligible selections, explicit customer/anonymous choice, positive final total
  and sufficient free stock without guaranteeing later delivery. Do not relax
  POS checkout through shared components.
- Evidence: `Pages/SalesOrders/Create/Index.vue:51–99`;
  `Pages/SalesOrders/Components/SOLineItemsTable.vue:33–85`;
  `Pages/Pos/Components/PosCartTable.vue:48–90`;
  administrative store/update requests and service validation. The UI rejects
  or caps excess quantities; initial server saving and validation already have
  different stock-check boundaries. No separate quotation engine is needed.
- Dependencies: SAL-01; CAT-07/#8 price/final-total eligibility; CUS-03/#43 buyer
  binding; TRF-01/#30 free-stock interface. Proposal design must preserve the
  shared POS component boundary; dependencies are not assumed delivered.
- Regression: quote ten with four or zero available; later validation
  rejection/acceptance; undecided versus anonymous; fixed store; zero-total
  draft versus prohibited validation; shared POS behavior; unchanged stock.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.
- Priority rationale: P2 business flexibility, not demonstrated data loss.
  Business behavior is settled sufficiently for proposal preparation only.

### G-SAL-03 — Allow guarded pre-handover corrections with advances

- Outcome: **SAL-03**.
- Classification: **Deliberate business change**.
- Priority: **P2**; Preparation: **Needs investigation**.
- Acceptance: authorized reasoned reopening before handover, correction and
  renewed validation despite advances. Preserve payments/history and paid
  customer/store. Corrected final payable value after discounts and retained-
  rate tax must be at least collected money. Recalculate remaining balance/
  payment position without changing collected money. No refund, automatic
  customer credit, payment deletion or cancellation with advances. Preserve
  delivered-sale commercial immutability, reasoned unpaid cancellation and
  correction/action evidence. Coordinate existing saved-retirement/unit guards.
- Evidence: `SalesOrderService.php:362–459` rejects any paid reopening and
  replaces draft lines without an advance-aware correction path; `:629–651`
  contains existing unpaid cancellation guards.
  `UpdateSalesOrderRequest.php` and `Pages/SalesOrders/Edit/Index.vue:151–268`
  encode draft-only editing/reopening limitations. Current locks/payment records
  are favorable evidence, not proof of the proposed correction workflow.
- Dependencies/investigation: SAL-01/SAL-04; CAT-02/#3 retirement/history;
  CAT-03/#4 conversions; CAT-07/#8 discounts/justification; CUS-03/#43 buyer
  binding; later Collections/Cash. Investigate line identity/audit, payment-state
  recalculation, competing payment/correction and legacy records. Do not invent
  erroneous-payment voids or a complete refund/accounting policy.
- Regression: no/partial/full advance; corrected total below/equal/above
  collected amount; discount/tax crossing the floor; paid buyer/store lock;
  missing reason; revalidation; retired-line reduction/increase; retained
  payment history; delivered rejection; isolated grant and later authorized
  concurrent correction/payment checks.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.
- Priority rationale: P2 intentional flexibility. The conservative current block
  is not alleged to lose money; financial/audit compatibility requires research.

### G-SAL-04 — Preserve saved sale tax rates and consistent totals

- Outcome: **SAL-04**.
- Classification: **Financial-calculation correction**.
- Priority: **P1**; Preparation: **Needs investigation**.
- Acceptance: retain first-save additional tax rate through edits, reopening and
  quotation conversion. Apply row discounts once, then general discount, then
  additional tax; keep preview and saved totals consistent. Preserve saved prices
  unless explicitly changed. New settings affect new sales only, not delivered
  history. Do not infer legacy rates without an approved compatibility strategy.
- Evidence: `SalesOrderService.php:188–210,378–392,604–625` reads current tax on
  draft saves; sale model/migration store tax amount without a retained rate.
  `Pages/SalesOrders/Create/Index.vue:63–64,183` initially displays totals
  without tax while saving calculates configured tax.
  `Pages/SalesOrders/Edit/Index.vue:142–149` reads current settings.
  These are static differences, not executed incorrect-charge reports.
- Dependencies/investigation: SAL-02 quotation stages; SAL-03 advance floor;
  CAT-07/#8 effective-price allocation; Settings discovery for configuration
  authority, without expanding its policy. Investigate precision, snapshot
  representation and legacy compatibility; no data access/backfill is authorized.
- Regression: save at ten percent, change to thirteen, edit using retained ten;
  new sale at thirteen; discount ordering; create/edit/POS preview parity;
  no-op edit; advance floor after tax; delivered history; explicit price
  correction versus unrelated catalog-price change.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.
- Priority rationale: P1 because an unrelated edit must not silently change an
  agreed payable condition; snapshots/precision/legacy compatibility remain open.

## Approved refinements without duplicate outcomes

The following are bounded additions to existing outcomes, not replacement
issues or authorization to rewrite their prior bodies/titles/labels.

### R-CAT-02 — Saved-sale retirement boundary

- Existing outcome: **CAT-02/#3**; historical-integrity correction.
- Keep **P1 / Needs discovery / Backlog / execution:on-hold** unchanged.
- Add the Sales boundary: preserve saved variant/product/unit references and
  historical identification; retired saved lines may stay/reduce/be removed,
  never increase or be newly added. Preserve original prices/conversions and
  completion eligibility under remaining stock/date guards without recovery.
- Evidence: `SalesOrderService.php:1020–1106,1167–1182`; sale/item/resource
  relationships; current POS active-state recheck. Archived-parent references
  need compatibility review.
- Coordinate SAL-03 and CAT-03/#4; CAT-04/#5 retains state-model redesign.
  Other historical consumers and remaining discovery are not automatically
  closed by this refinement, so preparation remains Needs discovery.
- Regression: inactive/archived/soft-deleted references, reduction/removal versus
  increase/new selection, saved units, original prices and historical labels.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### R-CAT-07 — Complete the Sales pricing contract

- Existing outcome: **CAT-07/#8**; sales eligibility/exception functionality.
- Keep **P1 / Backlog / execution:on-hold**; change only Preparation from
  **Needs discovery** to **Needs investigation**.
- Add administrative as well as POS below-cost handling; authorized sale-only
  price/discount edits; row-then-general discounts and proportional pre-tax
  allocation; positive-price bonus lines within positive total; zero-total
  draft only; retained single comment reviewed after commercial correction.
- Omit missing/outdated-reference notices and absence-only comments from both
  selling interfaces; no stale or historical-cost substitution. Preserve
  zero-unit/expired-stock guards and Inventory reference-alert ownership.
- Evidence: `SalesOrderService.php:284–316,604–662,1020–1063`;
  `InventoryCostService.php:35–46`; shared price editor and lack of checkout
  justification fields in reviewed requests/model/paths.
- Coordinate SAL-03/04, CAT-05/#6 cost authority and SUP-03/#15 reference validity.
  Precision, acknowledgement mechanics, cost-access presentation and legacy
  compatibility remain investigation, not readiness for implementation.
- Regression: package/base eligibility, sale-only price override, row discounts,
  proportional allocation, zero line versus whole sale, valid/absent reference,
  new affected lines after correction, persisted comment and direct requests.
- Keep existing title and labels unchanged despite the broader administrative
  acceptance; append a dated refinement rather than rewriting earlier content.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### R-CUS-03 — Retain versus newly bind a buyer

- Existing outcome: **CUS-03/#43**; eligibility/validation correction.
- Keep **P1 / Needs investigation / Backlog / execution:on-hold** unchanged.
- Resolve the edit boundary: retain the original retired customer on saved-sale
  correction without recovery; newly selected/replacement buyers must be
  eligible, and payments lock customer identity. Administrative quotations may
  leave the buyer undecided until validation; POS requires explicit choice at
  save. Undecided is not silently anonymous.
- Evidence: `UpdateSalesOrderRequest.php`; POS store/update requests;
  `SalesOrderService.php:362–393,999–1013`; customer selectors and existing
  CUS-03 lookup/eligibility evidence.
- Coordinate SAL-02/03 and CUS-02/#42 archive/history; do not duplicate global
  customer lifecycle, identity correction or debt-collection rules.
- Regression: retain retired buyer, reject new retired binding, reject paid
  replacement, undecided quotation versus explicit anonymous handover.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### R-STO-02 — Unfinished sales versus delivered debt

- Existing outcome: **STO-02/#39**; lifecycle business change/integrity correction.
- Keep **P1 / Needs investigation / Backlog / execution:on-hold** unchanged.
- Add all unhanded-over, uncancelled sales, including quotation drafts and
  validated sales, to both retirement guards. No automatic sale cancellation or
  refund. Delivered-sale debt alone does not block retirement; retain
  store/customer/sale/balance history, with collection routing deferred.
- Evidence: `StoreService.php:113–155` lacks these guards; sale state/payment/
  fulfillment paths establish the unresolved-sale versus delivered-debt boundary.
- Coordinate SAL-01/03 and INV-05/#32; no duplicate store-lifecycle outcome.
- Regression: each pending state, anonymous/undecided quotations, advances,
  delivered debt alone, both retirement paths and no financial side effects.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`,
  `vue-best-practices`, `inertia-vue-development`; mandatory UI/styling skills.

### R-INV-05 — No sales reservation and delivery-time competition

- Existing outcome: **INV-05/#32**; bounded research, not a reproduced race.
- Keep **P1 / Needs investigation / Backlog / execution:on-hold** unchanged.
- Specify no sales reservation on draft save, validation, advances or previews,
  while protecting transfer reservations. Investigate complete mandatory-lot
  handover against competing sales, transfers, adjustments and retirement,
  including stale lists and retries under the one-handover model.
- Evidence: `SalesOrderService.php:449–459,666–779,786–873`; favorable
  transactions/order/batch locks/temporary tokens and current absence of
  transfer-reservation subtraction do not prove all invariants.
- Coordinate TRF-01/#30, SAL-01/03 and STO-02/#39; REC-04/#25 retains receiving
  research. Do not expand into generic final testing or full payment-ledger
  research.
- Regression/research: competing last pieces, transfer-protected quantities,
  no partial/duplicate deduction, no silent lot substitution and retirement
  competition. Executable checks require later isolated-test permission.
- Skills: `spec-miner`, `laravel-best-practices`, `pest-testing`; frontend/UI
  skills only if justified work actually needs them.

## Shared ownership and existing regression

AUTH-01/#35, CAT-03/#4, CAT-04/#5, CAT-05/#6, CUS-02/#42, INV-01/#26,
TRF-01/#30 and SUP-03/#15 retain independent ownership and unchanged bodies and
fields. Consultation/pricing exceptions do not grant blanket cost or
profitability access. Sale-specific scope and correction do not duplicate shared
account enforcement, catalog state/unit redesign or global customer lifecycle.

Already-aligned single handover, sale-on-expiration-day, stored selling prices,
explicit POS buyer and unpaid reasoned cancellation receive no standalone issue
merely for being baselined.

Tests read cover durable POS drafts, manual prices/discounts, cash/QR/split record
creation, full-checkout rollback assertions, duplicate submissions, preview
expiry/change, creator/shift ownership, nearest-expiration allocations, unpaid
anonymous rejection, administrative advances/delivery/debt entries, store-specific
stock, tax ordering and history filters. They were not executed.

Some expectations differ from final intent: POS tests reject completion after
variant inactivation; administrative tests reject all paid reopening; POS history
tests expose peer drafts without `sales.view_all`; saved-tax-rate and broader
scope/collaboration coverage is not established. Replace incompatible assumptions
only in later authorized implementation, preserving useful existing safeguards.
No generic testing issue is created.

Required UI/design skills when actual interface review/change triggers apply:
`impeccable`, `ui-ux-pro-max`, and `tailwindcss-development` for styling, in
addition to the listed backend/Vue/testing skills. Skill selection does not lift
the execution gate.

## Explicit deferrals

1. Complete Collections/Debt and Cash/Shifts: who collects, payment methods,
   manual QR confirmation/change, which register/shift receives administrative
   advances/later payments, erroneous-payment voids, shift closure with drafts,
   inactive-store collection routing, customer accounts, credit limits/aging
   and financial reports. Observed cash/QR/split code is not approval of all
   those business rules.
2. Post-delivery returns and corrections. The no-refund rule governs this
   pre-handover correction/cancellation flow, not a silently adopted complete
   returns policy or a prohibition on ordinary cash change.
3. Quotation printing/expiry; detailed POS reason entry and active-store/history
   navigation; exact additional consultation-versus-action implementation
   mapping; no new technical permission identifier is invented.
4. Precision/cent allocation, deterministic tie/null-date lot ordering,
   acknowledgement mechanics after reference changes without commercial editing,
   traceable comment updates and cash/correction retry boundaries.
5. Historical origin/rate snapshots, archived relationships, actual deployed
   constraints, legacy compatibility, backfills and cleanup. No original rate,
   origin, cost or previously deleted record is fabricated.
6. Full security, accessibility, performance, API-consumer and browser review.
   Concurrent transactions/locks are evidence for investigation, not proof of
   every guarantee. Future isolated execution needs separate approval.

Next owner-led discovery remains Collections/Debt, then Cash/Shifts, followed
by remaining system areas and the cross-module review before execution.

Subsequent owner-approved [Collections/Debt discovery](../collections-debt/discovery.md)
resolves administrative collection authority as `sales.manage` plus applicable
consultation/scope and the collector's own current open shift for every method.
Authorized colleagues and another active receiving store are permitted while
preserving original sale store/creator and receiving/payment actors. SAL-01/#44
receives only this bounded refinement, retaining its fields and POS-origin
continuation safeguards. COL-01–04 own dates/evidence/change, auditable
annulments, electronic excess returns and debt visibility; no payment error
automatically creates POS debt or unlocks commercial correction. Company-wide
customer debt warnings in both channels are aggregate-only and nonblocking,
not unrestricted sale access. Cash/Shift integration and product returns remain
separate. Publication is not implementation or behavioral verification.

## Publication tracking

Subsequent owner-approved [Cash/Shift discovery](../cash-registers-shifts/discovery.md)
adds only a limited absent-cashier unpaid/undelivered POS-draft discard exception
under `shift.manage`, applicable consultation/scope, explicit reason and retained
actors, before exceptional daily closure. SAL-01/#44 receives this append-only
refinement without field changes; ordinary POS continuation still requires its
original cashier/current original shift. No takeover, credit conversion,
paid/delivered discard, relocation or automatic cancellation is authorized.
New Sales/POS collections use cash/QR only; Purchases are unaffected. COL-01–03
own method/historical correction/QR-return refinements, QR-01 owns fixed-amount
provider feasibility and CSH outcomes own register/shift behavior. SAL-02–04
remain unchanged. Publication does not verify behavior or authorize execution.

GitHub Issues owns bounded outcomes/acceptance; the existing private
[Sales Management — Improvements](https://github.com/users/crcesar15/projects/1)
Project owns live priority, preparation and execution. Repository issues are public.

Immediately before publication, complete readback found 42 open issues and
42 Project items, all Backlog with `execution:on-hold`. Complete issue objects
(IDs, URLs, titles, bodies, states, labels), complete Project item objects,
Project metadata/privacy, field/options and label definitions were retained
outside the repository for exact comparison.

Approved publication adds only SAL-01–04 and appends the five refinements above.
Existing titles/states/labels remain unchanged; CAT-07 Preparation is the only
approved existing Project-field change. Other prior content remains exact.
Use existing module/type/on-hold labels; no new tracker, label definition,
Project, field or automation is needed.

No scoped OpenSpec change, design/tasks, duplicate backlog, application
implementation, commit, push, issue closure or archive is created.
Publication results and executed checks are recorded after actual readback.

### Published backlog snapshot

| Outcome | Public issue | Initial priority | Initial preparation |
| --- | --- | --- | --- |
| SAL-01 — Sale access and channel-specific continuation | [#44](https://github.com/crcesar15/sales-management/issues/44) | P1 | Needs investigation |
| SAL-02 — Administrative quotations beyond current stock | [#45](https://github.com/crcesar15/sales-management/issues/45) | P2 | Ready for proposal |
| SAL-03 — Guarded pre-handover corrections with advances | [#46](https://github.com/crcesar15/sales-management/issues/46) | P2 | Needs investigation |
| SAL-04 — Saved sale tax rates and consistent totals | [#47](https://github.com/crcesar15/sales-management/issues/47) | P1 | Needs investigation |
| CAT-02 — Saved-sale retirement, existing outcome refined | [#3](https://github.com/crcesar15/sales-management/issues/3) | P1 unchanged | Needs discovery unchanged |
| CAT-07 — Pricing exceptions, existing outcome refined | [#8](https://github.com/crcesar15/sales-management/issues/8) | P1 unchanged | Needs investigation, advanced from Needs discovery |
| CUS-03 — Retained versus newly bound buyer, existing outcome refined | [#43](https://github.com/crcesar15/sales-management/issues/43) | P1 unchanged | Needs investigation unchanged |
| STO-02 — Unfinished sales versus delivered debt, existing outcome refined | [#39](https://github.com/crcesar15/sales-management/issues/39) | P1 unchanged | Needs investigation unchanged |
| INV-05 — Delivery-time competition, existing research refined | [#32](https://github.com/crcesar15/sales-management/issues/32) | P1 unchanged | Needs investigation unchanged |

All four new public issues were added to the existing private Project as
**Backlog** with `execution:on-hold`: two P1 and two P2, one Ready for proposal
and three Needs investigation. Existing sales/type/on-hold labels were reused;
no label definition was created or changed. The Project now contains 46 items.

The five existing issue bodies contain precisely their former content plus
one approved dated Sales/POS refinement. All previous titles, states and labels
remain unchanged. CAT-07 Preparation is the only changed existing Project field.
Every other prior complete item object is preserved apart from its approved
content-body addition, where applicable. References are coordination, not
automatic dependency edges or a second live backlog.

### Executed documentation and publication checks

- `npx --no-install openspec list --json` confirmed the existing local root and
  no active changes; no change or tasks were scaffolded.
- `npx --no-install openspec validate --all --strict --no-interactive` passed:
  nine specifications, zero failures. Long-requirement suggestions were
  informational, not validation errors.
- `npx --no-install openspec list --specs --json` recognized Sales/POS with
  33 requirements, alongside catalog 30, supplier 18, purchase 25, reception 16,
  inventory 26, Users/Roles 20, Stores 18 and Customers 15.
- `git diff --check` passed. New baseline files and seven external ADRs were
  separately checked for whitespace, final newlines, local links and
  requirement/scenario or decision structure.
- Exact issue readback compared all 42 previous objects. All IDs, URLs, titles,
  states and labels were preserved; 37 bodies stayed exact and five equal
  precisely their prior body plus the approved addition.
- Exact complete Project item readback compared all 42 previous objects,
  allowing only the five approved content-body additions and CAT-07's
  Preparation change. Every prior item ID, label, priority, status and other
  returned field remained unchanged.
- All four new issue titles, bodies and label sets matched prepared publication
  inputs. Each is open; corresponding item content, IDs and the approved
  priority/preparation/Backlog values were verified.
- Project metadata/privacy and all 15 field definitions/options stayed exact
  apart from the expected item-count increase from 42 to 46. All 21 prior
  label definitions stayed exact. All 46 items remain Backlog/on hold.
- All 46 pre-existing external ADR files retained their exact content hashes.
  Only ADRs 0047–0053 were added; no old decision or extension was changed.
- These checks verify documentation/backlog publication, not application
  conformance. No application tests, browser transactions, operational queries,
  migrations, stock/account/payment changes, commit, push, closure or archive
  were performed.

Repository publication consists of the two new Sales/POS files, bounded
follow-up paragraphs in five existing discovery records, AI setup context and
the descriptive capability list in `openspec/config.yaml`. No workflow-rule or
application-code/configuration changes were made. ADRs 0047–0053 remain external
to the repository. These repository edits remain uncommitted and unpushed.

## Settings discovery refinement — 2026-11-28

Owner-approved `../settings/spec.md` and `../settings/discovery.md` refine only
the precision interface. A precision change alone does not recalculate saved
sales; a permitted element modification requiring recalculation uses current
precision, preserving unchanged prices, retained tax rate, advance floor and
lifecycle. A new collection uses current precision without repricing old amounts.
This does not authorize delivered commercial edits or refresh saved tax.

SAL-03/#46 (P2) and SAL-04/#47 (P1) receive bounded append-only refinements, both
remaining Needs investigation / Backlog / execution:on-hold with title, labels
and Project fields preserved. CFG-04 owns shared precision/rounding investigation;
COL-01 keeps collection records and COL-03 real QR excess. Regress settings-only
change, permitted correction, retained-rate/current-precision combination,
unchanged prices, preview parity and advance-floor/state guards.
Representation, stages and legacy compatibility remain investigation.
No application tests, operational access or implementation were authorized.

## Dashboard/Reports discovery interface — 2026-11-28

Owner-approved [Dashboard/Reports](../dashboard-reports/spec.md) and its
[discovery record](../dashboard-reports/discovery.md) recognize net sales once
at complete handover and retain original-creator personal attribution, independently
of later delivery/collection actors. Historical gross profit uses actual lot cost,
not replacement cost; incomplete totals remain distinguishable.

RPT-02 owns separate identifiable-variant net-value/base-piece rankings using
saved conversions. RPT-03 owns the current administrative collected-but-undelivered
count/applied-amount summary, including permitted reopened correction, not unpaid
quotations, POS, delivered sales, debt or reservation. SAL-01/#44 retains
origin/access representation and SAL-03/#46 paid correction; neither is duplicated
or modified in GitHub by this interface. Do not infer channel from a linked shift.
Preserve saved prices/rates and current authority. No implementation, application
tests, operational access, commit or push is authorized. Audit and cross-module
review, including earlier deferrals, remain pending.

## Audit interface and cross-module review — 2026-11-28

On 2026-11-28, the owner completed the 49-point cross-module review across all
14 baselined modules (`#2`–`#68`), confirming Sales/POS agreements and Audit
interfaces without altering prior specifications or execution status:

- **Confirmed Sales/POS scope and boundaries:** Assigned-store access,
  administrative collaboration, separate `sales.view_all`, and POS-origin
  continuation by original cashier/open shift with limited absent-cashier
  unpaid draft cancellation under `shift.manage` (`SAL-01/#44`); administrative
  quotations beyond current stock without reservation (`SAL-02/#45`); reasoned
  pre-handover corrections with advances above the collected-amount floor using
  current precision (`SAL-03/#46`, `CFG-04/#61`); and retained first-save tax
  rate and saved prices (`SAL-04/#47`).
- **Audit interface (`AUD-03/#67`, `AUD-04/#68`):** `AUD-04/#68` owns recording
  future `SalesOrderStockAllocation` `unit_cost` (`SalesOrderStockAllocation.php:41`)
  under `activity_log.view` without cost backfill, and deduplicates manual/model
  sale CRUD duplicates while preserving cancellation and reopening reasons.
  `AUD-03/#67` enforces independent sales permissions on audit subject links.

All Sales/POS outcomes remain `Backlog` with `execution:on-hold`; this review
does not authorize application edits, operational data/log access, mutating
tests, migrations, commits, pushes, issue closure, or OpenSpec archive.
