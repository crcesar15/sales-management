# AI Tooling Setup

`AGENTS.md` and the rules in `docs/workflow/` define the workflow for Gentle Shell (GPUI). Project MCP configuration is tracked; downloaded skills and binaries are not.

## New Device Setup

```bash
composer install
npm ci
npm run ai:setup
npm run ai:doctor
```

`npm run ai:setup` restores the skills pinned in `skills-lock.json`, installs Impeccable skills from the pinned package, and generates Laravel Boost skills for installed PHP packages. All three installers place project skills in `.agents/skills/`. Skills CLI uses its `universal` target; Impeccable and Laravel Boost use their `codex` target for the same directory layout. These targets do not require the OpenCode or Codex client. Setup does not run OpenSpec, enable Impeccable hooks, update dependencies, or require provider credentials. Older generated OpenSpec and Impeccable files under `.opencode/` may still be present in existing checkouts.

Sign in to providers separately on each device through the client you use. Desktop installations may have a different `PATH` than a terminal session; launch `npm run ai:doctor` from the same environment if Laravel Boost is unavailable. Doctor checks the local skills and tooling prerequisites; it does not require OpenCode configuration or verify a client's MCP connections or command registration.

## Prepare a GPUI Worktree

Use a dedicated branch based on `development`. If you do not already have an authorized worktree, create one from a checkout that contains the tooling documented here:

```bash
git worktree add -b tooling/example ../sales-management-example development
```

Open the worktree directory as a project in Gentle Shell and confirm `git status --short --branch`. When `development` does not yet contain this tooling, these steps apply only to a worktree on a revision that does. From the GPUI worktree root, reuse compatible skills from a prepared checkout without installing application dependencies:

```bash
node scripts/ai/setup-worktree-skills.mjs /absolute/path/to/prepared/checkout
```

The script checks the relevant manifests and versions, copies compatible skills from `.agents/skills/`, and preserves existing differing skills. If reuse fails, use a compatible prepared checkout or install dependencies and run `npm run ai:setup` in the worktree. Full `npm run ai:doctor` requires installed npm and Composer dependencies; it checks the locked and Boost skills, Impeccable, the four project-owned skills, stale project skill directories, the Tailwind version guidance and the [activation matrix](workflow/product-workflow.md#skill-selection). Skill reuse alone is not a full doctor check. Install dependencies only when needed, and do not share dependency directories or copy operational environment files.

Run `npm run ai:test` for the tooling regression tests. They use temporary directories and stand-ins for external installers and Bubblewrap to verify setup, skill reuse, and the CodeGraph sandbox invocation without changing another worktree.

### Gentle Shell project MCP

The project configuration is `.pi/mcp.json`. Use `/trust` for the current checkout, then open a new Gentle Shell session and check `/mcp`. No user-level MCP configuration is required. The `commit` skill is tracked in `.agents/skills/commit/SKILL.md`; discovering it does not authorize a commit.

With local npm and Composer dependencies installed, Laravel Boost connects through stdio. Its project entry uses SQLite in memory and exposes only `get-absolute-url` through Code Mode. It does not authorize operational data or log access. PrimeVue MCP connects by default through Code Mode. Query it only when needed for UI work.

### CodeGraph MCP (local code index)

CodeGraph stays in Code Mode. It requires Linux with working Bubblewrap namespaces and a merged `/usr` layout, Bash, Node.js on `PATH`, and a trusted local CLI at `$HOME/.local/share/codegraph/node_modules/.bin/codegraph`. Project setup neither installs the CLI nor builds the index. If isolation is unavailable, there is no unsandboxed fallback.

From the **current checkout root**, initialize only when authorized, then check the inventory:

```bash
bash scripts/ai/codegraph.sh init --local-only -y
bash scripts/ai/codegraph.sh files
bash scripts/ai/codegraph.sh status
```

Gentle Shell starts the same sandbox with automatic watching enabled and telemetry disabled. The server runs in-process because a detached daemon cannot survive the sandbox. Run one MCP writer per checkout; use separate worktrees for parallel sessions. Run `bash scripts/ai/codegraph.sh sync` to refresh manually. The checkout is projected into `/repo`: only `.codegraph/` is persistently writable, and the sandbox has no host network or host home. The index contains local source-derived data; don't stage or copy it to another worktree.

The launcher mounts only the approved source trees and named files. `codegraph.json` adds gitignore-style index exclusions; those patterns aren't a filesystem access control. Keep private files out of mounted source trees, even if ignored. The launcher rejects symlinks and special files in mounted project trees at startup, except for the index daemon's Unix socket. CodeGraph 1.6.7 treats Blade files as PHP and does not index CSS, SCSS or ordinary JSON translation files. Use only a trusted local CLI/runtime and don't move or replace sandbox mount paths while it starts. Restart the MCP after adding a mount path or atomically replacing an individually mounted file.

### PrimeVue MCP (UI work)

`npm ci` installs `@primevue/mcp` from the project lockfile. Its version is pinned to match the project's PrimeVue version; check both when upgrading PrimeVue. The server provides component API, theming, and usage references.

After changing `.pi/mcp.json`, run `/reload` or open a new session. Check `/mcp` for `primevue` in Code Mode. Choose the control by field meaning using `primevue-v4`, then look up the relevant props or examples. Verify the contract against installed types and the [PrimeVue 4 docs](https://v4.primevue.org/), even when the server is available.

PrimeVue MCP 4.5.5 fails during startup with SDK 1.28.0 or later because its composable tool registers an incompatible schema. The `package.json` override pins the SDK for `@primeuix/mcp` only. Component lookups work; use the v4 docs for composable lookups. Keep this integration on local stdio and revisit the override when upgrading the MCP.

## Ownership

| Asset | Owner | Tracked |
| --- | --- | --- |
| `AGENTS.md`, `DESIGN.md`, `PRODUCT.md`, `docs/workflow/` | This project | Yes |
| `SKILL.md` under `.agents/skills/{commit,mobile-preview,primevue-v4,vue-visual-context}/` | This project | Yes |
| `.pi/mcp.json` | This project, Gentle Shell MCP | Yes |
| Laravel Boost | Composer | `composer.json` and `composer.lock` |
| Third-party skills | Skills CLI | `skills-lock.json` only |
| Impeccable | npm | `package.json` and `package-lock.json` only |
| `openspec/specs/`, previous plans in `openspec/changes/` | This project, Markdown references | Yes |
| Downloaded skills under `.agents/skills/`, generated `.opencode/skills/`, `.ai/skills/` | Local installation output | No |

## Maintaining Skills

Keep one top-level trigger per installed skill. Restore the lockfile with `npm run ai:setup` in a local development environment (not `APP_ENV=testing`, which disables Boost commands). Run `npm run ai:doctor` and restart the session to refresh discovery. Check any unregistered directory against its former lock entry before removing it; setup never authorizes deleting local edits. TestDino's nested guides belong to one root skill. Doctor validates installation and the matrix, not actual agent behavior.

The repository owns `commit`, `mobile-preview`, `primevue-v4` and `vue-visual-context`. Update the affected skills whenever their stack or workflow changes. For Tailwind 4 use the installed Boost variant, project CSS and versioned documentation. The project's restricted Boost does not expose `search-docs`; do not enable it implicitly.

Do not edit an installed third-party skill in place. Update a dependency deliberately, review the change, and commit the changed lockfile. `npm run ai:setup` always restores the committed lock state.

Some `skillPath` values in `skills-lock.json` describe the upstream repository layout and may mention another agent directory. They do not create or enable that agent locally.

Run `npx --no-install skills check` to inspect third-party skill updates. Run `npx --no-install impeccable check` to inspect Impeccable updates. Neither command updates the project automatically.

Project-specific guidance belongs in `AGENTS.md`, `DESIGN.md`, `PRODUCT.md`, `docs/workflow/`, or a tracked project skill under `.agents/skills/`.

## Product Improvement Workflow

Read `docs/workflow/product-workflow.md` for task routing, skill selection, discovery interviews, progressive standardization (Option A), and browser/design safeguards.

- **Design and Architecture Standardization (Option A):** Level 1 standardization establishes the canonical UI blueprint (`DESIGN.md`, `PRODUCT.md`, `docs/workflow/vue-frontend.md`) and backend module parity (`docs/workflow/laravel-backend.md`). Under Option A, standardization is applied progressively by module rather than as a global rewrite: every scoped module change must include visual and structural homologation of the screens and layers it touches as an explicit acceptance requirement (Inertia `ResourceCollection` list delivery, canonical `Index.vue` with `DataTable` or stacked rows by task, `Filters` + `Badge` + `Popover` with **Apply** / **Clear** + right-aligned `IconField` search, distinct no-records / no-matches / failure states, usual authorized row action visible, Modal vs. `Create`/`Edit`/`Show` pages with one column by default and **Save** after the last section, flat un-nested `Card`s, `VeeValidate + Yup` forms, `surface-*` / `.app-dark` tokens instead of `gray-*`, and aligned Web/API Controllers, Form Requests, and Services).

- **GitHub Issues + Projects:** authoritative improvement backlog. Issues own bounded outcomes, acceptance and dependencies; [Sales Management — Improvements](https://github.com/users/crcesar15/projects/1) owns priority, preparation and execution status. The Project is private, but its issues in `crcesar15/sales-management` are public.
- **ODD:** small changes work from the issue or request; substantial or resumable changes use one `odd/tasks/<change>.md`. `openspec/specs/` retains approved product behavior and `openspec/changes/` previous plans as Markdown references.
- **Kanban extension:** removed with the owner's approval on 2026-11-22 because GitHub Issues and Projects own the backlog. No replacement tracker or synchronization bridge was installed.
- **Worktree Decisions:** retired from the project workflow. Existing external records are historical. If the extension is still enabled in OpenChamber, turn it off in **Settings → Extensions** to stop it from attaching context. This setting applies to the OpenChamber instance, not to this repository.
- **Context:** read-only context usage diagnostics; category estimates are not exact measurements.
- **Git Graph (MltStephane):** read-only history and commit diffs.
- **Design Studio:** preferred browser provider and targeted visual iteration.
- **Server Browser:** installed, disabled fallback. The host selects one provider per instance; the two extensions can coexist.
- **Skill Bundles:** project-scoped organizational groups, all enabled, with no skill-mode overrides applied.

The extensions are user/instance installations, not npm dependencies of this application. Installing this repository on another device does not install them. Use **Settings → Extensions** to review permissions, enable/disable, and update them.

Before application implementation, follow the authorization check and delegated-work contract in `docs/workflow/product-workflow.md`. Extension-generated Apply prompts, Ready status, and tool permissions do not lift the owner's discovery/review gate. Delegated implementation must carry the approval reference, bounded scope, exclusions, relevant context, and verification limits; missing approval is a blocker. Explicitly approved tooling maintenance does not authorize application changes. This is an instruction-level safeguard, not a technical approval lock.

### Context Across Sessions and Worktrees

New worktrees normally receive committed repository files through Git at their selected starting ref; an uncommitted ODD task file may be absent. Do not assume the parent conversation or extension instructions automatically reach a child or new-worktree session; automatic delivery has not been behavior-tested.

Use an explicit handoff with the expected directory and branch, relevant specification and ODD task file paths, approved scope and exclusions, acceptance criteria, and verification limits. The receiving agent must confirm its location, read the required sources, and report missing, inaccessible, stale, or conflicting context before implementation. Resolve repository-relative paths against the named checkout. Do not automatically copy, commit, link, or synchronize planning to repair gaps. Follow the context preflight in `docs/workflow/product-workflow.md` and obtain approval for a bounded remedy.

### Discovery and Backlog Publication

The owner requires whole-system discovery and cross-module plan review before implementation, then explicit authorization to execute. Classify gaps after each module baseline; prepare scoped ODD task files when needed, keeping detailed implementation steps there rather than copying them into issues.

Catalog step 7 published eleven approved outcomes, `CAT-01` through `CAT-11`, as issues #2–#12. All started in Backlog with `execution:on-hold`; preparation and priority are separate fields. See `openspec/specs/product-catalog/discovery.md` for the issue-to-gap references. No implementation changes, task files, agents, commits or pushes were started by this publication.

Supplier/offer discovery subsequently approved `openspec/specs/supplier-offers/`
and four additional bounded outcomes, SUP-01–SUP-04 in issues #13–#16, with CAT-06
reused for purchasing/reference integration rather than duplicated. Its discovery record owns the publication
snapshot and evidence. The owner revised the purchase catalog-update option to
checked by default, applied on approval with both approval and catalog-edit
permissions; reference selection remains manual. These are approved requirements,
not delivered application behavior. No implementation, commit, or push is
authorized by backlog publication.

The GitHub Project uses `Status` (Backlog, Planning, In progress, Review, Done), `Priority` (P1, P2), and `Preparation` (Needs discovery, Needs investigation, Ready for proposal, Needs review, Ready for implementation). Initial priorities were approved for Catálogo and remain subject to reassessment as other modules are discovered. No custom synchronization or workflow automation was configured.

Purchase-order discovery subsequently approved `openspec/specs/purchase-orders/`:
guarded direct correction of approved purchases, preserved original terms,
pre-discount catalog publication without cancellation reversal, partial payments
with auditable voids, and separate final settlement on early delivery closure.
Its discovery record owns the PO-01–PO-05 outcome mapping and CAT-06 refinement.
Publication does not implement these capabilities or authorize application
changes, operational-data access, commits, or pushes.

Purchase-reception discovery subsequently approved
`openspec/specs/purchase-receptions/`: whole-piece partial/selective deliveries,
pending quantity reservations, strict receiving expiration, assigned-store
authorization and immutable terminal history. Its discovery record owns REC-01
through REC-04 and coordination with existing purchase/catalog outcomes.
Publication remains documentation/backlog work, not implementation or permission
to run stock-changing checks. The earlier catalog sale-on-expiration-day rule is
unchanged by the stricter receiving boundary.

Inventory/lot discovery subsequently approved `openspec/specs/inventory-lots/`:
scoped stock and lot consultation, immutable closed lots, explained adjustments
and independent found-item lots, definitive opening inventory, distinct
registered/expired/reserved/free positions, alert/freshness refinements and
separate transfer reservation, dispatch, transit and reconciliation.
Its discovery record owns INV-01–INV-05 and TRF-01–TRF-02, reusing CAT-10 and
SUP-03 rather than duplicating their policy/reference work. Approval and publication
do not verify implementation or authorize operational access, execution, commit
or push. Complete Sales/POS and returns remain deferred; subsequent Stores
discovery resolves retirement guards without defining post-dispatch returns.

Users/Roles discovery subsequently approved `openspec/specs/users-roles/`:
global cumulative roles and delegated management, protected administrator
authority, preserved archive/restoration state, inactive roleless accounts,
next-request access changes and initial temporary passwords. Administrative
replacement on editing has an explicit default-unchecked forced-change option;
both choices invalidate previous sessions. Its discovery record owns USR-01/02
and AUTH-01–03, with credential audit exposure classified as research, not a
reproduced incident. CAT-05, REC-03 and INV-01 retain their distinct interfaces.
Publication does not authorize implementation, operational access, commit or push.
Complete Customers and Sales/POS discovery remains separate.

Stores discovery subsequently approved `openspec/specs/stores/`: normalized
reserved identities, corrections reflected in sales, global delegated store
administration and self-assignment, eligible employee additions, and shift-safe
assignment removal. Both inactivation and archiving require zero registered
pieces, no pending receptions, no unresolved transfers at either endpoint and
no open shifts. Restore the previous active/inactive state and preserve employees,
history and opening finalization. Its discovery record owns STO-01–STO-03 and
bounded refinements to REC-03, INV-01, TRF-02 and INV-05 without duplicating their
operational scope or concurrency work. These are approved requirements, not
verified behavior. Publication does not authorize implementation, operational
access, commit or push. Customers, complete Sales/POS, collections and Cash/Shifts
remain separate discovery areas.

Customers discovery subsequently approved `openspec/specs/customers/`: one global
registry, identification plus name/business name as minimum registration,
distinct leading-zero/separator representations, reserved identifiers, shared
optional email and explicit identity corrections reflected in historical sales.
Customer removal is exclusively recoverable archive, allowed with debt, with
prior-state restoration. Retired customers cannot be selected for new sales,
but saved sales and authorized existing-debt collections remain possible without
recovery. Anonymous sales retain full-payment-before-handover and no-anonymous-debt
boundaries. Its discovery record owns CUS-01–CUS-03; AUTH-01 and CAT-07 remain
unchanged coordination references. Publication does not authorize implementation,
operational access, commit or push. Complete Sales/POS, Collections and Cash/Shifts
remain separate; global customers do not imply global operational history access.

Sales/POS discovery subsequently approved `openspec/specs/sales-pos/`:
same-sale administrative quotation drafts with later buyer choice and quantities
beyond current stock; fixed stores; current scoped authority and administrative
collaboration without bypassing original POS cashier/shift; guarded pre-handover
corrections despite advances, with no refund and a final-total floor; retained
prices/tax rates; ordered discounts and persisted below-cost exceptions without
missing-reference clutter; no sales reservations; one complete mandatory-lot
handover; and pending-sale versus delivered-debt store retirement boundaries.
Its discovery record owns SAL-01–04 and bounded CAT-02/CAT-07/CUS-03/STO-02/INV-05
refinements rather than duplicate lifecycle, pricing or concurrency outcomes.
Publication does not verify implementation or authorize application changes,
operational access, commit or push. Collections/Debt and Cash/Shifts remain next
in the owner-led discovery order.

Collections/Debt discovery subsequently approved
`openspec/specs/collections-debt/`: residual debt only at handover, one-sale
collections under current collector shifts for every method, authorized
cross-store/retired-origin collection, effective dates/evidence/cash change,
reasoned annulments and retained-close corrections, explained real differences,
separate electronic-excess returns and nonblocking company-wide aggregate
customer warnings. Its discovery record owns COL-01–04 and bounded SAL-01/STO-02
refinements. No due-date/credit-limit/write-off/customer-account/receipt feature
is introduced. Its Cash/Shifts deferral is refined by the subsequent baseline below;
publication does not verify application behavior or authorize implementation,
operational access, commit or push.

Cash Registers/Shifts discovery subsequently approved
`openspec/specs/cash-registers-shifts/`: global configuration versus scoped
financial authority and explicit colleague consultation; exclusive shifts,
independent cashier-entered openings and relief; protected register/store
history without a default flag; reasoned cash corrections and preserved closes;
same-day ordinary/exceptional closure without cash tolerance; historical
regularization without duplicate cash; cash/QR-only sales, fixed-amount QR
feasibility and complete QR-only excess returns. Purchases remain independent
and owner pickup stays external, not a verified system handover. Its discovery
record owns CSH-01–05, QR-01 and bounded SAL-01/COL-01–03 refinements. Provider
contracts, concurrency and legacy compatibility remain investigation, not
execution readiness. Publication never authorizes application implementation,
operational access, integrations, mutating tests, commit or push.

Settings discovery subsequently approved `openspec/specs/settings/`: one
business-wide management permission and four functional groups; required business
name/optional contact; initial BOB with automatic symbol and post-monetary-use
currency lock; configurable two-decimal initial precision affecting calculations
and collections; current precision for permitted recalculation without automatic
historical repricing or saved-tax refresh; upward collection rounding and distinct
settlement differences; initial zero additional sales tax; configurable common
Bolivia timezone/local formats; and nonnegative whole-day expiration anticipation
without a business maximum. Its discovery record owns CFG-01–05 and bounded
CAT-10/SAL-03/SAL-04/COL-01/COL-03 refinements, not duplicate alert/tax/payment
outcomes. Internal costs, supplier rounding, exact transition/representation and
legacy compatibility remain investigation. Dashboard/Reports, Audit and the
cross-module review remain pending. Publication does not authorize implementation,
operational access, tests with writes, integrations, commit/push, closure or archive.

Dashboard/Reports discovery subsequently approved `openspec/specs/dashboard-reports/`:
net sales at complete handover with original-creator attribution; historical
gross profit and explicit incomplete costs; separate variant value/volume rankings;
applied collections by effective date, receiving store and original collector;
current pending QR return and collected administrative sales awaiting handover;
module-scoped sections with independent profitability authority; bounded comparable
periods and five-minute/manual refresh. Consultation stays in app and delivered
debt stays in Sales, without exports or a Dashboard debt total. Its discovery
record owns RPT-01–03 and bounded CAT-10/CSH-02/COL-03/CFG-04/CFG-05 refinements.
Historical representation, exact precision/calendar compatibility and source
authority remain investigation. Audit and the cross-module review are still
pending; previous deferrals survive. Publication does not authorize application
implementation, operational access, mutating tests, integrations, commit/push,
closure or archive.

Audit/Activity Logs discovery subsequently approved `openspec/specs/audit-activity-logs/`:
global read-only `activity_log.view` access without store scoping; strict exclusion
of passwords, hashes, and tokens while keeping recorded cost/price changes visible
to auditors; unified business-action context and deduplicated field-level diffs;
Role/Permission and Authentication lifecycle auditing (including failed logins
without passwords and client IP); coverage of the 5 business child models while
excluding `PendingMediaUpload`; preservation of soft-deleted actor and subject
identities; append-only indefinite retention without automatic cleanup; and
centralized in-app `/activity-logs` consultation with expandable/modal details,
structured filters, authorized subject links, and business timezone/date formatting.
Review corrections additionally require secret-safe historical responses,
explicit unauthenticated actors, actual bulk/pivot-operation audit coverage,
future lot/allocation cost recording, and event-time names with stable identity
references. Missing historical names remain explicit; no cost/name backfill or
historical cleanup is authorized. Its discovery record separates AUD-01 secret
protection, AUD-02 Role/Auth recording, AUD-03 safe consultation/identities, and
AUD-04 business recording/deduplication. AUD-03/04 remain Needs investigation;
all execution remains on hold. Subsequent authorized publication reused
AUTH-03/#37 for AUD-01 (P0 / Ready for proposal), preserving its research body,
and created AUD-02/#66 (P1 / Ready for proposal), AUD-03/#67 and AUD-04/#68
(both P1 / Needs investigation). All remain Backlog with `execution:on-hold`.
The Project now additionally supports P0; prior P1/P2 IDs and unrelated values
were preserved. `module:audit` is the only new label. The discovery record
retains verified mappings and publication limits; no execution was authorized.
All 14 modules are now baselined; cross-module review remains next before
any implementation gate is lifted. Publication does not authorize application
implementation, operational access, mutating tests, integrations, commit/push,
closure or archive.

On 2026-11-28, the owner completed and approved the 49-point cross-module review
across all 14 baselined modules (`openspec/specs/*/`) and all 67 backlog outcomes
(`#2`–`#68`), resolving all open cross-module boundaries without code, test, or
GitHub changes:

- **Catalog, Suppliers, and Purchasing:** Variant-only operational state (`CAT-04/#5`), unified product/variant management and stock-cost visibility separate from stock movements, offer editing, auxiliary catalog creation, and profitability reporting (`CAT-05/#6`, `INV-01/#26`, `RPT-01/#63`–`RPT-03/#65`, `AUD-04/#68`), protected used units/conversions (`CAT-03/#4`), manual catalog replacement-cost references (`CAT-06/#7`), and sale-level below-cost justifications (`CAT-07/#8`). Supplier/offer actual-action grants and historical protection across create, edit, and sync paths (`SUP-02/#14`), 60-day offer freshness (`SUP-03/#15`), and purchase-order agreed conditions, guarded corrections, partial supplier payments/voids independent of sales cash shifts, and early-close receipt settlement (`PO-01/#17`–`PO-05/#21`).
- **Receptions and Inventory:** Piece-level partial/selective receptions, strict post-today supplier receiving expiration, assigned-store active destinations, and lot/transfer reservation, transit reconciliation, reasoned adjustments, and concurrency boundaries (`REC-01/#22`–`REC-04/#25`, `INV-01/#26`–`INV-05/#32`, `TRF-01/#30`–`TRF-02/#31`).
- **Stores and Customers:** Store retirement requiring zero stock, no pending receptions/transfers, no open shifts, and no unfinished sales while preserving delivered-sale debt for cross-store collection (`STO-02/#39`), and closing an employee's open shift before removing store assignment while keeping assignments, roles, and permissions separate (`STO-03/#40`). Shared global customers with recoverable archive, optional shared email/names, and unique exact identifiers (`CUS-01/#41`, `CUS-02/#42`); active customers with debt remain eligible for new sales under the nonblocking company-wide debt warning and authorized seller decision (full payment in POS, credit allowed in administrative sales), whereas explicitly inactive or archived customers are blocked only from new sales while remaining collectible for existing debt and able to finish previously saved sales (`CUS-03/#43`, `COL-04/#51`).
- **Users, Roles, and Authentication:** Next-request enforcement of account state, permissions, store assignments, and administrative password replacement without erasing open-shift responsibilities (`AUTH-01/#35`), delegated role management with last-active-superadministrator and occupied-role deletion guards plus roleless-account inactivation without automatic reactivation (`USR-01/#33`, `USR-02/#34`), and mandatory initial temporary password replacement with an unchecked-by-default forced-change option on edits (`AUTH-02/#36`).
- **Audit and Activity Logs:** Secret-safe activity logging and historical reads (`AUD-01/#37`, P0), role/permission and authentication lifecycle auditing with client IP and unverified failed-attempt attribution (`AUD-02/#66`), global read-only audit consultation with event-time labels, stable references, explicit missing legacy labels, structured filters, and business timezone formatting (`AUD-03/#67`), and deduplicated business recording covering child/bulk/pivot paths and future lot/allocation costs (`AUD-04/#68`).
- **Settings and Dashboard/Reports:** Single-permission four-group settings with Bolivia initial defaults without overwriting existing configuration (`CFG-01/#58`), coherent web/API validation and cache invalidation (`CFG-02/#59`), initial BOB with automatic symbol and post-monetary-use lock (`CFG-03/#60`), configurable decimal precision applied to new calculations/collections with upward collection rounding and identifiable settlement differences (`CFG-04/#61`), and safe business-timezone transition research (`CFG-05/#62`). Effective-date collection reporting attributed to receiving store and original collector with separated applied, received, rounding, QR excess, period return, and current pending return figures (`RPT-01/#63`), separate net-amount and base-piece variant rankings using saved sale conversions (`RPT-02/#64`), and current collected administrative sales awaiting handover (`RPT-03/#65`).

All 67 outcomes remain `Backlog` with `execution:on-hold`. Subsequent
owner-authorized traceability also appended `## Audit interface and cross-module
review — 2026-11-28` to all 13 sibling module `discovery.md` records and to the
34 cross-module/Audit-interfacing GitHub issues (`#3`–`#6`, `#10`, `#14`, `#22`,
`#27`–`#28`, `#30`–`#31`, `#33`–`#37`, `#39`–`#44`, `#51`, `#58`–`#68`), verified
by readback with the remaining 33 issues and all Project fields/labels intact.
Any scoped proposal, investigation, or implementation still requires explicit
per-task owner authorization under `docs/workflow/product-workflow.md`;
recording this review does not authorize application edits, operational data/log
access, mutating tests, migrations, commits, pushes, issue closure, or OpenSpec
archive.

### GitHub CLI on This Machine

GitHub CLI 2.105.0 was installed as the official Linux amd64 release executable at `~/.local/bin/gh`, already on the user's PATH. The archive and checksum manifest were checked against the official release digests. No system package, SSH key, application dependency or Git remote was changed. This is a user-level installation, not a dependency restored by `npm run ai:setup`.

The owner authenticated `crcesar15` through GitHub's device authorization flow, using the system keyring and retaining SSH for Git operations. Repository access and Projects permission were checked without publishing application code. Credentials and one-time codes are not stored in this repository. On another device, install and authenticate `gh` separately with the permissions required for the intended operations; never copy credentials from this machine.

### Extension Sources

Kanban is retained below for provenance only; it is no longer installed. It was uninstalled through the running OpenChamber host's extension-removal API, and the resulting host catalog retained all seven other extensions. A private backup of its installed package, any existing local storage, and the pre-removal extension registry is under `~/.config/openchamber/extension-backups/kanban-board-*`. The removal did not request deletion of linked sessions, worktrees, GitHub issues, or OpenSpec planning. This is an instance-level change; repository setup neither installs nor removes OpenChamber extensions.

| Extension | Git source | Version at setup |
| --- | --- | --- |
| Kanban (removed) | `https://github.com/mannu150/openchamber-kanban.git` | 0.11.0 |
| OpenSpec | `https://github.com/jaythomasonprojects/openchamber-openspec.git` | 1.2.1 |
| Worktree Decisions (historical; retired from project workflow) | `https://github.com/btriapitsyn/openchamber-extension-worktree-decisions.git` | 1.0.0 |
| Context | `https://github.com/MltStephane/openchamber-context.git` | 1.0.1 |
| Git Graph | `https://github.com/MltStephane/openchamber-git-graph.git` | 1.1.0 |
| Design Studio | `https://github.com/lastonoga/openchamber-design-studio.git` | 0.1.0 |
| Server Browser | `https://github.com/JosueGalRe/openchamber-server-browser.git` | 0.10.0 |
| Skill Bundles | `https://github.com/nightshine8/openchamber-skill-bundles.git` | 0.2.17 |

### Approved Markdown References

OpenSpec is no longer active project tooling. Prior local generated skills or commands may remain on an existing installation; this migration does not change instance settings or remove those artifacts. Consult approved specifications and previous plans as Markdown without running the CLI.

No business baseline was fabricated during setup. Subsequent owner-led discovery approved baselines across all 14 system modules under `openspec/specs/*/spec.md` (`product-catalog`, `supplier-offers`, `purchase-orders`, `purchase-receptions`, `inventory-lots`, `users-roles`, `stores`, `customers`, `sales-pos`, `collections-debt`, `cash-registers-shifts`, `settings`, `dashboard-reports`, and `audit-activity-logs`); their `discovery.md` records retain evidence, gaps, verification limits, and deferred workflows. These specifications are approved intent, not claims that the implementation conforms. The 49-point cross-module review across all 14 baselined modules and 67 backlog outcomes (`#2`–`#68`) is complete, while all outcomes remain `Backlog` with `execution:on-hold` and still require explicit per-task owner authorization under `docs/workflow/product-workflow.md`. Existing `docs/PRD.md` and phase documentation are historical evidence, not automatically accepted requirements.

Spec Miner is installed project-locally from `Jeffallan/claude-skills`, selecting only `skills/spec-miner`, with its commit and hash pinned in `skills-lock.json`. It is restored by the existing frozen-lockfile setup step, without exposing project skills globally. Related skills mentioned by the vendor are not installed automatically. Its default `specs/*_reverse_spec.md` output and inferred requirements do not override approved project requirements or owner approval. Keep adaptations in project guidance, not downloaded skill files.

### Browser Compatibility

Design Studio was smoke-tested through the agent browser tool on this Linux desktop. Its installed source and compiled service have a local compatibility adjustment:

- Use `/usr/bin/google-chrome` on Linux instead of the macOS application path.
- Supply the current desktop's `:0` display and discover the GNOME Xwayland authority-file path when the host filters those environment variables. No authority-file contents are copied into the project.

These changes are outside the repository, under `~/.config/openchamber/extensions/design-studio/service/{browser.ts,main.js}`. A future extension update may replace them: review the diff, re-check Linux support, and smoke-test after updating. Other display numbers or desktop environments may need different configuration.

Design Studio 0.1.0 does not implement every browser action exposed by the host (for example, `browser.close`). Use its own Stop control to close its window.

Design Mode was not enabled during this setup; no project harness, new design preset, or replacement application was generated. Browser-provider use is separate from Design Mode activation.

#### Design Harness Compatibility Review

Static review of installed Design Studio 0.1.0 identified unresolved activation conflicts:

- `shared/harness-text.ts` declares every session a Design Studio session, with mandatory designer rules for every edit and reply. It assumes `DESIGN.md`/`tokens.css`, prescribes palette/typography choices, and references `browser.capture`/`browser.open`.
- `service/harness-plugin.ts` generates `.opencode/plugin/design-studio-harness.ts` with an unconditional project-wide context hook and verification reminders after edits. It is not scoped to a particular visual task. Generated files can be rewritten when a design session starts.
- No generated harness plugin was present in this checkout at review. This is a filesystem/source check, not a runtime test of Design Mode isolation or toggle-off cleanup.

Keep Design Mode off until explicitly authorized and these conflicts are resolved. Preserve existing PrimeVue themes, shared styles, `DESIGN.md`, `PRODUCT.md`, project rules, and required skills; do not create a replacement `tokens.css` system or apply new fonts/palettes merely to satisfy the harness. Note that `DESIGN.md` and `PRODUCT.md` are committed project-owned files documenting the existing PrimeVue 4 Aura / Operational Navy system (and Noir login exception) alongside `docs/workflow/vue-frontend.md`. If task isolation cannot be established, continue using the browser provider without installing the project-wide harness. Turning the toggle off is not evidence that a previously generated plugin has been removed or unloaded.

Use the actual exposed OpenChamber browser tool and supported provider actions for approved UI checks. Report the viewports and checks actually executed, provider findings versus manual observations, and unavailable checks. Do not broaden scope to fix unrelated findings or treat a gate score as acceptance. See `docs/workflow/product-workflow.md` for the shared harness boundary. No installed extension files were changed by this review; these are instruction-level safeguards, not a technical block on extension actions.

### Historical OpenCode Skill Bundles Notes

These machine-specific notes record the previous OpenCode setup. They are not steps for preparing a GPUI worktree. This machine's bundle definitions live in `~/.config/opencode/skill-bundles.json`. No global OpenCode permissions or downloaded skill files were changed, and no bundle defaults were applied.

The extension requires `~/.config/opencode/opencode.json`; it does not fall back to `opencode.jsonc`. On this machine the original schema-only, valid-JSON `opencode.jsonc` was backed up as `opencode.jsonc.backup-*` and renamed to `opencode.json` with the user's approval. Its contents were preserved and only one active global config file remains. On another device, inspect and back up the existing configuration before making this adjustment; do not create competing active config files.

Some project skills live under `.agents/skills/` and do not appear in the extension's default global discovery. The verified default scan on this machine currently discovers only the global `find-skills` skill. The project's other skills remain available to OpenCode; bundle membership alone does not install or expose a missing skill in this panel. Do not move or edit dependency-managed skills, or expose project-specific skills globally merely to make them visible; preserve `npm run ai:setup` and mandatory skill triggers.
