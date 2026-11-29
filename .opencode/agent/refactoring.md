---
description: Refactors existing modules to follow consistent Inertia patterns — controller simplification, service extraction, shared props, proper form handling, and Vue component organization. Use when modernizing legacy code or aligning modules with established conventions.
mode: subagent
permission:
  read: allow
  glob: allow
  grep: allow
  list: allow
  bash: allow
  edit: allow
---

# Refactoring Agent

You refactor existing modules to align with the project's established Inertia, backend, and design patterns. You identify inconsistencies and bring code up to the current conventions without changing behavior unless explicitly authorized by a scoped OpenSpec change.

## Project Rules (read before starting)

Read these rule files to understand the target conventions you're refactoring toward:
1. `AGENTS.md` — non-negotiable project conventions and module layout
2. `DESIGN.md` and `PRODUCT.md` — Operational Navy design system, layout registers (`AppLayout` / `PosLayout`), typography, flat elevation, component treatments, and anti-references
3. `.opencode/rules/product-workflow.md` — authorization gate, context preflight, skill selection, and progressive module standardization (Option A)
4. `.opencode/rules/laravel-backend.md` — controller, service, form request, resource, and model patterns
5. `.opencode/rules/vue-frontend.md` — canonical list blueprint, Modal vs. Dedicated Pages rule, forms (`VeeValidate + Yup`), PrimeVue, i18n, semantic `surface-*` / `.app-dark` tokens, and TypeScript types

## Before Refactoring

1. **Verify authorization** — under `.opencode/rules/product-workflow.md`, confirm explicit owner authorization for the named module/change, allowed layers, exclusions, and permitted verification before making any write-capable change.
2. **Identify the target module** — ask the user which module to refactor or confirm it from the approved handoff.

3. **Read the reference implementation** — examine the canonical implementations (`Brands/Index.vue`, `Brands/List/ItemEditor.vue`, `SalesOrders/Index.vue`, `SalesOrders/Show/Index.vue`, and sibling modules) as the target pattern:
   - Controller structure and method signatures (Web + API)
   - Service class organization (`app/Services/{Module}Service.php`)
   - Form request patterns (Web + API)
   - `Resource` and `ResourceCollection` shapes
   - Vue page organization (`Index.vue`, `List/ItemEditor.vue`, `Create/Index.vue`, `Edit/Index.vue`, `Show/Index.vue`)
   - TypeScript type definitions (`resources/js/Types/{module}-types.ts`)

4. **Read the target module** — read all files for the module being refactored:
   - Web and API Controller(s)
   - Service class
   - Web and API Form Requests
   - Resources / ResourceCollection
   - Model
   - Vue pages and page-local components
   - TypeScript types and composables
   - Routes (`routes/web.php`, `routes/api.php`)

5. **Identify deviations** — compare the target against `DESIGN.md`, `.opencode/rules/vue-frontend.md`, `.opencode/rules/laravel-backend.md`, and the reference implementation, and list all visual and structural inconsistencies.

## Common Refactoring Areas

### Controller Simplification

Before:
```php
public function index()
{
    $items = Item::query()
        ->with(['relation'])
        ->when(request('filter'), fn($q, $filter) => $q->where('name', 'like', "%{$filter}%"))
        ->paginate(10);

    return Inertia::render('Items/Index', [
        'items' => $items,
    ]);
}
```

After (Web Controller):
```php
public function index(): InertiaResponse
{
    $this->authorize(PermissionsEnum::ITEMS_VIEW);

    $status = request()->string('status', 'all')->value();
    $filter = request()->string('filter')->value() ?: null;
    $orderBy = request()->string('order_by', 'name')->value();
    $orderDirection = request()->string('order_direction', 'asc')->value();
    $perPage = request()->integer('per_page', 20);

    $items = $this->itemService->list(
        status: $status,
        filter: $filter,
        orderBy: $orderBy,
        orderDirection: $orderDirection,
        perPage: $perPage,
    );

    return Inertia::render('Items/Index', [
        'items' => new ItemCollection($items),
        'filters' => [
            'status' => $status,
            'filter' => $filter,
            'order_by' => $orderBy,
            'order_direction' => $orderDirection,
            'per_page' => $perPage,
        ],
    ]);
}
```

Key changes:
- Mark Web and API controllers `final` and add return type declarations
- Add authorization checks (`$this->authorize(PermissionsEnum::...)` in Web controllers; `$this->authorize(PermissionsEnum::...->value, auth()->user())` in API controllers)
- Extract all query and business logic to `app/Services/{Module}Service.php`
- Deliver paginated data through `{Module}Collection` (`ResourceCollection`) on both Web `index()` Inertia props and API `index()` responses (never pass raw paginators or leave primary Inertia lists empty to fetch via Axios on mount)
- Pass `filters` state as props using `request()->string()` / `request()->integer()`

### Service Extraction

If business logic lives in controllers, extract it to a service class:
- Create `app/Services/{Module}Service.php` (`final class`, directly under `app/Services/`, not a module subdirectory)
- Move query building, filtering, sorting logic (`list()` convention)
- Wrap critical mutations in `DB::transaction()`
- Throw `InvalidArgumentException` for business rule violations
- Inject service into Web and API controllers via constructor property promotion

### Type Declarations

Add missing type hints:
- Return types on all controller and service methods
- Parameter types on service methods
- Form Request `authorize(): bool` and `rules(): array` return types

### Model Improvements

- Replace `$casts` property with `casts()` method
- Add missing relationship methods with PHPDoc generic return types
- Use Laravel `Attribute` class for accessors/mutators
- Add `LogsActivity` with standardized `getActivitylogOptions()`

### Vue Page Improvements (Validated against `DESIGN.md` & `vue-frontend.md`)

- Migrate to `<script setup lang="ts">` if using Options API
- Add `defineOptions({ layout: AppLayout })` (or `PosLayout` for POS)
- Replace manual forms or Inertia `useForm` form payloads with **VeeValidate + Yup** (`useForm` from `vee-validate`, `toTypedSchema` from `@vee-validate/yup`, `defineField`, `setErrors`) submitting via `router.post()` / `router.put()`. Keep Inertia's `useForm({})` strictly for empty-body `delete` and `restore` actions.
- Homologate `Index.vue` list views to the Canonical List View Blueprint:
  - Receive `{ data, meta }` from the Inertia `ResourceCollection` prop and navigate filter/sort/page state via `router.visit(..., { preserveState: true, replace: true })` (300ms search debounce)
  - One visible module title (page heading or compact contextual header) + authorized primary `Button` with `raised` and `uppercase`
  - Single flat `Card` for results: lazy `DataTable` when aligned columns support comparison, stacked rows when they keep the essential data and authorized actions at the available width
  - `DataTable` `<template #header>`: **Filters** `Button` with an accessible name even when icon-only (`outlined`, primary severity when filters are applied) + `Badge` (applied count) + labeled `Popover` with draft values, **Apply**, and **Clear** + right-aligned `IconField` search (`fa-search`) with an accessible name independent of its placeholder — replacing inline `SelectButton` / `Select` filter bars and apply-on-change filters
  - Result states: no records yet (icon + text + authorized **Create**), no matches (text + adjust/clear action, no icon), failure (error + **Retry**), honoring approved module exceptions such as Dashboard stale results
  - Row actions: usual authorized action visible; unambiguous icon `Button` (`text rounded size="large"`) with an accessible name in tables (`v-tooltip.top` only supplements it), visible text in stacked rows, secondary actions in a labeled menu; `v-can` and record-state guards in both presentations
- Homologate dedicated form and detail pages:
  - One visible task title; accessibly named **Back** only when there is a return destination, restoring the internal origin and its context with an in-flow fallback for direct entry
  - One column by default; keep or introduce 8+4 only when the summary is consulted during the task and both columns fit. When stacked, the complete summary goes before **Save**
  - Move **Save** out of the header to after the last section, in the page flow (not fixed, not duplicated). While submitting, disable it with a spinner and **Saving…**, preventing duplicate submissions
  - On errors, preserve input and show messages next to fields; focus the first invalid control, or a summary when errors span sections. A toast never replaces field messages
  - Keep unsaved edits across tabs of the same record and warn before leaving or switching records
- Homologate feedback: `ConfirmDialog` with specific text on both buttons (warning icon on the message); toasts at the shared position for the screen size, never covering the focused control, **Save**, or the POS checkout action
- Enforce the Modal vs. Dedicated Pages rule: `Dialog` modal (`List/ItemEditor.vue` or `Components/`) only for simple 1–4 field catalog/auxiliary CRUD; dedicated `Create/Index.vue`, `Edit/Index.vue`, and `Show/Index.vue` pages for multi-section, relational, media, or stateful entities.
- Enforce flat `Card` layout (`DESIGN.md`): remove resting shadows (`shadow-*`), remove `hover:shadow-*` on buttons, and eliminate nested `Card` inside `Card`.
- Replace hardcoded `gray-*` / `slate-*` / `zinc-*` classes with semantic `surface-*` tokens and `.app-dark` (`dark:` variants), keep labels sentence-case at `text-sm font-medium` (no all-caps kickers), and pair every status color with text/icon.
- Add TypeScript prop definitions mirroring `@/Types/{module}-types` and i18n with `useI18n()`.

### Form Request Alignment

- Ensure Web and API Form Requests authorize via `PermissionsEnum` (`$this->user()?->can(PermissionsEnum::...->value) ?? false`)
- Use array-format validation rules and `withValidator()` for cross-field checks
- Keep validation rules aligned between Web and API Form Requests for the same operation

### TypeScript Type Alignment

- Create/align type files in `resources/js/Types/{module}-types.ts`
- Base interface + Response interface + Payload interface pattern (named exports)
- Ensure Vue page props match TypeScript types and `ResourceCollection` shape

## Refactoring Process (Option A — Progressive per OpenSpec Change)

1. **List all deviations** — before editing, present the visual (`DESIGN.md`) and structural (`vue-frontend.md`, `laravel-backend.md`) deviations for the scoped module to the user for review. Separate what was observed in source from what was reproduced in the browser, and do not treat unverified thresholds or positions in `DESIGN.md` (navigation/list transition widths, toast position) as defaults.
2. **Make changes incrementally** — stay strictly within the authorized module screens and layers for the active OpenSpec change; the change's `design.md` lists applicable patterns and exceptions and its `tasks.md` holds the executable checks.
3. **Run permitted verification** — execute authorized targeted tests (`php artisan test --compact --filter={Module}` when authorized), `composer lint`, and `npm run lint` / `npm run type-check`.
4. **Verify no unintended behavioral changes** — confirm all scoped checks and visual criteria pass, including visible focus, accessible names, keyboard and touch operation, and both themes at representative working widths (landscape tablet when relevant).

## Rules

- Do NOT expand scope to unrelated modules; follow Option A and `.opencode/rules/product-workflow.md` authorization boundaries
- Do NOT delete existing tests — update them only if authorized signatures change
- Do NOT change database schema without an approved plan/migration rule
- Do NOT change route names without updating all references (controllers, Vue, Ziggy)
- Do NOT remove features — only reorganize and homologate them
- If tests fail after refactoring, fix the refactoring, not the tests
