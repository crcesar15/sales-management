<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { Button, Card, Column, ConfirmDialog, DataTable, Dialog, Paginator, Select, Tag, useConfirm, useToast, type DataTableSortEvent } from "primevue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import ItemViewer from "@pages/Products/List/ItemViewer.vue";
import ProductListToolbar from "@pages/Products/List/ProductListToolbar.vue";
import type { ProductListResponse, ProductFilters } from "@/Types/product-types";
import { useProductPrice } from "@pages/Products/List/formatProductPrice";
import { useAuth } from "@/Composables/useAuth";

defineOptions({ layout: AppLayout });
const props = defineProps<{ products: { data: ProductListResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } }; filters: ProductFilters }>();
const { t } = useI18n();
const price = useProductPrice();
const { can } = useAuth();
const confirm = useConfirm();
const toast = useToast();
const search = ref(props.filters.filter ?? "");
const loading = ref(false);
const failed = ref(false);
const compact = ref(false);
const results = ref<HTMLElement | null>(null);
const pagination = ref<HTMLElement | null>(null);
const paginationWidth = ref(0);
const viewerToggle = ref(false);
const selectedProduct = ref<ProductListResponse | null>(null);
const pageSizes = [15, 25, 50, 100];
type SecondaryAction = "edit" | "delete" | "restore";
interface RowActions { id: number; opener: HTMLElement }
const rowActions = ref<RowActions | null>(null);
const rowSheetOpen = ref(false);
let chosenAction: SecondaryAction | undefined;
let confirmationOrigin: RowActions | undefined;
let opener: HTMLElement | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;
let sequence = 0;
let syncing = false;
let cancelVisit: (() => void) | undefined;
type Query = ProductFilters & { page: number };
let lastQuery: Query = { ...props.filters, page: props.products.meta.current_page };
let observer: ResizeObserver | undefined;
let paginationObserver: ResizeObserver | undefined;
onMounted(() => {
  observer = new ResizeObserver(([entry]) => { compact.value = entry.contentRect.width < 925; });
  if (results.value) observer.observe(results.value);
  paginationObserver = new ResizeObserver(([entry]) => { paginationWidth.value = entry.contentRect.width; });
  if (pagination.value) paginationObserver.observe(pagination.value);
  window.addEventListener("popstate", onHistory, true);
  window.addEventListener("pagehide", onHistory, true);
  window.addEventListener("pageshow", onPageShow);
});
watch(pagination, (element, previous) => {
  if (previous) paginationObserver?.unobserve(previous);
  if (element) paginationObserver?.observe(element);
});
function onHistory() {
  clearTimeout(timer);
  timer = undefined;
  sequence++;
  cancelVisit?.();
  cancelVisit = undefined;
  loading.value = false;
  failed.value = false;
  syncing = true;
  search.value = props.filters.filter ?? "";
  syncing = false;
}
function onPageShow(event: PageTransitionEvent) {
  if (event.persisted) onHistory();
}
onBeforeUnmount(() => { clearTimeout(timer); observer?.disconnect(); paginationObserver?.disconnect(); window.removeEventListener("popstate", onHistory, true); window.removeEventListener("pagehide", onHistory, true); window.removeEventListener("pageshow", onPageShow); sequence++; cancelVisit?.(); });
const hasQuery = computed(() => Boolean(props.filters.filter || (props.filters.status && props.filters.status !== "all") || props.filters.brand_id || props.filters.category_id));
const unavailablePage = computed(() => !props.products.data.length && props.products.meta.total > 0);
const rangeStart = computed(() => props.products.meta.total ? (props.products.meta.current_page - 1) * props.products.meta.per_page + 1 : 0);
const rangeEnd = computed(() => Math.min(props.products.meta.current_page * props.products.meta.per_page, props.products.meta.total));
function visit(overrides: Partial<Query> = {}) {
  clearTimeout(timer);
  const query: Query = { ...props.filters, per_page: props.products.meta.per_page, page: 1, ...overrides };
  lastQuery = query;
  const request = ++sequence;
  cancelVisit?.();
  cancelVisit = undefined;
  loading.value = true;
  failed.value = false;
  const fail = () => { if (request === sequence) { failed.value = true; loading.value = false; } };
  router.visit(route("products"), {
    data: { ...query }, preserveState: true, preserveScroll: true, replace: true,
    onCancelToken: (token) => { if (request === sequence) cancelVisit = () => token.cancel(); },
    onError: fail,
    onHttpException: () => { fail(); return false; },
    onNetworkError: () => { fail(); return false; },
    onCancel: () => { if (request === sequence) loading.value = false; },
    onFinish: () => { if (request === sequence) { loading.value = false; cancelVisit = undefined; } },
  });
}
watch(search, (value, _old, cleanup) => {
  if (syncing) return;
  timer = setTimeout(() => { timer = undefined; visit({ filter: value || null }); }, 300);
  cleanup(() => clearTimeout(timer));
}, { flush: "sync" });
watch(() => props.filters, (filters) => {
  if (loading.value && search.value !== (lastQuery.filter ?? "")) return;
  clearTimeout(timer);
  syncing = true;
  search.value = filters.filter ?? "";
  syncing = false;
}, { deep: true });
function applyFilters(filters: Pick<ProductFilters, "status" | "brand_id" | "category_id" | "order_by" | "order_direction" | "per_page">) {
  visit({ ...filters, status: filters.status ?? undefined, filter: search.value || null });
}
function clearQuery() {
  syncing = true; search.value = ""; syncing = false;
  visit({ filter: null, status: undefined, brand_id: null, category_id: null });
}
function onSort(event: DataTableSortEvent) {
  visit({ order_by: typeof event.sortField === "string" ? event.sortField : "name", order_direction: event.sortOrder === -1 ? "desc" : "asc", filter: search.value || null });
}
function onPage(event: { page: number; rows: number }) {
  if (loading.value) return;
  const queryChanged = search.value !== (props.filters.filter ?? "");
  if (!queryChanged && event.rows === props.products.meta.per_page && event.page + 1 === props.products.meta.current_page) return;
  visit({ page: queryChanged || event.rows !== props.products.meta.per_page ? 1 : event.page + 1, per_page: event.rows, filter: search.value || null });
}
function goToFirstPage() {
  syncing = true;
  search.value = props.filters.filter ?? "";
  syncing = false;
  visit({ page: 1, filter: props.filters.filter ?? null });
}
function openViewer(product: ProductListResponse, event: Event) {
  opener = event.currentTarget as HTMLElement;
  selectedProduct.value = product;
  viewerToggle.value = true;
}
function restoreViewerFocus() {
  const id = selectedProduct.value?.id;
  const replacement = results.value?.querySelector<HTMLElement>(`#product-view-${id}`);
  const target = opener?.isConnected ? opener : replacement ?? results.value;
  if (target !== document.activeElement) target?.focus();
}
function statusLabel(status: string) { return t(status === "active" ? "Active" : status === "inactive" ? "Inactive" : "Archived"); }
function statusSeverity(status: string) { return status === "active" ? "success" : status === "inactive" ? "warn" : "danger"; }
function editProduct(id: number) { router.visit(route("products.edit", { product: id })); }
function mutate(product: ProductListResponse, restore: boolean, opener: HTMLElement | null) {
  const action = restore ? "restore" : "delete";
  if (!canRun(product, action)) return;
  confirmationOrigin = opener ? { id: product.id, opener } : undefined;
  const label = t(restore ? "Restore" : "Delete");
  confirm.require({
    message: [product.name, t(restore ? "The product will no longer be marked as deleted." : "The product will be marked as deleted.")].join("\n"),
    header: label,
    position: "center",
    defaultFocus: "reject",
    rejectLabel: t("Cancel"),
    acceptLabel: label,
    rejectProps: { severity: "secondary", outlined: true },
    acceptProps: { severity: restore ? "primary" : "danger" },
    accept: () => {
      const current = props.products.data.find(row => row.id === product.id);
      if (!current || !canRun(current, action)) return;
      const form = useForm({});
      const options = {
        onSuccess: () => toast.add({ severity: "success", summary: t("Success"), detail: t(restore ? "Product restored successfully" : "Product deleted successfully"), life: 3000 }),
        onError: () => toast.add({ severity: "error", summary: t("Error"), detail: t(restore ? "Could not restore product" : "Could not delete product"), life: 3000 }),
      };
      if (restore) form.put(route("products.restore", { id: product.id }), options);
      else form.delete(route("products.destroy", { product: product.id }), options);
    },
  });
}
function canRun(product: ProductListResponse, action: SecondaryAction) {
  return Boolean(product.deleted_at) === (action === "restore") && can("product.manage");
}
const secondaryActions = ["edit", "delete", "restore"] as const;
function hasActions(product: ProductListResponse) {
  return secondaryActions.some(action => canRun(product, action));
}
const actionProduct = computed(() => {
  if (failed.value || loading.value || !rowActions.value) return;
  return props.products.data.find(row => row.id === rowActions.value?.id);
});
function openRowActions(product: ProductListResponse, event: Event) {
  if (rowActions.value || !hasActions(product)) return;
  rowActions.value = { id: product.id, opener: event.currentTarget as HTMLElement };
  rowSheetOpen.value = true;
}
function selectRowAction(action: SecondaryAction) {
  if (!rowSheetOpen.value || !actionProduct.value || !canRun(actionProduct.value, action)) return;
  chosenAction = action;
  rowSheetOpen.value = false;
}
function focusRowOrigin(origin: RowActions) {
  const replacement = results.value?.querySelector<HTMLElement>(`#product-more-${origin.id}`)
    ?? results.value?.querySelector<HTMLElement>(`#product-view-${origin.id}`);
  const target = origin.opener.isConnected && origin.opener.getClientRects().length ? origin.opener : replacement ?? results.value;
  if (target !== document.activeElement) target?.focus();
  return target ?? null;
}
function finishRowActions() {
  const origin = rowActions.value;
  const action = chosenAction;
  const product = actionProduct.value;
  rowActions.value = null;
  chosenAction = undefined;
  if (!origin) return;
  const target = focusRowOrigin(origin);
  if (!action || !product || !canRun(product, action)) return;
  if (action === "edit") editProduct(product.id);
  else mutate(product, action === "restore", target);
}
function closeRowActions() {
  chosenAction = undefined;
  rowSheetOpen.value = false;
}
watch(compact, value => {
  if (!value && rowActions.value) closeRowActions();
  // The toolbar moves between the table header and the compact list.
  const searchInput = results.value?.querySelector<HTMLInputElement>('input[type="search"]');
  if (searchInput && searchInput === document.activeElement) {
    const { selectionStart, selectionEnd } = searchInput;
    nextTick(() => {
      const replacement = results.value?.querySelector<HTMLInputElement>('input[type="search"]');
      replacement?.focus();
      replacement?.setSelectionRange(selectionStart, selectionEnd);
    });
    return;
  }
  const trigger = results.value?.querySelector("#product-filter-trigger");
  if (trigger?.getAttribute("aria-expanded") === "true" || trigger === document.activeElement) {
    nextTick(() => results.value?.querySelector<HTMLElement>("#product-filter-trigger")?.focus());
  }
});
watch(() => actionProduct.value && hasActions(actionProduct.value), eligible => {
  if (!eligible && rowActions.value) closeRowActions();
});
function restoreConfirmationFocus() {
  const origin = confirmationOrigin;
  confirmationOrigin = undefined;
  if (origin && document.activeElement === document.body) focusRowOrigin(origin);
}
</script>

<template>
  <div>
    <AdminPageHeader :title="t('Products')" class="mb-3">
      <template #actions>
        <Button v-can="'product.manage'" :label="t('Add')" :aria-label="t('Add Product')" icon="fa fa-plus" @click="router.visit(route('products.create'))" />
      </template>
    </AdminPageHeader>
    <ConfirmDialog :draggable="false" :pt="{ transition: { onAfterLeave: restoreConfirmationFocus }, content: { class: 'whitespace-pre-line wrap-anywhere' } }" />
    <Card class="border border-surface-200 !shadow-none dark:border-surface-700">
      <template #content>
        <div ref="results" tabindex="-1">
          <DataTable v-if="!compact" :value="failed ? [] : props.products.data" :loading="loading" lazy resizable-columns :paginator="!failed && props.products.meta.total > 0 && !unavailablePage" :first="(props.products.meta.current_page - 1) * props.products.meta.per_page" :rows="props.products.meta.per_page" :total-records="props.products.meta.total" :table-style="{ width: '100%', tableLayout: 'fixed' }" :pt="{ pcPaginator: { root: { 'aria-label': t('Pagination') } } }" :sort-field="props.filters.order_by" :sort-order="props.filters.order_direction === 'desc' ? -1 : 1" @page="onPage" @sort="onSort">
            <template #header>
              <ProductListToolbar v-model="search" :filters="props.filters" :compact="compact" :per-page="props.products.meta.per_page" :page-sizes="pageSizes" @apply="applyFilters" />
            </template>
            <template #paginatorstart>
              <span class="text-sm">{{ t("Showing {start}–{end} of {total}", { start: rangeStart, end: rangeEnd, total: props.products.meta.total }) }}</span>
            </template>
            <template #paginatorend>
              <Select :aria-label="t('Per page')" :model-value="props.products.meta.per_page" :options="pageSizes" :disabled="loading" @update:model-value="onPage({ page: 0, rows: $event })" />
            </template>
            <template #empty>
              <div v-if="failed" role="alert" class="flex flex-col items-center gap-3 py-8"><span>{{ t("Could not load products") }}</span><Button :label="t('Retry')" @click="visit(lastQuery)" /></div>
              <div v-else-if="!loading && unavailablePage" class="flex flex-col items-center gap-3 py-8"><span>{{ t("This page is no longer available") }}</span><Button :label="t('Go to first page')" severity="secondary" outlined @click="goToFirstPage" /></div>
              <div v-else-if="!loading && hasQuery" class="flex flex-col items-center gap-3 py-8"><span>{{ t("No products match your filters") }}</span><Button :label="t('Clear search and filters')" outlined severity="secondary" @click="clearQuery" /></div>
              <div v-else-if="!loading" class="flex flex-col items-center gap-3 py-8"><i class="fa fa-folder-open text-4xl" aria-hidden="true"></i><span>{{ t("No products found") }}</span><Button v-can="'product.manage'" :label="t('Add Product')" @click="router.visit(route('products.create'))" /></div>
            </template>
            <Column field="name" :header="t('Product')" sortable><template #body="{ data }"><div class="flex min-w-0 items-center gap-2"><img v-if="data.media.length" :src="data.media[0].thumb_url" alt="" class="h-11 w-11 shrink-0 rounded object-cover" /><span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded bg-surface-100 font-medium dark:bg-surface-800">{{ data.name.substring(0, 2).toUpperCase() }}</span><span class="min-w-0 whitespace-normal font-medium [overflow-wrap:anywhere]">{{ data.name }}</span></div></template></Column>
            <Column :header="t('Brand')" style="width: 11%"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ data.brand?.name ?? "—" }}</span></template></Column>
            <Column field="status" :header="t('Status')" sortable style="width: 11%"><template #body="{ data }"><Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" /></template></Column>
            <Column :header="t('Price')" style="width: 16%" :pt="{ columnHeaderContent: { class: 'justify-end' } }"><template #body="{ data }"><span class="block text-right tabular-nums wrap-anywhere">{{ price(data.price_min, data.price_max) }}</span></template></Column>
            <Column :header="t('Inventory')" style="width: 14%" :pt="{ columnHeaderContent: { class: 'justify-end' } }"><template #body="{ data }"><span class="block text-right tabular-nums wrap-anywhere">{{ data.variants_count > 1 ? t("variants stock", { stock: data.stock, counter: data.variants_count }) : t("variant stock", { stock: data.stock }) }}</span></template></Column>
            <Column :header="t('Unit')" style="width: 10%" header-style="white-space: normal"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ data.measurement_unit?.name ?? "—" }}</span></template></Column>
            <Column :header="t('Actions')" style="width: 10.5rem; padding-inline: 0.5rem">
              <template #body="{ data }">
                <div class="flex items-center">
                  <Button v-can="'product.manage'" :id="`product-view-${data.id}`" v-tooltip.top="t('View product')" :aria-label="t('View product: {name}', { name: data.name })" icon="fa fa-eye" text rounded size="large" severity="secondary" class="!min-h-11 !min-w-11" @click="openViewer(data, $event)" />
                  <Button v-if="!data.deleted_at" v-can="'product.manage'" v-tooltip.top="t('Edit')" :aria-label="`${t('Edit')}: ${data.name}`" icon="fa fa-edit" text rounded size="large" severity="secondary" class="!min-h-11 !min-w-11" @click="editProduct(data.id)" />
                  <Button v-if="!data.deleted_at" v-can="'product.manage'" v-tooltip.top="t('Delete')" :aria-label="`${t('Delete')}: ${data.name}`" icon="fa fa-trash" text rounded size="large" severity="danger" class="desktop-delete !min-h-11 !min-w-11" @click="mutate(data, false, $event.currentTarget as HTMLElement)" />
                  <Button v-if="data.deleted_at" v-can="'product.manage'" v-tooltip.top="t('Restore')" :aria-label="`${t('Restore')}: ${data.name}`" icon="fa fa-trash-arrow-up" text rounded size="large" severity="secondary" class="!min-h-11 !min-w-11" @click="mutate(data, true, $event.currentTarget as HTMLElement)" />
                </div>
              </template>
            </Column>
          </DataTable>
          <div v-else>
            <ProductListToolbar v-model="search" :filters="props.filters" :compact="compact" :per-page="props.products.meta.per_page" :page-sizes="pageSizes" @apply="applyFilters" />
            <div v-if="loading" role="status" class="py-8 text-center">{{ t("Loading…") }}</div>
            <div v-else-if="failed" role="alert" class="flex flex-col items-center gap-3 py-8"><span>{{ t("Could not load products") }}</span><Button :label="t('Retry')" @click="visit(lastQuery)" /></div>
            <div v-else-if="unavailablePage" class="flex flex-col items-center gap-3 py-8"><span>{{ t("This page is no longer available") }}</span><Button :label="t('Go to first page')" severity="secondary" outlined @click="goToFirstPage" /></div>
            <div v-else-if="!props.products.data.length && hasQuery" class="flex flex-col items-center gap-3 py-8"><span>{{ t("No products match your filters") }}</span><Button :label="t('Clear search and filters')" outlined severity="secondary" @click="clearQuery" /></div>
            <div v-else-if="!props.products.data.length" class="flex flex-col items-center gap-3 py-8"><i class="fa fa-folder-open text-4xl" aria-hidden="true"></i><span>{{ t("No products found") }}</span><Button v-can="'product.manage'" :label="t('Add Product')" @click="router.visit(route('products.create'))" /></div>
            <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="product in props.products.data" :key="product.id" class="flex flex-col gap-3 py-4">
                <div class="flex min-w-0 items-center gap-2">
                  <img v-if="product.media.length" :src="product.media[0].thumb_url" alt="" class="size-11 shrink-0 rounded object-cover" />
                  <span v-else aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded bg-surface-100 font-medium dark:bg-surface-800">{{ product.name.substring(0, 2).toUpperCase() }}</span>
                  <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere text-base font-semibold">{{ product.name }}</h2>
                  <div class="ml-auto flex shrink-0 items-center gap-1">
                    <Button v-can="'product.manage'" :id="`product-view-${product.id}`" v-tooltip.top="t('View product')" :aria-label="t('View product: {name}', { name: product.name })" icon="fa fa-eye" text rounded size="large" severity="secondary" class="!size-11 !p-0" @click="openViewer(product, $event)" />
                    <Button v-if="hasActions(product)" :id="`product-more-${product.id}`" v-tooltip.top="t('More actions: {name}', { name: product.name })" :aria-label="t('More actions: {name}', { name: product.name })" aria-haspopup="dialog" :aria-controls="rowSheetOpen && rowActions?.id === product.id ? 'product-row-actions' : undefined" :aria-expanded="rowSheetOpen && rowActions?.id === product.id" icon="fa fa-ellipsis" text rounded size="large" severity="secondary" class="!size-11 !p-0" @click="openRowActions(product, $event)" />
                  </div>
                </div>
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-2 gap-y-1 wrap-anywhere [&>dd]:text-right">
                  <dt class="text-surface-600 dark:text-surface-300">{{ t("Brand") }}</dt><dd>{{ product.brand?.name ?? "—" }}</dd>
                  <dt class="text-surface-600 dark:text-surface-300">{{ t("Status") }}</dt><dd><Tag :value="statusLabel(product.status)" :severity="statusSeverity(product.status)" /></dd>
                  <dt class="text-surface-600 dark:text-surface-300">{{ t("Price") }}</dt><dd class="tabular-nums">{{ price(product.price_min, product.price_max) }}</dd>
                  <dt class="text-surface-600 dark:text-surface-300">{{ t("Stock") }}</dt><dd class="tabular-nums">{{ product.stock }}</dd>
                  <dt class="text-surface-600 dark:text-surface-300"><span aria-hidden="true">{{ t("Unit") }}</span><span class="sr-only">{{ t("Measurement Unit") }}</span></dt><dd>{{ product.measurement_unit?.name ?? "—" }}</dd>
                </dl>
              </li>
            </ul>
          </div>
          <nav v-if="compact && !failed && !unavailablePage && props.products.meta.total > 0" ref="pagination" :aria-label="t('Pagination')" class="flex flex-col gap-3 pt-4">
            <p class="m-0 text-center text-sm">{{ t("Showing {start}–{end} of {total}", { start: rangeStart, end: rangeEnd, total: props.products.meta.total }) }}</p>
            <Paginator :first="(props.products.meta.current_page - 1) * props.products.meta.per_page" :rows="props.products.meta.per_page" :total-records="props.products.meta.total" :page-link-size="paginationWidth >= 308 ? 3 : 1" :disabled="loading" template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink" :pt="{ root: { style: { flexWrap: 'nowrap', padding: '0', gap: '0', justifyContent: 'center' } } }" class="compact-paginator !flex-nowrap !gap-0 !p-0" @page="onPage" />
          </nav>
        </div>
      </template>
    </Card>
    <Dialog
      id="product-row-actions" v-model:visible="rowSheetOpen" :header="actionProduct ? t('More actions: {name}', { name: actionProduct.name }) : undefined"
      position="bottom" modal :draggable="false"
      :style="{ width: '100%', maxHeight: 'calc(100dvh - 1rem)', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0' }"
      :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }"
      :close-button-props="{ severity: 'secondary', text: true, rounded: true, 'aria-label': t('Close'), class: '!min-h-11 !min-w-11' }"
      @after-hide="finishRowActions"
    >
      <template v-if="actionProduct">
        <p class="m-0 wrap-anywhere text-surface-600 dark:text-surface-300">{{ t("Brand") }}: {{ actionProduct.brand?.name ?? "—" }}</p>
        <div class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
          <Button v-if="canRun(actionProduct, 'edit')" v-can="'product.manage'" :label="t('Edit')" icon="fa fa-edit" severity="secondary" outlined class="!min-h-12 w-full" @click="selectRowAction('edit')" />
          <Button v-if="canRun(actionProduct, 'delete')" v-can="'product.manage'" :label="t('Delete')" icon="fa fa-trash" severity="danger" outlined class="!min-h-12 w-full" @click="selectRowAction('delete')" />
          <Button v-if="canRun(actionProduct, 'restore')" v-can="'product.manage'" :label="t('Restore')" icon="fa fa-trash-arrow-up" severity="secondary" outlined class="!min-h-12 w-full" @click="selectRowAction('restore')" />
        </div>
      </template>
    </Dialog>
    <ItemViewer v-model:show-dialog="viewerToggle" :product="selectedProduct" @closed="restoreViewerFocus" />
  </div>
</template>

<style scoped>
.desktop-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}

.desktop-delete:focus-visible {
  outline-color: var(--p-button-text-danger-color);
}

.compact-paginator :deep(.p-paginator-pages) {
  gap: 0;
}
</style>
