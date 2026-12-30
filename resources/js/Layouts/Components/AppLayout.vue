<script setup lang="ts">
import { onMounted, onUnmounted, shallowRef } from "vue";
import Toast from "primevue/toast";
import { trackAdminReturn } from "../Composables/useAdminReturn";
import { navigationMode, useLayout } from "./Composables/useLayout";
import AppBottomNavigation from "./AppBottomNavigation.vue";
import AppFooter from "./AppFooter.vue";
import AppSidebar from "./AppSidebar.vue";

trackAdminReturn();

const { isSidebarCollapsed } = useLayout();
const mode = shallowRef(navigationMode(window.innerWidth));

function updateMode(): void {
  mode.value = navigationMode(window.innerWidth);
}

onMounted(() => window.addEventListener("resize", updateMode));
onUnmounted(() => window.removeEventListener("resize", updateMode));
</script>

<template>
  <div class="layout-wrapper" :class="{ 'layout-sidebar-collapsed': mode === 'wide' && isSidebarCollapsed }">
    <AppSidebar v-if="mode !== 'mobile'" :mode="mode" />
    <div class="layout-main-container">
      <div class="layout-main has-[>.admin-form-page]:flex has-[>.admin-form-page]:flex-col">
        <slot />
      </div>
      <AppFooter />
    </div>
    <AppBottomNavigation v-if="mode === 'mobile'" />
  </div>
  <Toast position="top-center" />
</template>
