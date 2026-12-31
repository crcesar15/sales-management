---
name: Sales Management System
description: Operational retail tool — admin dashboard and POS, instrument-grade blue on PrimeVue Aura.
colors:
  operational-navy: "#00539b"
  trust-blue-600: "#003d74"
  trust-blue-700: "#002d57"
  instrument-50: "#edf3fa"
  instrument-100: "#cddcee"
  instrument-200: "#92b8da"
  instrument-300: "#4f8dbc"
  instrument-400: "#156fa8"
  instrument-950: "#000c19"
  surface-ground-light: "#f4f4f5"
  surface-ground-dark: "#09090b"
  surface-card-light: "#ffffff"
  surface-card-dark: "#18181b"
  ink-light: "#18181b"
  ink-dark: "#fafafa"
  muted-light: "#52525b"
  muted-dark: "#a1a1aa"
  border-light: "#d4d4d8"
  border-dark: "#3f3f46"
  control-border-light: "#8a8a93"
  control-border-dark: "#71717a"
  status-success: "#22c55e"
  status-warn: "#f59e0b"
  status-danger: "#ef4444"
  status-warn-border-dark: "#b45309"
  status-danger-border-dark: "#b91c1c"
  noir-ink: "#18181b"
  noir-paper: "#fafafa"
typography:
  display:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 700
    lineHeight: 1.5
  headline:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.5
  title:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 600
    lineHeight: 1.5
  body:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    letterSpacing: "normal"
  button:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
  table-header:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
  pos-total:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 700
rounded:
  control: "6px"
  card: "8px"
  dialog: "12px"
  pill: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  compact: "12px"
  md: "16px"
  lg: "24px"
  xl: "32px"
components:
  # Unsuffixed colors describe the light theme. Dark variants override colors only.
  button-primary:
    backgroundColor: "{colors.operational-navy}"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "10px 18px"
  button-primary-hover:
    backgroundColor: "{colors.trust-blue-600}"
  button-primary-active:
    backgroundColor: "{colors.trust-blue-700}"
  button-primary-dark:
    backgroundColor: "{colors.instrument-300}"
    textColor: "{colors.ink-light}"
  button-primary-hover-dark:
    backgroundColor: "{colors.instrument-200}"
  button-primary-active-dark:
    backgroundColor: "{colors.instrument-100}"
  button-secondary:
    backgroundColor: "transparent"
    textColor: "{colors.ink-light}"
    rounded: "{rounded.control}"
  button-secondary-dark:
    textColor: "{colors.ink-dark}"
  button-icon-row:
    backgroundColor: "transparent"
    textColor: "{colors.muted-light}"
    rounded: "{rounded.pill}"
    size: "large"
  button-icon-row-dark:
    textColor: "{colors.muted-dark}"
  card-surface:
    backgroundColor: "{colors.surface-card-light}"
    rounded: "{rounded.card}"
    padding: "16px"
  card-surface-dark:
    backgroundColor: "{colors.surface-card-dark}"
  input-search:
    backgroundColor: "transparent"
    borderColor: "{colors.control-border-light}"
    textColor: "{colors.ink-light}"
    rounded: "{rounded.control}"
  input-search-dark:
    backgroundColor: "transparent"
    borderColor: "{colors.control-border-dark}"
    textColor: "{colors.ink-dark}"
  nav-sidebar-item:
    backgroundColor: "transparent"
    textColor: "{colors.ink-light}"
    rounded: "{rounded.control}"
    padding: "10px 14px"
  nav-sidebar-item-dark:
    textColor: "{colors.ink-dark}"
  nav-sidebar-item-active:
    backgroundColor: "{colors.instrument-50}"
    textColor: "{colors.trust-blue-700}"
  nav-sidebar-item-active-dark:
    backgroundColor: "{colors.surface-ground-dark}"
    textColor: "{colors.instrument-200}"
---

# Design System: Sales Management System

## 1. Overview

**Creative North Star: "The Shop Floor Instrument"**

This is the instrument panel of a well-run shop. Each reading is precise, each control has a clear next action, and nothing on screen is decorative. The operator — admin in the back office, sales rep at the counter — should feel they are looking at the truth of the operation, not a presentation about it. Every visual decision answers the question: does this help the next action happen faster, or does it compete with the data?

This document describes the target for progressive adoption, not the current implementation of every screen. [Product principles](PRODUCT.md) explain the two experiences. PrimeVue 4 Aura supplies component states and styling, Tailwind composes layouts with semantic surface tokens, shared CSS sets typography and density, and Vue owns interaction. Keep the login application independent. Import components directly from `primevue` and use Ziggy’s `route()` for navigation rather than hardcoded URLs.

## 2. Design principles and rule levels

- **Required:** preserve accessible operation, essential information, the shared typeface and semantic colors, permissions, and approved workflows.
- **Default:** start with the dimensions and patterns below. Use the contextual choices defined here when the task or available space changes.
- **Contextual:** choose comparison columns, navigation destinations, breakpoints, and specialized layouts from the work people need to complete.

Keep the interface professional and approachable. Use familiar words and a clear next action. Avoid decorative gradients, stock illustrations, dashboard hero metrics, colored side stripes, and crowded terminal layouts.

## 3. Color system

### Operational Navy

Use the existing Navy ramp for primary actions, active navigation, focus, and key indicators. Keep the accent scarce (roughly 10% or less as a guide). Never wash a section in brand color. Reserve the light Instrument 50 tint for active navigation; semantic status backgrounds serve a different purpose.

| Solid primary | Normal | Hover | Pressed | Text throughout |
| --- | --- | --- | --- | --- |
| Light | 500 · #00539B | 600 · #003D74 | 700 · #002D57 | #FFFFFF |
| Dark (`.app-dark`) | 300 · #4F8DBC | 200 · #92B8DA | 100 · #CDDCEE | Zinc 900 · #18181B |

Darken on interaction in light mode and lighten in dark mode. Keep text legible in every state. These pairs apply to **solid buttons**, not automatically to links, focus rings, or selected items.

### Zinc surfaces

| Role | Light | Dark |
| --- | --- | --- |
| Page ground | #F4F4F5 | #09090B |
| Cards, sidebar, dialogs and popovers | #FFFFFF | #18181B |
| Main text | #18181B | #FAFAFA |
| Secondary text | #52525B | #A1A1AA |
| Structural separators | #D4D4D8 | #3F3F46 |
| Editable control boundary on a card | #8A8A93 | #71717A |

Use semantic surface tokens rather than hardcoded hex values in templates. Use fine separators for grouping only. When a boundary identifies an editable field, use the stronger control border and check it against the actual adjacent surface.

### Status and login

Pair business status with visible words. Use soft semantic fills and choose success, warning, or danger from the meaning in that workflow. Severity swatches are not guaranteed text or border combinations; check contrast in both themes.

The login app (`resources/js/login/index.js`) retains its independent Noir preset. Sharing Zinc neutrals does not imply sharing accents, presets, or layouts.

## 4. Typography

Serve **Atkinson Hyperlegible Next** locally with its OFL license. Use `system-ui, sans-serif` as fallback. Distinct character shapes help operators distinguish product codes, quantities, and amounts. Use weight and size for hierarchy, not a second typeface or decorative uppercase labels.

| Default role | Reference size | Weight |
| --- | ---: | ---: |
| Display | 28 px | 700 |
| Module heading | 24 px | 700 |
| Section heading | 20 px | 600 |
| Body, inputs, table data | 16 px | 400 |
| Button | 16 px | 600 |
| Column header | 14 px | 600 |
| Labels and secondary text | 14 px | 500 / 400 |
| POS total | 32 px | 700 |

Use relative units and allow text to grow. Keep body text at 1.5 line height and prose around 65–75 characters per line. Use tabular numerals (`font-variant-numeric: tabular-nums`) for aligned values.

## 5. Spacing and geometry

Use 4, 8, 12, 16, 24, and 32 px steps. Default to 16 px inside cards. Use 6 px radii on controls, 8 px on cards, and 12 px on dialogs. Reserve circular shapes for avatars and controls that benefit from them.

Administrative controls start at 44 px high; simple rows start at 48 px. Let rows grow for wrapped content and larger text. POS controls at 48 px and rows at 56 px are candidates for validation, not fixed requirements.

## 6. Elevation and surfaces

Separate ground, content, and overlays by tone first. Resting cards have a 1 px border and no shadow. Never nest cards. Use soft shadows only for floating surfaces such as menus, popovers, and dialogs.

## 7. Iconography

Use Font Awesome Free 6.7.2, predominantly Solid. Use Regular where it clarifies meaning. Keep icon size independent of target size. Give icon-only controls an accessible name; never rely on a tooltip alone.

## 8. Actions and controls

Use sentence-case labels and flat buttons. Establish hierarchy through color, contrast, placement, and spacing. Avoid permanent elevation, glow, and scale transforms.

| Intent | Default treatment |
| --- | --- |
| Create | Use **+ Agregar** when the heading identifies a single entity and creation action. Otherwise name the object, e.g. **+ Variante**. Always name the object for assistive technology, e.g. **Agregar unidad de medida**. |
| Save | Solid primary after the final form section |
| Cancel | Neutral outline |
| Filter | Outline with active primary treatment and a count when applied |
| Initiate deletion | Danger outline for labeled buttons. For direct desktop row icons, use the neutral treatment below. |
| Confirm deletion | Solid danger with an explicit verb, such as **Eliminar** |

**Row actions:** Use neutral, rounded text buttons (`secondary`, `text`, `rounded`) for recognizable row icons in both layouts, with a tooltip and a record-specific accessible name. A primary action in a row is first in the reading order, not primary in color. Use the same sliders icon for configuring a variant from either list. Put Configure before Delete. Use text for ambiguous actions and explicit verbs in sensitive confirmations. Never style deletion as the primary action just because it is the only permission granted.

**Desktop tables:** Count the actions available for each record after applying its state and the user's permissions. Show no controls for zero actions. For one to three, show all actions directly with accessible names and tooltips on icon buttons. For four or more, put **all** actions in one labeled **⋯** menu. Never mix direct actions and an overflow menu in the same desktop row.

**Desktop Delete:** For direct actions in administrative lists, match the Edit icon color at rest. Use red on hover, keyboard focus and press, with a subtle red background on hover and a visible keyboard focus ring. Keep the accessible name and tooltip in every state. Check both themes.

**Stacked rows:** Group the primary action and **⋯** at the top right of the row, beside the record identity and above the supporting facts. Use a recognizable primary icon with a tooltip and an accessible name identifying the record. Show **⋯** only for authorized secondary actions. Name the trigger for the record and identify it in the bottom sheet. Close the sheet before opening a centered confirmation. Return focus to the trigger on dismissal.

**Sheet close:** Use a named, neutral, rounded text button at least 44 × 44 px. When supplying `closeButtonProps`, preserve `severity: "secondary"`, `text: true` and `rounded: true`; PrimeVue replaces the whole object.

**Mobile action sheets:** Separate the record details from the actions with a subtle divider with 16 px of space above and below it. Stack full-width buttons at least 48 px tall with an 8 px gap. Keep **Eliminar** outlined in red and reserve solid red for confirmation. These spacing rules do not apply to filter or settings sheets.

## 9. Forms and validation

- Keep labels above inputs. Mark required fields with a red asterisk beside the label in both light and dark themes; keep the label text in its normal color. Explain the asterisk and expose the requirement programmatically. In uniform editable tables, mark required column headers once. For mixed requirements, omit header asterisks and explain the rule above the table before entry: “Each contact needs a name and either a phone number or an email.”
- Use a transparent editable field surface and a visible control border. Let the containing surface show through in both themes. Keep chips distinguishable, popups opaque and disabled, invalid and focus states recognizable. Keep the search pattern: `IconField`, leading `InputIcon` with `fa-search`, and a named `InputText`.
- Show a visible blue focus ring adapted to the theme. On operational form fields, keep the 2 px ring flush with the field border and follow its corner radius. For a date input with an attached calendar button, outline the combined control once and keep the keyboard target distinguishable. Preserve the draft when validation fails. Open the tab or section containing the first invalid control, scroll it into view and focus it. Keep the control clear of sticky bars, the keyboard and the toast.
- On a failed Save, show one brief toast with the number of fields needing attention. Count each field once, not each message. If there is only a form-level error, explain it without inventing a count. Do not add a navigable validation summary, even a collapsed one, on any screen size.
- Show persistent form errors below the input with an invalid border and icon. In editable tables, mark affected fields with invalid borders and show persistent, row-specific messages above the table. Never rely on color alone. Treat missing alternatives as one error and clear both markers when either is valid. The toast never replaces local errors or persistent operational messages.
- Keep read-only values legible, bounded, and copyable with a lock indicator. Use the disabled treatment only for unavailable interactions.

**One column by default.** Group related fields side by side when they fit. Use an 8+4 layout when a secondary panel supports the main task with context, a summary, or related actions. Base the split on the available content width, not the viewport alone. Keep the primary fields together and use two columns only when labels, values, and controls fit comfortably in both. At narrower widths, stack the complete secondary panel after the primary sections without changing reading or keyboard order. Keep **Save** after both areas at every width, in the flow of the page. Keep totals near the items they describe unless a separate summary helps users decide throughout the task; a brief live total by the line items can help when editing amounts.

**Dedicated create and edit pages.** Separate the final content from the action row with a full-width 1 px semantic divider, leaving 16 px above and below the line. Right-align the solid primary **Save** button with its save icon and a minimum height of 48 px. Size it from the available width of the action row, not the viewport:

| Action row width | Save width |
|---|---|
| Compact, below 36rem | Full |
| Intermediate, 36rem to below 56rem | Half |
| Wide, 56rem and above | One third |

Apply this convention as each dedicated form is updated. Dialogs, filters and confirmation actions keep their own layouts.

**Keep the divider and actions together.** When a Web form with a divider is short, place this block at the bottom of the available content area, above the page footer and navigation. When content exceeds that area, let the block follow the last section in normal scroll flow. Use the layout's available space rather than a fixed viewport height; never make the form footer fixed or sticky. Apply the pattern progressively to forms with a divider.

**Secondary actions in Web form footers.** In the action row after the form divider, use PrimeVue `severity="contrast"` with `outlined` for every button that would otherwise use `severity="secondary"`, including **Cancelar** and exit actions. Keep the final action solid with its existing severity. Verify the outline and keyboard focus against the actual surface in both themes (see [Accessibility and motion](#15-accessibility-and-motion)). Apply this progressively: only correct existing forms that already have a divider before the action row. Leave `secondary` buttons outside those rows unchanged.

## 10. Data presentation

**Record identifiers:** Use `#` directly before the number in visible labels and accessible names, for example **Venta #42** and **Recibo #8**. Do not use `nº`, `n.º`, or `N°`.

Prioritize data over labels at every width. Use short, unambiguous labels such as **Unidad** and **SKU** with full accessible names. In stacked facts, align labels left and values right, let values use the remaining space and wrap long content without clipping. Avoid fixed column ratios. Align the record title with the facts and center it vertically with the adjacent actions.

Size columns for both their headers and representative values. In wide tables, keep short comparison values—amounts, dates with times, and record identifiers—on one line. Let descriptive text wrap first. If essential values still do not fit, switch to stacked rows rather than clipping values or shrinking text.

Use aligned columns when comparison depends on them. On list pages, place the DataTable in the Card’s `#content` slot. Use a primary Badge for active filter counts and a secondary Tag for informational counts. Align text left and numbers right. Frame operational tables with a single 1 px semantic border on all four sides. Count existing cell edges toward the frame; do not double them. Separate rows horizontally without default gridlines or stripes. Keep the list on one flat surface. Use compact, moderately rounded status labels with visible text, including cancelled states. Show workflow stages only when useful and distinguish them from interactive steps.

In editable rows, use named icons for familiar actions and visible verbs for ambiguous ones. Keep Delete neutral at rest and highlight danger on interaction. Show breakdowns for inspection and existing allocations in Edit; reveal new allocations on demand.

Use a badge for state, a bar for measurable progress, steps for stages and a timeline for history. Label what is counted: “8 complete, 2 omitted” can mean 100% processed, not 10 reviewed.

**Administrative list reference.** Use the [Products list](resources/js/Pages/Products/Index.vue) as the visual reference for wide and compact layouts. Match the placement and spacing of the page header, toolbar, result rows, separators, and pagination on one flat results surface. Keep row actions aligned with the record identity and use the same neutral resting treatment for familiar icons. Adapt the fields, identity details, actions, and permissions to the module; do not add product-specific imagery or actions for visual parity. Verify the list next to the reference with comparable data, at both widths and in both themes; functional tests do not establish visual parity.

For all administrative lists, use the available workspace to select the layout:

- **Wide layouts:** Align search on the left and the labeled filter button with its applied count on the right. Keep sorting in the column headers and page size in the footer.
- **Compact layouts:** Keep search and a single settings button on one line. In the bottom sheet, let users adjust the available filters, sort field, direction and page size. **Reset** changes the draft; **Apply** submits once. Preserve the search term and count only applied filters.
- **Pagination:** Show the range and navigation for every nonempty page, even when there is only one page. Disable unavailable directions. In compact layouts, center the range above navigation. Keep the page-size selector accessible by name wherever it appears. For an out-of-range page with matching records, offer a return to the first page without losing the query instead of showing an empty state or a misleading range.
- **Verify the complete filter interaction.** Selecting an option inside a filter popover must not dismiss it before the user can choose **Apply**. Confirm that the applied filter changes the results. Use representative sample data, including multiple pages, when reviewing these controls.

## 11. Navigation and layout shells

### Administration · AppLayout

- **Wide:** persistent labeled sidebar and one visible module heading. No global top bar.
- **Intermediate:** keep a compact sidebar. Reveal labels temporarily without narrowing the workspace. Remember the preferred mode when feasible.
- **Compact:** show three to five authorized destinations in a bottom bar, including **Más** for remaining destinations. Pair icons with labels, mark the active route, and respect the safe area. Keep form actions out of navigation.

**Compact dedicated admin pages (progressive adoption).** Below 768 px, keep a sticky, safe-area-aware header with a 44 × 44 px left arrow named **Back** before a short 20 px task title. Keep the record number on edit and detail pages. Aim for one row; allow long titles and enlarged text to wrap rather than clipping them. If authorized, **View list** uses a distinct 44 × 44 px list icon on the right, never a back arrow. Retain full titles and labeled actions on larger screens. Apply this to new or updated dedicated pages, not lists.

**Administrative list headers (progressive adoption).** Use `AdminPageHeader` for the visible module title and put authorized list actions, like **Add**, in its `actions` slot. Below 768 px, use the shared sticky header with 8 px vertical padding, extra top space when the safe area requires it, and a single 1 px semantic bottom border. Do not add list-specific title padding or duplicate the border.

Reserve dedicated admin page headers for identification and navigation. Place business actions in the content.

Keep the task title visible once. Offer **Back** only when there is a return destination. Preserve work when closing navigation. Keep profile, theme switching, and sign-out reachable.

### Point of sale · PosLayout

On narrow screens, show current sales order context, scrollable lines, a fixed strip with the total and available action, and dedicated bottom navigation. Keep shift information visible and the keyboard skip link to `#pos-main` usable. Product search returns to the same order after adding a line. Keep navigation separate from transaction actions.

Preserve approved cashier, shift, and payment rules. The wider workspace and exact destinations remain module decisions.

## 12. Dialogs and overlays

Use a dialog for a brief edit or focused action. Keep sensitive decisions and discard confirmations centered. Match confirmation severity to the action; keep cancellation neutral.

For administrative row confirmations, identify the record and explain the consequence in the body. When the target is clear, use the same short verb for the title and confirm button (**Eliminar** or **Restaurar**). Include the object when needed to avoid ambiguity. Label the alternative explicitly, such as **Cancelar**.

On mobile, a bottom sheet can present reversible choices or filters where permitted. Preserve draft, apply, and clear behavior. Adapt the presentation without changing the task. Use dedicated pages for multiple sections, line items, uploads, and multi-step work.

## 13. Feedback and content states

Place global toasts at the **top center of the viewport** in both experiences, independent of the triggering component. Keep the POS notification group and the 3000 ms default for transient messages. Clear the shift bar and safe area. Keep field errors local and persistent problems in context.

- **Initial load:** static skeletons with a loading message.
- **Update:** keep the layout stable and show progress discreetly. Preserve distinct save progress.
- **No records:** show an icon and explanatory text, with **Create** when appropriate and authorized.
- **No matches:** offer to adjust or clear the query without an empty-catalog illustration.
- **Failure:** show a persistent explanation and **Retry**. Replace failed results. If the data contract retains a previous successful result for the same authorized query, clearly mark it as stale, never as a successful refresh.

## 14. Responsive behavior

Choose layouts based on the space available inside the content container after navigation and padding, not on viewport breakpoints alone. When columns no longer fit, default to stacked rows with separators, not individual cards. Keep identifiers readable, essential comparison data visible, and authorized actions reachable without horizontal scrolling. Reflow rather than shrinking text. Allow for fixed bars, safe areas, and the on-screen keyboard.

If a layout change replaces an overlay’s trigger, return focus on dismissal to the equivalent control for the same record or task. If that control is no longer available, focus the results region.

When a layout change replaces an active editable control, preserve its value, keyboard focus, caret position and text selection in the equivalent control. Changing the layout must not interrupt an ongoing interaction.

When an editable table no longer fits, keep simple edits inline. For several fields per item, consider continuous entry with direct access to any item.

## 15. Accessibility and motion

- Use meaningful landmarks and a clear page heading. Provide accessible names, keyboard operation, visible focus, and focus return after overlays close.
- Aim for at least 7:1 for main text on cards and maintain at least 4.5:1 for normal text including secondary copy. Check essential control boundaries and focus indicators against adjacent colors at 3:1 or better.
- Provide 44 × 44 px touch targets for standalone controls, with more room on POS. Never clip enlarged text.
- Respect `prefers-reduced-motion`. Use instant changes or short crossfades on POS-critical paths. Avoid decorative animation and layout shifts.

## 16. Visual authority and pending validation

This document governs presentation on every screen. Module specifications define behavior, not visual exceptions. Existing screens are examples, not design rules. Preserve authorized actions, permissions, query semantics and business behavior. Resolve conflicts here rather than creating screen-specific overrides.

- Validate the typography scale, POS density, field boundaries, focus, and non-button Navy uses in both rendered themes.
- Navigation and list transition widths are not specified yet. The Sales Orders check with synthetic rows showed that the agreed comparison columns fit at 1280 px with the sidebar collapsed, while the current table loses some of those columns from view at 768 px and 390 px. That does not validate the proposed compact table or stacked rows. Landscape tablet still needs checking.
- Compare rendered row icon colors and sheet close buttons in both themes, including shape, hit area, focus and destructive hover. Verify editable field backgrounds against the actual surface, not only component props.
- Check menu focus return and Escape. Verify that top-center messages do not cover focus, **Save**, shift information, or checkout in a long form, dialog, and POS with the keyboard open.
