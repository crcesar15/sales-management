---
name: vue-visual-context
description: "Trigger: the user points to a rendered Vue control, asks to select an element, or needs a click traced to source in sales-management. Use Gentle Browser and Vue Inspector."
---

# Visual selection

Project-owned skill. Review and update it when Gentle Browser, Vite/HMR, vite-plugin-vue-inspector (7), Vue (3), PrimeVue (4) or entry points change. Selection is not permission to edit.

## Decision gates

1. Use the authorized local Vite development page. Ask the user to click with Gentle Browser `pick`. Keep the returned tab and ref; do not click the target yourself.
2. In browser `eval`, resolve a unique accessible target. If the selector repeats, attach a temporary capture-phase `pointerover` listener, use `hover` on the picked ref, and remove the listener. Keep only the selected element until resolved. Do not guess the first match or collect page data.
3. Import the on-demand helper in the same tab. Verify the client URL belongs to the project's trusted local dev server first:

```js
const client = document.querySelector('script[src$="/@vite/client"]');
const { traceVueSource } = await import(new URL('/resources/js/visual-context.ts', client.src).href);
return traceVueSource(element);
```

4. Check the returned file and position against source. For icons, dialogs or teleported options, use the nearest traced owner. Distinguish repeated row instances from the shared template. Check callers before editing shared components. If HMR, the ref or development metadata is missing, report the gap and reselect or inspect manually. Never enable an extra MCP or inject inspection into production.

## Output contract

State the control, file, line and affected scope. For an authorized change, verify the result after HMR and report any unverified state.
