<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import {
  Badge,
  Button,
  Card,
  Column,
  DataTable,
  DatePicker,
  IconField,
  InputIcon,
  InputText,
  Menu,
  Popover,
  Select,
  useConfirm,
  useToast,
} from "primevue";
import axios from "axios";
import { computed, nextTick, onUnmounted, ref, useTemplateRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import { usePosStore } from "@composables/usePosStore";
import { usePosClient } from "@composables/usePosClient";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import PosLayout from "@layouts/pos.vue";
import OrderStatusBadge from "@pages/SalesOrders/Components/OrderStatusBadge.vue";
import PaymentStatusBadge from "@pages/SalesOrders/Components/PaymentStatusBadge.vue";
import type { PosSalesOrderResponse, SalesOrderFilters } from "@/Types/sales-order-types";
import type { MenuItem } from "primevue/menuitem";

defineOptions({ layout: PosLayout });

const props = defineProps<{
  orders: {
    data: PosSalesOrderResponse[];
  };
  filters: SalesOrderFilters;
  currentShiftId: number | null;
  currentShiftDraftCount: number;
}>();

const page = usePage();
const { t } = useI18n();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const { formatDatetime, parseDateOnly, toDateOnly, datePickerFormat } = useDatetimeFormatter();
const confirm = useConfirm();
const toast = useToast();
const posStore = usePosStore();
const posClient = usePosClient();

const search = ref(props.filters.search ?? "");
const status = ref(props.filters.status || "all");
const dateFrom = ref<Date | null>(parseDateOnly(props.filters.from ?? null));
const dateTo = ref<Date | null>(parseDateOnly(props.filters.to ?? null));
const filterPopover = ref();
const actionsMenu = useTemplateRef<{ toggle: (event: Event) => void }>("actionsMenu");
const discardingDrafts = ref(false);

const statusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Draft"), value: "draft" },
  { label: t("Validated"), value: "validated" },
  { label: t("Fulfilled"), value: "fulfilled" },
  { label: t("Completed"), value: "completed" },
  { label: t("Cancelled"), value: "cancelled" },
]);

const hasActiveFilters = computed(() => status.value !== "all" || dateFrom.value !== null || dateTo.value !== null || search.value !== "");
const activeFilterCount = computed(
  () => [status.value !== "all", dateFrom.value !== null, dateTo.value !== null, search.value !== ""].filter(Boolean).length,
);
const currentUserId = computed(() => page.props.auth.user?.id ?? null);
const actionsMenuItems = computed<MenuItem[]>(() => [
  {
    label: t("Discard all drafts"),
    icon: "fa fa-trash-can",
    disabled: props.currentShiftDraftCount === 0 || discardingDrafts.value,
    command: discardAllDrafts,
  },
]);

function applyFilters(): void {
  router.visit(route("pos.sales.index"), {
    data: {
      search: search.value || "",
      status: status.value === "all" ? "" : status.value,
      from: toDateOnly(dateFrom.value) ?? "",
      to: toDateOnly(dateTo.value) ?? "",
    },
    preserveState: true,
    replace: true,
  });
}

function resetFilters(): void {
  resettingFilters = true;
  clearTimeout(searchTimer);
  search.value = "";
  status.value = "all";
  dateFrom.value = null;
  dateTo.value = null;
  void nextTick(() => {
    resettingFilters = false;
    applyFilters();
  });
}

function customerName(order: PosSalesOrderResponse): string {
  return order.customer?.display_name || t("Walk-in");
}

function canResume(order: PosSalesOrderResponse): boolean {
  return (
    order.status === "draft" &&
    order.payment_status === "pending" &&
    currentUserId.value !== null &&
    order.user_id === currentUserId.value &&
    props.currentShiftId !== null &&
    order.cash_register_shift_id === props.currentShiftId
  );
}

function openOrder(order: PosSalesOrderResponse): void {
  router.visit(route(canResume(order) ? "pos.sales.edit" : "pos.sales.show", order.id));
}

function discardAllDrafts(): void {
  confirm.require({
    header: t("Discard all drafts"),
    message: t("Discard all {count} saved drafts for this shift?", { count: props.currentShiftDraftCount }),
    icon: "fa fa-triangle-exclamation",
    rejectLabel: t("Cancel"),
    acceptLabel: t("Discard all drafts"),
    acceptProps: { severity: "danger" },
    rejectProps: { severity: "secondary"},
    accept: async () => {
      discardingDrafts.value = true;

      try {
        const { discarded_count: discardedCount } = await posClient.discardCurrentShiftDrafts();
        if (posStore.draftId !== null) posStore.clearSale();
        toast.add({
          severity: "success",
          summary: t("Drafts discarded"),
          detail: t("{count} drafts were discarded", { count: discardedCount }),
          life: 3000,
          group: "pos",
        });
        router.reload({ only: ["orders", "currentShiftDraftCount"] });
      } catch (error) {
        toast.add({ severity: "error", summary: t("Unable to discard drafts"), detail: messageFor(error), life: 4000, group: "pos" });
      } finally {
        discardingDrafts.value = false;
      }
    },
  });
}

function toggleActionsMenu(event: Event): void {
  actionsMenu.value?.toggle(event);
}

function messageFor(error: unknown): string {
  if (axios.isAxiosError<{ message?: string }>(error)) {
    return error.response?.data.message ?? t("Unable to discard drafts");
  }

  return error instanceof Error ? error.message : t("Unable to discard drafts");
}

let searchTimer: ReturnType<typeof setTimeout>;
let resettingFilters = false;
watch(search, () => {
  if (resettingFilters) return;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => applyFilters(), 300);
});
watch([status, dateFrom, dateTo], () => {
  if (!resettingFilters) applyFilters();
});
onUnmounted(() => clearTimeout(searchTimer));
</script>

<template>
  <div class="min-h-[calc(100dvh-3.5rem)] p-3 sm:p-4 lg:min-h-0 lg:p-6">
    <div class="mb-4">
      <h1 class="m-0 text-2xl font-bold">{{ t("Sales") }}</h1>
    </div>

    <Card>
      <template #content>
        <DataTable :value="orders.data" data-key="id" resizable-columns>
          <template #empty>
            <div class="flex flex-col items-center py-10 text-surface-400">
              <i class="fa fa-receipt mb-3 text-4xl" aria-hidden="true"></i>
              <span>{{ t("No sales orders found") }}</span>
            </div>
          </template>

          <template #header>
            <div class="flex flex-wrap items-center gap-2">
              <Button
                type="button"
                icon="fa fa-filter"
                :label="t('Filters')"
                :severity="hasActiveFilters ? 'primary' : 'secondary'"
                outlined
                :pt="{ label: { class: 'hidden lg:inline' } }"
                @click="filterPopover.toggle($event)"
              />
              <Badge v-if="activeFilterCount > 0" :value="activeFilterCount" severity="primary" />
              <div class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto">
                <IconField icon-position="left" class="min-w-0 flex-1 sm:w-80">
                  <InputIcon class="fa fa-search" />
                  <InputText v-model="search" :placeholder="t('Search') + '...'" class="w-full" />
                </IconField>
                <Button
                  v-tooltip.top="t('Actions')"
                  type="button"
                  icon="fa fa-ellipsis-vertical"
                  severity="secondary"
                  outlined
                  :aria-label="t('Actions')"
                  @click="toggleActionsMenu"
                />
                <Menu ref="actionsMenu" :model="actionsMenuItems" popup />
              </div>
            </div>

            <Popover ref="filterPopover">
              <div class="flex min-w-72 flex-col gap-4 p-4">
                <div>
                  <label class="mb-1 block text-sm font-medium">{{ t("Status") }}</label>
                  <Select v-model="status" :options="statusOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div>
                  <label class="mb-1 block text-sm font-medium">{{ t("Date From") }}</label>
                  <DatePicker v-model="dateFrom" show-icon :placeholder="t('From')" :date-format="datePickerFormat" class="w-full" />
                </div>
                <div>
                  <label class="mb-1 block text-sm font-medium">{{ t("Date To") }}</label>
                  <DatePicker v-model="dateTo" show-icon :placeholder="t('To')" :date-format="datePickerFormat" class="w-full" />
                </div>
                <div class="flex justify-end border-t border-surface-200 pt-2 dark:border-surface-700">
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

          <Column field="id" :header="t('Order #')" style="min-width: 90px">
            <template #body="{ data }">#{{ data.id }}</template>
          </Column>
          <Column :header="t('Customer')" style="min-width: 170px">
            <template #body="{ data }">
              <div>
                <span>{{ customerName(data) }}</span>
                <small v-if="data.customer?.tax_id" class="block text-surface-500 dark:text-surface-400">
                  {{ data.customer.tax_id }}
                </small>
              </div>
            </template>
          </Column>
          <Column :header="t('Cashier')" style="min-width: 160px">
            <template #body="{ data }">{{ data.user?.full_name ?? "---" }}</template>
          </Column>
          <Column field="created_at" :header="t('Date')" style="min-width: 150px">
            <template #body="{ data }">{{ formatDatetime(data.created_at) }}</template>
          </Column>
          <Column field="status" :header="t('Status')" style="min-width: 130px">
            <template #body="{ data }"><OrderStatusBadge :status="data.status" /></template>
          </Column>
          <Column field="payment_status" :header="t('Payment')" style="min-width: 140px">
            <template #body="{ data }"><PaymentStatusBadge :status="data.payment_status" /></template>
          </Column>
          <Column field="items_count" :header="t('Items')" style="width: 90px" />
          <Column field="total" :header="t('Total')" style="min-width: 130px">
            <template #body="{ data }">
              <span class="font-semibold tabular-nums">{{ formatSaleAmount(data.exact?.total ?? data.total ?? 0, currencyCode, precision) }}</span>
            </template>
          </Column>
          <Column :header="t('Actions')" style="width: 140px">
            <template #body="{ data }">
              <Button
                v-tooltip.top="canResume(data) ? t('Continue') : t('View')"
                :aria-label="canResume(data) ? t('Continue') : t('View')"
                :icon="canResume(data) ? 'fa fa-arrow-right' : 'fa fa-eye'"
                text
                rounded
                @click="openOrder(data)"
              />
            </template>
          </Column>
        </DataTable>
      </template>
    </Card>
  </div>
</template>
