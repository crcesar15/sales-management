<script setup lang="ts">
import { computed, useTemplateRef } from "vue";
import { Button, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { formatSaleAmount, saleDecimal } from "@/Utils/salesOrderTotals";
import type { PaymentAnnulmentOffer, PaymentReplacementHistory as ReplacementEntry, SalesOrderPayment, SalesReceipt } from "@app-types/sales-order-types";
import PaymentReplacementHistory from "../Components/PaymentReplacementHistory.vue";
import PaymentAnnulment from "./PaymentAnnulment.vue";

const { saleId, receipt, collectionNumber, originalPayment, correction, annulledLabel, annulmentOffer } = defineProps<{
  saleId: number;
  receipt: SalesReceipt;
  collectionNumber?: number;
  originalPayment?: SalesOrderPayment;
  correction?: { currentPayment: SalesOrderPayment; entries: ReplacementEntry[] };
  annulledLabel?: string;
  annulmentOffer?: PaymentAnnulmentOffer;
}>();
const details = useTemplateRef<HTMLElement>("details");
const annulment = useTemplateRef<InstanceType<typeof PaymentAnnulment>>("annulment");
const { t } = useI18n();
const collectionLabel = computed(() => collectionNumber === undefined
  ? t('Receipt #{id}', { id: receipt.id })
  : t('Collection {number}', { number: collectionNumber }));
const { currencyCode } = useCurrencyFormatter();
const { formatDateOnly, formatZonedDatetime } = useDatetimeFormatter();
const money = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, receipt.monetary_precision);
const instant = (value?: string | null) => value ? formatZonedDatetime(value, "UTC", "YYYY-MM-DD HH:mm:ss") : "—";
const id = (value?: number | null) => value == null ? "—" : `#${value}`;
const method = computed(() => {
  const labels: Record<string, string> = { cash: "Cash", qr: "QR", credit_card: "Credit Card", transfer: "Transfer" };
  return t(labels[receipt.payment_method] ?? receipt.payment_method);
});
const payment = computed(() => correction?.currentPayment ?? originalPayment);
const received = computed(() => correction ? correction.currentPayment.exact.received_amount : receipt.received_amount);
const applied = computed(() => correction ? correction.currentPayment.exact.amount : receipt.applied_amount ?? originalPayment?.exact.amount);
const annulLabel = computed(() => collectionNumber === undefined
  ? t('Annul payment #{id}', { id: originalPayment?.id })
  : t('Annul collection {number}', { number: collectionNumber }));

function openAnnulment(event: MouseEvent) {
  const trigger = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
  annulment.value?.open(trigger, () => details.value);
}

const showApplied = computed(() => (correction || !annulledLabel) && applied.value != null
  && (received.value == null || !saleDecimal(applied.value).equals(saleDecimal(received.value))));
const originalFacts = computed(() => [
  ["Amount applied", money(receipt.applied_amount ?? originalPayment?.exact.amount)],
  ["Amount received", money(receipt.received_amount)],
  ["Collection rounding", money(receipt.settlement_rounding)],
  ["Excess amount", money(receipt.excess_amount)],
  ...(receipt.payment_method === "cash" ? [["Cash tendered", money(receipt.tendered_amount)], ["Change due", money(receipt.change_amount)]] : []),
  ["Effective date", formatDateOnly(receipt.effective_business_date)],
  ["Effective time", instant(receipt.effective_at)],
  ["Registered at", instant(receipt.registered_at)],
  ...(receipt.confirmed_at ? [["QR confirmed at", instant(receipt.confirmed_at)]] : []),
  ["Collector", originalPayment?.user_name ?? id(receipt.user_id)],
  ["Receiving shift", id(receipt.cash_register_shift_id)],
  ["Receiving store", originalPayment?.receiving_store_name ?? id(receipt.receiving_store_id)],
  ["Reference", receipt.reference ?? "—"],
]);
</script>

<template>
  <article :aria-label="collectionLabel" class="@container min-w-0">
    <div class="flex min-w-0 items-start gap-2">
      <div class="grid min-w-0 flex-1 gap-2 @sm:grid-cols-[minmax(0,1fr)_auto] @sm:items-start">
        <div class="flex min-w-0 flex-wrap items-center gap-2 wrap-anywhere">
          <h3 class="m-0 font-semibold">{{ collectionLabel }} · {{ method }}</h3>
          <Tag v-if="correction" severity="info" :value="t('Corrected')" />
          <Tag v-else-if="annulledLabel" severity="warn" :value="annulledLabel" />
          <Tag v-else-if="receipt.sales_order_payment_id === null" severity="secondary" :value="t('No sale application')" />
        </div>
        <div class="min-w-0 @sm:text-right">
          <span class="block text-sm text-surface-600 dark:text-surface-300">
            {{ t(correction || (!annulledLabel && payment) ? 'Current amount' : 'Amount received') }}
          </span>
          <strong class="text-lg tabular-nums wrap-anywhere">{{ money(received) }}</strong>
          <p v-if="showApplied" class="m-0 text-sm text-surface-600 dark:text-surface-300">
            {{ t('Amount applied') }}: {{ money(applied) }}
          </p>
        </div>
      </div>
    </div>
    <Button
      v-if="originalPayment && annulmentOffer?.can_annul && !annulmentOffer.annulment"
      type="button" severity="danger" outlined class="mt-2 min-h-11 max-w-full wrap-anywhere"
      :label="t('Annul')" :aria-label="annulLabel" @click="openAnnulment"
    />
    <PaymentAnnulment
      v-if="originalPayment && annulmentOffer" ref="annulment" embedded
      :sale-id="saleId" :payment="originalPayment" :offer="annulmentOffer" :collection-number="collectionNumber"
    />
    <details class="group mt-2 min-w-0">
      <summary ref="details" :aria-label="collectionNumber === undefined ? t('View receipt #{id} details', { id: receipt.id }) : t('View details for collection {number}', { number: collectionNumber })" class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded text-sm font-medium text-primary wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
        <i aria-hidden="true" class="fa fa-chevron-right shrink-0 group-open:rotate-90" />
        {{ t('View details') }}
      </summary>
      <div class="grid gap-3 border-t border-surface-200 pt-3 dark:border-surface-700">
        <div class="min-w-0">
          <h4 class="m-0 mb-2 font-semibold">{{ t(correction ? 'Original receipt details' : 'Receipt details') }}</h4>
          <p class="mt-1 mb-1 text-sm text-surface-600 dark:text-surface-300">{{ t('Receipt #{id}', { id: receipt.id }) }}</p>
          <p v-if="correction || originalPayment" class="mt-1 mb-2 text-sm text-surface-600 dark:text-surface-300">
            {{ t('Payment application #{id}', { id: receipt.sales_order_payment_id }) }}
            <template v-if="correction"> · <span>{{ t('Application annulled') }}</span></template>
          </p>
          <dl class="grid gap-x-8 gap-y-2 text-sm @2xl:grid-cols-2">
            <div v-for="[label, value] in originalFacts" :key="label" class="flex min-w-0 flex-wrap justify-between gap-x-3 gap-y-1">
              <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
              <dd class="m-0 min-w-0 text-right tabular-nums wrap-anywhere">{{ value }}</dd>
            </div>
          </dl>
          <a
            v-if="receipt.proof_url" :href="receipt.proof_url"
            class="inline-flex min-h-11 items-center gap-2 rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
          >
            <i class="fa fa-download" aria-hidden="true" /> {{ t('Download proof for registered collection #{id}', { id: receipt.id }) }}
          </a>
        </div>
        <PaymentReplacementHistory v-if="correction" :corrections="correction.entries" />
      </div>
    </details>
  </article>
</template>
