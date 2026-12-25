<script setup lang="ts">
import { Button, DataTable, Column, Tag } from "primevue";
import { useI18n } from "vue-i18n";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { computed, nextTick, reactive, shallowRef, useId, useTemplateRef, watch } from "vue";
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
  compactReceipts?: boolean;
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
const compact = shallowRef(true);
const expandedReceipts = reactive(new Set<number>());
const receiptIdPrefix = useId();
const emptyMessage = computed(() => t(saleDecimal(props.appliedAmount).isZero() ? "No payments" : "No receipts recorded on this sale"));
let opener: HTMLElement | null = null;

const appliedReceiptAmount = (payment: SalesOrderPayment) => money(payment.exact?.amount ?? String(payment.amount));
const canReassign = (payment: SalesOrderPayment) =>
  props.saleId !== undefined && payment.application_status !== "annulled" && eligibleTargets.value.has(payment.id);
const disclosureLabel = (id: number) => t(expandedReceipts.has(id) ? "Hide receipt #{id} details" : "View receipt #{id} details", { id });
const detailsId = (id: number) => `${receiptIdPrefix}-receipt-${id}`;

function toggleReceipt(id: number) {
  if (expandedReceipts.has(id)) expandedReceipts.delete(id);
  else expandedReceipts.add(id);
}

function focusReceiptAction(id?: string) {
  const action = id ? paymentTotals.value?.parentElement?.querySelector<HTMLButtonElement>(`[data-reassign-receipt="${id}"]`) : null;
  (action ?? paymentTotals.value)?.focus();
}

watch(paymentTotals, (element, _, onCleanup) => {
  if (!element || !props.compactReceipts) return;
  // The totals section spans the same content width as either receipt layout.
  const measure = async () => {
    const nextCompact = element.clientWidth < 56 * parseFloat(getComputedStyle(document.documentElement).fontSize);
    if (compact.value === nextCompact) return;
    const active = document.activeElement;
    const focusedControl = active instanceof HTMLElement && element.parentElement?.contains(active)
      && active.matches("[data-reassign-receipt], [data-receipt-disclosure]") ? active : null;
    compact.value = nextCompact;
    if (focusedControl) {
      await nextTick();
      if (!focusedControl.isConnected && document.activeElement === document.body) {
        focusReceiptAction(focusedControl.dataset.reassignReceipt);
      }
    }
  };
  const observer = new ResizeObserver(measure);
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

const compactRows = computed(() => props.payments.map(payment => {
  const facts: { label: string; value: string; datetime?: string }[] = [];
  if (payment.reference) facts.push({ label: "Reference", value: payment.reference });
  if (payment.user_name || payment.user_id) {
    facts.push({ label: "Collector", value: payment.user_name || `#${payment.user_id}` });
  }
  if (payment.receiving_store_name || payment.receiving_store_id) {
    facts.push({ label: "Receiving store", value: payment.receiving_store_name || `#${payment.receiving_store_id}` });
  }
  if (payment.effective_at) {
    facts.push({ label: "Collected at", value: formatDatetimeWithOffset(payment.effective_at), datetime: payment.effective_at });
  }
  if (payment.created_at) {
    facts.push({ label: "Registered at", value: formatDatetimeWithOffset(payment.created_at), datetime: payment.created_at });
  }
  for (const [label, amount] of [
    ["Amount received", payment.exact?.received_amount],
    ["Collection rounding", payment.exact?.settlement_rounding],
    ["Excess amount", payment.exact?.excess_amount],
  ] as const) {
    if (amount != null) facts.push({ label, value: money(amount) });
  }
  return { payment, facts };
}));

function openReassignment(payment: SalesOrderPayment, event: MouseEvent) {
  opener = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
  selectedReceipt.value = payment;
}

async function closeReassignment() {
  const receiptId = selectedReceipt.value?.id;
  selectedReceipt.value = undefined;
  const trigger = opener;
  opener = null;
  await nextTick();
  if (trigger?.isConnected) trigger.focus();
  else focusReceiptAction(props.compactReceipts && receiptId !== undefined ? String(receiptId) : undefined);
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
  <template v-if="compactReceipts && compact">
    <ul
      v-if="payments.length" role="list" :aria-label="t('Payments')"
      class="m-0 list-none divide-y divide-surface-200 rounded-md border border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700"
    >
      <li v-for="{ payment, facts } in compactRows" :key="payment.id" class="min-w-0 px-3 py-2 wrap-anywhere">
        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2">
          <div class="flex min-w-0 flex-wrap items-start justify-between gap-x-3 gap-y-1 py-1">
            <div class="min-w-0">
              <div class="font-semibold">{{ paymentMethodLabel(payment.payment_method) }}</div>
              <div class="text-sm text-surface-600 dark:text-surface-300">{{ t("Receipt #{id}", { id: payment.id }) }}</div>
            </div>
            <div class="min-w-0 text-right">
              <div class="text-sm text-surface-600 dark:text-surface-300">{{ t("Amount applied") }}</div>
              <div class="font-semibold tabular-nums">{{ appliedReceiptAmount(payment) }}</div>
            </div>
          </div>
          <Button
            type="button" severity="secondary" text rounded
            :icon="expandedReceipts.has(payment.id) ? 'fa fa-chevron-up' : 'fa fa-chevron-down'"
            class="min-h-11 min-w-11 shrink-0"
            :aria-label="disclosureLabel(payment.id)" :title="disclosureLabel(payment.id)"
            :aria-expanded="expandedReceipts.has(payment.id)" :aria-controls="detailsId(payment.id)"
            data-receipt-disclosure @click="toggleReceipt(payment.id)" />
        </div>
        <Tag v-if="payment.application_status === 'annulled'" severity="warn" :value="t('Application annulled')" class="mt-2" />
        <Button
          v-if="canReassign(payment)"
          type="button" severity="secondary" outlined class="mt-2 min-h-11 max-w-full"
          :label="t('Reassign receipt')" :aria-label="t('Reassign receipt #{id}', { id: payment.id })"
          :data-reassign-receipt="payment.id" @click="openReassignment(payment, $event)" />
        <div v-show="expandedReceipts.has(payment.id)" :id="detailsId(payment.id)" class="mt-2 border-t border-surface-200 pt-2 dark:border-surface-700">
          <dl v-if="facts.length" class="m-0 grid gap-2">
            <div v-for="fact in facts" :key="fact.label" class="flex flex-wrap items-baseline justify-between gap-x-3">
              <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t(fact.label) }}</dt>
              <dd class="m-0 min-w-0 text-right tabular-nums">
                <time v-if="fact.datetime" :datetime="fact.datetime">{{ fact.value }}</time>
                <template v-else>{{ fact.value }}</template>
              </dd>
            </div>
          </dl>
          <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("No additional receipt details") }}</p>
        </div>
      </li>
    </ul>
    <div v-else class="flex items-center justify-center gap-2 py-1 text-surface-600 dark:text-surface-300">
      <i class="fa fa-credit-card text-3xl" aria-hidden="true"></i>
      <span>{{ emptyMessage }}</span>
    </div>
  </template>
  <DataTable v-else :value="payments" data-key="id" striped-rows row-hover>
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
          <Tag v-if="data.application_status === 'annulled'" severity="warn" :value="t('Application annulled')" />
          <Button
            v-if="canReassign(data)"
            type="button" severity="secondary" outlined :label="t('Reassign receipt')" :aria-label="t('Reassign receipt #{id}', { id: data.id })"
            :data-reassign-receipt="compactReceipts ? data.id : undefined" @click="openReassignment(data, $event)" />
        </div>
      </template>
    </Column>
    <Column :header="t('Amount applied')" style="min-width: 120px" :pt="{headerCell: {class: '!bg-surface-200 dark:!bg-surface-800'}}">
      <template #body="{ data }">
        {{ appliedReceiptAmount(data) }}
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
  <section ref="paymentTotals" tabindex="-1" :aria-label="t('Payment totals')" class="mt-3 flex flex-col items-end gap-1 tabular-nums" :class="compactReceipts && compact ? 'wrap-anywhere max-sm:[&>div]:max-w-none' : undefined">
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
