<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { PaymentReplacementHistory } from "@app-types/sales-order-types";

const { entries, afterClose = false } = defineProps<{ entries: PaymentReplacementHistory[]; afterClose?: boolean }>();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const label = computed(() => afterClose
  ? t('Corrections after closing ({count})', { count: entries.length })
  : t(entries.length === 1 ? 'View 1 collection correction' : 'View {count} collection corrections', { count: entries.length }));
// Keep the historical values as stored. Current precision does not govern corrections.
const money = (amount: string | null) => amount === null ? "—" : `${currencyCode} ${amount}`;
</script>

<template>
  <details v-if="entries.length" class="group/collection-corrections min-w-0 text-sm">
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded font-semibold text-primary wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
      <i aria-hidden="true" class="fa fa-chevron-right shrink-0 group-open/collection-corrections:rotate-90" />
      {{ label }}
    </summary>
    <p v-if="afterClose" class="mt-0 mb-2 text-surface-600 dark:text-surface-300">{{ t('These corrections did not change the recorded close.') }}</p>
    <ol role="list" class="m-0 list-none divide-y divide-surface-200 border-t border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="entry in entries" :key="entry.operation_id" class="min-w-0 py-2 wrap-anywhere">
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1">
          <div class="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1">
            <span class="font-semibold">{{ t('Sale #{id}', { id: entry.sales_order_id }) }}</span>
            <span aria-hidden="true">·</span>
            <span class="sr-only">{{ t('Amount received before correction') }}</span>
            <span class="tabular-nums">{{ money(entry.previous_received_amount) }}</span>
            <span aria-hidden="true">→</span>
            <span class="sr-only">{{ t('Amount received after correction') }}</span>
            <strong class="tabular-nums">{{ money(entry.received_amount) }}</strong>
          </div>
          <Link
            :href="route('sales-orders.show', entry.sales_order_id)" :aria-label="t('View sale #{id}', { id: entry.sales_order_id })"
            class="inline-flex min-h-11 items-center rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
          >{{ t('View sale') }}</Link>
        </div>
        <details class="min-w-0">
          <summary class="flex min-h-11 cursor-pointer items-center rounded text-surface-600 underline wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary dark:text-surface-300">
            {{ t('View reason and evidence') }}
          </summary>
          <dl class="mt-0 mb-2 grid gap-x-4 gap-y-1 border-s border-surface-200 ps-3 dark:border-surface-700 sm:grid-cols-[auto_minmax(0,1fr)] [&>dd]:m-0 [&>dt]:font-medium">
            <dt>{{ t('Reason') }}</dt><dd class="whitespace-pre-wrap">{{ entry.reason }}</dd>
            <dt>{{ t('Correction evidence') }}</dt><dd class="whitespace-pre-wrap">{{ entry.evidence }}</dd>
            <dt>{{ t('Corrected by') }}</dt><dd>{{ entry.actor_name ?? t('User #{id}', { id: entry.actor_id }) }}</dd>
            <dt v-if="entry.registered_at">{{ t('Correction registered at') }}</dt>
            <dd v-if="entry.registered_at"><time :datetime="entry.registered_at">{{ formatDatetimeWithOffset(entry.registered_at) }}</time></dd>
            <dt>{{ t('References') }}</dt>
            <dd>{{ t('Receipt #{id}', { id: entry.receipt_id }) }} · {{ t('Payment #{id}', { id: entry.payment_id }) }} → {{ t('Payment #{id}', { id: entry.replacement_payment_id }) }}</dd>
          </dl>
        </details>
      </li>
    </ol>
  </details>
</template>
