<script setup lang="ts">
import { goBack } from "@composables/goBack";
import { Button, Card } from "primevue";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import type { AdminCollectionContext, ReceiptReassignmentOptions, SalesOrderResponse } from "@/Types/sales-order-types";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import SOPaymentsPanel from "../Components/SOPaymentsPanel.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";

defineOptions({ layout: AppLayout });

// eslint-disable-next-line vue/prop-name-casing -- Keep the Inertia response keys.
defineProps<{ order: SalesOrderResponse; collection: AdminCollectionContext } & ReceiptReassignmentOptions>();
const { t } = useI18n();
</script>

<template>
  <div>
    <div class="mb-3 flex items-center gap-3">
      <Button
        :aria-label="t('Back')"
        icon="fa fa-arrow-left"
        text
        rounded
        severity="secondary"
        @click="goBack"
      />
      <h2 class="m-0 text-2xl font-bold">{{ t("Sales Order") }} #{{ order.id }}</h2>
    </div>

    <SalesOrderStatusStepper :status="order.status" />

    <div class="grid grid-cols-12 gap-4">
      <div class="col-span-12 flex flex-col gap-4 lg:col-span-8">
        <SalesOrderSummaryCard :order="order" />
        <Card>
          <template #title>{{ t("Items") }}</template>
          <template #content><OrderItemsTable :items="order.items ?? []" /></template>
        </Card>
        <Card>
          <template #title>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span>{{ t("Payments") }}</span>
              <SOPaymentsPanel :key="order.id" :sale-id="order.id" :balance="order.exact.outstanding_balance" :collection="collection" />
            </div>
          </template>
          <template #content>
            <OrderPaymentsTable
              :payments="order.payments ?? []" :receipts="order.receipts ?? []" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id" :reassignment="{ reassignable_receipt_ids, receipt_reassignment_targets }" />
            <ReceiptCorrectionHistory :corrections="order.receipt_corrections ?? []" :sale-id="order.id" label-payment-application class="mt-4" />
          </template>
        </Card>
      </div>
      <aside class="col-span-12 lg:col-span-4">
        <div class="lg:sticky lg:top-4">
          <OrderTotalsCard
            :sub-total="order.exact?.sub_total ?? String(order.sub_total ?? 0)"
            :discount="order.exact?.discount ?? String(order.discount ?? 0)"
            :tax-amount="order.exact?.tax_amount ?? String(order.tax_amount ?? 0)"
            :total="order.exact?.total ?? String(order.total ?? 0)"
            :discount-type="order.discount_type"
            :discount-value="order.exact?.discount_value ?? String(order.discount_value ?? 0)"
          />
          <Card v-if="order.cancellation_reason || order.notes" class="mt-4">
            <template #title>{{ order.cancellation_reason ? t("Cancellation Reason") : t("Notes") }}</template>
            <template #content>
              <p class="m-0 whitespace-pre-wrap text-surface-700 dark:text-surface-200">{{ order.cancellation_reason ?? order.notes }}</p>
            </template>
          </Card>
        </div>
      </aside>
    </div>
  </div>
</template>
