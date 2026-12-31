<script setup lang="ts">
import {
  Button, Card, Column, ConfirmDialog, DataTable, Dialog, Paginator, Select, Skeleton, Tag, useConfirm, useToast,
  type DataTableSortEvent, type PageState,
} from "primevue";
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import type { StoreResponse } from "@/Types/store-types";
import StoreListControls from "./List/StoreListControls.vue";
import { defaults, useStoreListQuery, type StoreListFilters, type StoreListMeta } from "./List/useStoreListQuery";

defineOptions({ layout: AppLayout });
const props = defineProps<{
  stores: { data: StoreResponse[]; meta: StoreListMeta };
  filters: StoreListFilters;
}>();

const { t } = useI18n();
const { can } = useAuth();
const toast = useToast();
const confirm = useConfirm();
const meta = computed(() => props.stores.meta);
const rows = computed(() => props.stores.data);
const { applied, search, loading, failed, change, updateSearch, clearFilters, retry, restoreContext } = useStoreListQuery(() => props.filters, () => meta.value);
const results = useTemplateRef<HTMLElement>("results");
const width = shallowRef(0);
const compact = computed(() => width.value < 820);
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1,
  end: first.value + rows.value.length,
  total: meta.value.total,
}));
const pageSizes = computed(() => [...new Set([meta.value.per_page, 10, 20, 50, 100])].sort((a, b) => a - b));
const hasQuery = computed(() => !!applied.value.filter || applied.value.status !== defaults.status);
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const tableRevision = shallowRef(0);

watch(results, (element, _, cleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { width.value = entry.contentRect.width; });
  observer.observe(element);
  cleanup(() => observer.disconnect());
});

watch(failed, (query) => {
  if (!query || (query.order_by === applied.value.order_by && query.order_direction === applied.value.order_direction)) return;
  // PrimeVue optimistically mutates its header sort state before the Inertia request succeeds.
  const focused = document.activeElement?.closest<HTMLTableCellElement>("th");
  const index = focused && results.value?.contains(focused) ? focused.cellIndex : undefined;
  tableRevision.value++;
  if (index !== undefined) void nextTick(() => results.value?.querySelectorAll<HTMLElement>("thead th")[index]?.focus());
});

function sort(event: DataTableSortEvent) {
  if (event.sortField === "name" || event.sortField === "status") {
    change({ order_by: event.sortField, order_direction: event.sortOrder === -1 ? "desc" : "asc" });
  }
}

function pageChanged(event: PageState) {
  change({ page: event.page + 1, per_page: event.rows });
}

function resetQuery() {
  clearFilters();
  results.value?.querySelector<HTMLInputElement>("#store-search")?.focus();
}

function openCreate() {
  router.visit(route("stores.create"));
}

const actions = {
  edit: { label: "Edit", icon: "fa fa-edit", permission: "store.edit" },
  archive: { label: "Archive", icon: "fa fa-trash", permission: "store.delete" },
  restore: { label: "Restore", icon: "fa fa-trash-arrow-up", permission: "store.restore" },
} as const;
type Action = keyof typeof actions;
const mutating = shallowRef(false);
const actionFailure = shallowRef<string>();
const sheet = shallowRef<{ store: StoreResponse; opener: HTMLElement }>();

function available(store: StoreResponse, action: Action) {
  return can(actions[action].permission) && (action === "restore" ? !!store.deleted_at : !store.deleted_at);
}

function primary(store: StoreResponse): "restore" | "edit" {
  return store.deleted_at ? "restore" : "edit";
}

function actionLabel(action: Action, store: StoreResponse) {
  return `${t(actions[action].label)}: ${store.name}`;
}

function statusLabel(store: StoreResponse) {
  return t(store.deleted_at ? "Archived" : store.status === "active" ? "Active" : "Inactive");
}

function statusTone(store: StoreResponse) {
  return store.deleted_at ? "secondary" : store.status === "active" ? "success" : "warn";
}

let lastOpener: HTMLElement | undefined;
function openActions(store: StoreResponse, event: MouseEvent) {
  if (!available(store, "archive")) return;
  sheet.value = { store, opener: event.currentTarget as HTMLElement };
}

function closeActions(restoreFocus = true) {
  lastOpener = restoreFocus ? sheet.value?.opener : undefined;
  sheet.value = undefined;
}

function focusAfterSheet() {
  const opener = lastOpener;
  lastOpener = undefined;
  if (!opener) return;
  void nextTick(() => (opener.isConnected ? opener : results.value)?.focus());
}

watch(compact, (value) => { if (!value && sheet.value) closeActions(); });

function runAction(action: Action, store: StoreResponse) {
  if (!available(store, action) || mutating.value) return;
  if (action === "edit") {
    router.visit(route("stores.edit", store.id));
    return;
  }
  const restore = action === "restore";
  const context = applied.value;
  confirm.require({
    message: restore ? t("Are you sure you want to restore this store?") : t("Archive this store? Its history is kept and it can be restored."),
    header: actionLabel(action, store),
    icon: restore ? "fa fa-trash-arrow-up" : "fa fa-triangle-exclamation",
    rejectProps: { label: t("Cancel"), severity: "contrast", outlined: true },
    acceptProps: { label: t(actions[action].label), severity: restore ? "primary" : "danger" },
    accept: () => {
      if (mutating.value || !available(store, action)) return;
      mutating.value = true;
      actionFailure.value = undefined;
      const form = useForm({});
      const showError = (detail?: string) => {
        const message = detail || (restore ? "Could not restore store" : "Could not archive store");
        actionFailure.value = `${store.name}: ${t(message)}`;
      };
      const options: Parameters<typeof form.delete>[1] = {
        preserveScroll: true,
        onSuccess: () => {
          toast.add({ severity: "success", summary: t("Success"), detail: t(restore ? "Store restored successfully" : "Store archived successfully"), life: 3000 });
          void nextTick(() => restoreContext(context));
        },
        onError: (errors) => { showError(errors.store); },
        onHttpException: () => { showError(); return false; },
        onNetworkError: () => { showError(); return false; },
        onFinish: () => { mutating.value = false; },
      };
      if (restore) form.put(route("stores.restore", store.id), options);
      else form.delete(route("stores.destroy", store.id), options);
    },
    onHide: () => { if (document.activeElement === document.body) results.value?.focus(); },
  });
}

function archiveFromSheet() {
  const store = sheet.value?.store;
  if (!store) return;
  closeActions(false);
  runAction("archive", store);
}
</script>

<template>
  <main class="min-w-0">
    <AdminPageHeader :title="t('Stores')" title-id="stores-title" class="mb-3">
      <template #actions>
        <Button v-can="'store.create'" :label="t('Add')" :aria-label="t('Add Store')" icon="fa fa-plus" @click="openCreate" />
      </template>
    </AdminPageHeader>
    <ConfirmDialog :draggable="false" :style="{ width: 'min(30rem, calc(100% - 2rem))' }" />
    <Card class="min-w-0 border border-surface-200 !shadow-none dark:border-surface-700">
      <template #content>
        <section ref="results" aria-labelledby="stores-title" tabindex="-1" class="min-w-0">
          <StoreListControls :applied="applied" :search="search" :compact="compact" :page-sizes="pageSizes" @search="updateSearch" @apply="change" />
          <p role="status" class="sr-only">{{ loading ? t('Loading…') : '' }}</p>
          <div v-if="failed" role="alert" class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-surface-200 p-3 dark:border-surface-700">
            <p class="m-0">{{ t('Could not load stores') }}</p>
            <Button :label="t('Retry')" outlined @click="retry" />
          </div>
          <div v-if="actionFailure" class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-surface-200 p-3 dark:border-surface-700">
            <p role="alert" class="m-0 wrap-anywhere">{{ actionFailure }}</p>
            <Button :label="t('Close')" severity="secondary" text @click="actionFailure = undefined; results?.focus()" />
          </div>
          <div :aria-busy="loading">
            <div v-if="loading && !rows.length" class="grid gap-3" aria-hidden="true">
              <Skeleton v-for="row in 3" :key="row" height="3rem" />
            </div>
            <div v-else-if="stalePage && !failed" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t('This page is no longer available') }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="change({ page: 1 })" />
            </div>
            <div v-else-if="!rows.length && !failed" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!hasQuery" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(hasQuery ? 'No results found' : 'No stores found') }}</p>
              <Button v-if="hasQuery" :label="t('Clear search and filters')" severity="secondary" outlined @click="resetQuery" />
              <Button v-else v-can="'store.create'" :label="t('Add Store')" icon="fa fa-plus" @click="openCreate" />
            </div>
            <ul v-else-if="compact && rows.length" role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="store in rows" :key="store.id" class="grid min-w-0 gap-3 py-4">
                <div class="flex min-h-11 min-w-0 items-center justify-between gap-2">
                  <div class="min-w-0 flex-1 wrap-anywhere">
                    <h2 class="m-0 text-base font-semibold">{{ store.name }}</h2>
                    <p class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ store.code }}</p>
                  </div>
                  <div class="flex shrink-0 items-center gap-1">
                    <Button
                      v-if="available(store, primary(store))" v-can="actions[primary(store)].permission" :icon="actions[primary(store)].icon"
                      :aria-label="actionLabel(primary(store), store)" :disabled="mutating" severity="secondary" class="!size-11 !p-0" text rounded
                      @click="runAction(primary(store), store)"
                    />
                    <Button
                      v-if="available(store, 'archive')" v-can="actions.archive.permission" :aria-label="`${t('More actions')}: ${store.name}`"
                      :disabled="mutating" icon="fa fa-ellipsis" aria-haspopup="dialog" severity="secondary" class="!size-11 !p-0" text rounded
                      @click="openActions(store, $event)"
                    />
                  </div>
                </div>
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-2 gap-y-1 wrap-anywhere [&>dd]:m-0 [&>dd]:text-right [&>dt]:text-surface-600 dark:[&>dt]:text-surface-300">
                  <dt>{{ t('Address') }}</dt><dd>{{ store.address ?? '—' }}</dd>
                  <dt>{{ t('Status') }}</dt><dd><Tag :value="statusLabel(store)" :severity="statusTone(store)" /></dd>
                  <dt>{{ t('Phone') }}</dt><dd>{{ store.phone ?? '—' }}</dd>
                  <dt>{{ t('Users') }}</dt><dd class="tabular-nums">{{ store.users_count ?? 0 }}</dd>
                </dl>
              </li>
            </ul>
            <DataTable
              v-else-if="rows.length" :key="tableRevision" :value="rows" data-key="id" lazy resizable-columns
              :sort-field="applied.order_by" :sort-order="applied.order_direction === 'desc' ? -1 : 1"
              :pt="{ table: { class: 'w-full table-fixed' } }" @sort="sort"
            >
              <Column field="name" :header="t('Name')" class="wrap-anywhere" sortable>
                <template #body="{ data }">
                  <span class="block font-semibold">{{ data.name }}</span>
                  <span class="block text-sm text-surface-600 dark:text-surface-300">{{ data.code }}</span>
                </template>
              </Column>
              <Column field="address" :header="t('Address')" class="wrap-anywhere">
                <template #body="{ data }">{{ data.address ?? '—' }}</template>
              </Column>
              <Column field="phone" :header="t('Phone')" class="w-32 wrap-anywhere">
                <template #body="{ data }">{{ data.phone ?? '—' }}</template>
              </Column>
              <Column field="status" :header="t('Status')" class="w-28" sortable>
                <template #body="{ data }"><Tag :value="statusLabel(data)" :severity="statusTone(data)" /></template>
              </Column>
              <Column field="users_count" :header="t('Users')" class="w-24 text-right tabular-nums" :pt="{ columnHeaderContent: 'justify-end' }">
                <template #body="{ data }">{{ data.users_count ?? 0 }}</template>
              </Column>
              <Column :header="t('Actions')" class="w-32" :pt="{ columnHeaderContent: 'justify-end' }">
                <template #body="{ data }">
                  <div class="flex justify-end gap-1">
                    <Button
                      v-if="available(data, primary(data))" v-can="actions[primary(data)].permission" :icon="actions[primary(data)].icon"
                      :aria-label="actionLabel(primary(data), data)" v-tooltip.top="t(actions[primary(data)].label)"
                      :disabled="mutating" severity="secondary" class="!min-h-11 !min-w-11" text rounded @click="runAction(primary(data), data)"
                    />
                    <Button
                      v-if="available(data, 'archive')" v-can="actions.archive.permission" :icon="actions.archive.icon"
                      :aria-label="actionLabel('archive', data)" v-tooltip.top="t('Archive')" severity="danger"
                      :disabled="mutating" class="desktop-archive !min-h-11 !min-w-11" text rounded @click="runAction('archive', data)"
                    />
                  </div>
                </template>
              </Column>
            </DataTable>
            <nav
              v-if="rows.length" :aria-label="t('Pagination')" class="gap-3"
              :class="compact ? 'flex flex-col pt-4' : 'grid grid-cols-[1fr_auto_1fr] items-center border-b border-surface-200 px-4 py-2 dark:border-surface-700'"
            >
              <p class="m-0 text-sm" :class="{ 'text-center': compact }">{{ range }}</p>
              <Paginator
                :first="first" :rows="meta.per_page" :total-records="meta.total"
                :page-link-size="compact && width < 308 ? 1 : 3" :disabled="loading"
                template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                class="!flex-nowrap !gap-0 !p-0" @page="pageChanged"
              />
              <Select
                v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes"
                :disabled="loading" class="justify-self-end" @update:model-value="change({ per_page: $event })"
              />
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <Dialog
      :visible="!!sheet" :header="sheet?.store.name" position="bottom" modal :draggable="false"
      :style="{ width: '100%', margin: '0', borderBottomLeftRadius: '0', borderBottomRightRadius: '0' }"
      @update:visible="!$event && closeActions()" @after-hide="focusAfterSheet"
    >
      <Button
        v-if="sheet && available(sheet.store, 'archive')" v-can="actions.archive.permission" :label="t('Archive')"
        icon="fa fa-trash" severity="danger" outlined class="min-h-11 w-full" @click="archiveFromSheet"
      />
    </Dialog>
  </main>
</template>

<style scoped>
.desktop-archive:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
