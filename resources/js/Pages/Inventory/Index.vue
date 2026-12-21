<script setup lang="ts">
import { Badge, Button, Card, Checkbox, Column, DataTable, Dialog, IconField, InputIcon, InputText, Paginator, Popover, Select, Tag, type DataTableSortEvent, type PageState } from "primevue";
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from "vue";
import { useI18n } from "vue-i18n";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import type { StockOverviewItem, StockOverviewResponse, StockOverviewFilters } from "@app-types/stock-overview-types";
import { useInventoryAmount } from "@pages/Inventory/Components/useInventoryAmount";

defineOptions({ layout: AppLayout });
const props = defineProps<{
  variants: StockOverviewResponse;
  filters: StockOverviewFilters;
  stores: Array<{ id: number; name: string; code: string }>;
  categories: Array<{ id: number; name: string }>;
  brands: Array<{ id: number; name: string }>;
}>();
const { t } = useI18n();
const { money } = useInventoryAmount();

const defaults = { status: "active", store_id: null, category_id: null, brand_id: null, low_stock: false, order_by: "product_name", order_direction: "asc", per_page: 15 };
const meta = computed(() => props.variants.meta);
const applied = computed(() => ({ ...defaults, ...props.filters, per_page: meta.value.per_page, page: meta.value.current_page }));
type Query = typeof applied.value;
const draft = ref<Omit<Query, "search" | "page">>({ ...defaults });
const search = ref(applied.value.search);
const results = ref<HTMLElement>();
const width = ref(0);
const compact = computed(() => width.value < 850);
const loading = ref(false);
const failedQuery = shallowRef<Query>();
const filtersOpen = ref(false);
const overlay = ref<InstanceType<typeof Dialog> | InstanceType<typeof Popover>>();
const filterButtonId = "inventory-filters-button";
let pendingQuery: Query | undefined;
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { width.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(searchTimer));
watch(() => props.filters, () => {
  if (pendingQuery) return;
  clearTimeout(searchTimer);
  search.value = applied.value.search;
  failedQuery.value = undefined;
});
watch(compact, () => {
  if (filtersOpen.value) closeOverlay();
});

const activeFilterCount = computed(() => Number(applied.value.status !== defaults.status) + Number(!!applied.value.store_id)
  + Number(!!applied.value.category_id) + Number(!!applied.value.brand_id) + Number(applied.value.low_stock));
const hasQuery = computed(() => Boolean(applied.value.search || activeFilterCount.value));
const stalePage = computed(() => !props.variants.data.length && meta.value.total > 0);
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1, end: first.value + props.variants.data.length, total: meta.value.total,
}));
const pageSizes = computed(() => [...new Set([meta.value.per_page, 15, 25, 50, 100])].sort((a, b) => a - b));

function visit(query: Query) {
  if (pendingQuery && Object.keys(query).every(key => query[key as keyof Query] === pendingQuery?.[key as keyof Query])) return;
  pendingQuery = query;
  failedQuery.value = undefined;
  loading.value = true;
  const fail = () => {
    if (pendingQuery === query) failedQuery.value = query;
    return false;
  };
  router.visit(route("inventory.variants"), {
    data: { ...query, page: query.page === 1 ? undefined : query.page },
    preserveState: true, preserveScroll: true, replace: true,
    onError: fail, onHttpException: fail, onNetworkError: fail,
    onFinish: () => {
      if (pendingQuery !== query) return;
      pendingQuery = undefined;
      loading.value = false;
    },
  });
}
function changeQuery(changes: Partial<Query>) {
  clearTimeout(searchTimer);
  visit({ ...(pendingQuery ?? failedQuery.value ?? applied.value), page: 1, search: search.value, ...changes });
}
function updateSearch(value: string | undefined) {
  search.value = value ?? "";
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (search.value !== (pendingQuery ?? applied.value).search || failedQuery.value) changeQuery({});
  }, 300);
}
function clearQuery() {
  search.value = "";
  changeQuery({ status: defaults.status, store_id: null, category_id: null, brand_id: null, low_stock: false });
  results.value?.querySelector<HTMLInputElement>("#inventory-search")?.focus();
}
function toggleFilters(event: Event) {
  const { status, store_id, category_id, brand_id, low_stock, order_by, order_direction, per_page } = applied.value;
  draft.value = { status, store_id, category_id, brand_id, low_stock, order_by, order_direction, per_page };
  if (compact.value) filtersOpen.value = true;
  else (overlay.value as InstanceType<typeof Popover> | undefined)?.toggle(event);
}
function focusFilters() {
  nextTick(() => {
    if (document.activeElement === document.body) document.getElementById(filterButtonId)?.focus();
  });
}
function closeOverlay() {
  if (overlay.value && "hide" in overlay.value) overlay.value.hide();
  filtersOpen.value = false;
  focusFilters();
}
function dismissOnEscape(event: KeyboardEvent) {
  if ((event.currentTarget as HTMLElement).querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  closeOverlay();
}
function applySettings() {
  closeOverlay();
  const { status, store_id, category_id, brand_id, low_stock, order_by, order_direction, per_page } = draft.value;
  changeQuery(compact.value ? { status, store_id, category_id, brand_id, low_stock, order_by, order_direction, per_page }
    : { status, store_id, category_id, brand_id, low_stock });
}
const statusOptions = computed(() => ["all", "active", "inactive", "archived"].map(value => ({ value, label: t(statusKey(value)) })));
const statusKey = (status: string) => ({ all: "All", active: "Active", inactive: "Inactive", archived: "Archived" })[status] ?? status;
const statusSeverity = (status: string) => status === "active" ? "success" : status === "inactive" ? "warn" : status === "archived" ? "danger" : "info";
const filterFields = computed(() => [
  { key: "status" as const, label: t("Status"), options: statusOptions.value },
  { key: "store_id" as const, label: t("Store"), options: [{ label: t("All Stores"), value: null }, ...props.stores.map(({ id, name }) => ({ label: name, value: id }))] },
  { key: "category_id" as const, label: t("Category"), options: [{ label: t("All Categories"), value: null }, ...props.categories.map(({ id, name }) => ({ label: name, value: id }))] },
  { key: "brand_id" as const, label: t("Brand"), options: [{ label: t("All Brands"), value: null }, ...props.brands.map(({ id, name }) => ({ label: name, value: id }))] },
]);
function updateDraftFilter(key: (typeof filterFields.value)[number]["key"], value: unknown) {
  if (key === "status") {
    if (typeof value === "string") draft.value.status = value;
  } else {
    draft.value[key] = typeof value === "number" ? value : null;
  }
}
const sortFields = [
  { field: "product_name", label: "Product" }, { field: "brand_name", label: "Brand" },
  { field: "identifier", label: "Identifier" }, { field: "price", label: "Price", numeric: true },
  { field: "total_stock", label: "Stock", numeric: true },
];
const sortOptions = computed(() => sortFields.map(({ field, label }) => ({ label: t(label), value: field })));
const directions = computed(() => [{ label: t("Ascending"), value: "asc" }, { label: t("Descending"), value: "desc" }]);
function onSort(event: DataTableSortEvent) {
  const order_by = sortFields.find(({ field }) => field === event.sortField)?.field;
  if (order_by) changeQuery({ order_by, order_direction: event.sortOrder === -1 ? "desc" : "asc" });
}
function onPage({ page, rows }: PageState) {
  changeQuery({ page: search.value === applied.value.search && rows === meta.value.per_page ? page + 1 : 1, per_page: rows });
}
const manage = (item: StockOverviewItem) => router.visit(route("inventory.variants.show", { variant: item.id }));
const variantName = (item: StockOverviewItem) => item.name?.trim()
  ? `${item.name.trim()} (#${item.id})`
  : t("Variant #{id}", { id: item.id });
const itemName = (item: StockOverviewItem) => item.product_name?.trim() || variantName(item);
const optionsText = (item: StockOverviewItem) => item.values.map(value => `${value.option_name}: ${value.value}`).join(", ");
</script>

<template>
  <div class="min-w-0">
    <AdminPageHeader :title="t('Inventory')" title-id="inventory-title" class="mb-4" />
    <Card class="min-w-0 border border-surface-300 !shadow-none dark:border-surface-700">
      <template #content>
        <section ref="results" aria-labelledby="inventory-title" class="min-w-0">
          <div class="flex items-center justify-between gap-2">
            <IconField :class="compact ? 'min-w-0 flex-1' : 'w-72'">
              <InputIcon class="fa fa-search" aria-hidden="true" />
              <InputText id="inventory-search" :model-value="search" type="search" :placeholder="t('Search')" :aria-label="t('Search')" class="w-full" @update:model-value="updateSearch" />
            </IconField>
            <div class="flex shrink-0 items-center gap-2">
              <Button :id="filterButtonId" :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'" :label="compact ? undefined : t('Filters')" :aria-label="t(compact ? 'Filter and sort' : 'Filters')" :aria-expanded="filtersOpen" :aria-controls="filtersOpen ? 'inventory-filters' : undefined" aria-haspopup="dialog" :severity="activeFilterCount ? 'primary' : 'secondary'" outlined class="!min-h-11 !min-w-11" @click="toggleFilters" />
              <Badge v-if="activeFilterCount" :value="activeFilterCount" severity="primary" />
            </div>
          </div>
          <component
            :is="compact ? Dialog : Popover" id="inventory-filters" ref="overlay"
            v-bind="compact ? { visible: filtersOpen, header: t('Filter and sort'), position: 'bottom', modal: true, draggable: false, style: { width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0' } } : { 'aria-label': t('Filters'), style: { width: 'min(20rem, calc(100vw - 2rem))' } }"
            @update:visible="filtersOpen = $event" @show="filtersOpen = true" @hide="filtersOpen = false; focusFilters()" @after-hide="focusFilters"
          >
            <div class="flex flex-col gap-3" @keydown.escape.capture="dismissOnEscape">
              <div v-for="field in filterFields" :key="field.key">
                <label :for="`inventory-filter-${field.key}`" class="mb-1 block text-sm font-medium">{{ field.label }}</label>
                <Select :model-value="draft[field.key]" :input-id="`inventory-filter-${field.key}`" :aria-label="field.label" :options="field.options" option-label="label" option-value="value" append-to="self" fluid @update:model-value="updateDraftFilter(field.key, $event)" />
              </div>
              <div class="flex items-center gap-2">
                <Checkbox v-model="draft.low_stock" :binary="true" input-id="inventory-low-stock" />
                <label for="inventory-low-stock" class="text-sm">{{ t("Low Stock Only") }}</label>
              </div>
              <template v-if="compact">
                <div><label for="inventory-sort" class="mb-1 block text-sm font-medium">{{ t("Sort by") }}</label><Select v-model="draft.order_by" input-id="inventory-sort" :aria-label="t('Sort by')" :options="sortOptions" option-label="label" option-value="value" append-to="self" fluid /></div>
                <div><label for="inventory-direction" class="mb-1 block text-sm font-medium">{{ t("Direction") }}</label><Select v-model="draft.order_direction" input-id="inventory-direction" :aria-label="t('Direction')" :options="directions" option-label="label" option-value="value" append-to="self" fluid /></div>
                <div><label for="inventory-page-size" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label><Select v-model="draft.per_page" input-id="inventory-page-size" :aria-label="t('Per page')" :options="pageSizes" append-to="self" fluid /></div>
              </template>
              <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
                <Button :label="t(compact ? 'Reset' : 'Clear')" severity="secondary" outlined @click="draft = { ...defaults }" />
                <Button :label="t('Apply')" @click="applySettings" />
              </div>
            </div>
          </component>

          <p role="status" class="mt-1 min-h-6 text-sm text-surface-600 dark:text-surface-300">{{ loading ? t("Loading…") : "" }}</p>
          <div :aria-busy="loading">
            <div v-if="failedQuery" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t("Could not load inventory") }}</p>
              <Button :label="t('Retry')" outlined @click="visit(failedQuery)" />
            </div>
            <div v-else-if="stalePage && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t("This page is no longer available") }}</p>
              <Button :label="t('Go to first page')" severity="secondary" outlined @click="search = applied.search; changeQuery({})" />
            </div>
            <div v-else-if="!variants.data.length && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!hasQuery" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(hasQuery ? 'No results found' : 'No variants found') }}</p>
              <Button v-if="hasQuery" :label="t(activeFilterCount ? 'Clear search and filters' : 'Clear search')" severity="secondary" outlined @click="clearQuery" />
            </div>
            <DataTable v-else-if="!compact" :value="variants.data" data-key="id" lazy resizable-columns :sort-field="applied.order_by" :sort-order="applied.order_direction === 'desc' ? -1 : 1" :table-style="{ width: '100%', tableLayout: 'fixed' }" @sort="onSort">
              <template #empty><span v-if="loading">{{ t("Loading…") }}</span></template>
              <Column v-for="column in sortFields" :key="column.field" :field="column.field" :header="t(column.label)" sortable :class="column.field === 'product_name' ? 'w-[30%]' : ''" :pt="{ columnHeaderContent: { class: ['flex-wrap', column.numeric && 'justify-end'] }, bodyCell: { class: 'wrap-anywhere' } }">
                <template #body="{ data }: { data: StockOverviewItem }">
                  <div v-if="column.field === 'product_name'" class="flex items-start gap-2">
                    <img v-if="data.images.length" :src="data.images[0].thumb_url" alt="" class="size-11 shrink-0 rounded object-cover" />
                    <span v-else aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded bg-surface-100 font-semibold dark:bg-surface-800">{{ itemName(data).slice(0, 2).toUpperCase() }}</span>
                    <div class="min-w-0"><strong class="font-semibold">{{ itemName(data) }}</strong><div v-if="data.values.length" class="text-sm text-surface-600 dark:text-surface-300">{{ optionsText(data) }}</div></div>
                  </div>
                  <span v-else-if="column.field === 'price'" class="block text-right tabular-nums">{{ money(data.price) }}</span>
                  <div v-else-if="column.field === 'total_stock'" class="text-right tabular-nums">{{ data.total_stock }}<div v-if="data.is_low_stock" class="text-sm text-red-700 dark:text-red-300">{{ t("Low Stock") }}</div></div>
                  <span v-else>{{ data[column.field as 'brand_name' | 'identifier'] ?? '—' }}</span>
                </template>
              </Column>
              <Column :header="t('Status')" class="w-28"><template #body="{ data }"><Tag :value="t(statusKey(data.status))" :severity="statusSeverity(data.status)" /></template></Column>
              <Column :header="t('Actions')" class="w-32">
                <template #body="{ data }: { data: StockOverviewItem }">
                  <Button v-can="'inventory.view'" v-tooltip.top="t('Manage')" icon="fa fa-sliders" text rounded size="large" :aria-label="t('Manage variant: {name}', { name: variantName(data) })" severity="secondary" class="!min-h-11 !min-w-11" @click="manage(data)" />
                </template>
              </Column>
            </DataTable>
            <ul v-else-if="variants.data.length" role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="item in variants.data" :key="item.id" class="flex min-w-0 flex-col gap-3 py-3 wrap-anywhere">
                <div class="flex items-center gap-2">
                  <img v-if="item.images.length" :src="item.images[0].thumb_url" alt="" class="size-11 shrink-0 rounded object-cover" />
                  <span v-else aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded bg-surface-100 font-semibold dark:bg-surface-800">{{ itemName(item).slice(0, 2).toUpperCase() }}</span>
                  <div class="min-w-0 flex-1"><h2 class="!m-0 text-base font-semibold">{{ itemName(item) }}</h2><div v-if="item.values.length" class="text-sm text-surface-600 dark:text-surface-300">{{ optionsText(item) }}</div></div>
                  <Button v-can="'inventory.view'" v-tooltip.top="t('Manage')" icon="fa fa-sliders" text rounded size="large" :aria-label="t('Manage variant: {name}', { name: variantName(item) })" severity="secondary" class="!size-11 !p-0 shrink-0" @click="manage(item)" />
                </div>
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-2 gap-y-1 wrap-anywhere [&>dd]:text-right [&>dt]:text-surface-600 dark:[&>dt]:text-surface-300">
                  <dt>{{ t("Brand") }}</dt><dd>{{ item.brand_name ?? "—" }}</dd>
                  <dt><span aria-hidden="true">{{ t("SKU") }}</span><span class="sr-only">{{ t("Stock Keeping Unit (SKU)") }}</span></dt><dd>{{ item.identifier ?? "—" }}</dd>
                  <dt>{{ t("Status") }}</dt><dd><Tag :value="t(statusKey(item.status))" :severity="statusSeverity(item.status)" /></dd>
                  <dt>{{ t("Price") }}</dt><dd class="tabular-nums">{{ money(item.price) }}</dd>
                  <dt>{{ t("Stock") }}</dt><dd class="tabular-nums">{{ item.total_stock }} <span v-if="item.is_low_stock" class="text-sm text-red-700 dark:text-red-300">{{ t("Low Stock") }}</span></dd>
                </dl>
              </li>
            </ul>
            <nav v-if="!stalePage && !failedQuery && meta.total" :aria-label="t('Pagination')" class="mt-4 flex flex-wrap items-center gap-2" :class="compact ? 'flex-col text-center' : 'justify-between'">
              <div class="flex flex-wrap items-center gap-3 text-sm">
                <span>{{ range }}</span>
                <Select v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes" :disabled="loading" @update:model-value="changeQuery({ per_page: $event })" />
              </div>
              <Paginator :first="first" :rows="meta.per_page" :total-records="meta.total" :page-link-size="width >= 360 ? 3 : 1" :disabled="loading" template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink" :pt="{ root: { class: '!p-0 !gap-0' } }" @page="onPage" />
            </nav>
          </div>
        </section>
      </template>
    </Card>
  </div>
</template>
