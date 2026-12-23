# Operational Navy · sales management

Derived from `DESIGN.md` (authoritative), `resources/css/app.css`, `tailwind.config.js` and `resources/sass/layout/variables/_{common,light,dark}.scss`. Excludes login and vendor debug UI from closure designs. Use system-ui, sans-serif in offline previews.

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

## Spacing

| Token | Value | Usage | Source |
|---|---|---|---|
| `xs` | `4px` | xs | DESIGN.md |
| `sm` | `8px` | sm | DESIGN.md |
| `compact` | `12px` | compact | DESIGN.md |
| `md` | `16px` | md | DESIGN.md |
| `lg` | `24px` | lg | DESIGN.md |
| `xl` | `32px` | xl | DESIGN.md |

## Radius

| Token | Value | Usage | Source |
|---|---|---|---|
| `control` | `6px` | control | DESIGN.md |
| `card` | `8px` | card | DESIGN.md |
| `dialog` | `12px` | dialog | DESIGN.md |
| `pill` | `9999px` | pill | DESIGN.md |

## Theme bindings

| Token | Value | Usage | Source |
|---|---|---|---|
| `--font-sans` | `"Atkinson Hyperlegible Next", system-ui, sans-serif` | Body, tabular figures | resources/css/app.css |
| `--surface-ground` | `var(--p-surface-100)` | Light | resources/sass/layout/variables/_light.scss |
| `--surface-ground` | `var(--p-surface-950)` | Dark | resources/sass/layout/variables/_dark.scss |

## Shadows

Resting cards: none. Soft shadows only on floating surfaces. Source: DESIGN.md.

## Motion

| Token | Value | Usage | Source |
|---|---|---|---|
| `--layout-section-transition-duration` | `0.2s` | Layout | resources/sass/layout/variables/_common.scss |

Use instant POS transitions; respect reduced motion. No specific easing or stagger required here. Source: DESIGN.md.

## Components

Flat 1px bordered cards, never nested. Primary button: Operational Navy on light, instrument-300 with ink-light on dark; 10px 18px padding. Visible labels above fields, clear focus and persistent errors. Administrative controls start at 44px, POS target 48px. Source: DESIGN.md.
