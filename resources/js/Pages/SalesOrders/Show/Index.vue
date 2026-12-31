<script setup lang="ts">
import { Card } from "primevue";
import { computed, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { AdminCollectionContext, AdminSalesOrderDetailResponse, PaymentAnnulmentOffer, PaymentReplacementHistory as ReplacementEntry, SalesOrderPayment, SalesReceiptDocumentation } from "@/Types/sales-order-types";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";
import PaymentReplacementHistory from "../Components/PaymentReplacementHistory.vue";
import SOPaymentsPanel from "../Components/SOPaymentsPanel.vue";
import SaleActionHistory from "../Components/SaleActionHistory.vue";
import SaleCancellationHistory from "../Components/SaleCancellationHistory.vue";
import SaleReceiptCard from "./SaleReceiptCard.vue";
import ExceptionalCancellationDialog from "./ExceptionalCancellationDialog.vue";
import PaymentAnnulment from "./PaymentAnnulment.vue";
import QrReceiptDocumentation from "./QrReceiptDocumentation.vue";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  order: AdminSalesOrderDetailResponse;
  collection?: AdminCollectionContext;
  paymentAnnulments?: Partial<Record<number, PaymentAnnulmentOffer>>;
  receiptDocumentation?: Partial<Record<number, SalesReceiptDocumentation>>;
  canExceptionallyCancel: boolean;
}>();
const documentedReceipts = computed(() => (props.order.receipts ?? []).flatMap((receipt) => {
  const documentation = props.receiptDocumentation?.[receipt.id];
  return documentation?.corrections.length ? [{ receipt, documentation }] : [];
}));
const annulmentPayments = computed(() => (props.order.payments ?? []).flatMap((payment) => {
  const offer = props.paymentAnnulments?.[payment.id];
  return offer ? [{ payment, offer }] : [];
}));
const standaloneAnnulments = computed(() => {
  const recordedPayments = new Set(props.order.receipts?.map((receipt) => receipt.sales_order_payment_id));
  return annulmentPayments.value.filter(({ payment }) => !recordedPayments.has(payment.id));
});
const { t } = useI18n();
const { currencyCode } = useCurrencyFormatter();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const cancellationVisible = shallowRef(false);
const pendingCollectionSaleId = shallowRef<number>();
const receiptReassignments = computed(() => (props.order.receipt_corrections ?? []).filter((entry) => entry.kind === undefined));
const paymentDisplay = computed(() => {
  const payments = props.order.payments ?? [];
  const receipts = props.order.receipts ?? [];
  const history = (props.order.receipt_corrections ?? []).filter((entry) => entry.kind === "replacement");
  const historyByReceipt = new Map<number, ReplacementEntry[]>();
  for (const entry of history) {
    const entries = historyByReceipt.get(entry.receipt_id) ?? [];
    entries.push(entry);
    historyByReceipt.set(entry.receipt_id, entries);
  }

  const paymentsById = new Map(payments.map((payment) => [payment.id, payment]));
  const corrected = new Map<number, { currentPayment: SalesOrderPayment; entries: ReplacementEntry[] }>();
  const replacementPayments = new Set<number>();
  const receiptNumbers = new Map<number, number>();
  const paymentNumbers = new Map<number, number>();
  // Receipts arrive in original registration order. Every replacement inherits its receipt's number.
  for (const [index, receipt] of receipts.entries()) {
    const number = index + 1;
    receiptNumbers.set(receipt.id, number);
    if (receipt.sales_order_payment_id !== null) paymentNumbers.set(receipt.sales_order_payment_id, number);
    const entries = historyByReceipt.get(receipt.id)?.sort((a, b) => a.version - b.version) ?? [];
    const latest = entries.at(-1);
    if (!latest || receipt.sales_order_payment_id !== latest.root_payment_id) continue;
    const currentPayment = paymentsById.get(latest.replacement_payment_id);
    if (!currentPayment || currentPayment.application_status !== "active") continue;

    corrected.set(receipt.id, { currentPayment, entries });
    for (const entry of entries) {
      replacementPayments.add(entry.replacement_payment_id);
      paymentNumbers.set(entry.replacement_payment_id, number);
    }
  }

  return {
    corrected,
    receiptNumbers,
    paymentNumbers,
    payments: payments.filter((payment) => !replacementPayments.has(payment.id)),
    unmatchedHistory: history.filter((entry) => !corrected.has(entry.receipt_id)),
  };
});
const orderForSharedCards = computed(() => ({ ...props.order, receipt_corrections: receiptReassignments.value }));
</script>

<template>
  <div>
    <AdminPageHeader
      stronger-list-contrast
      :title="`${t('Sales Order')} #${order.id}`"
      :compact-title="`${t('Sale')} #${order.id}`"
      class="mb-3"
    />

    <SalesOrderStatusStepper read-only-progress :status="order.status" />

    <div class="@container grid min-w-0 grid-cols-12 items-start gap-4">
      <div class="col-span-12 flex min-w-0 flex-col gap-4 @min-[74rem]:col-span-8">
        <SalesOrderSummaryCard stronger-secondary-contrast show-store-code :order="orderForSharedCards" />
        <Card>
          <template #title>{{ t("Items") }}</template>
          <template #content><OrderItemsTable stronger-secondary-contrast :items="order.items ?? []" /></template>
        </Card>
        <Card>
          <template #title><h2 class="m-0 text-inherit">{{ t("Payments") }}</h2></template>
          <template #content>
            <OrderPaymentsTable
              compact-receipts unified-history :payments="paymentDisplay.payments" :receipts="order.receipts" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id"
              :annulled-payment-ids="annulmentPayments.filter(({ offer }) => offer.annulment).map(({ payment }) => payment.id)"
            >
              <template #recorded-receipt="{ receipt, payment, annulledLabel }">
                <SaleReceiptCard
                  :sale-id="order.id" :receipt="receipt" :collection-number="paymentDisplay.receiptNumbers.get(receipt.id)"
                  :original-payment="payment" :correction="paymentDisplay.corrected.get(receipt.id)"
                  :annulled-label="annulledLabel" :annulment-offer="payment ? paymentAnnulments?.[payment.id] : undefined"
                />
              </template>
            </OrderPaymentsTable>
            <PaymentAnnulment
              v-for="{ payment, offer } in standaloneAnnulments" :key="payment.id"
              :sale-id="order.id" :payment="payment" :offer="offer" :collection-number="paymentDisplay.paymentNumbers.get(payment.id)"
            />
            <QrReceiptDocumentation
              v-for="{ receipt, documentation } in documentedReceipts" :key="receipt.id"
              :sale-id="order.id" :receipt="receipt" :documentation="documentation" :collection-number="paymentDisplay.receiptNumbers.get(receipt.id)"
            />
            <ReceiptCorrectionHistory :corrections="receiptReassignments" :sale-id="order.id" label-payment-application class="mt-4" />
            <PaymentReplacementHistory :corrections="paymentDisplay.unmatchedHistory" class="mt-4" />
          </template>
        </Card>
        <SaleActionHistory :entries="order.action_history" />
      </div>
      <aside class="col-span-12 min-w-0 @min-[74rem]:col-span-4 @min-[74rem]:self-stretch">
        <div class="@min-[74rem]:sticky @min-[74rem]:top-4">
          <OrderTotalsCard
            :sub-total="order.exact?.sub_total ?? String(order.sub_total ?? 0)"
            :discount="order.exact?.discount ?? String(order.discount ?? 0)"
            :tax-amount="order.exact?.tax_amount ?? String(order.tax_amount ?? 0)"
            :total="order.exact?.total ?? String(order.total ?? 0)"
            :discount-type="order.discount_type"
            :discount-value="order.exact?.discount_value ?? String(order.discount_value ?? 0)"
          />
          <Card v-show="canExceptionallyCancel === true || collection?.can_collect || pendingCollectionSaleId === order.id" class="mt-4">
            <template #title>{{ t("Next step") }}</template>
            <template #content>
              <div class="flex flex-col gap-3">
                <SOPaymentsPanel
                  v-if="collection" :key="order.id" :sale-id="order.id" :balance="order.exact.outstanding_balance"
                  :collection="collection" @pending-change="(id, pending) => pendingCollectionSaleId = pending ? id : undefined"
                />
                <Button v-if="canExceptionallyCancel === true" :label="t('Cancel POS draft')" severity="danger" outlined @click="cancellationVisible = true" />
              </div>
            </template>
          </Card>
          <SaleCancellationHistory v-if="order.cancelled_at || order.cancellation_reason" :order="orderForSharedCards" class="mt-4" />
          <Card v-if="order.cancellation_return" class="mt-4">
            <template #title>{{ t("Recorded return") }}</template>
            <template #content>
              <dl class="m-0 flex flex-col gap-3">
                <div>
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Cash returned") }}</dt>
                  <dd class="m-0 tabular-nums">{{ currencyCode }} {{ order.cancellation_return.cash_amount }}</dd>
                </div>
                <div>
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("QR returned") }}</dt>
                  <dd class="m-0 tabular-nums">{{ currencyCode }} {{ order.cancellation_return.qr_amount }}</dd>
                </div>
                <div v-if="order.cancellation_return.cash_register_shift_id !== null">
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Cash return shift") }}</dt>
                  <dd class="m-0">#{{ order.cancellation_return.cash_register_shift_id }}</dd>
                </div>
                <div>
                  <dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Return recorded at") }}</dt>
                  <dd class="m-0">
                    <time :datetime="order.cancellation_return.recorded_at">
                      {{ formatDatetimeWithOffset(order.cancellation_return.recorded_at) }}
                    </time>
                  </dd>
                </div>
              </dl>
            </template>
          </Card>
          <Card v-else-if="order.notes" class="mt-4">
            <template #title>{{ t("Notes") }}</template>
            <template #content>
              <p class="m-0 whitespace-pre-wrap text-surface-700 dark:text-surface-200">{{ order.notes }}</p>
            </template>
          </Card>
        </div>
      </aside>
    </div>
    <ExceptionalCancellationDialog v-if="canExceptionallyCancel === true" v-model:visible="cancellationVisible" :sale-id="order.id" />
  </div>
</template>
