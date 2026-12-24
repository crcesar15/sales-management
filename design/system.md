# Operational Navy · sales management

This reference captures the approved Administration and POS design in `DESIGN.md` and `PRODUCT.md`, alongside current implementation bindings. The approved roles govern new designs; compatibility values are not new palette or layout choices. Login retains independent Noir styling, and vendor/debug UI is out of scope. The offline preview uses `system-ui, sans-serif` instead of loading the application font.

Sources: `DESIGN.md`, `PRODUCT.md`, `docs/workflow/vue-frontend.md`, `resources/js/app.ts`, `resources/css/app.css`, `tailwind.config.js`, `resources/sass/layout/variables/_common.scss`, `resources/sass/layout/variables/_light.scss`, and `resources/sass/layout/variables/_dark.scss`.

## Colors

| Token | Value | Usage | Source |
|---|---|---|---|
| `operational-navy` | `#00539b` | operational navy · primary actions | DESIGN.md |
| `trust-blue-600` | `#003d74` | trust blue 600 · hover/active | DESIGN.md |
| `trust-blue-700` | `#002d57` | trust blue 700 · hover/active | DESIGN.md |
| `instrument-50` | `#edf3fa` | instrument 50 · emphasis and theme variants | DESIGN.md |
| `instrument-100` | `#cddcee` | instrument 100 · emphasis and theme variants | DESIGN.md |
| `instrument-200` | `#92b8da` | instrument 200 · emphasis and theme variants | DESIGN.md |
| `instrument-300` | `#4f8dbc` | instrument 300 · emphasis and theme variants | DESIGN.md |
| `instrument-400` | `#156fa8` | instrument 400 · emphasis and theme variants | DESIGN.md |
| `instrument-800` | `#00213f` | Aura primary ramp · highlight focus | `resources/js/app.ts` |
| `instrument-900` | `#00162b` | Aura primary ramp · reference only | `resources/js/app.ts` |
| `instrument-950` | `#000c19` | instrument 950 · emphasis and theme variants | DESIGN.md |
| `surface-ground-light` | `#f4f4f5` | surface ground light | DESIGN.md |
| `surface-ground-dark` | `#09090b` | surface ground dark | DESIGN.md |
| `surface-card-light` | `#ffffff` | surface card light | DESIGN.md |
| `surface-card-dark` | `#18181b` | surface card dark | DESIGN.md |
| `ink-light` | `#18181b` | ink light | DESIGN.md |
| `ink-dark` | `#fafafa` | ink dark | DESIGN.md |
| `muted-light` | `#52525b` | muted light | DESIGN.md |
| `muted-dark` | `#a1a1aa` | muted dark | DESIGN.md |
| `border-light` | `#d4d4d8` | border light | DESIGN.md |
| `border-dark` | `#3f3f46` | border dark | DESIGN.md |
| `control-border-light` | `#8a8a93` | control border light | DESIGN.md |
| `control-border-dark` | `#71717a` | control border dark | DESIGN.md |
| `status-success` | `#22c55e` | status success | DESIGN.md |
| `status-warn` | `#f59e0b` | status warn | DESIGN.md |
| `status-danger` | `#ef4444` | status danger | DESIGN.md |
| `status-warn-border-dark` | `#b45309` | status warn border dark | DESIGN.md |
| `status-danger-border-dark` | `#b91c1c` | status danger border dark | DESIGN.md |
| `noir-ink` | `#18181b` | noir ink | DESIGN.md |
| `noir-paper` | `#fafafa` | noir paper | DESIGN.md |

## Compatibility colors

`resources/css/app.css` loads `tailwindcss-primeui` and opts into `tailwind.config.js` to retain v3 shades already used by templates. Preserve these values for existing utilities; new operational designs use the approved roles above and PrimeVue semantic tokens.

| Token | Value | Usage | Source |
|---|---|---|---|
| `amber-50` | `#fffbeb` | Existing Tailwind utility only | `tailwind.config.js` |
| `amber-300` | `#fcd34d` | Existing Tailwind utility only | `tailwind.config.js` |
| `amber-400` | `#fbbf24` | Existing Tailwind utility only | `tailwind.config.js` |
| `amber-600` | `#d97706` | Existing Tailwind utility only | `tailwind.config.js` |
| `amber-700` | `#b45309` | Existing Tailwind utility only | `tailwind.config.js` |
| `amber-950` | `#451a03` | Existing Tailwind utility only | `tailwind.config.js` |
| `blue-500` | `#3b82f6` | Existing Tailwind utility only | `tailwind.config.js` |
| `gray-500` | `#6b7280` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-50` | `#f0fdf4` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-100` | `#dcfce7` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-300` | `#86efac` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-400` | `#4ade80` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-500` | `#22c55e` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-600` | `#16a34a` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-700` | `#15803d` | Existing Tailwind utility only | `tailwind.config.js` |
| `green-950` | `#052e16` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-50` | `#fff7ed` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-100` | `#ffedd5` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-200` | `#fed7aa` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-300` | `#fdba74` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-400` | `#fb923c` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-500` | `#f97316` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-600` | `#ea580c` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-700` | `#c2410c` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-800` | `#9a3412` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-900` | `#7c2d12` | Existing Tailwind utility only | `tailwind.config.js` |
| `orange-950` | `#431407` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-100` | `#fee2e2` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-300` | `#fca5a5` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-400` | `#f87171` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-500` | `#ef4444` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-600` | `#dc2626` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-700` | `#b91c1c` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-800` | `#991b1b` | Existing Tailwind utility only | `tailwind.config.js` |
| `red-900` | `#7f1d1d` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-50` | `#f8fafc` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-100` | `#f1f5f9` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-200` | `#e2e8f0` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-300` | `#cbd5e1` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-400` | `#94a3b8` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-500` | `#64748b` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-600` | `#475569` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-700` | `#334155` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-800` | `#1e293b` | Existing Tailwind utility only | `tailwind.config.js` |
| `slate-900` | `#0f172a` | Existing Tailwind utility only | `tailwind.config.js` |
| `yellow-500` | `#eab308` | Existing Tailwind utility only | `tailwind.config.js` |
| `legacy-border` | `#e5e7eb` | Preflight border fallback outside explicitly styled roles | `resources/css/app.css` |

## Typography

| Token | Value | Usage | Source |
|---|---|---|---|
| `display` | `1.75rem / 700` | display | DESIGN.md |
| `headline` | `1.5rem / 700` | headline | DESIGN.md |
| `title` | `1.25rem / 600` | title | DESIGN.md |
| `body` | `1rem / 400` | body | DESIGN.md |
| `label` | `0.875rem / 500` | label | DESIGN.md |
| `button` | `1rem / 600` | button | DESIGN.md |
| `table-header` | `0.875rem / 600` | table header | DESIGN.md |
| `pos-total` | `2rem / 700` | pos total | DESIGN.md |
| `--font-sans` | `ui-sans-serif, system-ui, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji"` | Tailwind base utility stack | `resources/css/app.css` |
| `--font-sans` | `"Atkinson Hyperlegible Next", system-ui, sans-serif` | Operational override on `html.app-operational` | `resources/css/app.css` |
| `--text-xs--line-height` | `1rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-sm--line-height` | `1.25rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-base--line-height` | `1.5rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-lg--line-height` | `1.75rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-xl--line-height` | `1.75rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-2xl--line-height` | `2rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-3xl--line-height` | `2.25rem` | Fixed Tailwind utility line height | `resources/css/app.css` |
| `--text-4xl--line-height` | `2.5rem` | Fixed Tailwind utility line height | `resources/css/app.css` |

The application loads Atkinson Hyperlegible Next (normal, variable weight 200–800, swap) from `resources/fonts/atkinson-hyperlegible-next/AtkinsonHyperlegibleNext.woff2` via `resources/css/app.css`. Operational figures are tabular. The offline preview uses the approved fallback; it does not load the font file.

## Spacing

| Token | Value | Usage | Source |
|---|---|---|---|
| `xs` | `4px` | xs | DESIGN.md |
| `sm` | `8px` | sm | DESIGN.md |
| `compact` | `12px` | compact | DESIGN.md |
| `md` | `16px` | md | DESIGN.md |
| `lg` | `24px` | lg | DESIGN.md |
| `xl` | `32px` | xl | DESIGN.md |
| `--admin-control-min` | `2.75rem` | Minimum target in the admin workspace and its portalled controls | `resources/css/app.css` |
| `admin-row-min` | `3rem` | Default operational DataTable body row height; rows can grow | `resources/css/app.css` |

## Breakpoints

| Token | Value | Usage | Source |
|---|---|---|---|
| `--breakpoint-sm` | `640px` | Tailwind viewport utility; not a list, shell, or form threshold | `resources/css/app.css` |
| `--breakpoint-md` | `768px` | Tailwind viewport utility; not a list, shell, or form threshold | `resources/css/app.css` |
| `--breakpoint-lg` | `1024px` | Tailwind viewport utility; not a list, shell, or form threshold | `resources/css/app.css` |
| `--breakpoint-xl` | `1280px` | Tailwind viewport utility; not a list, shell, or form threshold | `resources/css/app.css` |
| `--breakpoint-2xl` | `1536px` | Tailwind viewport utility; not a list, shell, or form threshold | `resources/css/app.css` |

Choose the table/stacked switch by available workspace; there is no global breakpoint for it. Dedicated form Save widths use the action row's container (below 36rem: full; from 36rem: half; from 56rem: one third). Source: `DESIGN.md`.

## Radius

| Token | Value | Usage | Source |
|---|---|---|---|
| `control` | `6px` | control | DESIGN.md |
| `card` | `8px` | card | DESIGN.md |
| `dialog` | `12px` | dialog | DESIGN.md |
| `pill` | `9999px` | pill | DESIGN.md |
| `--radius-sm` | `0.125rem` | Compatibility utility; not the operational control radius | `resources/css/app.css` |

## Theme bindings

Operational mode uses `OperationalAuraPreset` on `.app-operational`. Dark variants use `.app-dark` in both Tailwind and PrimeVue. These aliases document source bindings, not additional colors for artboards.

| Token | Value | Usage | Source |
|---|---|---|---|
| `--primary-color` | `var(--p-primary-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--primary-contrast-color` | `var(--p-primary-contrast-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--text-color` | `var(--p-text-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--text-color-secondary` | `var(--p-text-muted-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--surface-border` | `var(--p-content-border-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--surface-card` | `var(--p-content-background)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--surface-hover` | `var(--p-content-hover-background)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--surface-overlay` | `var(--p-overlay-popover-background)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--maskbg` | `var(--p-mask-background)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--content-border-radius` | `var(--p-content-border-radius)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--surface-ground` | `var(--p-surface-100)` | Light · page ground | `resources/sass/layout/variables/_light.scss` |
| `--code-background` | `var(--p-surface-900)` | Light · code sample alias | `resources/sass/layout/variables/_light.scss` |
| `--code-color` | `var(--p-surface-200)` | Light · code sample alias | `resources/sass/layout/variables/_light.scss` |
| `--surface-ground` | `var(--p-surface-950)` | Dark · page ground | `resources/sass/layout/variables/_dark.scss` |
| `--code-background` | `var(--p-surface-800)` | Dark · code sample alias | `resources/sass/layout/variables/_dark.scss` |
| `--code-color` | `var(--p-surface-100)` | Dark · code sample alias | `resources/sass/layout/variables/_dark.scss` |

## Focus

| Token | Value | Usage | Source |
|---|---|---|---|
| `--focus-ring-width` | `var(--p-focus-ring-width)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--focus-ring-style` | `var(--p-focus-ring-style)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--focus-ring-color` | `var(--p-focus-ring-color)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |
| `--focus-ring-offset` | `var(--p-focus-ring-offset)` | Shared layout alias to PrimeVue | `resources/sass/layout/variables/_common.scss` |

Use a visible, theme-appropriate blue focus ring. Operational form fields use a flush 2 px ring with 0 px offset; an attached DatePicker shares one outer ring and keeps its trigger distinguishable. Source: `DESIGN.md`, `resources/js/app.ts`, `resources/css/app.css`.

## Shadows

| Token | Value | Usage | Source |
|---|---|---|---|
| `resting-card` | `none` | Flat bordered cards; no nested cards | `resources/js/app.ts` |
| `--shadow-sm` | `0 1px 2px 0 rgb(0 0 0 / 0.05)` | Tailwind compatibility utility; not for resting cards | `resources/css/app.css` |
| `--focus-ring-shadow` | `var(--p-focus-ring-shadow)` | Shared layout alias to PrimeVue; not surface elevation | `resources/sass/layout/variables/_common.scss` |

Soft shadows are for floating surfaces only. `DESIGN.md` does not specify an exact overlay shadow.

## Motion

| Token | Value | Usage | Source |
|---|---|---|---|
| `--transition-duration` | `var(--p-transition-duration)` | Shared layout timing | `resources/sass/layout/variables/_common.scss` |
| `--layout-section-transition-duration` | `0.2s` | Shared layout timing | `resources/sass/layout/variables/_common.scss` |
| `--element-transition-duration` | `var(--p-transition-duration)` | Shared layout timing | `resources/sass/layout/variables/_common.scss` |
| `--p-datatable-transition-duration` | `0s` | Sorted-column state switches immediately | `resources/css/app.css` |

Use instant changes or short crossfades on POS-critical paths. Respect `prefers-reduced-motion` and avoid decorative animation. No operational easing or stagger is specified in the cited project sources. The 3000 ms default for transient toasts is a display lifetime, not an animation duration. Source: `DESIGN.md`, `PRODUCT.md`.

## Components

- **Buttons:** Flat primary, 10px vertical and 18px horizontal padding. Light normal/hover/pressed: Operational Navy, Trust Blue 600, Trust Blue 700 with white text. Dark: Instrument 300, 200, 100 with ink-light text. These are solid-button pairs, not generic link or selection colors. Neutral cancel; explicit danger confirmation.
- **Fields:** Visible labels above controls, transparent fill with a distinct border, readable locked values, and persistent local errors. Preserve the draft and focus the first invalid field. An admin target starts at 44 px. POS 48 px controls / 56 px rows are candidates, not fixed requirements.
- **Cards and lists:** Flat 1px semantic border and no nesting. Compare aligned columns when they fit; otherwise use stacked rows with separators. Wide toolbar: named search and labeled filters with an applied count. Compact: settings sheet; Reset updates the draft, Apply submits once. Preserve pagination and distinct loading, empty, no-match and failure states.
- **Forms and overlays:** Use dedicated pages for multi-section tasks; start with one column and use 8+4 only when a useful summary fits. Save after the final section; Back only when there is a return destination. Use a dialog for brief edits and focused actions; return keyboard focus when it closes.
- **Feedback:** Label states in words. Use a primary Badge for applied filter counts and a secondary Tag for information. Use top-center toasts without covering critical controls; field errors stay in context.
- **Navigation:** Use Admin and POS shells for their distinct jobs; preserve the current sale and shift context in POS. Keep navigation separate from transaction actions.

Sources: `DESIGN.md` §§5–15, `PRODUCT.md`, `docs/workflow/vue-frontend.md`, `resources/css/app.css`, and `resources/js/app.ts`.

## Source differences

- `resources/js/app.ts` sets dark semantic primary to Instrument 200/100/50, while the solid primary button explicitly overrides it to Instrument 300/200/100. Keep the documented solid-button palette; do not reuse it for all accent roles.
- `resources/css/app.css` has a generic Tailwind font stack and an operational Atkinson override, and declares compatibility radius and shadow values. None replaces the approved component geometry, flat elevation, or offline font policy.
- The stylesheet targets only the sorted DataTable transition for immediate color changes. The broader reduced-motion and POS timing guidance is an approved design rule, not a claim about every current component.
