<script setup lang="ts">
import {
  Button, Card, Column, ConfirmDialog, DataTable, IconField, InputIcon, InputText, Paginator, Select, SelectButton, Tag,
  useConfirm, useToast, type DataTableSortEvent, type PageState,
} from "primevue";
import { computed, nextTick, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useAuth } from "@composables/useAuth";
import { useI18n } from "vue-i18n";
import type { CustomerResponse } from "@/Types/customer-types";

const props = defineProps<{
  customers: { data: CustomerResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };
  filters: { filter?: string | null; status?: string; order_by?: string; order_direction?: string; per_page?: number };
  routes: { index: string; create: string; edit: (id: number) => string; destroy: (id: number) => string; restore?: (id: number) => string };
  toastGroup?: string;
}>();
const emit = defineEmits<{ archived: [customerId: number] }>();

const toast = useToast();
const confirm = useConfirm();
const { can } = useAuth();
const { t } = useI18n();
const mutation = useForm({});
const meta = computed(() => props.customers.meta);
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const status = computed(() => props.filters.status ?? "active");
const archived = computed(() => Boolean(props.routes.restore && status.value === "archived"));
const applied = computed(() => ({
  filter: props.filters.filter ?? "",
  status: status.value,
  order_by: props.filters.order_by ?? "tax_id_name",
  order_direction: props.filters.order_direction === "desc" ? "desc" : "asc",
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
type Query = typeof applied.value;
const search = shallowRef(applied.value.filter);
let normalStatus = archived.value ? "active" : status.value;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let pendingQuery: Query | undefined;
const failedQuery = shallowRef<Query>();
const loadingArchive = shallowRef(false);

const heading = useTemplateRef<HTMLHeadingElement>("heading");
const archiveResults = useTemplateRef<HTMLElement>("archiveResults");
const compactArchive = shallowRef(true);
watch(archiveResults, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { compactArchive.value = entry.contentRect.width < 800; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

const fields = [
  { field: "tax_id", label: "Tax ID" }, { field: "tax_id_name", label: "Tax ID Name" },
  { field: "first_name", label: "First Name" }, { field: "last_name", label: "Last Name" },
  { field: "email", label: "Email" }, { field: "phone", label: "Phone" },
] as const;
const compactFields = fields.filter(({ field }) => field !== "tax_id_name");
const statusLabel = (customer: CustomerResponse) => t(customer.status === "active" ? "Active" : "Inactive");
const customerIdentity = (customer: CustomerResponse) => `${customer.tax_id_name} · ${customer.tax_id}`;
const sortOptions = computed(() => [...fields, { field: "status", label: "Previous status" }].map(({ field, label }) => ({ value: field, label: t(label) })));
const sortDirections = computed(() => [{ value: "asc", label: t("Ascending") }, { value: "desc", label: t("Descending") }]);
const pageSizes = computed(() => [...new Set([10, 20, 50, 100, meta.value.per_page])].sort((a, b) => a - b));
const staleArchivePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);

function cancelSearch(): void {
  clearTimeout(searchTimer);
  searchTimer = undefined;
}

watch(() => props.filters, () => {
  if (!archived.value) normalStatus = status.value;
  failedQuery.value = undefined;
  // An earlier list response must not overwrite text typed while it was in flight.
  if (searchTimer !== undefined && pendingQuery && applied.value.filter === pendingQuery.filter && status.value === pendingQuery.status) return;
  cancelSearch();
  search.value = applied.value.filter;
});
onUnmounted(cancelSearch);

function visit(query: Query, replace = true): void {
  if (mutation.processing) return;
  const archiveRequest = Boolean(props.routes.restore && (archived.value || query.status === "archived"));
  pendingQuery = query;
  loadingArchive.value = archiveRequest;
  failedQuery.value = undefined;
  const fail = () => {
    if (!archiveRequest || pendingQuery !== query) return;
    failedQuery.value = query;
    return false;
  };
  router.visit(props.routes.index, {
    data: query, preserveState: true, preserveScroll: true, replace,
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => {
      if (pendingQuery !== query) return;
      pendingQuery = undefined;
      loadingArchive.value = false;
    },
  });
}

function changeQuery(changes: Partial<Query>, replace = true): void {
  const previous = pendingQuery ?? applied.value;
  cancelSearch();
  visit({ ...previous, filter: search.value, page: 1, ...changes }, replace);
}

function updateSearch(value: string | undefined): void {
  search.value = value ?? "";
  cancelSearch();
  searchTimer = setTimeout(() => changeQuery({}), 300);
}

function toggleArchiveView(): void {
  changeQuery({ status: archived.value ? normalStatus : "archived" }, false);
}

function clearArchiveSearch(): void {
  search.value = "";
  changeQuery({});
  archiveResults.value?.querySelector<HTMLInputElement>('input[type="search"]')?.focus();
}

function onPage({ page, rows }: PageState): void {
  const searchChanged = search.value !== (pendingQuery ?? applied.value).filter;
  changeQuery({ page: searchChanged ? 1 : page + 1, per_page: rows });
}

function onSort(event: DataTableSortEvent): void {
  changeQuery({
    order_by: typeof event.sortField === "string" ? event.sortField : "tax_id_name",
    order_direction: event.sortOrder === -1 ? "desc" : "asc",
  });
}

function confirmCustomerAction(customer: CustomerResponse, restoring: boolean): void {
  const permission = restoring ? "customer.edit" : "customer.delete";
  const routeForAction = restoring ? props.routes.restore : props.routes.destroy;
  if (!routeForAction || !can(permission) || archived.value !== restoring || mutation.processing) return;

  const name = customerIdentity(customer);
  const label = t(restoring ? "Restore" : "Archive");
  const focusHeadingIfNeeded = async () => {
    await nextTick();
    if (document.activeElement === document.body) heading.value?.focus();
  };
  confirm.require({
    header: label,
    message: restoring
      ? t("Restore {name}? Their previous active or inactive status will be kept.", { name })
      : t("Archive {name}? They cannot be linked to new sales. Existing sales and balances are kept, and the customer can be restored in Administration.", { name }),
    defaultFocus: "reject",
    rejectLabel: t("Cancel"),
    acceptLabel: label,
    rejectProps: { severity: "secondary", outlined: true },
    acceptProps: { severity: restoring ? "primary" : "danger" },
    accept: () => {
      if (!can(permission) || archived.value !== restoring || mutation.processing) return;
      cancelSearch();
      search.value = applied.value.filter;
      const fail = (detail = t(restoring ? "Could not restore customer" : "Could not archive customer")) => {
        toast.add({ severity: "error", summary: t("Error"), detail, life: 3000, group: props.toastGroup });
        return false;
      };
      const url = routeForAction(customer.id);
      mutation.submit(restoring ? "put" : "delete", url, {
        // Use the normal-list redirect and don't leave the pre-restore archive page in history.
        replace: restoring,
        preserveScroll: !restoring,
        onSuccess: () => {
          if (!restoring) emit("archived", customer.id);
          toast.add({ severity: "success", summary: t("Success"), detail: restoring
            ? t("Customer restored. Their previous status was kept.")
            : t("Customer archived successfully"), life: 3000, group: props.toastGroup });
        },
        onError: (errors) => { fail(typeof errors.customer === "string" ? errors.customer : undefined); },
        onHttpException: () => fail(),
        onNetworkError: () => fail(),
        onFinish: focusHeadingIfNeeded,
      });
    },
  });
}
</script>

<template>
  <div class="min-w-0">
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
      <h2 ref="heading" tabindex="-1" class="m-0 text-2xl font-bold">{{ t(archived ? 'Archived customers' : 'Customers') }}</h2>
      <div class="flex flex-wrap gap-2">
        <Button
          v-if="routes.restore"
          :label="t(archived ? 'Back to customers' : 'Archived customers')"
          :icon="archived ? 'fa fa-arrow-left' : 'fa fa-box-archive'"
          :disabled="mutation.processing"
          severity="secondary" outlined class="min-h-11"
          @click="toggleArchiveView"
        />
        <Button v-if="!archived" v-can="'customer.create'" :label="t('Add Customer')" icon="fa fa-add" raised class="uppercase" @click="router.visit(routes.create)" />
      </div>
    </div>
    <ConfirmDialog
      :draggable="false"
      :pt="{ root: { style: { width: 'min(30rem, calc(100% - 2rem))' }, 'aria-describedby': 'customer-action-message' } }"
    >
      <template #message="{ message }">
        <p id="customer-action-message" class="m-0 min-w-0 wrap-anywhere">{{ message.message }}</p>
      </template>
    </ConfirmDialog>
    <p v-if="routes.restore" role="status" class="sr-only">{{ loadingArchive ? t('Loading…') : '' }}</p>
    <Card class="min-w-0">
      <template #content>
        <div v-if="failedQuery" class="mb-3 flex flex-wrap items-center gap-2">
          <p role="alert">{{ t('Could not load customers. The displayed results have not been updated.') }}</p>
          <Button :label="t('Retry')" severity="secondary" outlined @click="visit(failedQuery, failedQuery.status === status)" />
        </div>
        <div v-if="archived" ref="archiveResults" class="min-w-0" :aria-busy="loadingArchive">
          <div class="mb-3 flex flex-wrap items-center gap-2">
            <IconField class="w-full min-w-0 max-w-72">
              <InputIcon class="fa fa-search" aria-hidden="true" />
              <InputText :model-value="search" :placeholder="t('Search archived customers')" :aria-label="t('Search archived customers')" :disabled="mutation.processing" type="search" fluid @update:model-value="updateSearch" />
            </IconField>
            <div v-if="compactArchive" class="flex min-w-0 flex-wrap gap-2">
              <Select :model-value="applied.order_by" :options="sortOptions" option-label="label" option-value="value" :aria-label="t('Sort by')" class="max-w-full" :disabled="mutation.processing" @update:model-value="changeQuery({ order_by: $event })" />
              <Select :model-value="applied.order_direction" :options="sortDirections" option-label="label" option-value="value" :aria-label="t('Direction')" class="max-w-full" :disabled="mutation.processing" @update:model-value="changeQuery({ order_direction: $event })" />
            </div>
          </div>
          <div v-if="!customers.data.length" class="grid justify-items-center gap-2 py-6 text-center">
            <i v-if="!applied.filter && !staleArchivePage" class="fa fa-box-archive text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
            <p>{{ t(staleArchivePage ? 'This page is no longer available' : applied.filter ? 'No results found' : 'No archived customers found') }}</p>
            <Button v-if="staleArchivePage" :label="t('Back to first page')" severity="secondary" outlined @click="changeQuery({})" />
            <Button v-else-if="applied.filter" :label="t('Clear search')" severity="secondary" outlined @click="clearArchiveSearch" />
          </div>
          <ul v-else-if="compactArchive" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
            <li v-for="customer in customers.data" :key="customer.id" class="space-y-2 py-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="m-0 min-w-0 flex-1 basis-32 wrap-anywhere font-semibold">{{ customer.tax_id_name }}</h3>
                <Button v-can="'customer.edit'" :label="t('Restore')" :aria-label="t('Restore customer: {name}', { name: customerIdentity(customer) })" :disabled="mutation.processing" severity="secondary" text class="min-h-11" @click="confirmCustomerAction(customer, true)" />
              </div>
              <dl class="grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] gap-x-3 gap-y-1 wrap-anywhere text-sm">
                <template v-for="{ field, label } in compactFields" :key="field">
                  <dt>{{ t(label) }}</dt><dd class="text-right">{{ customer[field] || '-' }}</dd>
                </template>
                <dt>{{ t('Previous status') }}</dt><dd class="text-right">{{ statusLabel(customer) }}</dd>
                <dt>{{ t('Sales Orders') }}</dt><dd class="text-right tabular-nums">{{ customer.sales_orders_count ?? 0 }}</dd>
              </dl>
            </li>
          </ul>
          <DataTable
            v-else :value="customers.data" data-key="id" lazy resizable-columns
            :sort-field="applied.order_by" :sort-order="applied.order_direction === 'desc' ? -1 : 1"
            :pt="{ table: { class: 'w-full table-fixed wrap-anywhere' } }" @sort="onSort"
          >
            <Column v-for="{ field, label } in fields" :key="field" :field="field" :header="t(label)" sortable />
            <Column field="status" :header="t('Previous status')" sortable>
              <template #body="{ data }"><Tag :severity="data.status === 'active' ? 'success' : 'warn'" :value="statusLabel(data)" /></template>
            </Column>
            <Column field="sales_orders_count" :header="t('Sales Orders')" class="text-right" :pt="{ columnHeaderContent: 'justify-end' }" />
            <Column v-if="can('customer.edit')" :header="t('Actions')">
              <template #body="{ data }">
                <Button v-can="'customer.edit'" :label="t('Restore')" :aria-label="t('Restore customer: {name}', { name: customerIdentity(data) })" :disabled="mutation.processing" severity="secondary" text class="min-h-11 max-w-full wrap-anywhere" @click="confirmCustomerAction(data, true)" />
              </template>
            </Column>
          </DataTable>
          <nav v-if="customers.data.length" :aria-label="t('Pagination')" class="mt-3 flex flex-wrap items-center justify-center gap-x-3 gap-y-2">
            <span class="text-sm">{{ t('Showing {start}–{end} of {total}', { start: first + 1, end: first + customers.data.length, total: meta.total }) }}</span>
            <Paginator :first="first" :rows="meta.per_page" :total-records="meta.total" :page-link-size="compactArchive ? 1 : 3" template="PrevPageLink PageLinks NextPageLink" :pt="{ root: { class: '!gap-0 !p-0' } }" @page="onPage" />
            <Select :model-value="meta.per_page" :options="pageSizes" :aria-label="t('Per page')" :disabled="mutation.processing" @update:model-value="changeQuery({ per_page: $event })" />
          </nav>
        </div>
        <DataTable
          v-else
          :value="customers.data"
          resizable-columns
          lazy
          :total-records="meta.total"
          :rows="meta.per_page"
          :first="first"
          paginator
          :sort-field="applied.order_by"
          :sort-order="applied.order_direction === 'desc' ? -1 : 1"
          @page="onPage"
          @sort="onSort"
        >
          <template #empty><div class="flex flex-col items-center py-8 text-surface-400"><i class="fa fa-folder-open mb-3 text-4xl" /><span>{{ t('No customers found') }}</span></div></template>
          <template #header>
            <div class="grid grid-cols-12">
              <div class="col-span-12 flex justify-center md:col-span-6 md:justify-start">
                <SelectButton :model-value="status" :allow-empty="false" :options="[{ label: t('All'), value: 'all' }, { label: t('Active'), value: 'active' }, { label: t('Inactive'), value: 'inactive' }]" option-label="label" option-value="value" :disabled="mutation.processing" @update:model-value="changeQuery({ status: $event })" />
              </div>
              <div class="col-span-12 flex justify-center md:col-span-6 md:col-start-7 md:justify-end lg:col-span-4 lg:col-start-9 xl:col-span-3 xl:col-start-10">
                <IconField icon-position="left" class="w-full"><InputIcon class="fa fa-search" /><InputText :model-value="search" :placeholder="t('Search')" :aria-label="t('Search')" :disabled="mutation.processing" fluid @update:model-value="updateSearch" /></IconField>
              </div>
            </div>
          </template>
          <Column v-for="{ field, label } in fields" :key="field" :field="field" :header="t(label)" sortable>
            <template #body="{ data }"><span :class="{ 'opacity-50': data.status === 'inactive' }">{{ data[field] || '-' }}</span></template>
          </Column>
          <Column field="status" :header="t('Status')" sortable><template #body="{ data }"><Tag :severity="data.status === 'active' ? 'success' : 'warn'" :value="statusLabel(data)" rounded /></template></Column>
          <Column field="sales_orders_count" :header="t('Sales Orders')" :pt="{ columnHeaderContent: 'justify-center' }"><template #body="{ data }"><div class="flex justify-center"><span class="inline-flex items-center justify-center rounded-full bg-surface-100 px-3 py-1 text-sm dark:bg-surface-700">{{ data.sales_orders_count ?? 0 }}</span></div></template></Column>
          <Column field="actions" :header="t('Actions')" :pt="{ columnHeaderContent: 'justify-center' }">
            <template #body="{ data }">
              <div class="flex justify-center gap-2">
                <Button v-can="'customer.edit'" v-tooltip.top="t('Edit')" icon="fa fa-edit" text size="large" rounded @click="router.visit(routes.edit(data.id))" />
                <Button v-can="'customer.delete'" v-tooltip.top="t('Archive')" :aria-label="t('Archive customer: {name}', { name: customerIdentity(data) })" :disabled="mutation.processing" icon="fa fa-box-archive" severity="secondary" text size="large" rounded class="min-h-11 min-w-11" @click="confirmCustomerAction(data, false)" />
              </div>
            </template>
          </Column>
        </DataTable>
      </template>
    </Card>
  </div>
</template>
