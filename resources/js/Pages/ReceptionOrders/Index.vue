<script setup lang="ts">
import {
  Button, Card, Column, DataTable, Dialog, IconField, InputIcon, InputText, Paginator, Select, Skeleton,
  type DataTableSortEvent, type PageState,
} from "primevue";
import { computed, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import type { ReceptionOrderFilters, ReceptionOrderStatus } from "@/Types/reception-order-types";
import ReceptionListSettings from "./Components/ReceptionListSettings.vue";
import ReceptionStatusBadge from "./Components/ReceptionStatusBadge.vue";

interface ReceptionListRow {
  id: number;
  purchase_order_id: number;
  purchaseOrder?: { id: number | null } | null;
  vendor?: { fullname: string | null } | null;
  store?: { name: string | null } | null;
  user?: { full_name: string | null } | null;
  reception_date: string | null;
  created_at: string | null;
  status: ReceptionOrderStatus;
}

defineOptions({ layout: AppLayout });

const props = defineProps<{
  receptionOrders: { data: ReceptionListRow[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };
  filters: ReceptionOrderFilters;
  vendors: Array<{ id: number; fullname: string }>;
  stores: Array<{ id: number; name: string }>;
}>();

const { t } = useI18n();
const { formatDateOnly, formatDatetime } = useDatetimeFormatter();
const { can } = useAuth();
const sortableFields = ["id", "status", "reception_date", "created_at"];
const sortableHeader = {
  columnHeaderContent: { class: "items-center gap-1!" },
  columnTitle: { class: "whitespace-nowrap" },
  sort: { class: "shrink-0" },
};
const defaults = { order_by: "created_at", order_direction: "desc", per_page: 25 };
const rows = computed(() => props.receptionOrders.data);
const meta = computed(() => props.receptionOrders.meta);
const applied = computed(() => ({
  filter: props.filters.filter ?? "",
  status: props.filters.status === "all" ? "" : props.filters.status || "",
  purchase_order_id: props.filters.purchase_order_id ?? null,
  vendor_id: props.filters.vendor_id ?? null,
  store_id: props.filters.store_id ?? null,
  from: props.filters.from ?? "",
  to: props.filters.to ?? "",
  order_by: props.filters.order_by && sortableFields.includes(props.filters.order_by) ? props.filters.order_by : defaults.order_by,
  order_direction: props.filters.order_direction?.toLowerCase() === "asc" ? "asc" : defaults.order_direction,
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
type Query = typeof applied.value;

const activeFilterCount = computed(() => {
  const { status, vendor_id, store_id, from, to, purchase_order_id } = applied.value;
  return [status, vendor_id, store_id, from, to, purchase_order_id].filter(Boolean).length;
});
const hasQuery = computed(() => activeFilterCount.value > 0 || !!applied.value.filter);
const pageSizes = computed(() => [...new Set([10, defaults.per_page, 50, 100, meta.value.per_page])].sort((a, b) => a - b));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1,
  end: first.value + rows.value.length,
  total: meta.value.total,
}));

const results = useTemplateRef<HTMLElement>("results");
const resultsWidth = shallowRef(0);
// Compare all nine columns only when the results surface has room for them.
const compact = computed(() => resultsWidth.value < 1080);
watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

const search = shallowRef(applied.value.filter);
const pending = shallowRef<Query>();
const failedQuery = shallowRef<Query>();
const loading = computed(() => !!pending.value);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
onBeforeUnmount(() => clearTimeout(searchTimer));

watch(() => props.filters, () => {
  if (pending.value) return;
  clearTimeout(searchTimer);
  search.value = applied.value.filter;
  failedQuery.value = undefined;
});

function visit(query: Query) {
  pending.value = query;
  failedQuery.value = undefined;
  const fail = () => {
    if (pending.value === query) failedQuery.value = query;
    return false;
  };
  router.visit(route("reception-orders"), {
    data: { ...query, page: query.page === 1 ? undefined : query.page },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => { if (pending.value === query) pending.value = undefined; },
  });
}

function changeQuery(changes: Partial<Query>) {
  clearTimeout(searchTimer);
  visit({ ...(pending.value ?? applied.value), filter: search.value, page: 1, ...changes });
}

function updateSearch(value: string | undefined) {
  search.value = value ?? "";
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (search.value !== (pending.value ?? applied.value).filter || failedQuery.value) changeQuery({});
  }, 300);
}

function clearQuery() {
  search.value = "";
  changeQuery({ status: "", vendor_id: null, store_id: null, purchase_order_id: null, from: "", to: "" });
  results.value?.querySelector<HTMLInputElement>("#reception-list-search")?.focus();
}

function onPage(event: PageState) {
  changeQuery({ page: event.page + 1 });
}

function onSort(event: DataTableSortEvent) {
  if (typeof event.sortField !== "string" || !sortableFields.includes(event.sortField)) return;
  changeQuery({ order_by: event.sortField, order_direction: event.sortOrder === 1 ? "asc" : "desc" });
}

const canEdit = (row: ReceptionListRow) => row.status === "pending" && can("reception_order.edit");
const rowSheetOpen = shallowRef(false);
const rowActionId = shallowRef<number>();
const actionRow = computed(() => !failedQuery.value ? rows.value.find(row => row.id === rowActionId.value && canEdit(row)) : undefined);
function openRowActions(row: ReceptionListRow, event: Event) {
  if (rowActionId.value !== undefined || !canEdit(row)) return;
  const trigger = event.currentTarget as HTMLElement;
  trigger.focus();
  rowActionId.value = row.id;
  rowSheetOpen.value = true;
}

function finishRowActions() {
  const row = actionRow.value;
  const trigger = row && results.value?.querySelector<HTMLButtonElement>(`#reception-list-edit-${row.id}`);
  rowActionId.value = undefined;
  trigger?.focus();
  if (!trigger || document.activeElement !== trigger) results.value?.focus();
}

watch([compact, actionRow], ([isCompact, row]) => {
  if (!isCompact || !row) rowSheetOpen.value = false;
});

const createOrder = () => router.visit(route("reception-orders.create"));
const viewOrder = (id: number) => router.visit(route("reception-orders.show", id));
function editOrder(row: ReceptionListRow) {
  if (!canEdit(row)) return;
  rowSheetOpen.value = false;
  router.visit(route("reception-orders.edit", row.id));
}
</script>

<template>
  <main class="min-w-0">
    <AdminPageHeader :title="t('Reception Orders')" title-id="reception-list-title" class="mb-4">
      <template #actions>
        <Button
          v-can="'reception_order.create'" :label="t('Add')" :aria-label="t('Add Reception Order')"
          icon="fa fa-plus" class="min-h-11" @click="createOrder" />
      </template>
    </AdminPageHeader>

    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="reception-list-title" tabindex="-1" class="min-w-0">
          <div class="flex items-center justify-between gap-2">
            <IconField :class="compact ? 'min-w-0 flex-1' : 'w-72'">
              <InputIcon class="fa fa-search" aria-hidden="true" />
              <InputText
                id="reception-list-search" :model-value="search" :aria-label="t('Search')" :placeholder="t('Search')"
                type="search" class="min-h-11 w-full" @update:model-value="updateSearch" />
            </IconField>
            <ReceptionListSettings
              :applied="applied" :defaults="defaults" :compact="compact" :active-count="activeFilterCount"
              :vendors="vendors" :stores="stores" :page-sizes="pageSizes" @apply="changeQuery" @focus-results="results?.focus()" />
          </div>

          <p role="status" class="mt-1 min-h-6 text-sm text-surface-600 dark:text-surface-300">{{ loading ? t("Loading reception orders") : "" }}</p>
          <div :aria-busy="loading">
            <div v-if="failedQuery" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t("Unable to load reception orders") }}</p>
              <Button :label="t('Retry')" outlined @click="visit(failedQuery)" />
            </div>
            <div v-else-if="!rows.length && loading" class="grid gap-3 py-3" aria-hidden="true">
              <Skeleton v-for="line in 3" :key="line" height="2.75rem" animation="none" />
            </div>
            <div v-else-if="stalePage" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t("This page is no longer available") }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="changeQuery({}); results?.focus()" />
            </div>
            <div v-else-if="!rows.length" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!hasQuery" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(hasQuery ? 'No results found' : 'No reception orders found') }}</p>
              <Button
                v-if="hasQuery" :label="t(activeFilterCount ? 'Clear search and filters' : 'Clear search')"
                severity="secondary" outlined @click="clearQuery" />
              <Button v-else v-can="'reception_order.create'" :label="t('Add Reception Order')" icon="fa fa-plus" outlined @click="createOrder" />
            </div>
            <DataTable
              v-else-if="!compact" :value="rows" data-key="id" lazy resizable-columns
              :sort-field="applied.order_by" :sort-order="applied.order_direction === 'asc' ? 1 : -1"
              :pt="{
                table: { class: 'w-full table-fixed' },
                headerRow: { class: 'h-12 [&>th]:px-3! [&>th]:py-2!' },
                bodyRow: { class: '[&>td.wrap-anywhere]:!whitespace-normal' },
              }" @sort="onSort">
              <Column field="id" :header="t('Reception')" :pt="sortableHeader" sortable class="w-32 wrap-anywhere text-right tabular-nums">
                <template #body="{ data }">#{{ data.id }}</template>
              </Column>
              <Column field="vendor.fullname" :header="t('Vendor')" class="wrap-anywhere">
                <template #body="{ data }">{{ data.vendor?.fullname ?? "—" }}</template>
              </Column>
              <Column field="purchase_order_id" :header="t('PO')" class="w-24 wrap-anywhere text-right tabular-nums">
                <template #body="{ data }">
                  <Link v-if="data.purchaseOrder?.id && can('purchase_order.view')" :href="route('purchase-orders.show', data.purchaseOrder.id)" class="inline-flex min-h-11 min-w-11 items-center justify-end underline">#{{ data.purchaseOrder.id }}</Link>
                  <span v-else>#{{ data.purchase_order_id }}</span>
                </template>
              </Column>
              <Column field="store.name" :header="t('Store')" class="wrap-anywhere">
                <template #body="{ data }">{{ data.store?.name ?? "—" }}</template>
              </Column>
              <Column field="reception_date" :header="t('Date')" :pt="sortableHeader" sortable class="w-34 wrap-anywhere">
                <template #body="{ data }">{{ formatDateOnly(data.reception_date) ?? "—" }}</template>
              </Column>
              <Column field="status" :header="t('Status')" :pt="sortableHeader" sortable class="w-32">
                <template #body="{ data }"><ReceptionStatusBadge :status="data.status" /></template>
              </Column>
              <Column field="user.full_name" :header="t('Created By')" class="wrap-anywhere">
                <template #body="{ data }">{{ data.user?.full_name ?? "—" }}</template>
              </Column>
              <Column field="created_at" :header="t('Creation')" :pt="sortableHeader" sortable class="w-32 wrap-anywhere">
                <template #body="{ data }">{{ formatDatetime(data.created_at) ?? "—" }}</template>
              </Column>
              <Column :header="t('Actions')" class="w-32">
                <template #body="{ data }">
                  <div class="flex gap-1">
                    <Button
                      v-can="'reception_order.view'" v-tooltip.top="t('View')" :aria-label="t('View')" icon="fa fa-eye"
                      class="min-h-11 min-w-11" severity="secondary" text rounded size="large" @click="viewOrder(data.id)" />
                    <Button
                      v-if="canEdit(data)" v-can="'reception_order.edit'" v-tooltip.top="t('Edit')"
                      :id="`reception-list-edit-${data.id}`" :aria-label="t('Edit')"
                      icon="fa fa-edit" class="min-h-11 min-w-11" severity="secondary" text rounded size="large" @click="editOrder(data)" />
                  </div>
                </template>
              </Column>
            </DataTable>
            <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="row in rows" :key="row.id" class="flex flex-col gap-2 py-3">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="!m-0 min-w-0 wrap-anywhere text-base font-semibold">{{ t('Reception Order') }} #{{ row.id }}</h2>
                  <div class="flex shrink-0 gap-2">
                    <Button
                      v-can="'reception_order.view'" v-tooltip.top="t('View')" :aria-label="t('View')" icon="fa fa-eye"
                      class="min-h-11 min-w-11" severity="secondary" text rounded size="large" @click="viewOrder(row.id)" />
                    <Button
                      v-if="canEdit(row)" v-can="'reception_order.edit'" :id="`reception-list-edit-${row.id}`"
                      :aria-label="t('More actions: {name}', { name: `${t('Reception Order')} #${row.id}` })"
                      :aria-expanded="rowSheetOpen && rowActionId === row.id"
                      :aria-controls="rowSheetOpen && rowActionId === row.id ? 'reception-list-actions' : undefined"
                      aria-haspopup="dialog" icon="fa fa-ellipsis" class="min-h-11 min-w-11" severity="secondary" text rounded size="large"
                      @click="openRowActions(row, $event)" />
                  </div>
                </div>
                <div><ReceptionStatusBadge :status="row.status" /></div>
                <dl class="m-0 grid grid-cols-1 gap-x-4 gap-y-2 wrap-anywhere min-[400px]:grid-cols-2">
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Vendor") }}</dt><dd class="m-0">{{ row.vendor?.fullname ?? "—" }}</dd></div>
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Purchase Order") }}</dt><dd class="m-0">
                    <Link v-if="row.purchaseOrder?.id && can('purchase_order.view')" :href="route('purchase-orders.show', row.purchaseOrder.id)" class="inline-flex min-h-11 min-w-11 items-center underline">#{{ row.purchaseOrder.id }}</Link>
                    <span v-else>#{{ row.purchase_order_id }}</span>
                  </dd></div>
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Store") }}</dt><dd class="m-0">{{ row.store?.name ?? "—" }}</dd></div>
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Reception Date") }}</dt><dd class="m-0">{{ formatDateOnly(row.reception_date) ?? "—" }}</dd></div>
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created By") }}</dt><dd class="m-0">{{ row.user?.full_name ?? "—" }}</dd></div>
                  <div><dt class="text-sm text-surface-600 dark:text-surface-300">{{ t("Created At") }}</dt><dd class="m-0">{{ formatDatetime(row.created_at) ?? "—" }}</dd></div>
                </dl>
              </li>
            </ul>

            <nav
              v-if="rows.length && !stalePage && !failedQuery" :aria-label="t('Pagination')"
              class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2" :class="compact ? 'flex-col text-center' : 'justify-between'">
              <div class="flex flex-wrap items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                <span>{{ range }}</span>
                <Select
                  v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes" :disabled="loading"
                  @update:model-value="changeQuery({ per_page: $event })" />
              </div>
              <Paginator
                :first="first" :rows="meta.per_page" :total-records="meta.total" :page-link-size="resultsWidth >= 360 ? 3 : 1"
                template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink" :pt="{ root: { class: '!p-0 !gap-0' } }" @page="onPage" />
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <Dialog
      id="reception-list-actions" v-model:visible="rowSheetOpen"
      :header="rowActionId ? `${t('Reception Order')} #${rowActionId}` : undefined"
      position="bottom" modal :draggable="false" @after-hide="finishRowActions"
      :pt="{
        root: { class: 'motion-reduce:!transition-none' },
        mask: { class: 'motion-reduce:!animate-none motion-reduce:!transition-none' },
        content: { class: '!pb-[max(1rem,env(safe-area-inset-bottom))]' },
      }"
      :style="{ width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0' }">
      <p v-if="actionRow" class="!m-0 wrap-anywhere">{{ actionRow.store?.name ?? "—" }}</p>
      <div v-if="actionRow" class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
        <Button
          v-can="'reception_order.edit'" :label="t('Edit')" icon="fa fa-edit" severity="secondary" outlined
          class="!min-h-12 w-full" @click="editOrder(actionRow)" />
      </div>
    </Dialog>
  </main>
</template>
