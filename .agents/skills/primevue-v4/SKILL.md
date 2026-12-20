---
name: primevue-v4
description: "Trigger: implementing, reviewing or debugging PrimeVue controls, slots, events, Pass Through, themes and tokens in sales-management. Verify against installed v4 contracts."
---

# PrimeVue 4

## Activation Contract

Use for PrimeVue control selection, implementation, review and debugging, not merely because a page imports a control. This project-owned skill is not official PrimeTek guidance. Revisit when PrimeVue or its MCP (4.5.5), Vue 3, Inertia 3, Tailwind 4, validation or the design system changes.

## Hard Rules

- Choose by business meaning before checking props. Prefer dedicated controls over hand-built substitutes. Do not default to `InputText` with `type="date"`, `type="number"` or `inputmode` for dates or quantities.
- Preserve direct imports, Inertia-first flows and VeeValidate + Yup. Do not substitute PrimeVue Forms. Preserve the submitted value, precision and nullability.
- For styling, follow `DESIGN.md` and `PRODUCT.md`. Inspect the preset and CSS entry before changing tokens. Preserve `.app-dark`, the separate login theme and `tailwindcss-primeui`. Use Tailwind for composition. Never change a global token for one consumer's layout.

## Decision Gates

| Field meaning | Preferred control and checks |
| --- | --- |
| Date, date-time, time or date range | `DatePicker`; use `showTime`, `timeOnly` or `selectionMode="range"` as appropriate. Preserve date-only values without timezone shifts. |
| Integer or decimal quantity | `InputNumber`; match fraction digits, bounds and locale to the field. |
| Money or percentage | `InputNumber`; use currency mode with the actual currency or a `%` suffix. Verify rounding and whether the API expects a ratio or percent. |
| Exact decimal string | If a numeric round trip loses precision or required scale, preserve the validated string. Justify `InputText` with a decimal keypad rather than coercing to `number`. |
| Barcode, phone, document ID | `InputText` or `InputMask` for a fixed format. Preserve leading zeros. |
| Short text, prose, password | `InputText`, `Textarea`, `Password`, respectively. |
| Single choice, multiple choices, dynamic lookup | `Select`, `MultiSelect`, `AutoComplete`, respectively. |
| Boolean | `Checkbox` with `binary` or `ToggleSwitch`. |

## Execution Steps

1. Read `docs/workflow/vue-frontend.md` and inspect a relevant sibling. For forms, check the validation schema and request payload. Apply the table to each affected field; do not copy an unsuitable precedent.
2. Verify `modelValue`, emitted values, props and slots against `node_modules/primevue/<component>/index.d.ts`. Check `*EmitsOptions`, `*Slots` and implementation when metadata is empty or inconsistent.
3. If the pinned MCP is available, use English technical terms and filter props, examples, accessibility, tokens and PT in Code Mode. `suggest_component` is advisory; `validate_props` checks names, not values or suitability. Never install or enable a server implicitly. Use https://v4.primevue.org/ for v4 docs, not latest or v5.
4. Check typing, clearing, validation and edit-to-submit round trips. Verify the payload, not only the displayed format.

## Output Contract

Report selected controls, justified exceptions, verified contracts and sources, affected consumers and relevant type/browser checks. Distinguish observed behavior, missing metadata and untested states.

## References

- `docs/workflow/vue-frontend.md`, `DESIGN.md`, `PRODUCT.md`
