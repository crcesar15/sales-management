# AGENTS.md

This is a sales management application. OpenCode loads this file and the shared product workflow and communication rules automatically. Before making changes, read the rules for the layers and actions in scope; do not reload shared instructions already in context.

## Stack

- Laravel 13 (kept Laravel 10 directory structure)
- Inertia.js v3 (Laravel and Vue adapters)
- Vue 3 + TypeScript
- PrimeVue 4
- Tailwind CSS 3
- Pest 4
- spatie/laravel-permission + spatie/laravel-activitylog + spatie/laravel-medialibrary

## Module Pattern

Every module follows the same full-stack pattern. When working on a feature, check sibling files and mirror this structure:

| Layer | Location |
|-------|----------|
| Web Controller | `app/Http/Controllers/{Module}/` |
| API Controller | `app/Http/Controllers/Api/{Module}/` |
| Service | `app/Services/{Module}Service.php` |
| Web Form Request | `app/Http/Requests/{Module}/` |
| API Form Request | `app/Http/Requests/Api/{Module}/` |
| Resource | `app/Http/Resources/{Module}/` |
| Vue Pages | `resources/js/Pages/{Module}/` |
| Composable | `resources/js/Composables/use{Module}Client.ts` |
| TypeScript Types | `resources/js/Types/{module}-types.ts` |

## Development Workflow

Use Organic Driven Development (ODD). For a small, clear, low-risk change, work directly from the issue or request after explicit owner authorization. For substantial or resumable work, use one `odd/tasks/<change>.md` for scope, acceptance checks, tasks and evidence. Keep approved behavior in `openspec/specs/` and previous plans in `openspec/changes/` as Markdown references; they are not an active workflow. Follow the authorization, repository verification and independent sensitive-change review rules in `.opencode/rules/product-workflow.md`.

## Non-Negotiable Conventions

- Keep Laravel 10 structure: middleware in `app/Http/Middleware/`, kernel in `app/Http/Kernel.php`, providers in `app/Providers/`. Do not migrate to the Laravel 12 streamlined structure.
- Mark controller and service classes `final`.
- Use Form Request classes for all validation; never inline validation in controllers.
- Authorize via `PermissionsEnum` in controllers and form requests (Web controllers use `$this->authorize(...)`, API controllers use `$this->authorize(...->value, auth()->user())`).
- Put business logic in services, wrap critical operations in `DB::transaction()`.
- Use `casts()` method on models, not the `$casts` property.
- All models use the `LogsActivity` trait with standardized `getActivitylogOptions()`.
- Throw `InvalidArgumentException` for business rule violations (not custom exception classes).
- Vue forms use VeeValidate + Yup (`useForm` from `vee-validate`, `toTypedSchema` from `@vee-validate/yup`), not Inertia's `useForm` (Inertia `useForm` is only for delete/restore with empty body).
- PrimeVue components are imported directly from `primevue`.
- Use Ziggy's `route()` helper; never hardcode URLs.
- Prioritize Inertia for application pages, primary data, navigation, and mutations. Use client-side API calls only for focused interactions with a concrete performance benefit, such as on-demand product search. An existing API endpoint is not a reason to bypass Inertia.
- TypeScript types mirror API resources and use named exports.
- Follow `DESIGN.md` ("The Shop Floor Instrument") and `PRODUCT.md` (two layout registers: `AppLayout` for admin density and `PosLayout` for POS speed, large hit targets, and reduced motion).
- Enforce the canonical admin list blueprint (`Index.vue`): paginated data delivered via Inertia `ResourceCollection` prop (not client-side Axios on mount), one visible module title + primary `Button` (`uppercase raised`), flat `Card` holding the results — a `lazy` `DataTable` (`paginator`, `resizable-columns`) when aligned columns support comparison, or stacked rows when they keep the essential data and authorized actions at the available width — a `DataTable` `#header` toolbar with an accessibly named `Filters` `Button` (`outlined`, primary when filters are applied) + `Badge` + labeled `Popover` (draft values, **Apply**, **Clear**) + right-aligned `IconField` search (`fa-search`, accessible name, 300ms debounce via `router.visit`), distinct no-records / no-matches / failure states, and the usual authorized row action visible (accessibly named icon `Button` `text rounded size="large"` in tables, visible text in stacked rows) with `v-can`. Details in `.opencode/rules/vue-frontend.md`.
- On dedicated form pages, put **Save** after the last section in the page flow (not in the header, not fixed), start with one column and use 8+4 only when the summary helps during the task and both columns fit, and show **Back** only when there is a return destination.
- Follow the Modal vs. Dedicated Pages rule: use a `Dialog` modal (`List/ItemEditor.vue` or `Components/`) only for simple, single-entity catalog/auxiliary CRUD (1–4 fields, no nested tables or multi-step lifecycle); use dedicated `Create/Index.vue`, `Edit/Index.vue`, and `Show/Index.vue` pages for multi-section forms, master-detail/line-item workflows, media uploads, stateful transitions, or rich inspection views.
- Keep resting `Card` surfaces flat (1px border, no resting shadow, never nest a `Card` inside another `Card`).
- Use semantic `surface-*` tokens paired with `.app-dark` (`dark:` variants); never use `gray-*` utilities on the app surface (Noir/zinc is isolated to `resources/js/login/`).
- Follow **Progressive Module Standardization**: every scoped change must include as an acceptance requirement the visual (`DESIGN.md`, `PRODUCT.md`) and structural (`.opencode/rules/vue-frontend.md`, `.opencode/rules/laravel-backend.md`) homologation of the screens and backend layers of the module it touches.
- Run PHP lint after all PHP changes are complete. Use `composer lint` when it is safe for unrelated work; use non-fixing scoped checks and the documented baseline comparison for existing lint debt.
- Run ESLint and `npm run type-check` after frontend changes. Apply the existing-lint-debt rule in `.opencode/rules/product-workflow.md` when repository-wide lint already fails.
- **Production Migration Safety**: Existing committed migrations are deployed in production and must **never** be modified or deleted. Always create a new forward-only incremental migration for schema changes and ensure compatibility with existing data; never run `migrate:fresh` or `db:wipe` on operational databases.

## Documentation

- Read `DESIGN.md` (Operational Navy palette, typography, flat elevation, component treatments, layout shells, do's and don'ts) and `PRODUCT.md` (personas, brand personality, anti-references, design principles, accessibility) as root UI/UX specifications.
- Read `.opencode/rules/product-workflow.md` for the GitHub backlog, ODD, decision records, skill selection, progressive module standardization, automatic commit checkpoints, and existing-product discovery.
- At the end of an implementation, discovery, or review session, follow [Learning at Session Close](.opencode/rules/product-workflow.md#learning-at-session-close). Propose edits to this file only for project-wide guidance or agent ownership, and apply them only with explicit owner approval.
- Read `.opencode/rules/*.md` for the detailed, per-layer conventions:
  - `laravel-backend.md` — controllers, services, form requests, resources, models, migrations, factories, policies, enums
  - `vue-frontend.md` — page structure, Inertia props, forms, composables, PrimeVue, i18n, TypeScript, styling
  - `routes-and-api.md` — web/API route naming, API response format, Ziggy usage
  - `authorization.md` — `PermissionsEnum` format and enforcement at each layer
  - `testing.md` — Pest conventions, running tests, factory usage, known issues
  - `commands.md` — build, dev, lint, artisan, and database commands

## Skills and subagents

Downloaded skills are restored to `.agents/skills/` by `npm run ai:setup`; they are dependencies and must not be committed.

Follow the shared [delegation rules](.opencode/rules/product-workflow.md#delegation-across-clients) in every client. The profiles below are specific to OpenCode, which discovers them from `.opencode/agent/`. When delegating in OpenCode, use the matching profile:

- `the-boss` (`mode: primary`) — Chief of Staff orchestrator, authorization gatekeeper, bounded-handoff builder, and automatic feature-branch commit checkpointer
- `sherlock-researcher` — read-only Spec Miner archaeologist and evidence collector (`edit: deny`)
- `napoleon-planner` — ODD planner (`odd/tasks/<change>.md` only; embeds Progressive Module Standardization)
- `jarvis-backlog` — authorized issue and Project 1 milestone updates, with exact readback
- `edgar-codd-db` — exclusive writer under `database/`, including forward-only migrations, factories and seeders; models and enums are read-only references
- `alan-turing-backend` — application backend including models, enums, services, authorized web/API channels and routes; reads but never writes `database/`
- `picasso-frontend` — Inertia Vue 3 pages, PrimeVue 4, Tailwind CSS 3, `VeeValidate + Yup`, `surface-*` tokens, i18n, and TypeScript types under `DESIGN.md` and `PRODUCT.md`
- `murphy-tester` — Pest 4 scenario and edge-case QA engineer (`tests/` directory only; protected by the test contract seal)
- `anton-ego-critic` — read-only Design System (`DESIGN.md`, `PRODUCT.md`), UX, and WCAG accessibility critic
- `dr-house-verifier` — read-only independent change verifier, git/test-tampering inspector, and empirical execution gatekeeper

## MCP

The `laravel-boost` MCP server (database schema, query, docs search, logs) is configured in `opencode.json` and runs via `php artisan boost:mcp`.
