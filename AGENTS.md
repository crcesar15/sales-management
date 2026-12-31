# AGENTS.md

This is a sales management application. Read the [agent communication rules](docs/workflow/agent-communication.md) directly. In the [product workflow](docs/workflow/product-workflow.md), start with **Sources of Truth**, **Choosing a Workflow** and **Global Discovery and Implementation Gate**. Read each section up to the next heading, then load the subsections and layer rules that apply before each action. Always apply **Skill Selection** and **Context and tool budget**. If unsure which rules apply, read more before acting. Do not rely on automatic client loading or reload current instructions already in context.

## Stack

- Laravel 13 (kept Laravel 10 directory structure)
- Inertia.js v3 (Laravel and Vue adapters)
- Vue 3 + TypeScript
- PrimeVue 4
- Tailwind CSS 4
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

Use Organic Driven Development (ODD). For a small, clear, low-risk change, work directly from the issue or request after explicit owner authorization. For substantial or resumable work, use one `odd/tasks/<change>.md` for scope, acceptance checks, tasks and evidence. Keep approved behavior in `openspec/specs/` and previous plans in `openspec/changes/` as Markdown references; they are not an active workflow. Follow the authorization, repository verification and independent sensitive-change review rules in `docs/workflow/product-workflow.md`.

## Non-Negotiable Conventions

- Keep Laravel 10 structure: middleware in `app/Http/Middleware/`, kernel in `app/Http/Kernel.php`, providers in `app/Providers/`. Do not migrate to the Laravel 12 streamlined structure.
- Mark controller and service classes `final`.
- Use Form Request classes for all validation; never inline validation in controllers.
- Authorize via `PermissionsEnum` in controllers and form requests (Web controllers use `$this->authorize(...)`, API controllers use `$this->authorize(...->value, auth()->user())`).
- When adding or changing a permission, update both `docs/permissions.en.md` and `docs/permissions.es.md` in the same change. Keep permission identifiers, capabilities, and access boundaries equivalent across both versions.
- Put business logic in services, wrap critical operations in `DB::transaction()`.
- Use `casts()` method on models, not the `$casts` property.
- All models use the `LogsActivity` trait with standardized `getActivitylogOptions()`.
- Throw `InvalidArgumentException` for business rule violations (not custom exception classes).
- Vue forms use VeeValidate + Yup (`useForm` from `vee-validate`, `toTypedSchema` from `@vee-validate/yup`), not Inertia's `useForm` (Inertia `useForm` is only for delete/restore with empty body).
- PrimeVue components are imported directly from `primevue`.
- Use Ziggy's `route()` helper; never hardcode URLs.
- Prioritize Inertia for application pages, primary data, navigation, and mutations. Use client-side API calls only for focused interactions with a concrete performance benefit, such as on-demand product search. An existing API endpoint is not a reason to bypass Inertia.
- TypeScript types mirror API resources and use named exports.
- Read the applicable sections of `PRODUCT.md` and `DESIGN.md` before designing, implementing, reviewing, or verifying user-facing changes. Distinguish requirements, defaults, and contextual decisions. Preserve approved module behavior and report conflicts before changing it.
- Follow the canonical admin list blueprint in `docs/workflow/vue-frontend.md` and responsive presentation rules in `DESIGN.md`. Preserve server-driven Inertia pagination, accessible filters and search, visible authorized actions, and distinct result states.
- On dedicated form pages, put **Save** after the last section in the page flow (not in the header, not fixed), start with one column and use 8+4 only when the summary helps during the task and both columns fit, and show **Back** only when there is a return destination.
- Follow the Modal vs. Dedicated Pages rule: use a `Dialog` modal (`List/ItemEditor.vue` or `Components/`) only for simple, single-entity catalog/auxiliary CRUD (1–4 fields, no nested tables or multi-step lifecycle) or a focused contextual action within a detail workflow; use dedicated `Create/Index.vue`, `Edit/Index.vue`, and `Show/Index.vue` pages for multi-section forms, master-detail/line-item workflows, media uploads, stateful transitions, or rich inspection views.
- Keep resting `Card` surfaces flat (1px border, no resting shadow, never nest a `Card` inside another `Card`).
- Use semantic `surface-*` tokens paired with `.app-dark` (`dark:` variants). Zinc belongs in the shared theme, not in hardcoded `zinc-*`, `slate-*`, or `gray-*` utilities. Keep the Noir login preset independent.
- Follow **Progressive Module Standardization** in `docs/workflow/product-workflow.md`. Make applicable visual and structural standards explicit acceptance criteria for the authorized screens and backend layers only. Backend investigations and isolated fixes do not authorize a wider redesign.
- Run PHP lint after all PHP changes are complete. Use `composer lint` when it is safe for unrelated work; use non-fixing scoped checks and the documented baseline comparison for existing lint debt.
- Run ESLint and `npm run type-check` after frontend changes. Apply the existing-lint-debt rule in `docs/workflow/product-workflow.md` when repository-wide lint already fails.
- **Monetary precision**: Transport exact amounts as decimal strings. Use `BigDecimal` in Laravel and `decimal.js` in Vue for exact calculations, never `float`, `Number` or `parseFloat`. Storage scale does not determine business rounding rules.
- **Financial history**: Settings changes must not silently recalculate past transactions. Preserve the original rules needed for corrections. If evidence is missing, do not infer those rules from current settings.
- **Worktree cleanup**: Before removing a worktree and its branch, verify integration into the intended target and check untracked and ignored files for data worth keeping. Move active sessions to a valid working directory and verify they can continue before removing the old one.
- **Production Migration Safety**: Existing committed migrations are deployed in production and must **never** be modified or deleted. Always create a new forward-only incremental migration for schema changes and ensure compatibility with existing data; never run `migrate:fresh` or `db:wipe` on operational databases.

## Documentation

- Read `DESIGN.md` (Operational Navy palette, typography, flat elevation, component treatments, layout shells, do's and don'ts) and `PRODUCT.md` (personas, brand personality, anti-references, design principles, accessibility) as root UI/UX specifications.
- Read `docs/workflow/product-workflow.md` for the GitHub backlog, ODD, decision records, skill selection, progressive module standardization, automatic commit checkpoints, and existing-product discovery.
- At the end of an implementation, discovery, or review session, follow [Learning at Session Close](docs/workflow/product-workflow.md#learning-at-session-close). Propose edits to this file only for project-wide guidance or agent ownership, and apply them only with explicit owner approval.
- Read `docs/workflow/*.md` for the detailed, per-layer conventions:
  - `laravel-backend.md` — controllers, services, form requests, resources, models, migrations, factories, policies, enums
  - `vue-frontend.md` — page structure, Inertia props, forms, composables, PrimeVue, i18n, TypeScript, styling
  - `routes-and-api.md` — web/API route naming, API response format, Ziggy usage
  - `authorization.md` — `PermissionsEnum` format and enforcement at each layer
  - `testing.md` — Pest conventions, factory usage and known issues. Follow [Running Tests](docs/workflow/testing.md#running-tests) for Pest: default to `XDEBUG_MODE=off` except for coverage or debugging.
  - `commands.md` — build, dev, lint, artisan, and database commands

## Skills and subagents

Before work, apply the [skill activation matrix](docs/workflow/product-workflow.md#skill-selection). Read the applicable skills and state which you used and why; report unavailable ones. Pass the exact paths to delegated agents.

Downloaded skills are restored to `.agents/skills/` by `npm run ai:setup`; they are dependencies and must not be committed.

Follow the shared [delegation rules](docs/workflow/product-workflow.md#delegation-across-clients) in every client. Select roles by their task, file boundaries, permissions, and required independence; do not assume a client-specific profile is available.

## MCP

Choose tools by the question you need to answer. Follow [Context and tool budget](docs/workflow/product-workflow.md#context-and-tool-budget) for CodeGraph, Context7, privacy and verification.

Gentle Shell project MCP is configured in `.pi/mcp.json`. Laravel Boost exposes only `get-absolute-url` through Code Mode using in-memory SQLite; PrimeVue connects by default in Code Mode for on-demand component lookups. See [AI tooling setup](docs/ai-setup.md#gentle-shell-project-mcp).
