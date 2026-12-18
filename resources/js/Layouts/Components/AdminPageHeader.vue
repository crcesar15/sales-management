<script setup lang="ts">
import { useTemplateRef } from "vue";
import { Button } from "primevue";
import { useI18n } from "vue-i18n";
import { useAdminReturn } from "../Composables/useAdminReturn";

defineProps<{
  title: string;
  titleId?: string;
  description?: string;
  navigationDisabled?: boolean;
  mayLeave?: () => boolean;
}>();

defineSlots<{ actions?(): unknown }>();

const { t } = useI18n();
const { canGoBack, listUrl, returnToOrigin, viewList } = useAdminReturn();
const heading = useTemplateRef<HTMLHeadingElement>("heading");

defineExpose({ focus: () => heading.value?.focus() });
</script>

<template>
  <div class="admin-page-header flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-2">
    <div class="min-w-0">
      <h1 :id="titleId" ref="heading" tabindex="-1" class="m-0 wrap-anywhere text-2xl font-bold">{{ title }}</h1>
      <p v-if="description" class="mb-0 mt-1 text-surface-600 dark:text-surface-300">{{ description }}</p>
    </div>
    <div v-if="canGoBack || listUrl || $slots.actions" class="flex min-w-0 flex-wrap items-center gap-2">
      <Button v-if="canGoBack" type="button" severity="secondary" text icon="fa fa-arrow-left" :label="t('Go back')" :disabled="navigationDisabled" @click="returnToOrigin(mayLeave)" />
      <Button v-if="listUrl" type="button" severity="secondary" outlined :label="t('View list')" :disabled="navigationDisabled" @click="viewList" />
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
@media (width < 768px) {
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
