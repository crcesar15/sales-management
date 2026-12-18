import { findTraceFromElement, findTraceFromVNode } from "vite-plugin-vue-inspector/client/listeners";
import type { ComponentInternalInstance } from "vue";

// Loaded on demand from Vite, never imported by either application entry point.
export function traceVueSource(element: Element) {
  let trace = findTraceFromElement(element);
  // PrimeVue can render an internal node or teleport content away from the caller.
  const node = element as Element & { __vueParentComponent?: ComponentInternalInstance };
  for (let owner = node.__vueParentComponent; !trace && owner; owner = owner.parent ?? undefined) {
    trace = findTraceFromVNode(owner.vnode, element);
  }
  if (!trace) return null;

  const [file, line, column] = trace.pos;
  return { file, line, column };
}
