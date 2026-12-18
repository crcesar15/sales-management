---
name: primevue-v4
description: "Trigger: implementing, reviewing or debugging PrimeVue controls, slots, events, Pass Through, themes and tokens in sales-management. Verify against installed v4 contracts."
---

# PrimeVue 4

Project-owned, not an official PrimeTek skill. Review and update this skill when PrimeVue or its MCP, Vue, Inertia, Tailwind, form validation or the design system changes. Baseline: PrimeVue and MCP 4.5.5, Vue 3, Inertia 3, Tailwind 4.

## Decision gates

- Read the relevant sibling and `docs/workflow/vue-frontend.md`. Keep direct imports, Inertia-first data and VeeValidate + Yup; do not substitute PrimeVue Forms for the project pattern.
- Resolve the API against `node_modules/primevue/<component>/index.d.ts`. If the pinned project MCP is available, use its component, prop, example, accessibility, token and PT lookups. Never install or enable another server implicitly.
- Treat empty events/slots as inconclusive. Check `*EmitsOptions`, `*Slots` and the installed implementation; `validate_props` checks names, not value types. Use https://v4.primevue.org/ for documentation, not latest or v5. Report missing metadata rather than guessing.
- For styling, follow DESIGN.md and PRODUCT.md. Inspect the existing preset and CSS entry before changing tokens. Preserve `.app-dark`, the separate login theme and `tailwindcss-primeui` integration. Use Tailwind for composition. Do not change a global token to solve a single consumer's layout.

## Output contract

Identify the verified contract and its source, affected consumers and relevant type/browser checks. Distinguish observed behavior from untested states.
