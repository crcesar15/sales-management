# Vue Frontend Rules

## Design System & Product Alignment

Follow `PRODUCT.md` and `DESIGN.md` for the target experience. Use `DESIGN.md` for presentation on every screen; module specifications govern behavior. Existing pages illustrate implementation, not necessarily the target styling.

| Layer | Responsibility |
| --- | --- |
| PrimeVue Aura and semantic tokens | Component appearance, surfaces, focus, and interaction states in both themes |
| Tailwind CSS | Composition, spacing, and responsive layout |
| Shared CSS | Typography, density, and cross-component treatments |
| Vue and layouts | Component behavior, navigation, and workspace structure |
| Inertia | Page data, navigation, and mutations |

Prefer installed component APIs and native tokens. Use Pass Through where the component contract supports it. Never patch a local issue with a global override.

Use Operational Navy sparingly (roughly 10% is a guide, not a quota). Follow the theme-specific solid button states in `DESIGN.md`; do not reuse light-theme colors indiscriminately. Avoid decorative washes and gradients. Show business status in visible words, not just icons or color.

## Page Structure

- Every page uses `<script setup lang="ts">` with Composition API
- Set layout via `defineOptions({ layout: AppLayout })` (or `PosLayout`)
- Module pages follow this directory structure:
  ```text
  resources/js/Pages/{Module}/
  ├── Index.vue               # Canonical list view (flat Card; DataTable or stacked rows by task)
  ├── List/
  │   └── ItemEditor.vue      # Dialog modal for simple 1–4 field catalog/auxiliary CRUD
  ├── Create/
  │   └── Index.vue           # Dedicated create form (multi-section/complex entities)
  ├── Edit/
  │   └── Index.vue           # Dedicated edit form (multi-section/complex entities)
  ├── Show/
  │   └── Index.vue           # Detail/show view
  └── Components/
      └── ModuleComponent.vue # Page-local components
  ```
- Page-local components live alongside their pages under `Pages/{Module}/Components/` (or `Pages/{Module}/List/`) — there is no shared `Components/` directory.

### Modal (`Dialog`) vs. Dedicated Pages Rule

- **Use a `Dialog` modal** (`Pages/{Module}/List/ItemEditor.vue` or `Pages/{Module}/Components/*Dialog.vue`) **only** for:
  - Simple single-entity catalog/auxiliary CRUD with 1–4 inputs, no nested line-item tables, no multi-card layout, and no multi-step workflow (e.g., `Brands`, `Categories`, `MeasurementUnits`), OR
  - Focused contextual action dialogs inside a detail workflow (e.g., recording a payment or stock adjustment).
  - Modals must still use `VeeValidate + Yup` (`useForm` from `vee-validate` + `toTypedSchema`), reset state on open/hide, focus the primary field on open, and submit via `router.post()` / `router.put()`.
  - In the one-field Brands editor, explicit **Cancel** discards the change without a second confirmation. This does not define Escape or cancellation in longer forms.
- **Use dedicated pages** (`Create/Index.vue`, `Edit/Index.vue`, `Show/Index.vue`) whenever creating, editing, or inspecting an entity involves:
  - Multiple logical sections (`Card` blocks arranged in a `grid grid-cols-12 gap-4` layout),
  - Master-detail / child line-item tables,
  - Two-phase media uploads, complex cross-field validation, or stateful workflow transitions (e.g., `Products`, `PurchaseOrders`, `PurchaseReceptions`, `SalesOrders`, `Stores`, `Users`, `Roles`, `Suppliers`, `Transfers`).
- **Dedicated Form & Detail Header Pattern**:
  - Use a single visible task title. Put a flat, accessibly named **Back** button beside it when there is a return destination. On compact admin screens, the contextual header takes the place of the page heading; preserve heading semantics. For new or updated dedicated pages, pass a localized `compact-title` to `AdminPageHeader` alongside the full `title` (e.g. “Editar recepción #3”). Follow the compact dedicated page rule in `DESIGN.md`: below 768 px the single sticky `h1` uses 20 px text, with a 44 × 44 px Back arrow on the left and a separate, accessibly named list icon on the right when available. Preserve `useAdminReturn` and draft protection; do not infer Back from browser history.
  - Arrange sections as flat sibling `<Card>` blocks. Start with one column; use 8+4 only when the summary helps during the task and both columns fit. On long forms, put **Save** after the last section, including any stacked summary. Do not fix it to the viewport or duplicate it in the header.
  - For dedicated create/edit pages, follow the [Save action sizing in DESIGN.md](../../DESIGN.md#9-forms-and-validation). Place a full-width `<hr>` with `my-4` and a 1 px semantic border above the `@container` action row. Align the primary `fa-save` button with `flex justify-end`; use `[--admin-control-min:3rem] w-full @xl:w-1/2 @4xl:w-1/3` on the button. The admin theme sets `min-block-size` from this variable. These are container variants, not viewport variants. Check all three widths with the sidebar open and closed where available. Do not apply this layout to dialogs, filters or confirmations.

## Canonical List View Blueprint (`Index.vue`)

Admin list pages (`Index.vue`) follow this blueprint. For comparable administrative CRUD modules, use the Measurement Units [list](../../resources/js/Pages/MeasurementUnits/Index.vue) and [editor](../../resources/js/Pages/MeasurementUnits/List/ItemEditor.vue) as implementation examples, not visual authority. Follow the [shared layout defaults](../../DESIGN.md#10-data-presentation) while preserving approved module requirements, permissions and business behavior. Use the editor example only when a dialog fits the task.

1. **Data Delivery via Inertia `ResourceCollection`**:
   - Web controllers deliver `{ data: T[], meta: { current_page, last_page, per_page, total } }` plus `filters`.
   - Search, applied filters, sorting, and pagination use `router.visit(route("..."), { data: { ... }, preserveState: true, replace: true })` with a 300ms debounce on text search. The URL and controls reflect the applied query; verify that the server uses the indicated sort.
   - Do not load primary list table rows via client-side Axios on mount on an Inertia page.
2. **Page Header**:
   - Show one visible module title in the page or compact header. Keep the authorized create action on the page. Follow [the creation label rule](../../DESIGN.md#8-actions-and-controls): **+ Agregar** for a single clear context, with a complete accessible name.
3. **Flat `Card` + Responsive Results**:
   - Include `<ConfirmDialog />` for row delete/restore confirmations. Follow the [confirmation wording and severity rules](../../DESIGN.md#12-dialogs-and-overlays).
   - Use a flat `<Card>` for the results. Use a lazy `DataTable` with `paginator` and `resizable-columns` when aligned columns support comparison; default to stacked rows when columns cannot keep essential data and actions available without horizontal scrolling. Align numbers right and use horizontal separators rather than default grids or stripes. Keep the shared 1 px table perimeter. Check the top and final row in both themes; do not enable `showGridlines` just to close an edge. Apply the same perimeter to editable tables.
   - For `DataTable`, keep server-backed sorting and pagination wired to the controls. Both presentations consume the same results and keep essential data, query controls, pagination, and permission checks consistent.
4. **Toolbar and pagination**:
   - Follow the [wide and compact layouts](../../DESIGN.md#10-data-presentation) for both table and stacked results. Use `IconField` with a leading `fa-search` icon and give `InputText` an accessible name independent of its placeholder.
   - Group the filter toggle and its badge. Keep an accessible **Filters** name even if only the icon is visible. For a combined settings sheet, name both functions (e.g. **Filtrar y ordenar**). Use outlined styling and primary severity when filters are applied.
   - Active count badge: `<Badge v-if="activeFilterCount > 0" :value="activeFilterCount" severity="primary" />`
   - Use a labeled `Popover` with **Apply** and **Clear** on wider workspaces. In compact layouts, use a labeled bottom sheet for filters, sorting, direction and page size with **Apply** and **Reset**. Keep draft filter values separate from the applied query; only **Apply** submits edits as a group. The active count describes applied filters. Keep text search separate. **Clear** and **Reset** update the draft without closing the controls. Dismissing the overlay closes it without applying the draft.
   - Do not place inline `SelectButton` or `Select` filter grids directly in `<template #header>`.
5. **Result States**:
   - Use static skeletons and a message for initial loading. Keep layout stable with discreet progress during updates. Use icon and text for initial empty, with **Create** only if appropriate and authorized. Use text and a query adjustment action for no matches. Follow `DESIGN.md` for failed requests, stale data and **Retry**.
6. **Row Actions**:
   - Count only actions allowed by permissions and record state. Enforce both with `v-can` and record-state guards in either layout. Follow the [desktop action limit, Delete states and mobile action sheet rules](../../DESIGN.md#8-actions-and-controls). Do not apply the desktop limit to stacked rows.
   - For recognizable icons, use `text`, `rounded`, `size="large"`, an accessible name and a tooltip. Keep text when the icon alone is unclear. For direct desktop Delete, keep `severity="danger"` and scope the neutral color to the resting state rather than changing the global theme.
   - In stacked rows, verify that the primary action and authorized **⋯** are together at the top right beside the identity, not below the facts. Check the action sheet and focus return.

## Layouts

- Use `AppLayout` from `resources/js/Layouts/admin.vue` for administration and `PosLayout` from `resources/js/Layouts/pos.vue` for streamlined sales orders. Preserve the POS shift context, generous targets, and instant or crossfade transitions. Respect `prefers-reduced-motion` throughout.
- Set layout via `defineOptions({ layout: AppLayout })` or `defineOptions({ layout: PosLayout })`
- Follow the three admin navigation modes in `DESIGN.md`. Expanding the intermediate sidebar must not resize or reset the task underneath. In compact mode, the same contextual header serves lists, forms, and details; show **Back** only when there is a return destination.
- Use the adaptive admin sidebar on wide and intermediate workspaces. Compact navigation uses authorized bottom destinations and **Más**, separate from form actions. In compact POS, keep the current order through search, with scrollable lines, a fixed total and available action, and dedicated bottom navigation. Allow for safe areas and the virtual keyboard.
- **Back** returns to a relevant internal origin with its context. Restore the authorized origin and its applied query, including search, filters, sort, page size and a still-valid page. Use an explicit in-flow fallback for direct or external entry rather than relying only on browser history. A named flow action such as **Back to sale** keeps its own destination. Within the same record, keep unsaved edits across tabs and indicate where they are pending. Warn before leaving or switching records if edits would be lost.
- Use the operational form-field focus ring without an offset. Do not add a second outline to inputs inside tables. For a DatePicker with an attached trigger, keep one continuous outer ring and a distinct keyboard cue on the trigger.
- **Escape** closes overlays subject to the task's protection for unsaved work. Outside clicks close only non-modal overlays. On close, restore focus to the opener when it still exists. If an overlay’s opener disappeared, focus the equivalent control for the same record or the relevant region. Never move focus behind an active dialog.
- Login pages use a **separate Vue app** (`resources/js/login/index.js`) with Noir (zinc-based) theme, Options API, no i18n/Inertia/Pinia
- `HandleInertiaRequests` middleware shares `auth.user` (with roles, permissions), `auth.settings` (grouped by category), and `alertsSummary` (stock alert counts)

## Imports

- Use path aliases for all imports:
  - `@/` → `resources/js/`
  - `@components/` → `resources/js/Components/`
  - `@composables/` → `resources/js/Composables/`
  - `@app-types/` → `resources/js/Types/`
- Use `type` keyword for type-only imports:
  ```typescript
  import { type UserResponse } from "@/Types/user-types";
  ```

## Inertia Props

- Strongly type all props with TypeScript interfaces
- Include pagination meta shape:

```typescript
const props = defineProps<{
  users: {
    data: UserResponse[];
    meta: {
      current_page: number;
      last_page: number;
      per_page: number;
      total: number;
    };
  };
  filters: Record<string, any>;
}>();
```

- `global.d.ts` augments Inertia's `PageProps` with `auth`, `settings`, and `appConfig`

## Form Handling

- Use VeeValidate + Yup for create/edit forms (NOT Inertia's `useForm`)
- Define schema with `toTypedSchema()`:

```typescript
import { useForm } from "vee-validate";
import { toTypedSchema } from "@vee-validate/yup";
import { object, string } from "yup";

const schema = toTypedSchema(
  object({
    first_name: string().required().max(50),
    email: string().required().email(),
  })
);

const { handleSubmit, errors, defineField, setErrors } = useForm({
  validationSchema: schema,
  initialValues: { first_name: "" },
});

const [firstName, firstNameAttrs] = defineField("first_name");
```

- Submit via Inertia `router.post()` or `router.put()` with `onSuccess`/`onError` callbacks
- During submission, disable **Save**, show a spinner beside **Saving…**, and prevent duplicate submissions. Pause only actions that interfere with the request; keep reading and scrolling available.
- Associate visible labels, help, and errors with their controls. Explain the required asterisk and expose required and invalid states programmatically. Keep read-only values legible and copyable with a lock indicator; disable only unavailable interactions.
- Preserve input and use `setErrors()` for server field errors. Apply [DESIGN.md §9](../../DESIGN.md#9-forms-and-validation) to client and server failures alike: when fields are invalid, show one localized count toast, not a list of links. For a form-level failure alone, explain the error without a count or a focus jump. Associate persistent errors with their controls. Count each invalid control once, including indexed errors mapped to a single selector. Open the relevant tab or accordion before focusing the first invalid control in form order. Do not move focus or issue toasts on each keystroke.
- Select the full quantity on initial focus. Allow typed or pasted dates and calendar selection; do not open the calendar on Tab alone. Preserve invalid input rather than silently converting it to a different valid value. Use associated labels and show the expected format. Explain invalid ranges without clearing the input. Allow direct input of quantities and amounts; add increment/decrement controls for frequent adjustments. Show units and applicable precision and limits.
- Prefer reversible removal of draft lines. If data cannot be restored, confirm before discarding it.
- Keep one draft across layouts. Closing a continuous editor retains edits; advancing validates the item. Only Save submits the form. Preserve validation state across reflow.
- A normal product search requires explicit selection. Only an explicitly enabled scan mode may add an exact match automatically when the product and unit are unambiguous; otherwise prompt for selection. Announce or show what was added.
- Inertia `useForm` is ONLY used for delete/restore operations with an empty body:
  ```typescript
  const form = useForm({});
  form.delete(route("brands.destroy", brand.id));
  ```

## Inertia-First Data Delivery

- **Default to Inertia**: deliver primary list, detail, and form data as page props. Use the Inertia `router` for normal navigation and mutations, and `router.visit()` with `preserveState` and `replace` for list pagination, sorting, search, and filters. Do not replace primary props with an API fetch on mount.
- **Performance exception**: use an Axios-based `useXxxClient` wrapping `useApi()` only for a focused interaction with a concrete performance benefit over an Inertia request, such as on-demand product lookup or autocomplete in a sales form. Document the benefit in the scoped design. This exception does not move the surrounding page's primary data to the API.

```typescript
// Focused lookup exception: fetch product suggestions on demand
const { loading, fetchProductsApi } = useProductClient();

// Inertia router (for form submissions and navigation)
router.visit(route("users"), {
  data: { filter: val, status: status.value },
  preserveState: true,
  replace: true,
});
```

## Composables

### `useAuth()`
- `can(permission)`, `canAny(permissions[])`, `canAll(permissions[])` — permission checks
- `getSetting(group, key, defaultValue?)` — read cached application settings
- `userFullName` — computed full name from first_name + last_name
- `isAuthenticated`, `isGuest` — auth state

### `useCurrencyFormatter()`
- `formatCurrency(value)` — formats with currency code (e.g., "BOB 100.00")
- `formatCurrencySymbol(value)` — formats with currency symbol
- Reads settings via `useAuth().getSetting()` for currency/precision

### `useDatetimeFormatter()`
- Date/time formatting driven by application settings (timezone, format)

### Module-level Refs
- `useLayout()` and `usePosLayout()` use module-level refs (variables defined outside the composable function body) for shared state across component instances
- This pattern is used instead of Pinia for admin pages

## State Management

- **Pinia** is only used for the POS module (`usePosStore` with Composition API style)
- Admin pages rely on Inertia props and composables for state
- Module-level shared state uses module-level refs (not Pinia stores)

## PrimeVue Components

- Import components directly from `primevue`:
  ```typescript
  import { DataTable, Column, Button, InputText } from "primevue";
  ```
- Use `lazy` mode on DataTable for server-side pagination
- Handle page/sort events with `@page` and `@sort` handlers
- PrimeVue Aura theme with custom blue primary palette (`#00539b`), dark mode via `["class", ".app-dark"]` dual trigger
- `ToastService` and `ConfirmationService` registered globally in `app.ts`

## Notifications

### Toast

```typescript
const toast = useToast();
toast.add({ severity: "success", summary: t("Success"), detail: t("Brand deleted successfully"), life: 3000 });
```

Severity values: `"success"`, `"error"`, `"warn"`, `"info"`. Life defaults to 3000ms.

Place shared toasts at the top center of the viewport, never per form. Retain the existing service and POS group. Clear the shift bar and safe area. Verify that the toast and any fixed bar leave the focused control and primary actions unobstructed, including with an on-screen keyboard.

### Confirm Dialog

```typescript
const confirm = useConfirm();
confirm.require({
  message: t("The brand will no longer appear in the active list."),
  header: t("Delete brand?"),
  icon: "fa fa-triangle-exclamation",
  rejectLabel: t("Cancel"),
  acceptLabel: t("Delete brand"),
  accept: () => { /* action */ },
});
```

Keep sensitive confirmations centered. State the actual consequence, match severity to the action, and keep cancellation neutral. Use visible text on both buttons by default. Reserve button icons for cases where they add meaning; the warning icon may accompany the message instead.

## v-can Directive

- `v-can="'brand.create'"` — single permission check
- `v-can="['brand.create', 'brand.edit']"` — any permission (canAny)
- `v-can="true"` — always show (useful for debugging)
- The directive is **reactive** — watches permissions from `useAuth()` and dynamically shows/hides elements
- Registered in `app.ts` as a custom directive from `resources/js/Directives/can.ts`

## Internationalization

- Always use `t()` from `vue-i18n` for user-visible text:
  ```typescript
  const { t } = useI18n();
  ```
- Translation keys are in `resources/lang/en.json` and `resources/lang/es.json`
- Use plain English strings as keys (e.g., `t('Users')`, `t('Add User')`)
- Follow the [product language rule](../../PRODUCT.md#brand-personality) for user-facing copy. For wording-only changes, edit the translated values without changing keys, interpolation placeholders, or plural forms.
- Default locale is Spanish (`es`), fallback is also `es`
- Yup locale is tied to vue-i18n via `configureYupLocale()` called in `app.ts`

## TypeScript Types

- Located in `resources/js/Types/` with one file per domain
- Naming convention: `{Entity}`, `{Entity}Response`, `{Entity}Payload`
- Response types extend base types and add `id`, timestamps, relations
- Always export as named exports:
  ```typescript
  export interface UserResponse extends User {
    id: number
    full_name: string
    created_at: string
    updated_at: string
    roles: RoleResponse[]
  }
  ```
- `global.d.ts` augments Inertia `PageProps` with `auth`, `settings`, `appConfig`
- ModelTyper (`fumeapp/modeltyper`) generates TypeScript types from Eloquent models

## Image Uploads

- Distinguish preview, upload, and saved state. Offer file selection without drag-and-drop. If the upload fails, keep the available crop, say that the image is not yet saved, and offer **Retry**.

- Two-phase upload pattern:
  1. Upload to `PendingMediaUpload` via `useMediaClient` composable (returns temp ID)
  2. Commit to product via `PendingMediaService::commit()` when form is saved
- `vue-advanced-cropper` for image cropping
- `CustomPathGeneratorService` hashes media paths using `md5($media->id . config('app.key'))`

## Dark Mode

- Dual trigger: `["class", ".app-dark"]` — toggles via both class and CSS selector
- Keep the login Noir preset independent of the application Aura preset even though both use Zinc neutrals.

## Styling

- Use Font Awesome Free 6, primarily Solid. Give icon-only controls accessible names independent of tooltips.
- PrimeVue components imported directly from `primevue`
- `moment-timezone` for date handling (via `useDatetimeFormatter`)
- Grid layout: `grid grid-cols-12 gap-4` with responsive columns (`md:col-span-6 lg:col-span-4`)
- Follow the form and table patterns in [DESIGN.md §9](../../DESIGN.md#9-forms-and-validation). Verify contrast in both themes.
- Use semantic `surface-*` tokens with `.app-dark` / `dark:` variants, never hardcoded `gray-*`, `slate-*`, or `zinc-*` utilities. Map Zinc in the shared theme. Use the text and surface roles in `DESIGN.md`, including for secondary and empty-state copy.
- Keep structural separators thin and neutral. Do not use them as the sole boundary of editable controls or add colored side stripes.
- Flat resting cards (`DESIGN.md`): no resting `shadow-*` on `Card`, no `hover:shadow-*` on buttons/icons, and **never** nest a `Card` inside another `Card`
- Use locally served Atkinson Hyperlegible Next. Establish hierarchy with size and weight, use sentence-case labels, and apply tabular numerals to comparable amounts and quantities. Avoid external font providers, extra typefaces, and decorative uppercase headings.
- Use flat, sentence-case buttons. Check visible focus, accessible names, keyboard and touch operation, and contrast in both themes across desktop, tablet, and phone. Essential actions must work without hover.

## Scoped Verification

- Under Progressive Module Standardization, apply these patterns only to the screens and layers authorized by the change. Record applicable patterns, functional constraints, and executable checks in the issue or request, or in the single ODD task file when needed.
- Check representative working widths, including a landscape tablet when relevant. Record what was observed in source separately from what was reproduced in the browser. Unverified thresholds and positions in `DESIGN.md` are not defaults.
