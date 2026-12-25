<script setup lang="ts">
import { computed, onUnmounted, ref, useTemplateRef } from "vue";
import { Button } from "primevue";
import { useI18n } from "vue-i18n";
import { useAdminReturn } from "../Composables/useAdminReturn";

const props = defineProps<{
  title: string;
  compactTitle?: string;
  titleId?: string;
  description?: string;
  navigationDisabled?: boolean;
  strongerListContrast?: boolean;
  mayLeave?: () => boolean;
}>();

defineSlots<{ actions?(): unknown }>();

const { t } = useI18n();
const { canGoBack, listUrl, returnToOrigin, viewList } = useAdminReturn();
const heading = useTemplateRef<HTMLHeadingElement>("heading");

const mobile = window.matchMedia("(width < 768px)");
const isMobile = ref(mobile.matches);
const compact = computed(() => props.compactTitle && isMobile.value);
function updateWidth() {
  isMobile.value = mobile.matches;
}
mobile.addEventListener("change", updateWidth);
onUnmounted(() => mobile.removeEventListener("change", updateWidth));

defineExpose({ focus: () => heading.value?.focus() });
</script>

<template>
  <div :class="{ 'compact-task': compact }" class="admin-page-header flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-2">
    <div class="min-w-0">
      <h1 :id="titleId" ref="heading" tabindex="-1" class="m-0 wrap-anywhere text-2xl font-bold">{{ compact ? compactTitle : title }}</h1>
      <p v-if="description" class="mb-0 mt-1 text-surface-600 dark:text-surface-300">{{ description }}</p>
    </div>
    <div v-if="canGoBack || listUrl || $slots.actions" :class="{ 'compact-actions': compact }" class="flex min-w-0 flex-wrap items-center gap-2">
      <Button v-if="canGoBack" class="compact-return" type="button" severity="secondary" text icon="fa fa-arrow-left" :label="compact ? undefined : t('Go back')" :aria-label="t('Go back')" :disabled="navigationDisabled" @click="returnToOrigin(mayLeave)" />
      <Button
        v-if="listUrl" class="compact-list" :class="{ 'list-text-contrast': strongerListContrast }" type="button" severity="secondary" outlined
        :icon="compact ? 'fa fa-list' : undefined" :label="compact ? undefined : t('View list')" :aria-label="t('View list')" :disabled="navigationDisabled" @click="viewList" />
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
@media (width >= 768px) {
  .list-text-contrast:where(html:not(.app-dark) *) {
    --p-button-outlined-secondary-color: var(--p-surface-600);
  }
}

@media (width < 768px) {
  .compact-task {
    flex-wrap: nowrap;
    justify-content: flex-start;
    gap: 0;
  }
  .compact-task h1 {
    font-size: 1.25rem;
    line-height: 1.3;
    letter-spacing: -.04em;
  }
  .compact-task .p-button {
    flex: none;
    width: 44px;
    height: 44px;
    padding: 0;
  }
  .compact-actions { display: contents; }
  .compact-actions .compact-return {
    order: -1;
    margin-inline-start: -.75rem;
  }
  .compact-actions .compact-list { margin-inline-start: auto; }
  .admin-page-header {
    position: sticky;
    top: 0;
    z-index: 5;
    padding-block: max(.5rem, env(safe-area-inset-top)) .5rem;
    background: var(--surface-ground);
    border-block-end: 1px solid var(--surface-border);
  }
}
</style>
