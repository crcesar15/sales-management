<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import { Button, Card, Column, ConfirmDialog, DataTable, Menu, Paginator, Select, Tag, useConfirm, useToast, type DataTableSortEvent } from "primevue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import ItemViewer from "@pages/Products/List/ItemViewer.vue";
import ProductListToolbar from "@pages/Products/List/ProductListToolbar.vue";
import type { ProductListResponse, ProductFilters } from "@/Types/product-types";
import { useCurrencyFormatter } from "@/Composables/useCurrencyFormatter";
import { useAuth } from "@/Composables/useAuth";

defineOptions({ layout: AppLayout });
const props = defineProps<{ products: { data: ProductListResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } }; filters: ProductFilters }>();
const { t } = useI18n();
const { formatCurrency } = useCurrencyFormatter();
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
const menu = ref<InstanceType<typeof Menu>>();
const menuProduct = ref<ProductListResponse | null>(null);
const menuVisible = ref(false);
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
  observer = new ResizeObserver(([entry]) => { compact.value = entry.contentRect.width < 850; });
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
function applyFilters(filters: { status: string | null; brand_id: number | null; category_id: number | null }) {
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
watch(viewerToggle, (visible) => {
  if (!visible) nextTick(() => { if (opener?.isConnected) opener.focus(); else results.value?.focus(); });
});
function price(product: ProductListResponse) {
  const min = product.price_min; const max = product.price_max;
  if (min === null && max === null) return "—";
  if (min === null) return formatCurrency(String(max));
  if (max === null || min === max) return formatCurrency(String(min));
  return `${formatCurrency(String(min))} – ${formatCurrency(String(max))}`;
}
function statusLabel(status: string) { return t(status === "active" ? "Active" : status === "inactive" ? "Inactive" : "Archived"); }
function statusSeverity(status: string) { return status === "active" ? "success" : status === "inactive" ? "warn" : "danger"; }
function editProduct(id: number) { router.visit(route("products.edit", { product: id })); }
function mutate(product: ProductListResponse, restore: boolean) {
  confirm.require({
    message: t(restore ? "Are you sure you want to restore this product?" : "Are you sure you want to delete this product?"),
    header: t("Confirm"), icon: "fas fa-exclamation-triangle", rejectLabel: t("Cancel"), acceptLabel: t(restore ? "Restore" : "Delete"), rejectClass: "p-button-secondary",
    accept: () => {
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
function hasActions(product: ProductListResponse) { return product.deleted_at ? can("product.restore") : can("product.edit") || can("product.delete"); }
const menuItems = computed(() => {
  const product = menuProduct.value;
  if (!product) return [];
  return [
    ...(!product.deleted_at && can("product.edit") ? [{ label: t("Edit"), icon: "fa fa-edit", command: () => editProduct(product.id) }] : []),
    ...(!product.deleted_at && can("product.delete") ? [{ label: t("Delete"), icon: "fa fa-trash", command: () => mutate(product, false) }] : []),
    ...(product.deleted_at && can("product.restore") ? [{ label: t("Restore"), icon: "fa fa-trash-arrow-up", command: () => mutate(product, true) }] : []),
  ];
});
function openMenu(product: ProductListResponse, event: Event) {
  if (menuVisible.value && menuProduct.value?.id !== product.id) {
    menu.value?.hide();
    menuProduct.value = product;
    nextTick(() => menu.value?.show(event));
  } else {
    menuProduct.value = product;
    menu.value?.toggle(event);
  }
}
</script>

<template>
  <div>
    <AdminPageHeader :title="t('Products')" class="mb-3">
      <template #actions>
        <Button v-can="'product.create'" :label="t('Product')" :aria-label="t('Add Product')" icon="fa fa-add" raised class="uppercase" @click="router.visit(route('products.create'))" />
      </template>
    </AdminPageHeader>
    <ConfirmDialog />
    <Card class="border border-surface-200 !shadow-none dark:border-surface-700">
      <template #content>
        <div ref="results" tabindex="-1">
          <DataTable v-if="!compact" :value="failed ? [] : props.products.data" :loading="loading" lazy resizable-columns :paginator="!failed && !unavailablePage" :first="(props.products.meta.current_page - 1) * props.products.meta.per_page" :rows="props.products.meta.per_page" :total-records="props.products.meta.total" :rows-per-page-options="[15, 25, 50, 100]" :table-style="{ width: '100%', tableLayout: 'fixed' }" :pt="{ pcPaginator: { paginatorContainer: { 'aria-label': t('Pagination') } } }" :sort-field="props.filters.order_by" :sort-order="props.filters.order_direction === 'desc' ? -1 : 1" @page="onPage" @sort="onSort">
            <template #header><ProductListToolbar v-model="search" :filters="props.filters" @apply="applyFilters" /></template>
            <template #paginatorstart><span class="text-sm">{{ t("Showing {start}–{end} of {total}", { start: rangeStart, end: rangeEnd, total: props.products.meta.total }) }}</span></template>
            <template #empty>
              <div v-if="failed" role="alert" class="flex flex-col items-center gap-3 py-8"><span>{{ t("Could not load products") }}</span><Button :label="t('Retry')" @click="visit(lastQuery)" /></div>
              <div v-else-if="!loading && unavailablePage" class="flex flex-col items-center gap-3 py-8"><span>{{ t("This page is no longer available") }}</span><Button :label="t('Go to first page')" severity="secondary" outlined @click="goToFirstPage" /></div>
              <div v-else-if="!loading && hasQuery" class="flex flex-col items-center gap-3 py-8"><span>{{ t("No products match your filters") }}</span><Button :label="t('Clear search and filters')" outlined severity="secondary" @click="clearQuery" /></div>
              <div v-else-if="!loading" class="flex flex-col items-center gap-3 py-8"><i class="fa fa-folder-open text-4xl" aria-hidden="true"></i><span>{{ t("No products found") }}</span><Button v-can="'product.create'" :label="t('Add Product')" @click="router.visit(route('products.create'))" /></div>
            </template>
            <Column field="name" :header="t('Product')" sortable style="width: 22%"><template #body="{ data }"><div class="flex min-w-0 items-center gap-2"><img v-if="data.media.length" :src="data.media[0].thumb_url" alt="" class="h-11 w-11 shrink-0 rounded object-cover" /><span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded bg-surface-100 font-medium dark:bg-surface-800">{{ data.name.substring(0, 2).toUpperCase() }}</span><span class="min-w-0 whitespace-normal font-medium [overflow-wrap:anywhere]">{{ data.name }}</span></div></template></Column>
            <Column :header="t('Brand')" style="width: 11%"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ data.brand?.name ?? "—" }}</span></template></Column>
            <Column field="status" :header="t('Status')" sortable style="width: 11%"><template #body="{ data }"><Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" /></template></Column>
            <Column :header="t('Price')" style="width: 13%"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ price(data) }}</span></template></Column>
            <Column :header="t('Inventory')" style="width: 13%"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ data.variants_count > 1 ? t("variants stock", { stock: data.stock, counter: data.variants_count }) : t("variant stock", { stock: data.stock }) }}</span></template></Column>
            <Column :header="t('Unit')" style="width: 9%" header-style="white-space: normal"><template #body="{ data }"><span class="whitespace-normal [overflow-wrap:anywhere]">{{ data.measurement_unit?.name ?? "—" }}</span></template></Column>
            <Column :header="t('Actions')" style="width: 21%; padding-left: 0.5rem; padding-right: 0.5rem">
              <template #body="{ data }">
                <div class="flex flex-wrap items-center">
                  <Button v-can="'product.view'" v-tooltip.top="t('View product')" :aria-label="t('View product: {name}', { name: data.name })" icon="fa fa-eye" text rounded size="large" class="min-h-11 min-w-11" @click="openViewer(data, $event)" />
                  <Button v-if="!data.deleted_at" v-can="'product.edit'" v-tooltip.top="t('Edit')" :aria-label="`${t('Edit')}: ${data.name}`" icon="fa fa-edit" text rounded size="large" class="min-h-11 min-w-11" @click="editProduct(data.id)" />
                  <Button v-if="!data.deleted_at" v-can="'product.delete'" v-tooltip.top="t('Delete')" :aria-label="`${t('Delete')}: ${data.name}`" icon="fa fa-trash" text rounded size="large" class="min-h-11 min-w-11" @click="mutate(data, false)" />
                  <Button v-if="data.deleted_at" v-can="'product.restore'" v-tooltip.top="t('Restore')" :aria-label="`${t('Restore')}: ${data.name}`" icon="fa fa-trash-arrow-up" text rounded size="large" class="min-h-11 min-w-11" @click="mutate(data, true)" />
                </div>
              </template>
            </Column>
          </DataTable>
          <div v-else>
            <ProductListToolbar v-model="search" :filters="props.filters" @apply="applyFilters" />
            <div v-if="loading" role="status" class="py-8 text-center">{{ t("Loading…") }}</div>
            <div v-else-if="failed" role="alert" class="flex flex-col items-center gap-3 py-8"><span>{{ t("Could not load products") }}</span><Button :label="t('Retry')" @click="visit(lastQuery)" /></div>
            <div v-else-if="unavailablePage" class="flex flex-col items-center gap-3 py-8"><span>{{ t("This page is no longer available") }}</span><Button :label="t('Go to first page')" severity="secondary" outlined @click="goToFirstPage" /></div>
            <div v-else-if="!props.products.data.length && hasQuery" class="flex flex-col items-center gap-3 py-8"><span>{{ t("No products match your filters") }}</span><Button :label="t('Clear search and filters')" outlined severity="secondary" @click="clearQuery" /></div>
            <div v-else-if="!props.products.data.length" class="flex flex-col items-center gap-3 py-8"><i class="fa fa-folder-open text-4xl" aria-hidden="true"></i><span>{{ t("No products found") }}</span><Button v-can="'product.create'" :label="t('Add Product')" @click="router.visit(route('products.create'))" /></div>
            <ul v-else class="m-0 mt-4 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
              <li v-for="product in props.products.data" :key="product.id" class="flex flex-col gap-3 py-4">
                <div class="flex min-w-0 gap-3"><img v-if="product.media.length" :src="product.media[0].thumb_url" alt="" class="h-11 w-11 shrink-0 rounded object-cover" /><span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded bg-surface-100 font-medium dark:bg-surface-800">{{ product.name.substring(0, 2).toUpperCase() }}</span><div class="min-w-0"><div class="break-words font-semibold">{{ product.name }}</div><div class="break-words text-surface-600 dark:text-surface-300">{{ t("Brand") }}: {{ product.brand?.name ?? "—" }}</div></div></div>
                <div class="flex flex-wrap items-center gap-3"><Tag :value="statusLabel(product.status)" :severity="statusSeverity(product.status)" /><span>{{ t("Price") }}: {{ price(product) }}</span><span>{{ t("Stock") }}: {{ product.stock }}</span><span>{{ t("Measurement Unit") }}: {{ product.measurement_unit?.name ?? "—" }}</span></div>
                <div class="flex items-center justify-between"><Button v-if="hasActions(product)" v-tooltip.top="t('More actions: {name}', { name: product.name })" :aria-label="t('More actions: {name}', { name: product.name })" aria-haspopup="menu" aria-controls="product-actions-menu_list" :aria-expanded="menuVisible && menuProduct?.id === product.id" icon="fa fa-ellipsis" text severity="secondary" class="min-h-11 min-w-11" @click="openMenu(product, $event)" /><span v-else></span><Button v-can="'product.view'" :label="t('View product')" :aria-label="t('View product: {name}', { name: product.name })" text severity="primary" size="small" class="min-h-11 min-w-11" :pt="{ label: { class: 'dark:text-[var(--p-primary-200)]' } }" @click="openViewer(product, $event)" /></div>
              </li>
            </ul>
          </div>
          <nav v-if="compact && !failed && !unavailablePage" ref="pagination" :aria-label="t('Pagination')" class="flex flex-col gap-3 pt-4">
            <div class="flex items-center justify-between gap-2 text-sm"><span>{{ t("Showing {start}–{end} of {total}", { start: rangeStart, end: rangeEnd, total: props.products.meta.total }) }}</span><label for="product-per-page" class="sr-only">{{ t("Per page") }}</label><Select input-id="product-per-page" :aria-label="t('Per page')" :model-value="props.products.meta.per_page" :options="[15, 25, 50, 100]" :disabled="loading" class="min-h-11" @update:model-value="visit({ per_page: $event, filter: search || null })" /></div>
            <Paginator :first="(props.products.meta.current_page - 1) * props.products.meta.per_page" :rows="props.products.meta.per_page" :total-records="props.products.meta.total" :page-link-size="paginationWidth >= 280 ? 3 : 1" :disabled="loading" template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink" :pt="{ root: { style: { flexWrap: 'nowrap', padding: '0', gap: '0', justifyContent: 'center' } } }" class="compact-paginator !flex-nowrap !gap-0 !p-0" @page="onPage" />
          </nav>
        </div>
      </template>
    </Card>
    <Menu id="product-actions-menu" ref="menu" :model="menuItems" :aria-label="menuProduct ? t('More actions: {name}', { name: menuProduct.name }) : undefined" popup @show="menuVisible = true" @hide="menuVisible = false" />
    <ItemViewer v-model:show-dialog="viewerToggle" :product="selectedProduct" />
  </div>
</template>

<style scoped>
.compact-paginator :deep(.p-paginator-pages) {
  gap: 0;
}
</style>
