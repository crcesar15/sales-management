<script setup lang="ts">
import { useId } from "vue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { PaymentReplacementHistory } from "@app-types/sales-order-types";

const { corrections } = defineProps<{ corrections: PaymentReplacementHistory[] }>();
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const headingId = useId();
// History supplies exact stored amounts but no per-entry precision. Do not use today's precision.
const money = (amount: string | null) => amount === null ? "—" : `${currencyCode} ${amount}`;
</script>

<template>
  <section v-if="corrections.length" :aria-labelledby="headingId" class="min-w-0 border-t border-surface-300 pt-4 dark:border-surface-700">
    <h3 :id="headingId" class="mb-2 text-xl font-semibold">{{ t('Payment amount corrections') }}</h3>
    <ol role="list" class="m-0 list-none divide-y divide-surface-300 p-0 dark:divide-surface-700">
      <li v-for="entry in corrections" :key="entry.operation_id" class="grid min-w-0 gap-2 py-3 wrap-anywhere">
        <h4 class="m-0 font-semibold">
          {{ t('Receipt #{id}', { id: entry.receipt_id }) }} · {{ t('Amount correction {version}', { version: entry.version }) }}
        </h4>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t('Sale #{id}', { id: entry.sales_order_id }) }} · {{ t(entry.mode === 'historical' ? 'Historical amount correction' : 'Open-shift amount correction') }}
        </p>
        <dl class="m-0 grid gap-x-4 gap-y-1 sm:grid-cols-[auto_minmax(0,1fr)] [&>dd]:m-0 [&>dd]:mb-2 [&>dt]:font-medium sm:[&>dd]:mb-0">
          <dt>{{ t('Amount received before correction') }}</dt>
          <dd class="tabular-nums">{{ t('Payment #{id}', { id: entry.payment_id }) }} · {{ money(entry.previous_received_amount) }}</dd>
          <dt>{{ t('Amount received after correction') }}</dt>
          <dd class="tabular-nums">{{ t('Payment #{id}', { id: entry.replacement_payment_id }) }} · {{ money(entry.received_amount) }}</dd>
          <dt>{{ t('Reason') }}</dt><dd class="whitespace-pre-wrap">{{ entry.reason }}</dd>
          <dt>{{ t('Correction evidence') }}</dt><dd class="whitespace-pre-wrap">{{ entry.evidence }}</dd>
          <dt>{{ t('Corrected by') }}</dt><dd>{{ entry.actor_name ?? t('User #{id}', { id: entry.actor_id }) }}</dd>
          <dt v-if="entry.registered_at">{{ t('Correction registered at') }}</dt>
          <dd v-if="entry.registered_at"><time :datetime="entry.registered_at">{{ formatDatetimeWithOffset(entry.registered_at) }}</time></dd>
        </dl>
      </li>
    </ol>
  </section>
</template>
