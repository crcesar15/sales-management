# Dashboard and Reports Specification

## Purpose

Define owner-approved in-app business consultation: delivered sales, historical
gross profit, variant rankings, applied collections, QR return positions, current
operational summaries, periods, access and freshness. This is intended behavior,
not implemented or successfully executed conformance.

## Approval and scope

The owner approved consolidated English content, separately approved three new
outcomes and five existing-outcome refinements with initial classification,
priority and Preparation, then explicitly authorized bounded publication on
2026-11-28 after leaving Plan mode.

Publication does not authorize application implementation, operational-data/log
access, mutating tests, migrations, integrations, agents, commit, push, closure or
archive. Audit discovery and cross-module review remain pending.

Preserve all twelve prior capability contracts under `openspec/specs/`,
particularly [Sales/POS](../sales-pos/spec.md),
[Collections/Debt](../collections-debt/spec.md),
[Cash/Shifts](../cash-registers-shifts/spec.md),
[Inventory/Lots](../inventory-lots/spec.md) and [Settings](../settings/spec.md).
See [discovery.md](discovery.md) for evidence, ownership, gaps and deferrals.

## Requirements

### Requirement: Bounded in-app consultation without a separate report generator

The system SHALL use the Dashboard and authorized existing-module queries and
details. This scope SHALL NOT introduce downloadable reports, a standalone report
generator or a customer-account application. Delivered-debt consultation SHALL
remain in Sales without adding a Dashboard customer-debt indicator.

#### Scenario: Reviewing existing delivered debt
- **WHEN** an authorized reader needs the customer's delivered-sale balances
- **THEN** the reader uses Sales and its authorized debt consultation
- **AND** this baseline does not require a Dashboard debt total or export

### Requirement: Dashboard entry with module-scoped sections

Eligible users SHALL be able to enter without a new general Dashboard permission.
Each section, aggregate, ranking, response and detail link SHALL follow relevant
current module grants, assigned-store scope and own-versus-colleague restrictions.
Preserve the superadministrator exception without business-guard bypass. No
assignments SHALL NOT create global scope. Current authority SHALL govern the
next request, not a previously rendered screen.

#### Scenario: A reader lacks colleague-shift consultation
- **WHEN** the reader can enter the Dashboard but may consult only personal shifts
- **THEN** colleague financial data is not exposed through totals, lists or links
- **AND** entering the Dashboard does not supply the missing consultation authority

### Requirement: Independent profitability authority

Profitability SHALL require independent authorization in addition to applicable
sales access and scope. Catalog-cost consultation SHALL NOT automatically grant
profitability reports. Protected cost/profit information SHALL NOT leak through
partial-profit fields, aggregates or alternate response paths.

#### Scenario: A catalog manager lacks profitability authority
- **WHEN** that manager may consult catalog costs but not profitability reports
- **THEN** catalog authority does not expose Dashboard profit or its partial subtotals

### Requirement: Recognize sales once at complete handover

Each sale SHALL count once at complete handover, independently of payment timing.
Saving, quotation, validation, advances and later debt collections SHALL NOT
independently count as delivered sales. Credit delivery SHALL retain the same
recognition boundary.

#### Scenario: An advance and later settlement surround delivery
- **WHEN** a 200 sale receives 50 on Monday, is completely delivered Tuesday and receives 150 Friday
- **THEN** delivered sales recognize 200 Tuesday only
- **AND** Monday and Friday collections do not recognize another sale

### Requirement: Principal net sales distinct from tax and payable amounts

The principal sales indicator SHALL use value after discounts and excluding
additional tax. Distinguish tax, total payable and collections so that
tax-inclusive detail is not silently described as the same net measure.

#### Scenario: Discount and additional tax coexist
- **WHEN** products total 100, discounts are 20 and illustrative additional tax is 8
- **THEN** net sales are 80, tax is 8 and total payable is 88
- **AND** actual collections remain a separate measure

### Requirement: Personal sales retain original creator attribution

Personal sales SHALL belong to the original creator, using handover date for
period attribution. Authorized later validation, delivery or collection SHALL
retain its actual actor without replacing the creator or counting the sale twice.
Existing POS-origin continuation restrictions SHALL remain applicable.

#### Scenario: A colleague delivers an administrative sale
- **WHEN** Ana creates an administrative sale and authorized Bruno delivers it
- **THEN** it counts once in Ana's personal sales for the delivery period
- **AND** Bruno remains identified as delivery actor rather than replacement creator

### Requirement: Supporting sales indicators with meaningful absence

The system SHALL retain delivered-sale count, average net sale, sales trend and
authorized store-performance consultation. Average net sale SHALL use net sales
divided by delivered-sale count. Gross margin, when determinable, SHALL use gross
profit relative to net sales. Missing or undefined results SHALL NOT be presented
as valid zero measurements.

#### Scenario: No sales were delivered in the period
- **WHEN** the authorized period has no delivered sales
- **THEN** count and net sales may be zero while average sale is unavailable
- **AND** no division by zero manufactures a margin or comparison percentage

### Requirement: Historical gross profit rather than replacement-cost earnings

Gross profit SHALL equal net delivered sales minus historical cost of actual
delivered lot allocations. Do not substitute current replacement references or
recalculate historical profit after catalog changes. Gross profit SHALL NOT be
described as net business profit after salaries, rent or other operating expenses.

#### Scenario: Replacement cost changes after delivery
- **WHEN** delivered net sales are 80, actual historical cost is 50 and current replacement cost is 65
- **THEN** historical gross profit is 30 rather than 15
- **AND** this does not establish net earnings after operating expenses

### Requirement: Explicit incomplete historical costs

Unknown historical cost SHALL remain distinct from explicit zero and SHALL NOT
be replaced by zero or replacement cost. With incomplete cost evidence, withhold
total gross profit and distinguish partial profit from completely costed lines,
missing coverage and any undefined margin.

#### Scenario: Only some lines have complete costs
- **WHEN** a delivered period includes lines lacking historical cost evidence
- **THEN** total profit is marked incomplete rather than calculated as if those goods were free
- **AND** clearly identified known-line profit may remain available under profitability authority

#### Scenario: Goods were genuinely free
- **WHEN** historical cost was explicitly recorded as zero
- **THEN** that valid zero is not treated as an unknown cost

### Requirement: Two distinct variant rankings

Provide separate rankings by net delivered sales and delivered base-piece
quantity. Each variant SHALL remain identifiable rather than merging all variants
under the general product name. Both consultations SHALL follow authorized sales
scope and delivery periods and clearly distinguish value from physical volume.

#### Scenario: Flavor variants have no identifiers
- **WHEN** Fresa and Menta variants share a product name and omit codes
- **THEN** their identities remain distinguishable in each ranking
- **AND** their sales are not silently pooled under the parent name

#### Scenario: Expensive goods sell fewer pieces
- **WHEN** one variant sells fewer expensive pieces and another more inexpensive pieces
- **THEN** amount and quantity rankings may have different leaders
- **AND** neither ranking is described as the other measure

### Requirement: Saved conversions govern historical volume

Ranked quantities SHALL convert saved packages and boxes to base pieces using
the conversion retained in each sale. Later catalog unit changes SHALL NOT
reinterpret historical quantities or erase retired variant identification.

#### Scenario: A saved box represented twelve pieces
- **WHEN** a delivered sale contains two saved twelve-piece boxes and three base pieces
- **THEN** its ranked volume is twenty-seven base pieces
- **AND** a later package configuration does not change that result

### Requirement: Applied collections distinct from actual money and excess

The principal collection indicator SHALL show valid amounts applied to sales.
Distinguish actual receipts, application, approved rounding differences, true QR
excess and confirmed returns. Exclude annulled applications from valid applied
totals without assuming that annulment itself physically repaid money.

#### Scenario: A QR receipt exceeds the sale balance
- **WHEN** 100 is actually received against 90 remaining debt
- **THEN** principal applied collections are 90
- **AND** actual receipt of 100 and excess of 10 remain separately identifiable

### Requirement: Effective-date collection reporting

Collection periods SHALL use effective date, retaining actual registration date,
actor and shift separately. Late entry MAY update historical consultation but
SHALL NOT silently replace an original close or represent the registration as
another physical receipt.

#### Scenario: A receipt is registered the next day
- **WHEN** a Monday QR receipt is verified and registered Tuesday with Monday effective date
- **THEN** the collection belongs to Monday's effective reporting period
- **AND** Tuesday registration and its applicable context remain identifiable

### Requirement: Receiving-store and collector reporting attribution

Group collections by actual receiving store and attribute personal collections
to the original collector, not the sale store or creator. Preserve original sale
identity, store and creator independently. Correcting actors SHALL NOT become
the original collectors merely by documenting a correction.

#### Scenario: Another store and colleague receive payment
- **WHEN** Ana creates a sale in A and authorized Bruno collects 90 in B
- **THEN** receiving-store collections attribute 90 to B and personal collections to Bruno
- **AND** the sale remains attributed to A and Ana under its separate reporting rules

### Requirement: Correction-aware reporting with retained original closes

Reporting SHALL distinguish original close snapshots, subsequent corrected
financial/application evidence and actual new cash flows. Preserve authorized
annulment/replacement and omitted-cash regularization contracts without duplicate
receipts, invented refunds, hidden original figures or commercial rewriting.

#### Scenario: Yesterday's application is corrected today
- **WHEN** authorized documentary correction fixes a real same-customer historical payment application
- **THEN** reporting does not count that payment as fresh cash today
- **AND** original close figures and subsequent correction remain distinguishable

### Requirement: Period flows and current QR return obligations remain separate

Distinguish receipts, valid applications and actual confirmed return flows for
the selected period from the current pending QR excess balance. The pending
balance SHALL include older unresolved excess within authorized scope,
independently of the selected period. Requested, failed or pending return attempts
SHALL NOT count as completed returns.

#### Scenario: An older excess remains unresolved
- **WHEN** September's actual excess remains pending while October is selected
- **THEN** the current pending-return information still includes that obligation
- **AND** an unconfirmed repayment attempt does not remove it

### Requirement: Clearly distinguish current operational status

Stock alerts, open shifts, pending QR excess and collected administrative sales
awaiting handover SHALL show clearly labelled current status, not reconstructed
status at a selected historical date. Sales, profitability, rankings, collection
flows and closed-shift results SHALL retain their period basis.

#### Scenario: A historical month is consulted today
- **WHEN** October is consulted in November
- **THEN** current stock alerts and open shifts are not described as October snapshots
- **AND** period sales and closed-shift results still follow the October filter

### Requirement: Current collected administrative sales awaiting handover

Show a current authorized summary of administrative sales with valid applied
collections and no completed handover: sale count and valid applied amount, with
links to authorized Sales detail. Include advances, full prepayments and permitted
reopened corrections still awaiting delivery. Exclude unpaid quotations,
handed-over records and annulled applications. The summary SHALL NOT count as
delivered sales, customer debt or a stock reservation.

#### Scenario: An administrative sale is fully prepaid but undelivered
- **WHEN** valid application covers its full amount but complete handover has not occurred
- **THEN** it remains in the current collected-but-undelivered summary
- **AND** it does not become delivered sales merely through payment

#### Scenario: A paid sale is permissibly reopened before delivery
- **WHEN** authorized correction leaves an administrative sale reopened with a valid advance
- **THEN** it remains a collected, undelivered commitment under the remaining guards
- **AND** an unpaid quotation or a POS record does not enter this administrative summary

### Requirement: Bounded historical consultation and retained filters

Retain Today as default, Last 7 days, Last 30 days, Month to date, custom dates
and permitted-store selection. Each query SHALL be limited to one year, with
earlier years consultable separately and future reporting dates excluded.
If a business timezone change moves the date backward, a reader MAY separately
consult an already elapsed date now ahead of Today. Include only its elapsed
segments before the actual change instant (exclusive), identify them as
pre-change and exclude them from Today. Reject dates without an elapsed
segment and never include future events.

This cap SHALL NOT be treated as data deletion or historical retention.

#### Scenario: Consulting a year long before the current year
- **WHEN** an authorized reader selects an older permitted one-year interval
- **THEN** age alone does not make that history unavailable
- **AND** multi-year aggregation is not required by this baseline

### Requirement: Comparable optional sales periods

Today SHALL compare with the same weekday last week through equivalent time.
Last 7/30 days SHALL compare with preceding 7/30-day intervals. Month to date
SHALL compare with the previous month through equivalent day/time, capped at that
month's end if shorter. Custom dates SHALL compare with the immediately preceding
equivalent-duration interval. Permit comparison off and show actual boundaries.

#### Scenario: Monday is still in progress
- **WHEN** Monday's sales are consulted at 14:00
- **THEN** automatic Today comparison uses the previous Monday through 14:00
- **AND** it does not silently compare with an entire Sunday

### Requirement: Reporting honors Settings without rewriting transactions

Reporting SHALL use the common configured business timezone and date formats,
independently of browser location. Preserve underlying historical monetary
evidence and distinguish application, receipt, rounding and excess under Settings.
Consultation SHALL NOT reprice saved operations, refresh their tax rates or apply
upward collection rounding universally to historical costs or profit.

#### Scenario: A settled historical fraction is consulted
- **WHEN** an old 10.125 balance was collected as 10.13 with a distinct 0.005 rounding difference
- **THEN** reporting preserves the distinct receipt/application/rounding evidence
- **AND** the difference is not represented as true QR excess awaiting return

### Requirement: Relevant context survives authorized detail navigation

Detail navigation SHALL preserve relevant store, period, date basis, authorized
scope and reporting cutoff context, explaining net-versus-tax-inclusive amounts
and current-versus-period information. Detail access SHALL still require its own
authority. A reporting cutoff SHALL NOT be described as a permanently frozen
database snapshot.

#### Scenario: A reader opens delivered-sales details
- **WHEN** a Dashboard period result leads to Sales consultation
- **THEN** the detail uses relevant delivery/store/date context and current access
- **AND** a tax-inclusive amount is not silently equated with the net summary

### Requirement: Informational freshness and honest refresh failure

Five-minute visible-tab refresh and manual refresh SHALL suffice. Show last
successful update time. Failed refreshes SHALL identify retained results as stale,
not replace them with zeros or present them as new. Old results SHALL NOT preserve
revoked authority. No immediate real-time integration is introduced.

#### Scenario: Refresh fails after an earlier successful result
- **WHEN** a refresh cannot obtain a new authorized result
- **THEN** any retained permitted result is clearly stale and may be retried
- **AND** failure does not manufacture zero sales or a new successful timestamp

### Requirement: Source inventory and cash rules remain authoritative

Dashboard inventory alerts SHALL consume approved free-stock, reservation,
variant-state and expiration rules, including today/past notices at zero advance
window. Cash presentation SHALL distinguish original closed-shift shortages and
overages rather than net them away, and preserve real current-cash rules without
electronic-as-cash, employee-fault, customer-debt or owner-pickup inference.

#### Scenario: Advance expiration warnings are disabled
- **WHEN** anticipation is zero and remaining stock expires today or earlier
- **THEN** the Dashboard retains applicable distinct notices within scope
- **AND** selecting a historical reporting period does not change their current nature

### Requirement: Historical identities and incomplete evidence remain protected

Preserve authorized historical identification under approved corrected-label and
retirement contracts. Do not discard report history because a related entity
retires. Missing legacy costs, allocations, effective dates or actor/channel
evidence SHALL NOT be silently fabricated to make reporting appear complete.
Representation and compatibility SHALL remain explicit investigation.

#### Scenario: A historical variant is retired
- **WHEN** an authorized period includes that variant's earlier delivered sales
- **THEN** retirement alone does not erase its historical result or identity
- **AND** absent historical evidence is not replaced with invented current values
