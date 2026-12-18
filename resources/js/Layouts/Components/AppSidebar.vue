<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { useAuth } from "@/Composables/useAuth";
import { useLayout, type NavigationMode } from "./Composables/useLayout";
import { useMenuItems } from "../Composables/useMenuItems";
import AppUserMenu from "./AppUserMenu.vue";

const { mode } = defineProps<{ mode: NavigationMode }>();
const { t } = useI18n();
const page = usePage();
const { getSetting } = useAuth();
const { isSidebarCollapsed, toggleSidebar } = useLayout();
const { directMenuItems, groupedMenuItems, isActiveRoute, isActiveGroup } = useMenuItems();
const businessName = computed(() => getSetting("general", "business_name", "My Store") ?? "My Store");
const railExpanded = shallowRef(false);
const groupChoice = shallowRef<string | undefined>();
const groupOverlay = shallowRef<string>();
const overlayTrigger = shallowRef<HTMLButtonElement>();
const sidebar = useTemplateRef<HTMLElement>("sidebar");
const expandControl = useTemplateRef<HTMLButtonElement>("expandControl");
const overlayClose = useTemplateRef<HTMLButtonElement>("overlayClose");
const hint = shallowRef<{ label: string; top: number }>();

const compact = computed(() => mode === "rail" ? !railExpanded.value : isSidebarCollapsed.value);
const inlineGroup = computed(() => groupChoice.value ?? groupedMenuItems.value.find(isActiveGroup)?.key);
const overlayGroup = computed(() => groupedMenuItems.value.find((item) => item.key === groupOverlay.value));
const transientOpen = computed(() => railExpanded.value || Boolean(groupOverlay.value));
const expandLabel = computed(() => {
  if (mode === "rail" && railExpanded.value) return t("Close navigation");
  return compact.value ? t("Expand sidebar") : t("Collapse sidebar");
});

function showHint(event: Event, label: string | undefined): void {
  if (!compact.value || transientOpen.value || !label) return;
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
  hint.value = { label, top: rect.top + rect.height / 2 };
}

function hideHint(): void {
  hint.value = undefined;
}

function closeTransient(restoreFocus = true): void {
  const trigger = railExpanded.value ? expandControl.value : overlayTrigger.value;
  railExpanded.value = false;
  groupOverlay.value = undefined;
  overlayTrigger.value = undefined;
  hideHint();
  if (restoreFocus && trigger?.isConnected) trigger.focus();
}

function toggleNavigation(): void {
  if (mode === "wide") {
    closeTransient(false);
    toggleSidebar();
  } else if (railExpanded.value) {
    closeTransient();
  } else {
    closeTransient(false);
    groupChoice.value = undefined;
    railExpanded.value = true;
  }
}

function toggleGroup(event: MouseEvent, key: string): void {
  if (!compact.value) {
    groupChoice.value = inlineGroup.value === key ? "" : key;
    return;
  }
  if (groupOverlay.value === key) {
    closeTransient();
    return;
  }
  hideHint();
  overlayTrigger.value = event.currentTarget as HTMLButtonElement;
  groupOverlay.value = key;
  void nextTick(() => overlayClose.value?.focus());
}

function onOutsideClick(event: MouseEvent): void {
  if (!transientOpen.value || !(event.target instanceof Element)) return;
  if (!sidebar.value?.contains(event.target) && !event.target.closest(".app-user-menu-popup")) closeTransient();
}

function onEscape(event: KeyboardEvent): void {
  if (event.key !== "Escape" || event.defaultPrevented) return;
  if (transientOpen.value) {
    event.preventDefault();
    closeTransient();
  } else {
    hideHint();
  }
}

function onResize(): void {
  closeTransient();
}

watch(() => page.url, () => {
  groupChoice.value = undefined;
  closeTransient(false);
});
watch(overlayGroup, (group) => {
  if (!group && groupOverlay.value) closeTransient();
});

onMounted(() => {
  document.addEventListener("click", onOutsideClick);
  document.addEventListener("keydown", onEscape);
  window.addEventListener("resize", onResize);
});
onUnmounted(() => {
  document.removeEventListener("click", onOutsideClick);
  document.removeEventListener("keydown", onEscape);
  window.removeEventListener("resize", onResize);
});
</script>

<template>
  <aside
    id="app-sidebar"
    ref="sidebar"
    class="layout-sidebar"
    :class="{ 'sidebar-collapsed': compact, 'sidebar-rail-expanded': railExpanded }"
  >
    <div class="sidebar-header">
      <Link v-if="!compact" :href="route('home')" class="logo-link min-w-0" :title="businessName" @click="closeTransient()">
        <span class="logo-text truncate uppercase">{{ businessName }}</span>
      </Link>
      <button
        ref="expandControl"
        type="button"
        class="sidebar-collapse-btn"
        :aria-label="expandLabel"
        :aria-expanded="!compact"
        aria-controls="app-sidebar-navigation"
        @pointerenter="showHint($event, expandLabel)"
        @pointerleave="hideHint"
        @focus="showHint($event, expandLabel)"
        @blur="hideHint"
        @click="toggleNavigation"
      >
        <i :class="railExpanded ? 'fa fa-times' : 'fa fa-bars'" aria-hidden="true" />
      </button>
    </div>

    <nav id="app-sidebar-navigation" class="sidebar-menu" :aria-label="t('Main navigation')" @scroll="hideHint">
      <div class="sidebar-direct-links">
        <Link
          v-for="item in directMenuItems"
          :key="item.key"
          :href="item.routeUrl ?? ''"
          class="menu-item"
          :aria-current="isActiveRoute(item) ? 'page' : undefined"
          @pointerenter="showHint($event, item.label)"
          @pointerleave="hideHint"
          @focus="showHint($event, item.label)"
          @blur="hideHint"
          @click="closeTransient()"
        >
          <span class="menu-icon" :class="item.icon" aria-hidden="true" />
          <span class="menu-label">{{ item.label }}</span>
        </Link>
      </div>

      <div v-for="item in groupedMenuItems" :key="item.key" class="sidebar-group">
        <button
          type="button"
          class="menu-item menu-parent"
          :class="{ 'active-group': isActiveGroup(item) }"
          :aria-expanded="compact ? groupOverlay === item.key : inlineGroup === item.key"
          :aria-controls="!compact || groupOverlay === item.key ? `sidebar-group-${item.key}` : undefined"
          @pointerenter="showHint($event, item.label)"
          @pointerleave="hideHint"
          @focus="showHint($event, item.label)"
          @blur="hideHint"
          @click="toggleGroup($event, item.key)"
        >
          <span class="menu-icon" :class="item.icon" aria-hidden="true" />
          <span class="menu-label">{{ item.label }}</span>
          <span v-if="!compact" class="fa fa-chevron-down menu-chevron" aria-hidden="true" />
        </button>
        <ul v-if="!compact" v-show="inlineGroup === item.key" :id="`sidebar-group-${item.key}`" class="sidebar-group-links">
          <li v-for="child in item.items" :key="child.key">
            <Link
              :href="child.routeUrl ?? ''"
              class="menu-item"
              :aria-current="isActiveRoute(child) ? 'page' : undefined"
              @click="closeTransient()"
            >
              <span class="menu-icon" :class="child.icon" aria-hidden="true" />
              <span class="menu-label">{{ child.label }}</span>
            </Link>
          </li>
        </ul>
      </div>

      <div v-if="overlayGroup" :id="`sidebar-group-${overlayGroup.key}`" class="sidebar-group-overlay">
        <div class="sidebar-overlay-heading">
          <span>{{ overlayGroup.label }}</span>
          <button ref="overlayClose" type="button" class="sidebar-collapse-btn" :aria-label="t('Close navigation')" @click="closeTransient()">
            <i class="fa fa-times" aria-hidden="true" />
          </button>
        </div>
        <ul class="sidebar-group-links">
          <li v-for="item in overlayGroup.items" :key="item.key">
            <Link
              :href="item.routeUrl ?? ''"
              class="menu-item"
              :aria-current="isActiveRoute(item) ? 'page' : undefined"
              @click="closeTransient()"
            >
              <span class="menu-icon" :class="item.icon" aria-hidden="true" />
              {{ item.label }}
            </Link>
          </li>
        </ul>
      </div>
    </nav>

    <div class="sidebar-user">
      <AppUserMenu :compact="compact" @show-hint="showHint" @hide-hint="hideHint" />
    </div>
    <span v-if="hint" class="sidebar-tooltip" role="tooltip" :style="{ top: `${hint.top}px` }">{{ hint.label }}</span>
  </aside>
</template>
