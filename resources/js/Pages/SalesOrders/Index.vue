<script setup lang="ts">
import {
  DataTable,
  Card,
  Column,
  Button,
  Select,
  DatePicker,
  Popover,
  Badge,
  InputText,
  IconField,
  InputIcon,
  type DataTablePageEvent,
  type DataTableSortEvent,
} from "primevue";

import AppLayout from "@layouts/admin.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";

import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import type { SalesOrderResponse, SalesOrderFilters } from "@/Types/sales-order-types";
import OrderStatusBadge from "./Components/OrderStatusBadge.vue";
import PaymentStatusBadge from "./Components/PaymentStatusBadge.vue";
import { useI18n } from "vue-i18n";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  orders: {
    data: SalesOrderResponse[];
    meta: {
      current_page: number;
      last_page: number;
      per_page: number;
      total: number;
    };
  };
  filters: SalesOrderFilters;
  canViewAll: boolean;
  stores: Array<{ id: number; name: string }>;
}>();

const { formatDatetime, formatDateOnly, parseDateOnly, toDateOnly, datePickerFormat } = useDatetimeFormatter();
const { t } = useI18n();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));

const search = ref(props.filters.search ?? "");
const status = ref(props.filters.status || "all");
const paymentStatus = ref(props.filters.payment_status ?? "all");
const dateFrom = ref<Date | null>(parseDateOnly(props.filters.from ?? null));
const dateTo = ref<Date | null>(parseDateOnly(props.filters.to ?? null));
const sortField = ref("created_at");
const sortOrder = ref(-1);
const filterPopover = ref();
const storeId = ref<number | null>(props.filters.store_id ?? null);
const dateBasis = ref(props.filters.date_basis ?? "created");
const storeOptions = computed(() => [{ label: t("All permitted stores"), value: null }, ...props.stores.map((store) => ({ label: store.name, value: store.id }))]);
const dateBasisOptions = computed(() => [{ label: t("Created At"), value: "created" }, { label: t("Fulfilled at"), value: "fulfilled" }]);

const statusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Draft"), value: "draft" },
  { label: t("Validated"), value: "validated" },
  { label: t("Fulfilled"), value: "fulfilled" },
  { label: t("Completed"), value: "completed" },
  { label: t("Cancelled"), value: "cancelled" },
]);

const paymentStatusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Unpaid"), value: "unpaid" },
  { label: t("Pending"), value: "pending" },
  { label: t("Partially Paid"), value: "partially_paid" },
  { label: t("Paid"), value: "paid" },
  { label: t("Voided"), value: "voided" },
]);

const hasActiveFilters = computed(
  () => status.value !== "all" || paymentStatus.value !== "all" || dateFrom.value !== null || dateTo.value !== null || search.value !== "",
);

const activeFilterCount = computed(() => {
  let count = 0;
  if (status.value !== "all") count++;
  if (paymentStatus.value !== "all") count++;
  if (dateFrom.value !== null) count++;
  if (dateTo.value !== null) count++;
  if (search.value) count++;
  return count;
});

function applyFilters(overrides: Record<string, unknown> = {}) {
  const from = toDateOnly(dateFrom.value);
  const to = toDateOnly(dateTo.value);
  const samePeriod = from === props.filters.from && to === props.filters.to && dateBasis.value === props.filters.date_basis;
  const reportPeriod = samePeriod && storeId.value === props.filters.store_id ? props.filters.report_period : undefined;
  router.visit(route("sales-orders"), {
    data: {
      search: search.value || "",
      ...(reportPeriod ? { report_period: reportPeriod } : {
        store_id: storeId.value,
        date_basis: dateBasis.value,
        from: from ?? "",
        to: to ?? "",
        report_to: samePeriod && !props.filters.report_period ? props.filters.report_to : undefined,
      }),
      status: status.value === "all" ? "" : status.value,
      payment_status: paymentStatus.value === "all" ? "" : paymentStatus.value,
      order_by: sortField.value,
      order_direction: sortOrder.value === -1 ? "desc" : "asc",
      ...overrides,
    },
    preserveState: true,
    replace: true,
  });
}

function resetFilters() {
  search.value = "";
  storeId.value = null;
  dateBasis.value = "created";
  status.value = "all";
  paymentStatus.value = "all";
  dateFrom.value = null;
  dateTo.value = null;
  applyFilters();
}

let searchTimer: ReturnType<typeof setTimeout>;
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => applyFilters(), 300);
});

watch(status, () => applyFilters());
watch(storeId, () => applyFilters());
watch(dateBasis, () => applyFilters());
watch(paymentStatus, () => applyFilters());
watch(dateFrom, () => applyFilters());
watch(dateTo, () => applyFilters());

const onPage = (event: DataTablePageEvent) => {
  applyFilters({ page: event.page + 1, per_page: event.rows });
};

const onSort = (event: DataTableSortEvent) => {
  sortField.value = typeof event.sortField === "string" ? event.sortField : "created_at";
  sortOrder.value = event.sortOrder ?? -1;
  applyFilters();
};

function customerName(order: SalesOrderResponse): string {
  if (order.customer?.display_name) return order.customer.display_name;
  return t("Walk-in");
}

</script>

<template>
  <div>
    <div class="flex flex-row justify-between mb-3">
      <h2 class="text-2xl font-bold flex items-end m-0">
        {{ t("Sales Orders") }}
      </h2>
      <Button
        v-can="'sales.manage'"
        :label="t('Create Sales Order')"
        icon="fa fa-add"
        raised
        class="ml-2 uppercase"
        @click="router.visit(route('sales-orders.create'))"
      />
    </div>
    <p v-if="filters.date_basis === 'fulfilled'" class="text-sm text-surface-600 dark:text-surface-300">
      {{ t("Fulfilled sales, excluding draft and cancelled orders") }}
      <span v-if="filters.report_period">
        · {{ t("Dashboard reporting period: {from} to {to}", {
          from: formatDateOnly(filters.from ?? null), to: formatDateOnly(filters.to ?? null),
        }) }}
      </span>
      <span v-else-if="filters.report_to"> · {{ t("Before {time}", { time: formatDatetime(filters.report_to) }) }}</span>
    </p>
    <Card>
      <template #content>
        <DataTable
          :value="orders.data"
          resizable-columns
          lazy
          :total-records="props.orders.meta.total"
          :rows="props.orders.meta.per_page"
          :first="(props.orders.meta.current_page - 1) * props.orders.meta.per_page"
          paginator
          sort-field="created_at"
          :sort-order="-1"
          @page="onPage($event)"
          @sort="onSort($event)"
        >
          <template #empty>
            <div class="flex flex-col items-center py-8 text-surface-400">
              <i class="fa fa-file-invoice-dollar text-4xl mb-3"></i>
              <span>{{ t("No sales orders found") }}</span>
            </div>
          </template>
          <template #header>
            <div class="flex items-center gap-2">
              <Button
                type="button"
                icon="fa fa-filter"
                :label="t('Filters')"
                :severity="hasActiveFilters ? 'primary' : 'secondary'"
                outlined
                :pt="{label: {class: 'hidden sm:inline'}}"
                @click="filterPopover.toggle($event)"
              />
              <Badge v-if="activeFilterCount > 0" :value="activeFilterCount" severity="primary" />
              <IconField icon-position="left" class="flex-1 sm:flex-none sm:w-80 sm:ml-auto">
                <InputIcon class="fa fa-search" />
                <InputText v-model="search" :placeholder="t('Search') + '...'" class="w-full" />
              </IconField>
            </div>

            <Popover ref="filterPopover">
              <div class="flex flex-col gap-4 p-4 min-w-72">
                <p v-if="filters.report_period" class="m-0 max-w-xs text-sm text-surface-600 dark:text-surface-300">
                  {{ t("Changing the store, dates or date basis leaves the Dashboard reporting period.") }}
                </p>
                <div>
                  <label for="sales-store-filter" class="mb-1 block text-sm font-medium">{{ t("Store") }}</label>
                  <Select v-model="storeId" input-id="sales-store-filter" :options="storeOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div>
                  <label for="sales-date-basis" class="mb-1 block text-sm font-medium">{{ t("Date basis") }}</label>
                  <Select v-model="dateBasis" input-id="sales-date-basis" :options="dateBasisOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div>
                  <label class="text-sm font-medium mb-1 block">{{ t("Status") }}</label>
                  <Select v-model="status" :options="statusOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div>
                  <label class="text-sm font-medium mb-1 block">{{ t("Payment Status") }}</label>
                  <Select v-model="paymentStatus" :options="paymentStatusOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div>
                  <label class="text-sm font-medium mb-1 block">{{ t("Date From") }}</label>
                  <DatePicker v-model="dateFrom" :show-icon="true" :placeholder="t('From')" :date-format="datePickerFormat" class="w-full" />
                </div>
                <div>
                  <label class="text-sm font-medium mb-1 block">{{ t("Date To") }}</label>
                  <DatePicker v-model="dateTo" :show-icon="true" :placeholder="t('To')" :date-format="datePickerFormat" class="w-full" />
                </div>
                <div class="flex justify-end pt-2 border-t border-surface-200 dark:border-surface-700">
                  <Button
                    type="button"
                    :label="t('Clear')"
                    icon="fa fa-times"
                    severity="secondary"
                    text
                    size="small"
                    :disabled="!hasActiveFilters"
                    @click="resetFilters"
                  />
                </div>
              </div>
            </Popover>
          </template>
          <Column field="id" :header="t('Order #')" sortable style="min-width: 80px">
            <template #body="{ data }">#{{ data.id }}</template>
          </Column>
          <Column field="customer" :header="t('Customer')" sortable style="min-width: 180px">
            <template #body="{ data }">
              {{ customerName(data) }}
            </template>
          </Column>
          <Column field="store" :header="t('Store')" sortable style="min-width: 150px">
            <template #body="{ data }">
              {{ data.store?.name ?? "---" }}
            </template>
          </Column>
          <Column field="created_at" :header="t('Date')" sortable style="min-width: 140px">
            <template #body="{ data }">
              {{ formatDatetime(data.created_at) }}
            </template>
          </Column>
          <Column field="status" :header="t('Status')" sortable style="width: 140px">
            <template #body="{ data }">
              <OrderStatusBadge :status="data.status" />
            </template>
          </Column>
          <Column field="payment_status" :header="t('Payment')" sortable style="width: 150px">
            <template #body="{ data }">
              <PaymentStatusBadge :status="data.payment_status" />
            </template>
          </Column>
          <Column field="items_count" :header="t('Items')" sortable style="width: 100px">
            <template #body="{ data }">
              {{ data.items_count }}
            </template>
          </Column>
          <Column field="total" :header="t('Total')" sortable style="min-width: 120px">
            <template #body="{ data }">
              {{ formatSaleAmount(data.exact?.total ?? data.total ?? 0, currencyCode, precision) }}
            </template>
          </Column>
          <Column :header="t('Actions')" :pt="{ columnHeaderContent: 'justify-start' }">
            <template #body="{ data }">
              <div class="flex justify-start gap-2">
                <Button
                  v-tooltip.top="t('Open')"
                  icon="fa fa-arrow-up-right-from-square"
                  text
                  size="large"
                  rounded
                  @click="router.visit(route('sales-orders.show', data.id))"
                />
              </div>
            </template>
          </Column>
        </DataTable>
      </template>
    </Card>
  </div>
</template>
