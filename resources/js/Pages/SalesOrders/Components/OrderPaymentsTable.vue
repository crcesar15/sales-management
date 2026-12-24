<script setup lang="ts">
import { Button, DataTable, Column, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed, nextTick, shallowRef, useTemplateRef } from "vue";
import { useAuth } from "@/Composables/useAuth";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";
import type { PaymentMethod } from "@/Types/purchase-order-types";
import type { ReceiptReassignmentOptions, SalesOrderPayment } from "@/Types/sales-order-types";
import ReceiptReassignmentDialog from "./ReceiptReassignmentDialog.vue";

const props = defineProps<{
  payments: SalesOrderPayment[];
  appliedAmount: string;
  outstandingBalance: string;
  saleId?: number;
  reassignment?: ReceiptReassignmentOptions;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const showReceiptHistory = computed(() => props.payments.some(payment =>
  payment.user_name || payment.user_id || payment.receiving_store_name || payment.receiving_store_id || payment.effective_at || payment.created_at,
));
const { getSetting } = useAuth();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const money = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, precision.value);
const eligibleTargets = computed(() => {
  const ids = new Set(props.reassignment?.reassignable_receipt_ids);
  return new Map(props.reassignment?.receipt_reassignment_targets
    .filter(({ receipt_id, targets }) => ids.has(receipt_id) && targets.length)
    .map(({ receipt_id, targets }) => [receipt_id, targets]));
});
const selectedReceipt = shallowRef<SalesOrderPayment>();
const paymentTotals = useTemplateRef<HTMLElement>("paymentTotals");
let opener: HTMLElement | null = null;

function openReassignment(payment: SalesOrderPayment, event: MouseEvent) {
  opener = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
  selectedReceipt.value = payment;
}

async function closeReassignment() {
  selectedReceipt.value = undefined;
  const trigger = opener;
  opener = null;
  await nextTick();
  (trigger?.isConnected ? trigger : paymentTotals.value)?.focus();
}

function paymentMethodLabel(method: PaymentMethod): string {
  const labels: Record<string, string> = {
    cash: t("Cash"),
    credit_card: t("Credit Card"),
    qr: t("QR"),
    transfer: t("Transfer"),
  };
  return labels[method] ?? method;
}
</script>

<template>
  <DataTable :value="payments" data-key="id" striped-rows row-hover>
    <template #empty>
      <div class="flex flex-row gap-2 justify-center items-center py-1 text-surface-400">
        <i class="fa fa-credit-card text-3xl"></i>
        <span>{{ t(saleDecimal(appliedAmount).isZero() ? "No payments" : "No receipts recorded on this sale") }}</span>
      </div>
    </template>
    <Column :header="t('Payment Method')" style="min-width: 150px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        <div class="flex flex-col items-start gap-1">
          <span>{{ paymentMethodLabel(data.payment_method) }}</span>
          <span class="text-sm text-surface-600 dark:text-surface-300">{{ t("Receipt #{id}", { id: data.id }) }}</span>
          <Tag v-if="data.application_status === 'annulled'" severity="warn" :value="t('Application annulled')" />
          <Button
            v-if="saleId !== undefined && data.application_status !== 'annulled' && eligibleTargets.has(data.id)"
            type="button" severity="secondary" outlined :label="t('Reassign receipt')" :aria-label="t('Reassign receipt #{id}', { id: data.id })"
            @click="openReassignment(data, $event)" />
        </div>
      </template>
    </Column>
    <Column :header="t('Amount applied')" style="min-width: 120px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        {{ money(data.exact?.amount ?? String(data.amount)) }}
      </template>
    </Column>
    <Column :header="t('Amount received')">
      <template #body="{ data }">{{ money(data.exact?.received_amount) }}</template>
    </Column>
    <Column :header="t('Collection rounding')">
      <template #body="{ data }">{{ money(data.exact?.settlement_rounding) }}</template>
    </Column>
    <Column :header="t('Excess amount')">
      <template #body="{ data }">
        {{ money(data.exact?.excess_amount) }}
      </template>
    </Column>
    <Column :header="t('Reference')" style="min-width: 150px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        {{ data.reference ?? "---" }}
      </template>
    </Column>
    <Column v-if="showReceiptHistory" :header="t('Receipt history')" class="min-w-44">
      <template #body="{ data }">
        <dl class="grid gap-x-2 gap-y-1 sm:grid-cols-[auto_1fr]">
          <template v-if="data.user_name || data.user_id">
            <dt>{{ t("Collector") }}</dt>
            <dd class="m-0">{{ data.user_name ?? "#" + data.user_id }}</dd>
          </template>
          <template v-if="data.receiving_store_name || data.receiving_store_id">
            <dt>{{ t("Receiving store") }}</dt>
            <dd class="m-0">{{ data.receiving_store_name ?? "#" + data.receiving_store_id }}</dd>
          </template>
          <template v-if="data.effective_at">
            <dt>{{ t("Collected at") }}</dt>
            <dd class="m-0"><time :datetime="data.effective_at">{{ formatDatetimeWithOffset(data.effective_at) }}</time></dd>
          </template>
          <template v-if="data.created_at">
            <dt>{{ t("Registered at") }}</dt>
            <dd class="m-0"><time :datetime="data.created_at">{{ formatDatetimeWithOffset(data.created_at) }}</time></dd>
          </template>
        </dl>
      </template>
    </Column>
  </DataTable>
  <section ref="paymentTotals" tabindex="-1" :aria-label="t('Payment totals')" class="mt-3 flex flex-col items-end gap-1 tabular-nums">
    <div class="flex w-full max-w-xs justify-between gap-4">
      <span class="text-surface-500 dark:text-surface-400">{{ t("Applied payments") }}</span>
      <span class="font-medium">{{ money(appliedAmount) }}</span>
    </div>
    <div class="flex w-full max-w-xs justify-between gap-4">
      <span class="text-surface-500 dark:text-surface-400">{{ t("Outstanding Balance") }}</span>
      <span class="font-semibold">{{ money(outstandingBalance) }}</span>
    </div>
  </section>
  <ReceiptReassignmentDialog
    v-if="selectedReceipt && saleId !== undefined" :sale-id="saleId" :receipt-id="selectedReceipt.id"
    :applied-amount="selectedReceipt.exact.amount" :targets="eligibleTargets.get(selectedReceipt.id) ?? []" @hide="closeReassignment" />
</template>
