<script setup lang="ts">
import { Button, Card, ConfirmDialog, Paginator, Select, useConfirm, useToast, type PageState } from "primevue";
import { computed, nextTick, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useAuth } from "@composables/useAuth";
import { useI18n } from "vue-i18n";
import type { CustomerResponse } from "@/Types/customer-types";
import CustomerListToolbar from "./CustomerListToolbar.vue";
import CustomerListRows from "./CustomerListRows.vue";

const props = defineProps<{
  customers: { data: CustomerResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };
  filters: { filter?: string | null; status?: string; order_by?: string; order_direction?: string; per_page?: number };
  routes: { index: string; create: string; edit: (id: number) => string; destroy: (id: number) => string; restore?: (id: number) => string };
  toastGroup?: string;
}>();
const emit = defineEmits<{ archived: [customerId: number] }>();

const { t } = useI18n();
const { can } = useAuth();
const toast = useToast();
const confirm = useConfirm();
const results = useTemplateRef<HTMLElement>("results");
const toolbar = useTemplateRef<InstanceType<typeof CustomerListToolbar>>("toolbar");
const rowList = useTemplateRef<InstanceType<typeof CustomerListRows>>("rowList");
const heading = useTemplateRef<HTMLHeadingElement>("heading");
const mutation = useForm({});
const resultsWidth = shallowRef(0);
const compact = computed(() => resultsWidth.value < 960);

const customerColumns = [
  { field: "tax_id", label: "Tax ID" },
  { field: "tax_id_name", label: "Tax ID Name" },
  { field: "first_name", label: "First Name" },
  { field: "last_name", label: "Last Name" },
  { field: "email", label: "Email" },
  { field: "phone", label: "Phone" },
  { field: "status", label: "Status" },
] as const;
const archived = computed(() => !!props.routes.restore && props.filters.status === "archived");
const columns = computed(() => archived.value
  ? [...customerColumns.slice(0, -1), { field: "status", label: "Previous status" } as const]
  : customerColumns);
const pageButton = { class: "min-h-11 min-w-11" };
const rows = computed(() => props.customers.data);
const meta = computed(() => props.customers.meta);
const applied = computed(() => ({
  filter: props.filters.filter ?? "",
  status: props.filters.status === "archived" && !props.routes.restore ? "active" : (props.filters.status ?? "active"),
  order_by: props.filters.order_by ?? "tax_id_name",
  order_direction: props.filters.order_direction?.toLowerCase() === "desc" ? "desc" : "asc",
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
type Query = typeof applied.value;
const search = shallowRef(applied.value.filter);
const loading = shallowRef(false);
const failed = shallowRef<Query>();
const switchingView = shallowRef(false);
const queryLocked = computed(() => mutation.processing || switchingView.value);
let ordinaryQuery: Query | undefined;
let pending: Query | undefined;
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(searchTimer));

watch(() => props.filters, () => {
  if (pending) return;
  clearTimeout(searchTimer);
  search.value = applied.value.filter;
  failed.value = undefined;
});

function visit(query: Query) {
  if (queryLocked.value) return;
  const scopeChanged = (query.status === "archived") !== archived.value;
  if (pending && Object.keys(query).every(key => query[key as keyof Query] === pending?.[key as keyof Query])) return;
  pending = query;
  loading.value = true;
  switchingView.value = scopeChanged;
  failed.value = undefined;
  const fail = () => {
    if (pending === query) failed.value = query;
    return false;
  };
  router.visit(props.routes.index, {
    data: query,
    preserveState: true,
    preserveScroll: true,
    replace: !scopeChanged,
    onSuccess: async () => {
      if (!scopeChanged || pending !== query) return;
      search.value = applied.value.filter;
      await nextTick();
      if (pending === query) heading.value?.focus();
    },
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => {
      if (pending !== query) return;
      pending = undefined;
      loading.value = false;
      switchingView.value = false;
    },
  });
}

function changeQuery(changes: Partial<Query>) {
  const retry = failed.value && (failed.value.status === "archived") === archived.value ? failed.value : undefined;
  visit({ ...(pending ?? retry ?? applied.value), page: 1, ...changes });
}

function toggleArchiveView() {
  if (!props.routes.restore || queryLocked.value) return;
  clearTimeout(searchTimer);
  if (archived.value) {
    visit(ordinaryQuery ?? { ...applied.value, filter: search.value.trim(), status: "active", page: 1 });
  } else {
    ordinaryQuery = { ...(pending ?? applied.value) };
    visit({ ...ordinaryQuery, filter: search.value.trim(), status: "archived", page: 1 });
  }
}

function submitSearch() {
  clearTimeout(searchTimer);
  const filter = search.value.trim();
  if (failed.value || filter !== (pending ?? applied.value).filter) changeQuery({ filter });
}

function updateSearch(value: string) {
  search.value = value;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(submitSearch, 300);
}

function clearQuery() {
  clearTimeout(searchTimer);
  search.value = "";
  changeQuery({ filter: "", status: archived.value ? "archived" : "all" });
  toolbar.value?.focusSearch();
}

function applySettings(settings: Partial<Query>) {
  clearTimeout(searchTimer);
  const changes = { ...settings, filter: search.value.trim() };
  const current = pending ?? applied.value;
  if (failed.value || Object.entries(changes).some(([key, value]) => current[key as keyof Query] !== value)) changeQuery(changes);
}

const pageSizes = computed(() => [...new Set([meta.value.per_page, 10, 20, 50, 100])].sort((a, b) => a - b));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1,
  end: first.value + rows.value.length,
  total: meta.value.total,
}));
const unmatched = computed(() => !!applied.value.filter || (!archived.value && applied.value.status !== "all"));
const outOfRange = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);

function recoverPage() {
  changeQuery({});
  results.value?.focus();
}

function sortBy(order_by: string, order_direction: string) {
  changeQuery({ order_by, order_direction });
}

function pageChanged({ page, rows }: PageState) {
  changeQuery({ page: page + 1, per_page: rows });
}

function openForm(customer?: CustomerResponse) {
  if (archived.value || queryLocked.value) return;
  if (customer ? (!can("customer.edit") || !hasRow(customer)) : !can("customer.create")) return;
  clearTimeout(searchTimer);
  router.visit(customer ? props.routes.edit(customer.id) : props.routes.create, {
    data: { ...applied.value, from_customer_list: 1 },
  });
}

const hasRow = (customer: CustomerResponse) => rows.value.some(row => row.id === customer.id);
const confirmation = shallowRef<{ customer: CustomerResponse; restoring: boolean }>();
let confirmationClosed = false;

function returnActionFocus() {
  const action = confirmation.value;
  if (!action || !confirmationClosed || mutation.processing) return;
  confirmation.value = undefined;
  if (document.activeElement !== document.body) return;
  if (archived.value !== action.restoring || !rowList.value?.focusAction(action.customer.id)) results.value?.focus();
}

function afterConfirmation() {
  confirmationClosed = true;
  returnActionFocus();
}

function confirmCustomerAction(customer: CustomerResponse, restoring: boolean) {
  const permission = restoring ? "customer.edit" : "customer.delete";
  const routeForAction = restoring ? props.routes.restore : props.routes.destroy;
  const allowed = () => !loading.value && !queryLocked.value && archived.value === restoring && can(permission) && hasRow(customer);
  if (!routeForAction || !allowed() || confirmation.value) return;

  const name = `${customer.tax_id_name} · ${customer.tax_id}`;
  const label = t(restoring ? "Restore" : "Archive");
  confirmation.value = { customer, restoring };
  confirmationClosed = false;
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
      if (!allowed()) return;
      clearTimeout(searchTimer);
      search.value = applied.value.filter;
      const fail = (detail = t(restoring ? "Could not restore customer" : "Could not archive customer")) => {
        toast.add({ severity: "error", summary: t("Error"), detail, life: 3000, group: props.toastGroup });
        return false;
      };
      mutation.submit(restoring ? "put" : "delete", routeForAction(customer.id), {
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
        onFinish: async () => { await nextTick(); returnActionFocus(); },
      });
    },
  });
}
</script>

<template>
  <div class="min-w-0">
    <header class="mb-4 flex min-w-0 flex-wrap items-center justify-between gap-2">
      <h1 id="customer-list-title" ref="heading" tabindex="-1" class="m-0 wrap-anywhere text-2xl font-bold">{{ t(archived ? 'Archived customers' : 'Customers') }}</h1>
      <div class="flex flex-wrap gap-2">
        <Button
          v-if="routes.restore" :label="t(archived ? 'Back to customers' : 'Archived customers')"
          :icon="archived ? 'fa fa-arrow-left' : 'fa fa-box-archive'"
          :disabled="queryLocked" severity="secondary" outlined class="min-h-11" @click="toggleArchiveView"
        />
        <Button v-if="!archived && can('customer.create')" v-can="'customer.create'" :label="t('Add')" :aria-label="t('Add Customer')" icon="fa fa-plus" class="min-h-11" @click="openForm()" />
      </div>
    </header>
    <ConfirmDialog
      :draggable="false"
      :pt="{
        root: { style: { width: 'min(30rem, calc(100% - 2rem))' }, 'aria-describedby': 'customer-list-action-message' },
        transition: { onAfterLeave: afterConfirmation },
      }"
    >
      <template #message="{ message }">
        <p id="customer-list-action-message" class="m-0 min-w-0 wrap-anywhere">{{ message.message }}</p>
      </template>
    </ConfirmDialog>
    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="customer-list-title" tabindex="-1" class="min-w-0">
          <CustomerListToolbar
            ref="toolbar" :search="search" :compact="compact" :applied="applied" :page-sizes="pageSizes" :sort-columns="columns"
            :archived="archived" :disabled="queryLocked"
            @search="updateSearch" @submit-search="submitSearch" @apply="applySettings"
          />
          <p role="status" class="mb-1 mt-1 min-h-5 text-sm text-surface-600 dark:text-surface-300">{{ loading ? t("Loading…") : "" }}</p>
          <div :aria-busy="loading">
            <div v-if="failed" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t('Could not load customers') }}</p>
              <Button :label="t('Retry')" severity="secondary" outlined class="min-h-11" @click="visit(failed)" />
            </div>
            <CustomerListRows
              v-else-if="rows.length" ref="rowList" :rows="rows" :columns="columns" :compact="compact" :order-by="applied.order_by" :direction="applied.order_direction"
              :archived="archived" :busy="loading || mutation.processing"
              @sort="sortBy" @edit="openForm" @archive="confirmCustomerAction($event, false)" @restore="confirmCustomerAction($event, true)"
              @focus-results="results?.focus()"
            />
            <div v-else-if="loading" aria-hidden="true" class="min-h-32 rounded border border-surface-200 bg-surface-50 dark:border-surface-700 dark:bg-surface-800" />
            <div v-else-if="outOfRange" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t('This page is no longer available') }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined class="min-h-11" @click="recoverPage" />
            </div>
            <div v-else class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!unmatched" :class="archived ? 'fa fa-box-archive' : 'fa fa-folder-open'" class="text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(unmatched ? 'No results found' : archived ? 'No archived customers found' : 'No customers found') }}</p>
              <Button v-if="unmatched" :label="t(!archived && applied.status !== 'all' ? 'Clear search and filters' : 'Clear search')" severity="secondary" outlined class="min-h-11" @click="clearQuery" />
              <Button v-else-if="!archived && can('customer.create')" v-can="'customer.create'" :label="t('Add Customer')" icon="fa fa-plus" class="min-h-11" @click="openForm()" />
            </div>

            <nav
              v-if="!failed && rows.length" :aria-label="t('Pagination')"
              class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2" :class="compact ? 'flex-col text-center' : 'justify-between'"
            >
              <div class="flex flex-wrap items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                <span class="tabular-nums">{{ range }}</span>
                <Select
                  v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes"
                  :disabled="loading || queryLocked" class="min-h-11" @update:model-value="changeQuery({ per_page: $event })"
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
