<script setup lang="ts">
import { goBack } from "@composables/goBack";
import { Button, Card } from "primevue";
import { shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import type { ReceiptReassignmentOptions, SalesOrderResponse } from "@/Types/sales-order-types";
import OrderTotalsCard from "../Components/OrderTotalsCard.vue";
import SalesOrderStatusStepper from "../Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "../Components/SalesOrderSummaryCard.vue";
import OrderItemsTable from "../Components/OrderItemsTable.vue";
import OrderPaymentsTable from "../Components/OrderPaymentsTable.vue";
import ReceiptCorrectionHistory from "../Components/ReceiptCorrectionHistory.vue";
import SaleCollectionDialog from "../Components/SaleCollectionDialog.vue";
import SaleCancellationHistory from "../Components/SaleCancellationHistory.vue";
import ExceptionalCancellationDialog from "./ExceptionalCancellationDialog.vue";

defineOptions({ layout: AppLayout });

// eslint-disable-next-line vue/prop-name-casing -- Keep the Inertia response keys.
defineProps<{ order: SalesOrderResponse; canReceivePayments: boolean; canExceptionallyCancel: boolean } & ReceiptReassignmentOptions>();
const { t } = useI18n();
const cancellationVisible = shallowRef(false);
const paymentsVisible = shallowRef(false);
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
          <template #title>{{ t("Payments") }}</template>
          <template #content>
            <OrderPaymentsTable
              :payments="order.payments ?? []" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" :sale-id="order.id" :reassignment="{ reassignable_receipt_ids, receipt_reassignment_targets }" />
            <ReceiptCorrectionHistory :corrections="order.receipt_corrections ?? []" :sale-id="order.id" class="mt-4" />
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
          <Card v-if="canExceptionallyCancel === true || canReceivePayments === true" class="mt-4">
            <template #title>{{ t("Next step") }}</template>
            <template #content>
              <div class="flex flex-col gap-3">
                <Button v-if="canReceivePayments === true" :label="t('Payments')" icon="fa fa-credit-card" outlined @click="paymentsVisible = true" />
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
    <SaleCollectionDialog v-if="canReceivePayments === true" v-model:visible="paymentsVisible" :sale-id="order.id" :balance="order.exact.outstanding_balance" />
  </div>
</template>
