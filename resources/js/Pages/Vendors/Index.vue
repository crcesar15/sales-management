<script setup lang="ts">
import { Button, Card, ConfirmDialog, Paginator, Select, useConfirm, useToast, type PageState } from "primevue";
import { computed, nextTick, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import type { VendorResponse } from "@/Types/vendor-types";
import { visitVendorForm } from "./Components/vendorFormNavigation";
import VendorListRows from "./List/VendorListRows.vue";
import VendorListToolbar from "./List/VendorListToolbar.vue";
import { vendorDefaults, vendorListMessages, vendorSortOptions, type VendorSettings } from "./List/settings";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  vendors: { data: VendorResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };
  filters: { filter?: string | null; status?: string; order_by?: string; order_direction?: string; per_page?: number };
}>();

type Query = VendorSettings & { filter: string; page: number };
const { t } = useI18n({ useScope: "local", messages: vendorListMessages });
const { can } = useAuth();
const toast = useToast();
const confirm = useConfirm();
const deletion = useForm({});
const results = useTemplateRef<HTMLElement>("results");
const toolbar = useTemplateRef<InstanceType<typeof VendorListToolbar>>("toolbar");
const rowList = useTemplateRef<InstanceType<typeof VendorListRows>>("rowList");
const resultsWidth = shallowRef(0);
const compact = computed(() => resultsWidth.value < 960);
const rows = computed(() => props.vendors.data);
const meta = computed(() => props.vendors.meta);
const applied = computed<Query>(() => {
  const orderBy = props.filters.order_by ?? vendorDefaults.order_by;
  return {
    filter: props.filters.filter ?? "",
    status: props.filters.status ?? vendorDefaults.status,
    // An unrecognized key (including old phone-sort links) is sorted by created_at on the server.
    order_by: vendorSortOptions.some(({ field }) => field === orderBy) ? orderBy : "created_at",
    order_direction: props.filters.order_direction?.toLowerCase() === "desc" ? "desc" : "asc",
    per_page: meta.value.per_page,
    page: meta.value.current_page,
  };
});
const search = shallowRef(applied.value.filter);
const pending = shallowRef<Query>();
const failed = shallowRef<Query>();
const loading = computed(() => !!pending.value);
const pageSizes = computed(() => [...new Set([10, vendorDefaults.per_page, 50, 100, meta.value.per_page])].sort((a, b) => a - b));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1,
  end: first.value + rows.value.length,
  total: meta.value.total,
}));
const unmatched = computed(() => !!applied.value.filter || applied.value.status !== vendorDefaults.status);
const outOfRange = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const pageButton = { class: "min-h-11 min-w-11" };
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(searchTimer));

watch(() => props.filters, () => {
  if (pending.value) return;
  clearTimeout(searchTimer);
  search.value = applied.value.filter;
  failed.value = undefined;
});

function visit(query: Query) {
  if (deletion.processing) return;
  pending.value = query;
  failed.value = undefined;
  const fail = () => {
    if (pending.value === query) failed.value = query;
    return false;
  };
  router.visit(route("vendors"), {
    data: { ...query, status: query.status === vendorDefaults.status ? null : query.status },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => {
      if (pending.value === query) pending.value = undefined;
    },
  });
}

function updateQuery(changes: Partial<Query>, current = applied.value) {
  visit({ ...current, page: 1, ...changes });
}

function submitSearch() {
  clearTimeout(searchTimer);
  const current = pending.value ?? failed.value ?? applied.value;
  const filter = search.value.trim();
  if (failed.value || filter !== current.filter) updateQuery({ filter }, current);
}

function updateSearch(value: string) {
  search.value = value;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(submitSearch, 300);
}

function applySettings(settings: Partial<VendorSettings>) {
  clearTimeout(searchTimer);
  const changes = { ...settings, filter: search.value.trim() };
  const current = pending.value ?? applied.value;
  if (failed.value || Object.entries(changes).some(([key, value]) => current[key as keyof Query] !== value)) updateQuery(changes, current);
}

function clearQuery() {
  clearTimeout(searchTimer);
  search.value = "";
  updateQuery({ filter: "", status: vendorDefaults.status });
  toolbar.value?.focusSearch();
}

function sortBy(order_by: string, order_direction: VendorSettings["order_direction"]) {
  updateQuery({ order_by, order_direction }, pending.value ?? applied.value);
}

function pageChanged({ page, rows: per_page }: PageState) {
  updateQuery({ page: page + 1, per_page }, pending.value ?? applied.value);
}

function firstPage() {
  updateQuery({ page: 1 });
  results.value?.focus();
}

function cancelSearch() {
  clearTimeout(searchTimer);
  search.value = applied.value.filter;
}

function openCreate() {
  if (!can("vendor.create")) return;
  cancelSearch();
  visitVendorForm(route("vendors.create"));
}

function openVendor(vendor: VendorResponse, destination: "vendors.edit" | "vendors.products") {
  if (loading.value || deletion.processing || !can("vendor.edit")) return;
  cancelSearch();
  const url = route(destination, vendor.id);
  if (destination === "vendors.edit") visitVendorForm(url);
  else router.visit(url);
}

let confirmationId: number | undefined;
let confirmationClosed = false;
function returnActionFocus() {
  if (confirmationId === undefined || !confirmationClosed || deletion.processing) return;
  const id = confirmationId;
  confirmationId = undefined;
  if (document.activeElement === document.body && !rowList.value?.focusAction(id)) results.value?.focus();
}

function afterConfirmation() {
  confirmationClosed = true;
  returnActionFocus();
}

function deleteVendor(vendor: VendorResponse) {
  const allowed = () => !loading.value && !deletion.processing && can("vendor.delete")
    && rows.value.some(({ id, status }) => id === vendor.id && status !== "archived");
  if (!allowed() || confirmationId !== undefined) return;
  confirmationId = vendor.id;
  confirmationClosed = false;
  confirm.require({
    header: t("Delete"),
    message: t("deleteVendor", { name: vendor.fullname }),
    defaultFocus: "reject",
    rejectLabel: t("Cancel"),
    acceptLabel: t("Delete"),
    rejectProps: { severity: "secondary", outlined: true },
    acceptProps: { severity: "danger" },
    accept: () => {
      if (!allowed()) return;
      cancelSearch();
      const fail = () => {
        toast.add({ severity: "error", summary: t("Error"), detail: t("Could not delete vendor"), life: 3000 });
        return false;
      };
      deletion.delete(route("vendors.destroy", vendor.id), {
        onSuccess: (page) => {
          const updated = page.props.vendors as typeof props.vendors | undefined;
          // The delete endpoint redirects back with the original row when a dependency prevents deletion.
          if (updated?.data.some(({ id }) => id === vendor.id)) {
            fail();
            return;
          }
          toast.add({ severity: "success", summary: t("Success"), detail: t("Vendor deleted successfully"), life: 3000 });
        },
        onError: fail,
        onHttpException: fail,
        onNetworkError: fail,
        onFinish: async () => { await nextTick(); returnActionFocus(); },
      });
    },
  });
}
</script>

<template>
  <div class="min-w-0">
    <AdminPageHeader :title="t('Vendors')" title-id="vendor-list-title" class="mb-3">
      <template #actions>
        <Button
          v-can="'vendor.create'" :label="t('Add')" :aria-label="t('Add Vendor')" icon="fa fa-plus"
          class="min-h-11" @click="openCreate"
        />
      </template>
    </AdminPageHeader>
    <ConfirmDialog
      :draggable="false"
      :pt="{
        root: { style: { width: 'min(30rem, calc(100% - 2rem))' }, 'aria-describedby': 'vendor-list-confirm-message' },
        transition: { onAfterLeave: afterConfirmation },
      }"
    >
      <template #message="{ message }">
        <p id="vendor-list-confirm-message" class="m-0 min-w-0 wrap-anywhere">{{ message.message }}</p>
      </template>
    </ConfirmDialog>
    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="vendor-list-title" tabindex="-1" class="min-w-0">
          <VendorListToolbar
            ref="toolbar" :search="search" :compact="compact" :applied="applied" :page-sizes="pageSizes" :locked="deletion.processing"
            @update:search="updateSearch" @submit-search="submitSearch" @apply="applySettings"
          />
          <p role="status" :class="loading ? 'my-1 text-sm text-surface-600 dark:text-surface-300' : 'sr-only'">{{ loading ? t('Loading…') : '' }}</p>
          <div :aria-busy="loading" :class="{ 'mt-3': !loading }">
            <div v-if="failed" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t('loadFailed') }}</p>
              <Button :label="t('Retry')" severity="secondary" outlined class="min-h-11" @click="visit(failed)" />
            </div>
            <VendorListRows
              v-else-if="rows.length" ref="rowList" :rows="rows" :compact="compact" :order-by="applied.order_by"
              :direction="applied.order_direction" :busy="loading || deletion.processing" @sort="sortBy"
              @edit="openVendor($event, 'vendors.edit')" @products="openVendor($event, 'vendors.products')" @delete="deleteVendor"
              @focus-results="results?.focus()"
            />
            <div v-else-if="loading" aria-hidden="true" class="grid gap-2 py-2">
              <div v-for="n in 3" :key="n" class="h-12 rounded border border-surface-200 bg-surface-50 dark:border-surface-700 dark:bg-surface-800" />
            </div>
            <div v-else-if="outOfRange" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t('This page is no longer available') }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined class="min-h-11" @click="firstPage" />
            </div>
            <div v-else class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!unmatched" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(unmatched ? 'No results found' : 'No vendors found') }}</p>
              <Button
                v-if="unmatched" :label="t(applied.status !== vendorDefaults.status ? 'Clear search and filters' : 'Clear search')"
                severity="secondary" outlined class="min-h-11" @click="clearQuery"
              />
              <Button
                v-else-if="can('vendor.create')" v-can="'vendor.create'" :label="t('Add Vendor')" icon="fa fa-plus"
                class="min-h-11" @click="openCreate"
              />
            </div>

            <nav
              v-if="!failed && rows.length" :aria-label="t('Pagination')"
              class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2" :class="compact ? 'flex-col text-center' : 'justify-between'"
            >
              <div class="flex flex-wrap items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                <span class="tabular-nums">{{ range }}</span>
                <Select
                  v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes"
                  :disabled="loading || deletion.processing" class="min-h-11" @update:model-value="updateQuery({ per_page: $event })"
                />
              </div>
              <Paginator
                :first="first" :rows="meta.per_page" :total-records="meta.total" :page-link-size="resultsWidth >= 360 ? 3 : 1"
                template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                :pt="{ root: { class: '!p-0 !gap-0' }, first: pageButton, prev: pageButton, next: pageButton, last: pageButton, page: pageButton }"
                @page="pageChanged"
              />
            </nav>
          </div>
        </section>
      </template>
    </Card>
  </div>
</template>
