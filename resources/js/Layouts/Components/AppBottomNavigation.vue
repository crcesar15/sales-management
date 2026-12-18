<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { useUserPreferences } from "@composables/useUserPreferences";
import { useMenuItems } from "../Composables/useMenuItems";
import AppMoreMenu from "./AppMoreMenu.vue";

const { t } = useI18n();
const page = usePage();
const { migrateLegacyThemePreference } = useUserPreferences();
const { shortcuts, remainingItems, isActiveRoute, isActiveGroup } = useMenuItems();
const moreOpen = shallowRef(false);
const moreTrigger = useTemplateRef<HTMLButtonElement>("moreTrigger");
const moreActive = computed(() => remainingItems.value.some((item) => isActiveRoute(item) || isActiveGroup(item)));

function closeMore(): void {
  if (!moreOpen.value) return;
  moreOpen.value = false;
  void nextTick(() => moreTrigger.value?.focus());
}

watch(() => page.url, closeMore);
onMounted(() => {
  migrateLegacyThemePreference();
  window.addEventListener("resize", closeMore);
});
onUnmounted(() => window.removeEventListener("resize", closeMore));
</script>

<template>
  <nav class="layout-bottom-navigation" :aria-label="t('Main navigation')">
    <Link
      v-for="item in shortcuts"
      :key="item.key"
      :href="item.routeUrl ?? ''"
      class="bottom-destination"
      :aria-current="isActiveRoute(item) ? 'page' : undefined"
    >
      <i :class="item.icon" aria-hidden="true" />
      <span>{{ item.label }}</span>
    </Link>
    <button
      ref="moreTrigger"
      type="button"
      class="bottom-destination"
      aria-haspopup="dialog"
      aria-controls="app-more-menu"
      :aria-expanded="moreOpen"
      :aria-current="moreActive ? 'true' : undefined"
      @click="moreOpen = true"
    >
      <i class="fa fa-ellipsis" aria-hidden="true" />
      <span>{{ t('More') }}</span>
    </button>
  </nav>
  <AppMoreMenu :open="moreOpen" :items="remainingItems" :is-active-route="isActiveRoute" @close="closeMore" />
</template>