<script setup lang="ts">
import { Button, Dialog } from "primevue";
import { useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { SalesOrderHandoverPreview } from "@/Types/sales-order-types";
import FulfillmentAllocationList from "./FulfillmentAllocationList.vue";

const props = defineProps<{
  saleId: number;
  preview: SalesOrderHandoverPreview | null;
  rejection: string | null;
  processing?: boolean;
}>();
const emit = defineEmits<{ confirm: []; regenerate: []; "after-hide": [] }>();
const visible = defineModel<boolean>("visible", { required: true });
const { t, te } = useI18n();
const reviewHeading = useTemplateRef<HTMLHeadingElement>("reviewHeading");

watch(() => props.preview, () => {
  if (visible.value) reviewHeading.value?.focus();
}, { flush: "post" });
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="`${t('Product Handover')} #${saleId}`"
    :draggable="false"
    :close-on-escape="!processing"
    :close-button-props="{
      severity: 'secondary', text: true, rounded: true, class: 'min-h-11 min-w-11',
      'aria-label': t('Close'), disabled: processing,
    }"
    class="max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-3xl"
    content-class="min-h-0 overscroll-contain"
    :pt="{ footer: { class: 'border-t border-surface-200 !pt-3 dark:border-surface-700' } }"
    @after-hide="emit('after-hide')"
  >
    <h2 ref="reviewHeading" tabindex="-1" autofocus class="m-0 text-xl font-semibold">
      {{ t("Handover preview") }}
    </h2>
    <div role="alert">
      <div
        v-if="!preview"
        class="mt-3 flex items-start gap-3 rounded-lg border border-surface-300 bg-surface-50 p-3 wrap-anywhere dark:border-surface-700 dark:bg-surface-800"
      >
        <i class="fa fa-triangle-exclamation mt-1.5 text-amber-700 dark:text-amber-300" aria-hidden="true" />
        <div class="min-w-0">
          <p class="m-0 font-semibold">
            {{ rejection ? (te(rejection) ? t(rejection) : rejection) : t("The handover list is no longer available. Generate a new list.") }}
          </p>
          <p v-if="rejection" class="m-0 mt-1">
            {{ t("No products were handed over or deducted from stock.") }}
            {{ t("Generate a new list and review the updated allocations.") }}
          </p>
        </div>
      </div>
    </div>
    <template v-if="preview">
      <p class="m-0 mt-1 text-surface-600 dark:text-surface-400">
        {{ t("Review the allocated stock before confirming handover.") }}
        {{ t("The preview does not reserve stock.") }}
      </p>
      <div class="mt-4">
        <FulfillmentAllocationList :allocations="preview.allocations" administration />
      </div>
      <p class="m-0 mt-4 text-surface-600 dark:text-surface-400">
        {{ t("Confirming records the handover and deducts the listed stock. It does not record a payment.") }}
      </p>
    </template>
    <template #footer>
      <div class="@container w-full">
        <div class="flex flex-col gap-2 @md:flex-row @md:justify-end">
          <Button type="button" :label="t('Cancel')" severity="secondary" outlined class="min-h-11" :disabled="processing" @click="visible = false" />
          <Button
            type="button"
            :label="preview ? t('Confirm Handover') : t('Regenerate Handover List')"
            class="min-h-11"
            :disabled="processing"
            :loading="processing"
            @click="preview ? emit('confirm') : emit('regenerate')"
          />
        </div>
      </div>
    </template>
  </Dialog>
</template>
