<script setup lang="ts">
import { useId } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import type { SalesReceipt, SalesReceiptDocumentation } from "@/Types/sales-order-types";

defineProps<{
  saleId: number;
  receipt: SalesReceipt;
  documentation: SalesReceiptDocumentation;
  collectionNumber?: number;
}>();
const { t } = useI18n();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const prefix = useId();
const id = (suffix: string) => `${prefix}-${suffix}`;
</script>

<template>
  <section :aria-labelledby="id('heading')" class="mt-4 flex min-w-0 flex-col gap-3 border-t border-surface-200 pt-4 dark:border-surface-700">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
      <h3 :id="id('heading')" class="m-0 text-base font-semibold wrap-anywhere">{{ collectionNumber === undefined ? t('QR documentation for collection #{id}', { id: receipt.id }) : t('QR documentation for collection {number}', { number: collectionNumber }) }}</h3>
    </div>
    <p class="m-0 text-sm text-surface-600 wrap-anywhere dark:text-surface-300">
      <span class="font-semibold">{{ t("Original reference") }}:</span> {{ receipt.reference || t("Not provided") }}
    </p>
    <ol v-if="documentation.corrections.length" class="m-0 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
      <li v-for="item in documentation.corrections" :key="item.id" class="flex min-w-0 flex-col gap-1 py-2 wrap-anywhere">
        <p class="m-0 font-semibold">{{ t("Documentary correction {version}", { version: item.version }) }}: {{ item.reference }}</p>
        <p class="m-0 whitespace-pre-wrap text-sm">{{ item.reason }}</p>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ item.actor_name ?? t("Unknown user") }} · {{ formatDatetimeWithOffset(item.created_at) }}</p>
        <a
          :href="route('sales-orders.receipts.document-corrections.proof', [saleId, receipt.id, item.id])"
          class="inline-flex min-h-11 items-center gap-2 self-start rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        ><i class="fa fa-download" aria-hidden="true" /> {{ t("Download proof for documentary correction {version}", { version: item.version }) }}</a>
      </li>
    </ol>
  </section>
</template>
