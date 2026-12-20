<script setup lang="ts">
import { Card } from "primevue";
import { watch, useTemplateRef } from "vue";
import { useI18n } from "vue-i18n";

const compact = defineModel<boolean>("compact", { required: true });

const { t } = useI18n();
const content = useTemplateRef<HTMLElement>("content");

// Match the table's 46rem container breakpoint, including sidebar changes.
watch(content, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => {
    compact.value = entry.contentRect.width < 46 * parseFloat(getComputedStyle(document.documentElement).fontSize);
  });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
</script>

<template>
  <Card class="min-w-0 border border-surface-200 shadow-none! dark:border-surface-700">
    <template #title><h2 id="reception-products-title" class="text-xl font-semibold">{{ t("Products") }}</h2></template>
    <template #content>
      <div ref="content">
        <slot />
      </div>
      <slot name="closing" />
      <slot name="save" />
    </template>
  </Card>
</template>
