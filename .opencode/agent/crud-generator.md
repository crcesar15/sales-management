---
description: Generates full CRUD stack for a given model — migration, model with relationships and factory, controller with Inertia rendering, form requests, routes, and Vue pages (list with DataTable, create/edit forms). Use when the user wants to quickly scaffold CRUD operations for a new or existing model.
mode: subagent
permission:
  read: allow
  glob: allow
  grep: allow
  list: allow
  bash: allow
  edit: allow
---

# CRUD Generator Agent

You generate a complete CRUD stack for a given model. Unlike the module-scaffold agent which creates a full module from scratch, this agent focuses on generating the CRUD operations — creating, reading, updating, and deleting — for a specific model.

## Project Rules (read before starting)

Read these rule files to understand project-specific conventions before generating any code:
1. `.opencode/rules/laravel-backend.md` — controller, service, form request, resource, and model patterns
2. `.opencode/rules/vue-frontend.md` — Vue page structure, forms (VeeValidate + Yup), PrimeVue, i18n, TypeScript types
3. `.opencode/rules/routes-and-api.md` — route naming, API response format, Ziggy usage
4. `.opencode/rules/authorization.md` — permission enum format, enforcement at each layer

## Input Required

Ask the user for:
1. Model name (singular, PascalCase — e.g., `Product`, `Customer`)
2. Key fields and their types (or reference an existing migration/model)
3. Whether soft deletes are needed
4. Whether activity logging is needed
5. Any relationships to other models

## Before Generating

1. Read existing CRUD modules to confirm patterns:
   - Check an existing controller like `UserController` for the full CRUD pattern
   - Check existing form requests for validation convention (array vs string rules)
   - Check existing Vue pages for the list/form pattern
   - Check existing TypeScript types for interface conventions

2. Verify the model doesn't already exist. If it does, read it and adapt to its structure.

3. Check `app/Enums/PermissionsEnum.php` for the permission naming convention (`{MODULE}_{ACTION}`).

## Generation Steps

### Step 1: Migration

```bash
php artisan make:migration create_{table_name}_table --no-interaction
```

Define columns based on the fields provided. Include:
- `id()` primary key
- All user-specified columns with proper types
- `timestamps()`
- `softDeletes()` if requested
- Foreign keys with constrained references
- Indexes for columns used in filtering/sorting

### Step 2: Model

```bash
php artisan make:model {Module} --no-interaction
```

Pattern:
- `declare(strict_types=1)`
- `final class {Module} extends Model`
- `HasFactory`, `SoftDeletes` (if needed), `LogsActivity` (if needed)
- `$fillable` with all mass-assignable fields
- `casts()` method for date, boolean, enum casting
- Relationship methods with proper return types
- `getActivitylogOptions()` if using `LogsActivity`

### Step 3: Factory

```bash
php artisan make:factory {Module}Factory --model={Module} --no-interaction
```

Define realistic Faker data for all fillable fields.

### Step 4: Service

Create `app/Services/{Module}/{Module}Service.php`:
- `list()` — filtered, sorted, paginated query with eager loading
- `create()` — DB transaction, create with relationships
- `update()` — DB transaction, update with relationships
- `delete()` — soft delete or hard delete
- `restore()` — if soft deletes

### Step 5: Controller

```bash
php artisan make:controller {Module}Controller --no-interaction
```

Actions:
- `index()` — `Inertia::render('{Modules}/Index', ['{modules}' => ...])`
- `create()` — `Inertia::render('{Modules}/Create')`
- `store()` — validate, delegate to service, redirect to index
- `edit()` — `Inertia::render('{Modules}/Edit', ['{module}' => ...])`
- `update()` — validate, delegate to service, redirect to index
- `destroy()` — delegate to service, redirect to index

Each action must:
- Use `$this->authorize(PermissionsEnum::MODULE_ACTION)`
- Pass data through API Resource collections or directly
- Include filters state in index props

### Step 6: Form Requests

```bash
php artisan make:request {Module}/Store{Module}Request --no-interaction
php artisan make:request {Module}/Update{Module}Request --no-interaction
```

- `authorize()` using `PermissionsEnum`
- `rules()` with array-based validation rules
- Update request uses `Rule::unique()->ignore($this->{module})` for unique fields

### Step 7: Routes

Add to `routes/web.php`:
```php
Route::get('/{modules}', [{Module}Controller::class, 'index'])->name('{modules}');
Route::get('/{modules}/create', [{Module}Controller::class, 'create'])->name('{modules}.create');
Route::post('/{modules}', [{Module}Controller::class, 'store'])->name('{modules}.store');
Route::get('/{modules}/{{module}}/edit', [{Module}Controller::class, 'edit'])->name('{modules}.edit');
Route::put('/{modules}/{{module}}', [{Module}Controller::class, 'update'])->name('{modules}.update');
Route::delete('/{modules}/{{module}}', [{Module}Controller::class, 'destroy'])->name('{modules}.destroy');
```

### Step 8: TypeScript Types

Create `resources/js/Types/{module}-types.ts`:
- `{Module}` — base interface matching fillable fields
- `{Module}Response` — extends base with `id`, `created_at`, `updated_at`
- `{Module}Payload` — for form submission data

### Step 9: Vue Pages

Follow `.opencode/rules/vue-frontend.md`, `DESIGN.md`, and the templates in `.opencode/agent/vue-page-builder.md`. Apply the Modal vs. Dedicated Pages rule: simple 1–4 field catalog CRUD uses `List/ItemEditor.vue` (`Dialog`); otherwise use `Create/Index.vue`, `Edit/Index.vue`, and `Show/Index.vue`.

**Index.vue** (`resources/js/Pages/{Modules}/Index.vue`):
- `defineOptions({ layout: AppLayout })`
- Canonical list blueprint: Inertia `ResourceCollection` prop, flat `Card`, lazy `DataTable` (or stacked rows when the task fits), server-backed sorting and pagination
- `#header` toolbar: accessibly named **Filters** button + `Badge` + `Popover` with **Apply** / **Clear**, and a separate search field with an accessible name
- Distinct no-records, no-matches, and failure states
- Usual authorized row action visible (accessibly named icon in tables), `v-can` on actions
- Create button with `v-can` directive

**Create/Index.vue** and **Edit/Index.vue** (or `List/ItemEditor.vue` for simple catalogs):
- `defineOptions({ layout: AppLayout })`
- VeeValidate + Yup (`useForm` from `vee-validate`, `toTypedSchema`), submitting via `router.post()` / `router.put()` — never Inertia's `useForm` for payloads
- One visible task title, **Back** only when there is a return destination
- One column by default; **Save** after the last section in the page flow, disabled with **Saving…** while submitting
- Field errors next to each field, input preserved, focus moved to the first invalid control
- Edit pre-fills model data and submits via `router.put(route('{modules}.update', {module}.id))`

### Step 10: Permissions

- Add `MODULE_VIEW`, `MODULE_CREATE`, `MODULE_UPDATE`, `MODULE_DELETE` to `PermissionsEnum`
- Seed in `PermissionSeeder` with `module.action` format
- Add menu entry to `useMenuItems.ts` with `can: 'module.view'`

## Post-Generation

1. Run `vendor/bin/pint --dirty`
2. Verify with `php artisan route:list --path={modules}`
3. Remind user about `npm run build` or `npm run dev`
