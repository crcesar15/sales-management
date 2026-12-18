<script setup lang="ts">
import { shallowRef, useTemplateRef, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import type { SidebarMenuItem } from "../Types/menu";
import AppUserMenu from "./AppUserMenu.vue";

const { open, items, isActiveRoute } = defineProps<{
  open: boolean;
  items: SidebarMenuItem[];
  isActiveRoute: (item: SidebarMenuItem) => boolean;
}>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();
const accountGroup = Symbol("account");
const expandedGroup = shallowRef<string | typeof accountGroup>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const closeControl = useTemplateRef<HTMLButtonElement>("closeControl");
const scrollArea = useTemplateRef<HTMLElement>("scrollArea");

watch(() => open, (visible) => {
  if (!visible) {
    dialog.value?.close();
    return;
  }
  expandedGroup.value = items.find((item) => item.items?.some(isActiveRoute))?.key;
  dialog.value?.showModal();
  closeControl.value?.focus();
  if (scrollArea.value) scrollArea.value.scrollTop = 0;
}, { flush: "post" });

function toggleGroup(key: string | typeof accountGroup): void {
  expandedGroup.value = expandedGroup.value === key ? undefined : key;
}

function closeOnBackdrop(event: MouseEvent): void {
  const panel = dialog.value;
  if (!panel || event.target !== panel) return;
  const bounds = panel.getBoundingClientRect();
  if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
    emit("close");
  }
}

function keepTabInside(event: KeyboardEvent): void {
  if (event.key !== "Tab" || !dialog.value) return;
  const controls = Array.from(dialog.value.querySelectorAll<HTMLElement>('button:not([disabled]), a[href]'))
    .filter((element) => element.getClientRects().length > 0);
  const first = controls[0];
  const last = controls.at(-1);
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last?.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first?.focus();
  }
}
</script>

<template>
  <dialog
    id="app-more-menu"
    ref="dialog"
    class="more-sheet"
    aria-labelledby="app-more-title"
    aria-modal="true"
    @cancel.prevent="emit('close')"
    @click="closeOnBackdrop"
    @keydown="keepTabInside"
  >
    <div class="more-heading">
      <h2 id="app-more-title">{{ t('More') }}</h2>
      <button ref="closeControl" type="button" class="more-close" :aria-label="t('Close navigation')" @click="emit('close')">
        <i class="fa fa-times" aria-hidden="true" />
      </button>
    </div>
    <div ref="scrollArea" class="more-scroll" tabindex="-1">
      <ul v-if="items.length" class="more-items">
        <li v-for="item in items" :key="item.key">
          <template v-if="item.items">
            <button
              type="button"
              class="more-row more-group"
              :aria-expanded="expandedGroup === item.key"
              :aria-controls="`more-group-${item.key}`"
              @click="toggleGroup(item.key)"
            >
              <i :class="item.icon" aria-hidden="true" />
              <span>{{ item.label }}</span>
              <i class="fa fa-chevron-down more-chevron" aria-hidden="true" />
            </button>
            <ul v-show="expandedGroup === item.key" :id="`more-group-${item.key}`" class="more-children">
              <li v-for="child in item.items" :key="child.key">
                <Link
                  :href="child.routeUrl ?? ''"
                  class="more-row"
                  :aria-current="isActiveRoute(child) ? 'page' : undefined"
                  @click="emit('close')"
                >
                  <i :class="child.icon" aria-hidden="true" />
                  {{ child.label }}
                </Link>
              </li>
            </ul>
          </template>
          <Link
            v-else
            :href="item.routeUrl ?? ''"
            class="more-row"
            :aria-current="isActiveRoute(item) ? 'page' : undefined"
            @click="emit('close')"
          >
            <i :class="item.icon" aria-hidden="true" />
            {{ item.label }}
          </Link>
        </li>
      </ul>
      <AppUserMenu
        v-if="open"
        inline
        :inline-expanded="expandedGroup === accountGroup"
        :class="{ 'more-account': items.length }"
        @toggle-inline="toggleGroup(accountGroup)"
        @select="emit('close')"
      />
    </div>
  </dialog>
</template>

<style scoped>
.more-sheet[open] {
  display: flex;
  flex-direction: column;
  position: fixed;
  inset: auto 0 0;
  width: 100%;
  max-width: none;
  max-height: min(40rem, 100dvh - max(env(safe-area-inset-top), 1rem));
  margin: 0;
  padding: 0 max(1rem, env(safe-area-inset-right)) env(safe-area-inset-bottom) max(1rem, env(safe-area-inset-left));
  overflow: hidden;
  border: 1px solid var(--surface-border);
  border-radius: 1rem 1rem 0 0;
  background: var(--surface-overlay);
  color: var(--text-color);
}

.more-sheet::backdrop { background: var(--maskbg); }

.more-heading {
  display: flex;
  flex: none;
  align-items: center;
  justify-content: space-between;
  padding-block: .5rem;
  border-bottom: 1px solid var(--surface-border);
}

.more-heading h2 { margin: 0; font-size: 1.125rem; }

.more-scroll {
  min-height: 0;
  overflow: auto;
  overscroll-behavior: contain;
  padding-block: .5rem;
}

.more-items, .more-children { list-style: none; margin: 0; padding: 0; }
.more-children { padding-inline-start: 1rem; }
.more-row, .more-close {
  display: flex;
  align-items: center;
  min-height: 44px;
  border-radius: var(--p-content-border-radius);
  border: 0;
  background: transparent;
  color: inherit;
  cursor: pointer;
}
.more-close { min-width: 44px; justify-content: center; }
.more-row { width: 100%; gap: .75rem; padding: .5rem; text-align: start; text-decoration: none; }
.more-row > i:first-child { width: 1.25rem; text-align: center; }
.more-group { font-weight: 600; }
.more-chevron { margin-inline-start: auto; font-size: .75rem; }
.more-group[aria-expanded="true"] .more-chevron { transform: rotate(180deg); }
.more-row:hover, .more-close:hover { background: var(--surface-hover); }
.more-row:focus-visible, .more-close:focus-visible { outline: 2px solid var(--primary-color); outline-offset: -2px; }
.more-row[aria-current] {
  border-inline-start: 3px solid var(--primary-color);
  background: var(--p-highlight-background);
  font-weight: 700;
}
.more-account { margin-top: .5rem; padding-top: .5rem; border-top: 1px solid var(--surface-border); }
</style>
