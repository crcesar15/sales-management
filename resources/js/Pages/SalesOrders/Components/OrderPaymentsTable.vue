<script setup lang="ts">
import { Button, DataTable, Column, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed, nextTick, reactive, shallowRef, useId, useTemplateRef, watch } from "vue";
import { useAuth } from "@/Composables/useAuth";
import { formatSaleAmount, saleDecimal, salePrecision } from "@/Utils/salesOrderTotals";
import type { PaymentMethod } from "@/Types/purchase-order-types";
import type { SalesOrderPayment, SalesReceipt } from "@/Types/sales-order-types";
import OrderPaymentHistoryLegacyRow from "./OrderPaymentHistoryLegacyRow.vue";

const props = defineProps<{
  payments: SalesOrderPayment[];
  receipts?: SalesReceipt[];
  appliedAmount: string;
  outstandingBalance: string;
  saleId?: number;
  compactReceipts?: boolean;
  unifiedHistory?: boolean;
  collapseRecordedReceiptsOnMobile?: boolean;
  plainPaymentLabels?: boolean;
  annulledPaymentIds?: number[];
}>();

defineSlots<{
  "recorded-receipt"?: (props: {
    receipt: SalesReceipt;
    payment?: SalesOrderPayment;
    annulledLabel?: string;
  }) => unknown;
}>();

const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset, formatDateOnly, formatZonedDatetime } = useDatetimeFormatter();
const recordedRows = computed(() => {
  const payments = new Map(props.payments.map((payment) => [payment.id, payment]));
  return (props.receipts ?? []).map((receipt) => {
    const payment = receipt.sales_order_payment_id === null ? undefined : payments.get(receipt.sales_order_payment_id);
    const paymentFirst = props.plainPaymentLabels && receipt.sales_order_payment_id !== null;
    return { receipt, payment, paymentFirst, summary: recordedSummary(receipt, payment) };
  });
});
const legacyPayments = computed(() => {
  const linked = new Set(recordedRows.value.map(({ receipt }) => receipt.sales_order_payment_id));
  return props.payments.filter((payment) => !linked.has(payment.id));
});
const showReceiptHistory = computed(() => legacyPayments.value.some(payment =>
  payment.user_name || payment.user_id || payment.receiving_store_name || payment.receiving_store_id || payment.effective_at || payment.created_at ||
  (props.compactReceipts && (payment.cash_register_shift_id || payment.effective_business_date)),
));
const { getSetting } = useAuth();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const money = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, precision.value);
function evidence(receipt: SalesReceipt, payment?: SalesOrderPayment) {
  const amount = (value?: string | null) => value == null ? "—" : formatSaleAmount(value, currencyCode, receipt.monetary_precision);
  // The civil date is independent of the instants; the resource carries UTC, not the historical offset.
  const instant = (value?: string | null) => value ? formatZonedDatetime(value, "UTC", "YYYY-MM-DD HH:mm:ss") : "—";
  const id = (value?: number | null) => value == null ? "—" : `#${value}`;

  return [
    ["Amount applied", amount(receipt.applied_amount ?? payment?.exact?.amount)],
    ["Amount received", amount(receipt.received_amount)],
    ["Collection rounding", amount(receipt.settlement_rounding)],
    ["Excess amount", amount(receipt.excess_amount)],
    ...(receipt.payment_method === "cash" ? [
      ["Cash tendered", amount(receipt.tendered_amount)],
      ["Change due", amount(receipt.change_amount)],
    ] : []),
    ["Effective date", formatDateOnly(receipt.effective_business_date)],
    ["Effective time", instant(receipt.effective_at)],
    ["Registered at", instant(receipt.registered_at)],
    ...(receipt.confirmed_at ? [["QR confirmed at", instant(receipt.confirmed_at)]] : []),
    ["Collector", payment?.user_name ?? id(receipt.user_id)],
    ["Receiving shift", id(receipt.cash_register_shift_id)],
    ["Receiving store", payment?.receiving_store_name ?? id(receipt.receiving_store_id)],
    ["Reference", receipt.reference ?? "—"],
  ];
}

const paymentTotals = useTemplateRef<HTMLElement>("paymentTotals");
const compact = shallowRef(true);
const expandedReceipts = reactive(new Set<number>());
const expandedRecordedReceipts = reactive(new Set<number>());
const receiptIdPrefix = useId();
const emptyMessage = computed(() => t(saleDecimal(props.appliedAmount).isZero() ? "No payments" : "No receipts recorded on this sale"));

const isIncomplete = (payment: SalesOrderPayment) => !payment.cash_register_shift_id || payment.exact?.received_amount == null;
const isLegacyCashFallback = (payment: SalesOrderPayment) => payment.payment_method === "cash" && payment.exact?.received_amount == null;
const legacyMoney = (payment: SalesOrderPayment, value?: string | null) => value == null ? "—" :
  formatSaleAmount(value, currencyCode, (props.compactReceipts || props.unifiedHistory) ? payment.exact?.monetary_precision ?? precision.value : precision.value);
const appliedReceiptAmount = (payment: SalesOrderPayment) => legacyMoney(payment, payment.exact?.amount ?? String(payment.amount));
const isAnnulled = (payment?: SalesOrderPayment) => payment !== undefined
  && (payment.application_status === "annulled" || props.annulledPaymentIds?.includes(payment.id));
const annulledStatusLabel = (payment?: SalesOrderPayment) => t(payment && props.annulledPaymentIds?.includes(payment.id)
  ? "Payment annulled" : "Application annulled");
const paymentLabel = (id: number, payment?: SalesOrderPayment) => t(
  props.plainPaymentLabels && payment?.application_status !== "annulled" ? "Payment #{id}" : "Payment application #{id}", { id },
);
const detailsId = (id: number) => `${receiptIdPrefix}-${props.unifiedHistory ? "payment" : "receipt"}-${id}`;
const recordedDetailsId = (id: number) => `${receiptIdPrefix}-recorded-${id}`;
const recordedDisclosureLabel = (id: number) => t(expandedRecordedReceipts.has(id)
  ? "Hide receipt #{id} details" : "View receipt #{id} details", { id });

function recordedSummary(receipt: SalesReceipt, payment?: SalesOrderPayment) {
  const applied = receipt.sales_order_payment_id !== null;
  const amount = applied ? receipt.applied_amount ?? payment?.exact?.amount : receipt.received_amount;

  return {
    label: applied ? "Amount applied" : "Amount received",
    amount: amount == null ? "—" : formatSaleAmount(amount, currencyCode, receipt.monetary_precision),
  };
}

function toggleRecordedReceipt(id: number) {
  if (expandedRecordedReceipts.has(id)) expandedRecordedReceipts.delete(id);
  else expandedRecordedReceipts.add(id);
}

function toggleReceipt(id: number) {
  if (expandedReceipts.has(id)) expandedReceipts.delete(id);
  else expandedReceipts.add(id);
}

watch(paymentTotals, (element, _, onCleanup) => {
  if (!element || !props.compactReceipts) return;
  // The totals section spans the same content width as either receipt layout.
  const measure = async () => {
    const nextCompact = element.clientWidth < 56 * parseFloat(getComputedStyle(document.documentElement).fontSize);
    if (compact.value === nextCompact) return;
    const active = document.activeElement;
    const focusedControl = active instanceof HTMLElement && element.parentElement?.contains(active)
      && active.matches("[data-receipt-disclosure]") ? active : null;
    compact.value = nextCompact;
    if (focusedControl) {
      await nextTick();
      if (!focusedControl.isConnected && document.activeElement === document.body) {
        paymentTotals.value?.focus();
      }
    }
  };
  const observer = new ResizeObserver(measure);
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

const compactRows = computed(() => legacyPayments.value.map(payment => {
  const facts: { label: string; value: string; datetime?: string }[] = [];
  if (payment.reference) facts.push({ label: "Reference", value: payment.reference });
  if (payment.user_name || payment.user_id) {
    facts.push({ label: "Collector", value: payment.user_name || `#${payment.user_id}` });
  }
  if (payment.receiving_store_name || payment.receiving_store_id) {
    facts.push({ label: "Receiving store", value: payment.receiving_store_name || `#${payment.receiving_store_id}` });
  }
  if (payment.cash_register_shift_id) facts.push({ label: "Receiving shift", value: `#${payment.cash_register_shift_id}` });
  if (payment.effective_business_date) facts.push({ label: "Effective date", value: formatDateOnly(payment.effective_business_date) });
  if (payment.effective_at) {
    facts.push({ label: "Collected at", value: formatDatetimeWithOffset(payment.effective_at), datetime: payment.effective_at });
  }
  if (payment.created_at) {
    facts.push({ label: "Registered at", value: formatDatetimeWithOffset(payment.created_at), datetime: payment.created_at });
  }
  const change = payment.exact?.change_amount;
  // A zero without tender evidence may be the legacy database default.
  const hasChangeEvidence = payment.exact?.tendered_amount != null
    || (props.unifiedHistory && change != null && !saleDecimal(change).isZero());
  for (const [label, amount] of [
    ["Amount received", payment.exact?.received_amount],
    ["Collection rounding", payment.exact?.settlement_rounding],
    ["Excess amount", payment.exact?.excess_amount],
    ["Cash tendered", payment.exact?.tendered_amount],
    ["Change due", hasChangeEvidence ? change : null],
  ] as const) {
    if (amount != null) facts.push({ label, value: legacyMoney(payment, amount) });
  }
  if (!props.unifiedHistory && isLegacyCashFallback(payment)) facts.push({ label: "Amount received (legacy fallback)", value: appliedReceiptAmount(payment) });
  return { payment, facts };
}));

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
  <div v-if="recordedRows.length || (unifiedHistory && legacyPayments.length)" class="@container">
    <ul role="list" :aria-label="t('Payments')" class="m-0 list-none divide-y divide-surface-200 rounded-md border border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700">
      <li v-for="{ receipt, payment, paymentFirst, summary } in recordedRows" :key="`receipt-${receipt.id}`" class="flex min-w-0 flex-col gap-3 p-3">
        <slot
          name="recorded-receipt" :receipt="receipt" :payment="payment"
          :annulled-label="isAnnulled(payment) ? annulledStatusLabel(payment) : undefined"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-semibold">{{ paymentMethodLabel(receipt.payment_method) }}</span>
              <span v-if="!paymentFirst" class="text-sm text-surface-600 dark:text-surface-300">{{ t("Registered collection #{id}", { id: receipt.id }) }}</span>
              <span
                v-if="receipt.sales_order_payment_id !== null" class="text-sm text-surface-600 dark:text-surface-300"
                :class="{ 'hidden @lg:inline': collapseRecordedReceiptsOnMobile && !paymentFirst }"
              >
                {{ paymentLabel(receipt.sales_order_payment_id, payment) }}
              </span>
              <Tag v-if="isAnnulled(payment)" severity="warn" :value="annulledStatusLabel(payment)" />
              <Tag v-if="receipt.sales_order_payment_id === null" severity="secondary" :value="t('No sale application')" />
            </div>
          </div>
          <template v-if="collapseRecordedReceiptsOnMobile">
            <div class="flex flex-wrap items-center justify-between gap-2 @lg:hidden">
              <span class="text-sm text-surface-600 dark:text-surface-300">{{ t(summary.label) }}</span>
              <div class="ml-auto flex min-w-0 items-center gap-1">
                <strong class="min-w-0 text-right tabular-nums wrap-anywhere">{{ summary.amount }}</strong>
                <Button
                  type="button" severity="secondary" text rounded class="min-h-11 min-w-11 shrink-0"
                  :icon="expandedRecordedReceipts.has(receipt.id) ? 'fa fa-chevron-up' : 'fa fa-chevron-down'"
                  :aria-label="recordedDisclosureLabel(receipt.id)"
                  :aria-expanded="expandedRecordedReceipts.has(receipt.id)" :aria-controls="recordedDetailsId(receipt.id)"
                  @click="toggleRecordedReceipt(receipt.id)"
                />
              </div>
            </div>
          </template>
          <div
            :id="recordedDetailsId(receipt.id)" class="min-w-0 flex-col gap-3"
            :class="collapseRecordedReceiptsOnMobile && !expandedRecordedReceipts.has(receipt.id) ? 'hidden @lg:flex' : 'flex'"
          >
            <p v-if="paymentFirst" class="m-0 text-sm text-surface-600 dark:text-surface-300">
              {{ t("Receipt #{id}", { id: receipt.id }) }}
            </p>
            <p
              v-else-if="collapseRecordedReceiptsOnMobile && receipt.sales_order_payment_id !== null"
              class="m-0 text-sm text-surface-600 @lg:hidden dark:text-surface-300"
            >
              {{ paymentLabel(receipt.sales_order_payment_id, payment) }}
            </p>
            <dl class="grid grid-cols-1 gap-x-8 gap-y-2 text-sm @2xl:grid-cols-2">
              <div
                v-for="[label, value] in evidence(receipt, payment)" :key="label" class="min-w-0 flex-wrap justify-between gap-x-3 gap-y-1"
                :class="collapseRecordedReceiptsOnMobile && label === summary.label ? 'hidden @lg:flex' : 'flex'"
              >
                <dt class="text-surface-600 dark:text-surface-300">{{ t(label) }}</dt>
                <dd class="m-0 min-w-0 text-right tabular-nums wrap-anywhere">{{ value }}</dd>
              </div>
            </dl>
            <a
              v-if="receipt.proof_url" :href="receipt.proof_url"
              class="inline-flex min-h-11 items-center gap-2 self-start rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            >
              <i class="fa fa-download" aria-hidden="true" /> {{ t("Download proof for registered collection #{id}", { id: receipt.id }) }}
            </a>
          </div>
        </slot>
      </li>
      <template v-if="unifiedHistory">
        <OrderPaymentHistoryLegacyRow
          v-for="{ payment, facts } in compactRows" :key="`payment-${payment.id}`" payment-identity
          :payment-id="payment.id" :method="paymentMethodLabel(payment.payment_method)" :applied-amount="appliedReceiptAmount(payment)"
          :facts="facts" :incomplete="isIncomplete(payment)" :annulled-label="isAnnulled(payment) ? annulledStatusLabel(payment) : undefined"
          :expanded="expandedReceipts.has(payment.id)" :details-id="detailsId(payment.id)" @toggle="toggleReceipt(payment.id)"
        />
      </template>
    </ul>
  </div>
  <template v-if="unifiedHistory">
    <div v-if="!recordedRows.length && !legacyPayments.length" class="flex items-center justify-center gap-2 py-1 text-surface-600 dark:text-surface-300">
      <i class="fa fa-credit-card text-3xl" aria-hidden="true"></i>
      <span>{{ emptyMessage }}</span>
    </div>
  </template>
  <template v-else-if="compactReceipts && compact">
    <ul
      v-if="legacyPayments.length" role="list" :aria-label="t('Payments')"
      class="m-0 list-none divide-y divide-surface-200 rounded-md border border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700"
      :class="{ 'mt-3': recordedRows.length }"
    >
      <OrderPaymentHistoryLegacyRow
        v-for="{ payment, facts } in compactRows" :key="`payment-${payment.id}`"
        :payment-id="payment.id" :method="paymentMethodLabel(payment.payment_method)" :applied-amount="appliedReceiptAmount(payment)"
        :facts="facts" :incomplete="isIncomplete(payment)" :annulled-label="isAnnulled(payment) ? annulledStatusLabel(payment) : undefined"
        :expanded="expandedReceipts.has(payment.id)" :details-id="detailsId(payment.id)" @toggle="toggleReceipt(payment.id)"
      />
    </ul>
    <div v-else-if="!recordedRows.length" class="flex items-center justify-center gap-2 py-1 text-surface-600 dark:text-surface-300">
      <i class="fa fa-credit-card text-3xl" aria-hidden="true"></i>
      <span>{{ emptyMessage }}</span>
    </div>
  </template>
  <DataTable
    v-else-if="legacyPayments.length || !recordedRows.length" :value="legacyPayments" data-key="id" striped-rows row-hover
    :class="{ 'mt-3': recordedRows.length }"
  >
    <template #empty>
      <div class="flex flex-row gap-2 justify-center items-center py-1 text-surface-400">
        <i class="fa fa-credit-card text-3xl"></i>
        <span>{{ emptyMessage }}</span>
      </div>
    </template>
    <Column :header="t('Payment Method')" style="min-width: 150px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        <div class="flex flex-col items-start gap-1">
          <span>{{ paymentMethodLabel(data.payment_method) }}</span>
          <span class="text-sm text-surface-600 dark:text-surface-300">{{ t("Receipt #{id}", { id: data.id }) }}</span>
          <Tag v-if="isAnnulled(data)" severity="warn" :value="annulledStatusLabel(data)" />
          <Tag v-if="compactReceipts && isIncomplete(data)" severity="secondary" :value="t('Incomplete receipt evidence')" />
        </div>
      </template>
    </Column>
    <Column :header="t('Amount applied')" style="min-width: 120px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        {{ appliedReceiptAmount(data) }}
      </template>
    </Column>
    <Column :header="t('Amount received')">
      <template #body="{ data }">
        <template v-if="compactReceipts && isLegacyCashFallback(data)">
          <span class="block text-sm text-surface-600 dark:text-surface-300">{{ t("Amount received (legacy fallback)") }}</span>
          {{ appliedReceiptAmount(data) }}
        </template>
        <template v-else>{{ legacyMoney(data, data.exact?.received_amount) }}</template>
      </template>
    </Column>
    <Column :header="t('Collection rounding')">
      <template #body="{ data }">{{ legacyMoney(data, data.exact?.settlement_rounding) }}</template>
    </Column>
    <Column :header="t('Excess amount')">
      <template #body="{ data }">
        {{ legacyMoney(data, data.exact?.excess_amount) }}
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
          <template v-if="compactReceipts && data.cash_register_shift_id">
            <dt>{{ t("Receiving shift") }}</dt>
            <dd class="m-0">#{{ data.cash_register_shift_id }}</dd>
          </template>
          <template v-if="compactReceipts && data.effective_business_date">
            <dt>{{ t("Effective date") }}</dt>
            <dd class="m-0">{{ formatDateOnly(data.effective_business_date) }}</dd>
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
  <section :id="compactReceipts && saleId !== undefined ? `payment-history-${saleId}` : undefined" ref="paymentTotals" tabindex="-1" :aria-label="t('Payment totals')" class="mt-3 flex flex-col items-end gap-1 tabular-nums" :class="compactReceipts && compact ? 'wrap-anywhere max-sm:[&>div]:max-w-none' : undefined">
    <div class="flex w-full max-w-xs justify-between gap-4">
      <span class="text-surface-500 dark:text-surface-400">{{ t("Applied payments") }}</span>
      <span class="font-medium">{{ money(appliedAmount) }}</span>
    </div>
    <div class="flex w-full max-w-xs justify-between gap-4">
      <span class="text-surface-500 dark:text-surface-400">{{ t("Outstanding Balance") }}</span>
      <span class="font-semibold">{{ money(outstandingBalance) }}</span>
    </div>
  </section>
</template>
