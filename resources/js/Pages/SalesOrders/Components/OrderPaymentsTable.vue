<script setup lang="ts">
import { Button, DataTable, Column, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed, nextTick, shallowRef, useTemplateRef } from "vue";
import { useAuth } from "@/Composables/useAuth";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";
import type { PaymentMethod } from "@/Types/purchase-order-types";
import type { ReceiptReassignmentOptions, SalesOrderPayment, SalesReceipt } from "@/Types/sales-order-types";
import ReceiptReassignmentDialog from "./ReceiptReassignmentDialog.vue";

const props = defineProps<{
  payments: SalesOrderPayment[];
  receipts?: SalesReceipt[];
  appliedAmount: string;
  outstandingBalance: string;
  saleId?: number;
  reassignment?: ReceiptReassignmentOptions;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { getSetting } = useAuth();
const { formatDateOnly, formatZonedDatetime } = useDatetimeFormatter();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const money = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, precision.value);
const eligibleTargets = computed(() => {
  const ids = new Set(props.reassignment?.reassignable_receipt_ids);
  return new Map(props.reassignment?.receipt_reassignment_targets
    .filter(({ receipt_id, targets }) => ids.has(receipt_id) && targets.length)
    .map(({ receipt_id, targets }) => [receipt_id, targets]));
});
interface HistoryRow {
  key: string;
  method: PaymentMethod;
  receipt?: SalesReceipt;
  payment?: SalesOrderPayment;
}
const historyRows = computed<HistoryRow[]>(() => {
  const payments = new Map(props.payments.map((payment) => [payment.id, payment]));
  const recorded = (props.receipts ?? []).map((receipt) => {
    const payment = receipt.sales_order_payment_id === null ? undefined : payments.get(receipt.sales_order_payment_id);
    if (payment) payments.delete(payment.id);
    return { key: `receipt-${receipt.id}`, method: receipt.payment_method, receipt, payment };
  });
  return [...recorded, ...Array.from(payments.values(), (payment) => ({ key: `payment-${payment.id}`, method: payment.payment_method, payment }))];
});

function evidence(row: HistoryRow) {
  const { receipt, payment } = row;
  const exact = payment?.exact;
  const digits = receipt?.monetary_precision ?? exact?.monetary_precision ?? 0;
  const amount = (value?: string | null) => formatSaleAmount(value ?? null, currencyCode, digits);
  // Keep the civil date independent of the instants. The resource supplies
  // UTC instants, not the historical offset; do not substitute today's zone.
  const instant = (value?: string | null) => value ? formatZonedDatetime(value, "UTC", "YYYY-MM-DD HH:mm:ss") : "—";
  const date = receipt?.effective_business_date ?? payment?.effective_business_date ?? null;
  const received = receipt?.received_amount ?? exact?.received_amount;
  const cashFallback = !receipt && row.method === "cash" && received == null;
  const legacyChange = exact?.change_amount;
  const id = (value?: number | null) => value == null ? "—" : `#${value}`;

  return [
    ["Amount applied", amount(receipt?.applied_amount ?? exact?.amount)],
    [cashFallback ? "Amount received (legacy fallback)" : "Amount received", amount(cashFallback ? exact?.amount : received)],
    ["Collection rounding", amount(receipt?.settlement_rounding ?? exact?.settlement_rounding)],
    ["Excess amount", amount(receipt?.excess_amount ?? exact?.excess_amount)],
    ...(row.method === "cash" ? [
      ["Cash tendered", amount(receipt?.tendered_amount ?? exact?.tendered_amount)],
      ["Change due", amount(receipt?.change_amount ?? (legacyChange && (exact?.tendered_amount != null || saleDecimal(legacyChange).gt(0)) ? legacyChange : null))],
    ] : []),
    ["Effective date", date ? formatDateOnly(date) : "—"],
    ["Effective time", instant(receipt?.effective_at ?? payment?.effective_at)],
    ["Registered at", instant(receipt?.registered_at ?? payment?.created_at)],
    ...(receipt?.confirmed_at ? [["QR confirmed at", instant(receipt.confirmed_at)]] : []),
    ["Collector", id(receipt?.user_id ?? payment?.user_id)],
    ["Receiving shift", id(receipt?.cash_register_shift_id ?? payment?.cash_register_shift_id)],
    ...(receipt ? [["Receiving store", id(receipt.receiving_store_id)]] : []),
    ["Reference", receipt?.reference ?? payment?.reference ?? "—"],
  ];
}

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
  <div v-if="receipts" class="@container">
    <p v-if="historyRows.length === 0" class="py-2 text-surface-600 dark:text-surface-300">
      {{ t(saleDecimal(appliedAmount).isZero() ? "No payments" : "No receipts recorded on this sale") }}
    </p>
    <ul v-else :aria-label="t('Payments')" class="divide-y divide-surface-200 rounded-md border border-surface-200 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="row in historyRows" :key="row.key" class="flex min-w-0 flex-col gap-3 p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-semibold">{{ paymentMethodLabel(row.method) }}</span>
            <span class="text-sm text-surface-600 dark:text-surface-300">
              {{ row.receipt ? t("Registered collection #{id}", { id: row.receipt.id }) : t("Payment #{id}", { id: row.payment?.id }) }}
            </span>
            <span v-if="row.receipt?.sales_order_payment_id != null" class="text-sm text-surface-600 dark:text-surface-300">
              {{ t("Payment application #{id}", { id: row.receipt.sales_order_payment_id }) }}
            </span>
            <Tag v-if="row.payment?.application_status === 'annulled'" severity="warn" :value="t('Application annulled')" />
            <Tag v-if="row.receipt && row.receipt.sales_order_payment_id === null" severity="secondary" :value="t('No sale application')" />
            <Tag
              v-if="!row.receipt && (!row.payment?.cash_register_shift_id || row.payment?.exact.received_amount == null)"
              severity="secondary" :value="t('Incomplete receipt evidence')"
            />
          </div>
          <Button
            v-if="saleId !== undefined && row.payment && row.payment.application_status !== 'annulled' && eligibleTargets.has(row.payment.id)"
            type="button" severity="secondary" outlined :label="t('Reassign payment application #{id}', { id: row.payment.id })"
            @click="openReassignment(row.payment, $event)"
          />
        </div>
        <dl class="grid grid-cols-1 gap-x-8 gap-y-2 text-sm @2xl:grid-cols-2">
          <div v-for="[label, value] in evidence(row)" :key="label" class="flex min-w-0 justify-between gap-3">
            <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
            <dd class="min-w-0 text-right tabular-nums wrap-break-word">{{ value }}</dd>
          </div>
        </dl>
        <a
          v-if="row.receipt?.proof_url" :href="row.receipt.proof_url"
          class="inline-flex min-h-11 items-center gap-2 self-start rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        >
          <i class="fa fa-download" aria-hidden="true" /> {{ t("Download proof for registered collection #{id}", { id: row.receipt.id }) }}
        </a>
      </li>
    </ul>
  </div>
  <DataTable v-else :value="payments" data-key="id" striped-rows row-hover>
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
  </DataTable>
  <section
    :id="receipts && saleId !== undefined ? `payment-history-${saleId}` : undefined" ref="paymentTotals" tabindex="-1"
    :aria-label="t('Payment totals')" class="mt-3 flex flex-col items-end gap-1 tabular-nums"
  >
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
    v-if="selectedReceipt && saleId !== undefined" :sale-id="saleId" :receipt-id="selectedReceipt.id" :label-payment-application="receipts !== undefined"
    :applied-amount="selectedReceipt.exact.amount" :targets="eligibleTargets.get(selectedReceipt.id) ?? []" @hide="closeReassignment" />
</template>
