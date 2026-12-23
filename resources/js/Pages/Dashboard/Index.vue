<script setup lang="ts">
import { computed } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import { Button, Message } from "primevue";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import moment from "moment-timezone";
import AppLayout from "@/Layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useDatetimeFormatter } from "@/Composables/useDatetimeFormatter";
import { useDashboard } from "@/Composables/useDashboard";
import type { DashboardData, DashboardStore } from "@/Types/dashboard-types";
import DashboardFilters from "./Components/DashboardFilters.vue";
import DashboardSummary from "./Components/DashboardSummary.vue";
import SalesTrendChart from "./Components/SalesTrendChart.vue";
import InventoryAttentionPanel from "./Components/InventoryAttentionPanel.vue";
import ProductPerformanceTable from "./Components/ProductPerformanceTable.vue";
import CashShiftPanel from "./Components/CashShiftPanel.vue";
import StorePerformanceTable from "./Components/StorePerformanceTable.vue";

defineOptions({ layout: AppLayout });
const props = defineProps<{ dashboard: DashboardData; stores: DashboardStore[] }>();
const { t } = useI18n();
const page = usePage();
const { formatDatetime, formatZonedDatetime } = useDatetimeFormatter();
const { loading, stale, accessLost, errors, refresh, apply, hasWidgets } = useDashboard(() => props.dashboard);
const reportingPeriods = computed(() => [
  { label: "Selected period", segments: props.dashboard.period.segments },
  ...(props.dashboard.period.comparison_segments.length
    ? [{ label: "Comparison period", segments: props.dashboard.period.comparison_segments }]
    : []),
]);
const hasReferenceCutoff = computed(() => props.dashboard.period.reference_before !== props.dashboard.generated_at);

function formatBoundary(instant: string, timezone: string) {
  return `${formatZonedDatetime(instant, timezone)} (UTC${moment(instant).tz(timezone).format("Z")})`;
}
const scopeName = computed(
  () => props.stores.find((store) => store.id === props.dashboard.filters.store_id)?.name ?? t("All permitted stores"),
);

function salesDetails() {
  if (props.dashboard.links.sales) router.visit(props.dashboard.links.sales);
}
function alerts(storeId: number | null, tab: "low-stock" | "expiry") {
  router.visit(route("inventory.alerts", { store_id: storeId ?? props.dashboard.filters.store_id, per_store: 1, tab }));
}
function product(id: number) {
  router.visit(route("inventory.variants.show", { variant: id, store_id: props.dashboard.filters.store_id }));
}
function shiftDetails(id: number) {
  router.visit(route("shifts.show", { shift: id, _query: { return: page.url } }));
}
function closedShifts() {
  if (props.dashboard.links.shifts) router.visit(props.dashboard.links.shifts);
}
</script>

<template>
  <Head :title="t('Dashboard')" />
  <div class="flex min-w-0 flex-col gap-5 text-surface-900 dark:text-surface-0" :aria-busy="loading">
    <AdminPageHeader :title="t('Dashboard')" :description="t('Trading performance and store operations')">
      <template #actions>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300" aria-live="polite">
          {{ t("Updated {time}", { time: formatDatetime(dashboard.generated_at) }) }}
          <br />
          {{ t("Refreshes every five minutes") }}
        </p>
      </template>
    </AdminPageHeader>
    <DashboardFilters :filters="dashboard.filters" :stores="stores" :loading="loading" :errors="errors" @apply="apply" @refresh="refresh" />
    <Message v-if="stale" severity="warn" :closable="false" role="alert">
      <div class="flex flex-wrap items-center gap-3">
        <span>
          {{
            accessLost
              ? t("Dashboard access changed. Refresh to reload your permissions.")
              : t("Refresh failed. Showing the last successful results for the applied filters.")
          }}
        </span>
        <Button :label="t('Retry')" size="small" severity="secondary" :disabled="loading" @click="refresh" />
      </div>
    </Message>
    <template v-if="!accessLost">
      <div
        class="grid gap-2 border-b border-surface-200 pb-3 text-sm dark:border-surface-700"
      >
        <p class="m-0 font-semibold">
          {{ scopeName }}
          <span
            v-if="!dashboard.capabilities.all_sales && dashboard.capabilities.sales"
            class="font-normal text-surface-600 dark:text-surface-300"
          >
            · {{ t("Your sales only") }}
          </span>
        </p>
        <dl class="m-0 grid gap-x-6 gap-y-2 lg:grid-cols-2">
          <div v-for="period in reportingPeriods" :key="period.label" class="min-w-0">
            <dt class="font-medium">{{ t(period.label) }}</dt>
            <dd class="m-0 text-surface-600 dark:text-surface-300">
              <ul v-if="period.segments.length" class="m-0 grid list-none gap-1 p-0">
                <li v-for="segment in period.segments" :key="segment.start" class="flex flex-wrap gap-x-2">
                  <time :datetime="segment.start">{{ formatBoundary(segment.start, segment.timezone) }}</time>
                  <span aria-hidden="true">—</span>
                  <time :datetime="segment.end">{{ formatBoundary(segment.end, segment.timezone) }}</time>
                </li>
              </ul>
              <span v-else>{{ t("No elapsed time in this period") }}</span>
            </dd>
          </div>
        </dl>
        <div class="grid gap-1 text-surface-600 dark:text-surface-300">
          <p v-if="dashboard.period.segments.length || dashboard.period.comparison_segments.length" class="m-0">
            {{ t("Each interval includes its start and excludes its end.") }}
          </p>
          <p v-if="dashboard.period.timezone_changed" class="m-0">
            {{ t("The business timezone changed. Each interval is shown in the timezone in effect at the time.") }}
          </p>
          <p v-if="dashboard.period.elapsed_only" class="m-0">
            {{ t("Only elapsed time before the timezone change is included.") }}
          </p>
          <p v-if="hasReferenceCutoff" class="m-0">
            {{ t("Before {time}, unverified business dates use the previous reporting date as a reference.", {
              time: formatBoundary(dashboard.period.reference_before, dashboard.period.timezone),
            }) }}
          </p>
        </div>
      </div>
      <div
        v-if="!dashboard.store_count || !hasWidgets"
        class="rounded-lg border border-surface-200 bg-surface-0 px-5 py-12 text-center dark:border-surface-700 dark:bg-surface-800"
      >
        <h2 class="m-0 text-xl font-bold">
          {{ !dashboard.store_count ? t("No permitted stores") : t("No dashboard sections available") }}
        </h2>
        <p class="mb-0 mt-2 text-surface-600 dark:text-surface-300">
          {{ t("Ask an administrator to review your store assignments and permissions.") }}
        </p>
      </div>
      <template v-else>
        <DashboardSummary v-if="dashboard.sales" :sales="dashboard.sales" :comparison="dashboard.comparison" @details="salesDetails" />
        <div
          v-if="dashboard.trend || dashboard.inventory"
          class="grid grid-cols-1 gap-5"
          :class="{ 'xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]': dashboard.trend && dashboard.inventory }"
        >
          <SalesTrendChart v-if="dashboard.trend" :trend="dashboard.trend" />
          <InventoryAttentionPanel v-if="dashboard.inventory" :inventory="dashboard.inventory" @alerts="alerts" />
        </div>
        <div
          v-if="dashboard.products || dashboard.collections || dashboard.shifts"
          class="grid grid-cols-1 items-start gap-5"
          :class="{ 'xl:grid-cols-2': dashboard.products && (dashboard.collections || dashboard.shifts) }"
        >
          <ProductPerformanceTable
            v-if="dashboard.products"
            :products="dashboard.products"
            :show-profit="dashboard.capabilities.profit"
            :can-view="dashboard.capabilities.inventory_details"
            @product="product"
          />
          <CashShiftPanel
            v-if="dashboard.collections || dashboard.shifts"
            :collections="dashboard.collections"
            :shifts="dashboard.shifts"
            @shift="shiftDetails"
            @discrepancies="closedShifts"
          />
        </div>
        <StorePerformanceTable
          v-if="dashboard.stores && dashboard.store_count > 1"
          :stores="dashboard.stores"
          :show-profit="dashboard.capabilities.profit"
          @store="apply({ ...dashboard.filters, store_id: $event })"
          @page="apply(dashboard.filters, $event)"
        />
      </template>
    </template>
  </div>
</template>
