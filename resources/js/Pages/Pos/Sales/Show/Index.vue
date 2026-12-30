<script setup lang="ts">
import { goBack } from "@composables/goBack";
import { Button, Card } from "primevue";
import { useI18n } from "vue-i18n";
import PosLayout from "@layouts/pos.vue";
import OrderItemsTable from "@pages/SalesOrders/Components/OrderItemsTable.vue";
import OrderPaymentsTable from "@pages/SalesOrders/Components/OrderPaymentsTable.vue";
import OrderTotalsCard from "@pages/SalesOrders/Components/OrderTotalsCard.vue";
import SaleActionHistory from "@pages/SalesOrders/Components/SaleActionHistory.vue";
import SaleCancellationHistory from "@pages/SalesOrders/Components/SaleCancellationHistory.vue";
import SalesOrderStatusStepper from "@pages/SalesOrders/Components/SalesOrderStatusStepper.vue";
import SalesOrderSummaryCard from "@pages/SalesOrders/Components/SalesOrderSummaryCard.vue";
import type { SalesOrderDetailResponse } from "@/Types/sales-order-types";

defineOptions({ layout: PosLayout });

defineProps<{ order: SalesOrderDetailResponse }>();

const { t } = useI18n();
</script>

<template>
  <div class="min-h-[calc(100dvh-3.5rem)] p-3 sm:p-4 lg:min-h-0 lg:p-6">
    <div class="mb-4 flex items-center gap-3">
      <Button
        :aria-label="t('Back')"
        icon="fa fa-arrow-left"
        text
        rounded
        severity="secondary"
        @click="goBack"
      />
      <h1 class="m-0 text-2xl font-bold">{{ t("Sales Order") }} #{{ order.id }}</h1>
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
              unified-history collapse-recorded-receipts-on-mobile :payments="order.payments ?? []" :receipts="order.receipts" :outstanding-balance="order.exact.outstanding_balance"
              :applied-amount="order.exact.applied_amount" />
          </template>
        </Card>
        <SaleActionHistory :entries="order.action_history" />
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
  </div>
</template>
