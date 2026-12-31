<script setup lang="ts">
import { Badge, Button, Card, Column, DataTable, Dialog, IconField, InputIcon, InputText, Popover, Skeleton } from "primevue";
import { computed, nextTick, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import { useCurrencyFormatter } from "@composables/useCurrencyFormatter";
import { formatSaleAmount, salePrecision } from "@/Utils/salesOrderTotals";
import type { SalesOrderListResponse, SalesOrderListSettings, SalesOrderResponse, SalesOrderSortField, SalesOrderWebFilters } from "@/Types/sales-order-types";
import OrderStatusBadge from "./Components/OrderStatusBadge.vue";
import PaymentStatusBadge from "./Components/PaymentStatusBadge.vue";
import SalesOrderListFilters from "./Components/SalesOrderListFilters.vue";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  orders: SalesOrderListResponse;
  filters: SalesOrderWebFilters;
  stores: { id: number; name: string }[];
}>();

const { t } = useI18n();
const { formatDatetime, formatDateOnly } = useDatetimeFormatter();
const { getSetting } = useAuth();
const { currencyCode } = useCurrencyFormatter();
const precision = computed(() => salePrecision(getSetting("finance", "decimal_precision")));
const defaults: SalesOrderListSettings = {
  store_id: null, date_basis: "created", from: "", to: "", status: "", payment_status: "",
  order_by: "created_at", order_direction: "desc", per_page: 20,
};

const columns = [
  { field: "id", label: "Order #", width: "9%", numeric: false },
  { field: "customer", label: "Customer", width: "16%", numeric: false },
  { field: "store", label: "Store", width: "11%", numeric: false },
  { field: "created_at", label: "Date", width: "13%", numeric: false },
  { field: "status", label: "Status", width: "12%", numeric: false },
  { field: "payment_status", label: "Payment", width: "15%", numeric: false },
  { field: "items_count", label: "Items", width: "7%", numeric: true },
  { field: "total", label: "Total", width: "10%", numeric: true },
] as const;
const sortOptions = computed(() => columns.map(({ field, label }) => ({ value: field, label: t(field === "created_at" ? "Creation date" : label) })));
const saleStatuses = computed(() => [
  { label: t("All sale statuses"), value: "" },
  { label: t("Draft"), value: "draft" },
  { label: t("Validated"), value: "validated" },
  { label: t("Fulfilled"), value: "fulfilled" },
  { label: t("Completed"), value: "completed" },
  { label: t("Cancelled"), value: "cancelled" },
] satisfies { label: string; value: SalesOrderListSettings["status"] }[]);
const paymentStatuses = computed(() => [
  { label: t("All payment statuses"), value: "" },
  { label: t("Unpaid"), value: "unpaid" },
  { label: t("Pending"), value: "pending" },
  { label: t("Partially Paid"), value: "partially_paid" },
  { label: t("Paid"), value: "paid" },
  { label: t("Voided"), value: "voided" },
] satisfies { label: string; value: SalesOrderListSettings["payment_status"] }[]);

const meta = computed(() => props.orders.meta);
const appliedSettings = computed<SalesOrderListSettings>(() => ({
  store_id: props.filters.store_id ?? defaults.store_id,
  date_basis: props.filters.date_basis ?? defaults.date_basis,
  from: props.filters.from ?? defaults.from,
  to: props.filters.to ?? defaults.to,
  status: props.filters.status ?? defaults.status,
  payment_status: props.filters.payment_status ?? defaults.payment_status,
  order_by: props.filters.order_by ?? defaults.order_by,
  order_direction: props.filters.order_direction ?? defaults.order_direction,
  per_page: meta.value.per_page,
}));
const applied = computed(() => ({
  ...appliedSettings.value,
  page: meta.value.current_page,
  search: props.filters.search ?? "",
  report_period: props.filters.report_period || undefined,
  report_to: props.filters.report_to || undefined,
}));
type Query = typeof applied.value;

const search = shallowRef(applied.value.search);
const workspace = useTemplateRef<HTMLElement>("workspace");
const resultsHeading = useTemplateRef<HTMLElement>("resultsHeading");
const deniedHeading = useTemplateRef<HTMLElement>("deniedHeading");
const workspaceWidth = shallowRef(0);
const compact = computed(() => workspaceWidth.value < 1024);
const filterOpen = shallowRef(false);
const filterOverlay = useTemplateRef<InstanceType<typeof Popover> | InstanceType<typeof Dialog>>("filterOverlay");
const filterForm = useTemplateRef<InstanceType<typeof SalesOrderListFilters>>("filterForm");
const resumedDraft = shallowRef<ReturnType<InstanceType<typeof SalesOrderListFilters>["snapshot"]> & { control?: string }>();
const pending = shallowRef<{ query: Query; cancel?: () => void }>();
const failedQuery = shallowRef<Query>();
const accessDenied = shallowRef(false);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(workspace, (element, _, onCleanup) => {
  if (!element) return;
  const measure = () => { workspaceWidth.value = element.clientWidth; };
  measure();
  const observer = new ResizeObserver(measure);
  observer.observe(element);
  // Capture reflow before PrimeVue's viewport resize listener dismisses the popover.
  window.addEventListener("resize", measure, true);
  onCleanup(() => {
    window.removeEventListener("resize", measure, true);
    observer.disconnect();
  });
});

onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  const request = pending.value;
  pending.value = undefined;
  request?.cancel?.();
});

watch(() => props.filters, () => {
  if (accessDenied.value || pending.value) return;
  clearTimeout(searchTimer);
  search.value = applied.value.search;
  failedQuery.value = undefined;
  if (filterOpen.value) closeFilters();
});

function sameQuery(a: Query, b: Query) {
  return (Object.keys(a) as (keyof Query)[]).every(key => a[key] === b[key]);
}

function visit(query: Query) {
  if (accessDenied.value) return;
  clearTimeout(searchTimer);
  const previous = pending.value;
  if (previous && sameQuery(previous.query, query)) return;
  if (!previous && !failedQuery.value && sameQuery(applied.value, query)) return;
  const request: NonNullable<typeof pending.value> = { query };
  pending.value = request;
  failedQuery.value = undefined;
  previous?.cancel?.();

  const { report_period, report_to, store_id, date_basis, from, to, ...data } = query;
  const fail = () => {
    if (pending.value === request) failedQuery.value = query;
    return false;
  };
  router.visit(route("sales-orders"), {
    data: {
      ...data,
      search: data.search || undefined,
      status: data.status || undefined,
      payment_status: data.payment_status || undefined,
      page: data.page === 1 ? undefined : data.page,
      ...(report_period ? { report_period } : { store_id: store_id ?? undefined, date_basis, from: from || undefined, to: to || undefined, report_to }),
    },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onCancelToken: ({ cancel }) => { request.cancel = cancel; },
    onError: fail,
    onHttpException: ({ status }) => {
      if (status !== 403) return fail();
      if (pending.value === request) {
        clearTimeout(searchTimer);
        closeFilters();
        accessDenied.value = true;
        void nextTick(() => deniedHeading.value?.focus());
      }
      return false;
    },
    onNetworkError: fail,
    onFinish: () => {
      if (pending.value === request) pending.value = undefined;
    },
  });
}

function changeQuery(changes: Partial<Omit<Query, "search" | "page">> = {}, base = pending.value?.query ?? applied.value, page = 1) {
  visit({ ...base, ...changes, search: search.value.trim(), page });
}

function changeSettings(settings: Partial<SalesOrderListSettings>, clearCutoff = false, base = pending.value?.query ?? applied.value) {
  const next = { ...base, ...settings };
  const samePeriod = next.from === base.from && next.to === base.to && next.date_basis === base.date_basis;
  // The signed dashboard selection owns the store and dates; the legacy cutoff is independent of store selection.
  const report_period = samePeriod && next.store_id === base.store_id && !clearCutoff ? base.report_period : undefined;
  changeQuery({
    ...settings,
    report_period,
    report_to: report_period || (samePeriod && !base.report_period && !clearCutoff) ? base.report_to : undefined,
  }, base);
}

function updateSearch(value?: string) {
  search.value = value ?? "";
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (search.value.trim() !== (pending.value?.query ?? applied.value).search || failedQuery.value) changeQuery();
  }, 300);
}

function focusSearch() {
  workspace.value?.querySelector<HTMLInputElement>("#sales-search")?.focus();
}

function clearSearch() {
  search.value = "";
  changeQuery();
  focusSearch();
}

const periodDefaults = { date_basis: defaults.date_basis, from: defaults.from, to: defaults.to };
const chips = computed(() => {
  const { store_id, date_basis, from, to, status, payment_status, report_to, report_period } = applied.value;
  const periodLabel = t(date_basis === "fulfilled" ? "Fulfilled at" : "Created At");
  const periodDates = from && to ? `${formatDateOnly(from)} – ${formatDateOnly(to)}`
    : from ? `${t("From")} ${formatDateOnly(from)}` : to ? `${t("To")} ${formatDateOnly(to)}` : "";
  const store = props.stores.find(store => store.id === store_id);
  return [
    { key: "store", active: store_id !== null, label: store ? `${t("Store")}: ${store.name}` : t("Store"), clear: { store_id: null } },
    { key: "period", active: Boolean(from || to || date_basis !== defaults.date_basis || report_to || report_period),
      label: periodDates ? `${periodLabel}: ${periodDates}` : periodLabel, clear: periodDefaults },
    { key: "status", active: Boolean(status), label: `${t("Status")}: ${saleStatuses.value.find(option => option.value === status)?.label ?? status}`,
      clear: { status: defaults.status } },
    { key: "payment", active: Boolean(payment_status), label: `${t("Payment")}: ${paymentStatuses.value.find(option => option.value === payment_status)?.label ?? payment_status}`,
      clear: { payment_status: defaults.payment_status } },
  ].filter(chip => chip.active);
});
const hasQuery = computed(() => Boolean(applied.value.search || chips.value.length));
const filterName = computed(() => {
  const label = t(compact.value ? "Filter and sort" : "Sales filters");
  return chips.value.length ? `${label}, ${t("{count} applied filters", chips.value.length)}` : label;
});

function clearQuery() {
  search.value = "";
  changeSettings({ ...periodDefaults, store_id: null, status: "", payment_status: "" }, true);
  focusSearch();
}

function filterTrigger() {
  return workspace.value?.querySelector<HTMLButtonElement>("#sales-filters-button");
}

function focusFilterTrigger() {
  (filterTrigger() ?? resultsHeading.value)?.focus({ preventScroll: true });
}

function toggleFilters(event: MouseEvent) {
  if (filterOpen.value) closeFilters();
  else if (compact.value) filterOpen.value = true;
  else (filterOverlay.value as InstanceType<typeof Popover> | null)?.show(event);
}

function closeFilters() {
  filterOpen.value = false;
  resumedDraft.value = undefined;
  if (!compact.value) (filterOverlay.value as InstanceType<typeof Popover> | null)?.hide?.();
}

function onFiltersShow() {
  filterOpen.value = true;
  resumedDraft.value = undefined;
}

function onFiltersHide() {
  if (resumedDraft.value) return;
  filterOpen.value = false;
  const overlay = document.getElementById("sales-filters");
  void nextTick(() => {
    if (!accessDenied.value && (document.activeElement === document.body || overlay?.contains(document.activeElement))) focusFilterTrigger();
  });
}

watch(compact, (isCompact) => {
  if (!filterOpen.value) return;
  const focused = document.activeElement;
  const focusedId = document.getElementById("sales-filters")?.contains(focused) ? focused?.id : resumedDraft.value?.control;
  const compactOnly = ["sales-sort-field", "sales-sort-direction", "sales-sheet-size"];
  resumedDraft.value = {
    ...(filterForm.value?.snapshot() ?? resumedDraft.value ?? { settings: appliedSettings.value, clearReportCutoff: false }),
    control: !isCompact && compactOnly.includes(focusedId ?? "") ? undefined : focusedId || undefined,
  };
}, { flush: "sync" });

watch(filterOverlay, overlay => {
  if (!overlay || compact.value || !filterOpen.value || !resumedDraft.value) return;
  const trigger = filterTrigger();
  if (trigger) (overlay as InstanceType<typeof Popover>).show(new Event("resize"), trigger);
}, { flush: "post" });

const filterOverlayProps = computed(() => compact.value ? {
  visible: filterOpen.value,
  header: t("Sales filters"),
  position: "bottom",
  modal: true,
  draggable: false,
  dismissableMask: true,
  closeButtonProps: { id: "sales-filters-close", "aria-label": t("Close filters"), severity: "secondary", text: true, rounded: true, class: "min-h-11 min-w-11" },
  pt: {
    root: { id: "sales-filters", class: "!m-0 w-full max-w-xl !max-h-[calc(100dvh_-_0.75rem)] !rounded-b-none" },
    header: { class: "shrink-0 !px-4 !py-2" },
    content: { class: "!flex min-h-0 flex-col !p-0" },
  },
} : {
  pt: {
    root: { id: "sales-filters", "aria-labelledby": "sales-filter-heading", class: "w-[min(30rem,calc(100vw_-_2rem))]" },
    content: { class: "flex max-h-[calc(100dvh_-_2rem)] min-h-0 flex-col !p-0" },
  },
});

function applySettings(settings: SalesOrderListSettings, clearCutoff: boolean) {
  closeFilters();
  changeSettings(settings, clearCutoff, applied.value);
}

const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const pageSizes = computed(() => [...new Set([10, 20, 50, meta.value.per_page])].sort((a, b) => a - b));
const range = computed(() => {
  const first = (meta.value.current_page - 1) * meta.value.per_page;
  return t("Showing {start}–{end} of {total}", { start: first + 1, end: first + props.orders.data.length, total: meta.value.total });
});
const pageLinks = computed(() => {
  const count = Math.min(meta.value.last_page, workspaceWidth.value < 360 ? 1 : 3);
  const start = Math.max(1, Math.min(meta.value.current_page - Math.floor(count / 2), meta.value.last_page - count + 1));
  return Array.from({ length: count }, (_, index) => start + index);
});
const sortNote = computed(() => applied.value.order_by === "created_at" && applied.value.order_direction === "desc"
  ? t("Created: newest first")
  : `${sortOptions.value.find(option => option.value === applied.value.order_by)?.label}: ${t(applied.value.order_direction === "asc" ? "Ascending" : "Descending")}`);

function sortBy(field: SalesOrderSortField) {
  const order_direction = field === applied.value.order_by
    ? applied.value.order_direction === "desc" ? "asc" : "desc"
    : ["customer", "store", "status", "payment_status"].includes(field) ? "asc" : "desc";
  changeQuery({ order_by: field, order_direction });
}

function changePageSize(event: Event) {
  const select = event.currentTarget as HTMLSelectElement;
  const per_page = Number(select.value);
  select.value = String(meta.value.per_page);
  changeQuery({ per_page });
}

function changePage(page: number) {
  // A pending refinement or edited search belongs on page one, not a page from the old results.
  const base = pending.value?.query ?? applied.value;
  const sameResults = search.value.trim() === applied.value.search && sameQuery({ ...base, page: applied.value.page }, applied.value);
  changeQuery({}, base, sameResults ? page : 1);
  resultsHeading.value?.focus({ preventScroll: !compact.value });
}

function retry() {
  if (failedQuery.value) {
    if (search.value.trim() === failedQuery.value.search) visit(failedQuery.value);
    else changeQuery({}, failedQuery.value);
  }
  resultsHeading.value?.focus({ preventScroll: true });
}

function customerName(order: SalesOrderResponse) {
  return order.customer?.display_name || t("Walk-in");
}

function total(order: SalesOrderResponse) {
  return formatSaleAmount(order.exact?.total ?? order.total ?? 0, currencyCode, precision.value);
}

const resultState = "grid min-h-48 content-center justify-items-center gap-2 rounded-md border border-surface-200 p-4 text-center dark:border-surface-700 [&>h2]:!m-0 [&>h2]:text-lg [&>h2]:font-semibold [&>p]:!m-0 [&>p]:max-w-lg [&>p]:text-surface-600 dark:[&>p]:text-surface-300";
</script>

<template>
  <div ref="workspace" class="min-w-0">
    <AdminPageHeader :title="t('Sales orders')" title-id="sales-title" class="mb-4">
      <template #actions>
        <Button v-if="!accessDenied && stores.length" v-can="'sales.create'" :label="t('Add')" :aria-label="t('Add sales order')" icon="fa fa-plus" class="min-h-11" @click="router.visit(route('sales-orders.create'))" />
      </template>
    </AdminPageHeader>
    <p v-if="!accessDenied && filters.date_basis === 'fulfilled'" class="text-sm text-surface-600 dark:text-surface-300">
      {{ t("Fulfilled sales, excluding draft and cancelled orders") }}
      <span v-if="filters.report_period">
        · {{ t("Dashboard reporting period: {from} to {to}", { from: formatDateOnly(filters.from ?? null), to: formatDateOnly(filters.to ?? null) }) }}
      </span>
      <span v-else-if="filters.report_to"> · {{ t("Before {time}", { time: formatDatetime(filters.report_to) }) }}</span>
    </p>

    <Card class="min-w-0" :pt="{ body: { class: compact ? '!p-3' : '' } }">
      <template #content>
        <section class="min-w-0" aria-labelledby="sales-results-title">
          <h2 id="sales-results-title" ref="resultsHeading" class="sr-only" tabindex="-1">{{ t("Sales results") }}</h2>
          <template v-if="!accessDenied && stores.length">
            <div class="flex items-end justify-between gap-2">
              <div :class="compact ? 'min-w-0 flex-1' : 'w-80'">
                <label for="sales-search" :class="compact ? 'sr-only' : 'mb-1 block text-sm font-medium'">{{ t("Search sales") }}</label>
                <IconField>
                  <InputIcon class="fa fa-search" aria-hidden="true" />
                  <InputText id="sales-search" :model-value="search" :placeholder="t('Order, customer or email')" autocomplete="off" maxlength="255" class="min-h-11 w-full" :class="{ '!pr-12': search }" @update:model-value="updateSearch" />
                  <Button v-if="search" type="button" :aria-label="t('Clear search field')" icon="fa fa-xmark" severity="secondary" text rounded class="!absolute inset-y-0 right-0 min-w-11" @click="clearSearch" />
                </IconField>
              </div>
              <Button
                id="sales-filters-button" type="button" :aria-label="filterName" aria-haspopup="dialog" :aria-expanded="filterOpen"
                :aria-controls="filterOpen ? 'sales-filters' : undefined" :severity="chips.length ? 'primary' : 'secondary'"
                outlined class="min-h-11 min-w-11 shrink-0" @click="toggleFilters"
              >
                <i class="fa fa-sliders" aria-hidden="true" />
                <span v-if="!compact || workspaceWidth >= 340">{{ t(compact && workspaceWidth >= 560 ? "Filter and sort" : "Filters") }}</span>
                <Badge v-if="chips.length" :value="chips.length" severity="primary" aria-hidden="true" />
              </Button>
            </div>

            <component
              :is="compact ? Dialog : Popover" ref="filterOverlay" v-bind="filterOverlayProps"
              @show="onFiltersShow" @hide="onFiltersHide" @update:visible="closeFilters"
            >
              <SalesOrderListFilters
                ref="filterForm" :compact="compact" :applied="appliedSettings" :defaults="defaults" :applied-count="chips.length"
                :resumed-draft="resumedDraft" :focus-control="resumedDraft?.control"
                :report-period="Boolean(applied.report_period)" :report-cutoff="Boolean(applied.report_to || applied.report_period)"
                :stores="stores" :sale-statuses="saleStatuses" :payment-statuses="paymentStatuses"
                :sort-options="sortOptions" :page-sizes="pageSizes" @apply="applySettings" @dismiss="closeFilters"
              />
            </component>

            <div v-if="chips.length" class="mt-3 flex flex-wrap gap-2">
              <Button
                v-for="chip in chips" :key="chip.key" :label="chip.label" :aria-label="t('Remove filter: {filter}', { filter: chip.label })"
                icon="fa fa-xmark" icon-pos="right" type="button" severity="secondary" outlined rounded size="small" class="min-h-11 max-w-full text-left wrap-anywhere"
                @click="changeSettings(chip.clear, chip.key === 'period'); focusFilterTrigger()"
              />
            </div>
            <div class="my-3 flex min-h-6 flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm text-surface-600 dark:text-surface-300">
              <p role="status" aria-atomic="true" class="!m-0 font-semibold">
                {{ pending ? t("Loading sales…") : failedQuery ? "" : t("{count} sales", meta.total) }}
              </p>
              <p v-if="!failedQuery" class="!m-0">
                <i :class="applied.order_direction === 'asc' ? 'fa fa-arrow-up' : 'fa fa-arrow-down'" aria-hidden="true" />
                {{ sortNote }}
              </p>
            </div>
          </template>

          <div :aria-busy="Boolean(pending) && !accessDenied">
            <div v-if="accessDenied" :class="resultState">
              <i class="fa fa-lock" aria-hidden="true" />
              <h2 ref="deniedHeading" tabindex="-1">{{ t("You do not have access to sales orders") }}</h2>
              <p>{{ t("If you need to view sales, ask an administrator for access.") }}</p>
            </div>
            <div v-else-if="failedQuery" role="alert" :class="resultState">
              <i class="fa fa-triangle-exclamation" aria-hidden="true" />
              <h2>{{ t("Could not load sales") }}</h2>
              <p>{{ t("Your search and applied filters were kept. You can try again.") }}</p>
              <Button :label="t('Retry')" severity="secondary" outlined @click="retry" />
            </div>
            <div v-else-if="!stores.length" :class="resultState">
              <i class="fa fa-lock" aria-hidden="true" />
              <h2>{{ t("No stores available for sales") }}</h2>
              <p>{{ t("Ask for store access to view its sales.") }}</p>
            </div>
            <div v-else-if="stalePage" :class="resultState">
              <h2>{{ t("This page is no longer available") }}</h2>
              <p>{{ t("Return to the first page without changing the search or filters.") }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="changePage(1)" />
            </div>
            <div v-else-if="!orders.data.length && pending" aria-hidden="true" class="space-y-3 rounded-md border border-surface-200 p-4 dark:border-surface-700">
              <Skeleton v-for="row in 4" :key="row" height="2rem" animation="none" />
            </div>
            <div v-else-if="!orders.data.length" :class="resultState">
              <template v-if="hasQuery">
                <h2>{{ t("No matching sales") }}</h2>
                <p>{{ t("Try another order number, name or email, or adjust the filters.") }}</p>
                <Button :label="t(chips.length ? (applied.search ? 'Clear search and filters' : 'Clear filters') : 'Clear search')" severity="secondary" outlined @click="clearQuery" />
              </template>
              <template v-else>
                <i class="fa fa-file-invoice-dollar" aria-hidden="true" />
                <h2>{{ t("No sales yet") }}</h2>
                <p>{{ t("Sales from your permitted stores will appear here.") }}</p>
                <Button v-can="'sales.create'" :label="t('Add sales order')" icon="fa fa-plus" @click="router.visit(route('sales-orders.create'))" />
              </template>
            </div>

            <template v-else>
              <DataTable
                v-if="!compact" :value="orders.data" data-key="id" lazy resizable-columns
                class="rounded-md border border-surface-200 dark:border-surface-700"
                :pt="{ table: { class: 'w-full table-fixed', 'aria-label': t('Sales orders') }, tbody: { class: '[&>tr:last-child>td]:!border-b-0' } }"
              >
                <Column
                  v-for="column in columns" :key="column.field" :field="column.field" :style="{ width: column.width }"
                  :body-class="column.numeric ? '!text-right tabular-nums' : ''"
                  :pt="{
                    headerCell: { scope: 'col', 'aria-sort': applied.order_by === column.field ? (applied.order_direction === 'asc' ? 'ascending' : 'descending') : undefined },
                    columnHeaderContent: { class: column.numeric ? 'justify-end' : '' },
                    bodyCell: { class: 'wrap-anywhere' },
                  }"
                >
                  <template #header>
                    <button type="button" class="inline-flex min-h-8 min-w-0 items-center gap-1 rounded px-0.5 text-left font-semibold focus-visible:outline-2 focus-visible:outline-primary" @click="sortBy(column.field)">
                      <span class="min-w-0 wrap-anywhere">{{ t(column.label) }}</span>
                      <i v-if="applied.order_by === column.field" :class="applied.order_direction === 'asc' ? 'fa fa-arrow-up' : 'fa fa-arrow-down'" class="shrink-0 text-xs" aria-hidden="true" />
                    </button>
                  </template>
                  <template #body="{ data }">
                    <strong v-if="column.field === 'id'" class="tabular-nums">#{{ data.id }}</strong>
                    <template v-else-if="column.field === 'customer'">{{ customerName(data) }}</template>
                    <span v-else-if="column.field === 'store'" class="block whitespace-normal wrap-anywhere">{{ data.store?.name ?? "---" }}<template v-if="data.store?.code"> · {{ data.store.code }}</template></span>
                    <time v-else-if="column.field === 'created_at'" :datetime="data.created_at ?? undefined" class="block whitespace-normal wrap-anywhere">{{ formatDatetime(data.created_at) }}</time>
                    <OrderStatusBadge v-else-if="column.field === 'status'" :status="data.status" />
                    <PaymentStatusBadge v-else-if="column.field === 'payment_status'" :status="data.payment_status" />
                    <template v-else-if="column.field === 'items_count'">{{ data.items_count }}</template>
                    <strong v-else>{{ total(data) }}</strong>
                  </template>
                </Column>
                <Column :header="t('Actions')" style="width: 7%" :pt="{ columnHeaderContent: { class: 'justify-center wrap-anywhere' } }" header-class="!px-1" body-class="!px-1 !text-center">
                  <template #body="{ data }">
                    <Button v-can="'sales.view'" v-tooltip.top="t('Open order {id}', { id: data.id })" :aria-label="t('Open order {id}', { id: data.id })" icon="fa fa-arrow-up-right-from-square" severity="secondary" text rounded class="min-h-11 min-w-11" @click="router.visit(route('sales-orders.show', data.id))" />
                  </template>
                </Column>
              </DataTable>

              <ul v-else :aria-label="t('Sales orders')" role="list" class="m-0 list-none divide-y divide-surface-200 rounded-md border border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700">
                <li v-for="order in orders.data" :key="order.id" class="px-3 py-3">
                  <article :aria-label="t('Order {id}', { id: order.id })">
                    <header class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                      <div class="min-w-0 flex-[1_1_7rem] wrap-anywhere">
                        <h3 class="!m-0 font-semibold tabular-nums">#{{ order.id }}</h3>
                        <p class="!m-0">{{ customerName(order) }}</p>
                      </div>
                      <div class="flex max-w-full items-center gap-1">
                        <strong class="min-w-0 wrap-anywhere text-right tabular-nums"><span class="sr-only">{{ t("Total") }}: </span>{{ total(order) }}</strong>
                        <Button v-can="'sales.view'" v-tooltip.top="t('Open order {id}', { id: order.id })" :aria-label="t('Open order {id}', { id: order.id })" icon="fa fa-arrow-up-right-from-square" severity="secondary" text rounded class="min-h-11 min-w-11 shrink-0" @click="router.visit(route('sales-orders.show', order.id))" />
                      </div>
                    </header>
                    <div class="mt-2 flex flex-wrap gap-2">
                      <span class="sr-only">{{ t("Status") }}:</span><OrderStatusBadge :status="order.status" />
                      <span class="sr-only">{{ t("Payment") }}:</span><PaymentStatusBadge :status="order.payment_status" />
                    </div>
                    <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 wrap-anywhere text-sm text-surface-600 dark:text-surface-300 [&>dd]:text-right">
                      <dt>{{ t("Store") }}</dt><dd>{{ order.store?.name ?? "---" }}<template v-if="order.store?.code"> · {{ order.store.code }}</template></dd>
                      <dt>{{ t("Date") }}</dt><dd><time :datetime="order.created_at ?? undefined">{{ formatDatetime(order.created_at) }}</time></dd>
                      <dt>{{ t("Items") }}</dt><dd class="tabular-nums">{{ order.items_count }}</dd>
                    </dl>
                  </article>
                </li>
              </ul>

              <nav :aria-label="t('Sales pagination')" class="mt-4 flex flex-wrap items-center gap-2" :class="compact ? 'flex-col text-center' : 'justify-between'">
                <div class="flex flex-wrap items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                  <span>{{ range }}</span>
                  <template v-if="!compact">
                    <label for="sales-page-size">{{ t("Per page") }}</label>
                    <select id="sales-page-size" :value="meta.per_page" class="min-h-11 rounded-md border border-surface-400 bg-surface-0 px-2 text-base dark:border-surface-500 dark:bg-surface-900 dark:scheme-dark" @change="changePageSize">
                      <option v-for="size in pageSizes" :key="size" :value="size">{{ size }}</option>
                    </select>
                  </template>
                </div>
                <div class="flex flex-wrap justify-center gap-1">
                  <Button :aria-label="t('Previous page')" :disabled="meta.current_page <= 1" type="button" icon="fa fa-chevron-left" severity="secondary" text class="min-h-11 min-w-11" @click="changePage(meta.current_page - 1)" />
                  <Button
                    v-for="page in pageLinks" :key="page" :label="String(page)" :aria-label="t('Page {page}', { page })" :aria-current="meta.current_page === page ? 'page' : undefined"
                    type="button" :severity="meta.current_page === page ? 'primary' : 'secondary'" :text="meta.current_page !== page" class="min-h-11 min-w-11" @click="changePage(page)"
                  />
                  <Button :aria-label="t('Next page')" :disabled="meta.current_page >= meta.last_page" type="button" icon="fa fa-chevron-right" severity="secondary" text class="min-h-11 min-w-11" @click="changePage(meta.current_page + 1)" />
                </div>
              </nav>
            </template>
          </div>
        </section>
      </template>
    </Card>
  </div>
</template>
