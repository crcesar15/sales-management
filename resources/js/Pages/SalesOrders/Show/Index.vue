<script setup lang="ts">
import { Button, Card } from "primevue";
import { computed, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import type { AdminCollectionContext, PaymentAnnulmentOffer, ReceiptReassignmentOptions, SalesOrderDetailResponse, SalesReceiptDocumentation } from "@/Types/sales-order-types";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";
import SOPaymentsPanel from "../Components/SOPaymentsPanel.vue";
import SaleActionHistory from "../Components/SaleActionHistory.vue";
import SaleCancellationHistory from "../Components/SaleCancellationHistory.vue";
import ExceptionalCancellationDialog from "./ExceptionalCancellationDialog.vue";
import PaymentAnnulment from "./PaymentAnnulment.vue";
import QrReceiptDocumentation from "./QrReceiptDocumentation.vue";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  order: SalesOrderDetailResponse;
  collection?: AdminCollectionContext;
  paymentAnnulments?: Partial<Record<number, PaymentAnnulmentOffer>>;
  receiptDocumentation?: Partial<Record<number, SalesReceiptDocumentation>>;
  canExceptionallyCancel: boolean;
  // eslint-disable-next-line vue/prop-name-casing -- Keep the Inertia response keys.
} & ReceiptReassignmentOptions>();
const documentedReceipts = computed(() => (props.order.receipts ?? []).flatMap((receipt) => {
  const documentation = props.receiptDocumentation?.[receipt.id];
  return documentation ? [{ receipt, documentation }] : [];
}));
const annulmentPayments = computed(() => (props.order.payments ?? []).flatMap((payment) => {
  const offer = props.paymentAnnulments?.[payment.id];
  return offer ? [{ payment, offer }] : [];
}));
const { t } = useI18n();
const cancellationVisible = shallowRef(false);
const pendingCollectionSaleId = shallowRef<number>();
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
        <SalesOrderSummaryCard stronger-secondary-contrast :order="order" />
        <Card>
          <template #title>{{ t("Items") }}</template>
          <template #content><OrderItemsTable stronger-secondary-contrast :items="order.items ?? []" /></template>
        </Card>
        <Card>
          <template #title>{{ t("Payments") }}</template>
          <template #content>
            <OrderPaymentsTable
              compact-receipts collapse-recorded-receipts-on-mobile plain-payment-labels :payments="order.payments ?? []" :receipts="order.receipts" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id" :reassignment="{ reassignable_receipt_ids, receipt_reassignment_targets }"
              :annulled-payment-ids="annulmentPayments.filter(({ offer }) => offer.annulment).map(({ payment }) => payment.id)" />
            <PaymentAnnulment
              v-for="{ payment, offer } in annulmentPayments" :key="payment.id"
              :sale-id="order.id" :payment="payment" :offer="offer"
            />
            <QrReceiptDocumentation
              v-for="{ receipt, documentation } in documentedReceipts" :key="receipt.id"
              :sale-id="order.id" :receipt="receipt" :documentation="documentation"
            />
            <ReceiptCorrectionHistory :corrections="order.receipt_corrections ?? []" :sale-id="order.id" label-payment-application class="mt-4" />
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
          <SaleCancellationHistory v-if="order.cancelled_at || order.cancellation_reason" :order="order" class="mt-4" />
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
