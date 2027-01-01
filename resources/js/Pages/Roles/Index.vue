<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { Button, Card, Column, ConfirmDialog, DataTable, Dialog, IconField, InputIcon, InputText, Paginator, Select, Tag, useConfirm, useToast, type DataTableSortEvent } from "primevue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useAuth } from "@composables/useAuth";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { RoleListSettings, RoleListState, RoleResponse } from "@app-types/role-types";
import ListSettings, { defaultRoleSettings, roleSheetStyle } from "./Components/RoleListSettings.vue";

defineOptions({ layout: AppLayout });
const props = defineProps<{
  roles: { data: RoleResponse[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };
  filters: { filter: string | null; order_by: string; order_direction: string; per_page: number };
  roleStates: Partial<Record<number, RoleListState>>;
}>();
const { t } = useI18n();
const { can } = useAuth();
const { formatDatetime } = useDatetimeFormatter();
const confirm = useConfirm();
const toast = useToast();
const columns = [
  { field: "name", label: "Name" }, { field: "created_at", label: "Created At" }, { field: "updated_at", label: "Updated At" },
] as const;
const meta = computed(() => props.roles.meta);
const applied = computed(() => ({
  filter: props.filters.filter || undefined,
  order_by: columns.some(c => c.field === props.filters.order_by) ? props.filters.order_by : "created_at",
  order_direction: props.filters.order_direction.toLowerCase() === "desc" ? "desc" as const : "asc" as const,
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
type Query = typeof applied.value;
const rows = computed(() => props.roles.data.map(row => ({ ...row, created_at: formatDatetime(row.created_at), updated_at: formatDatetime(row.updated_at) })));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const pageSizes = computed(() => [...new Set([meta.value.per_page, defaultRoleSettings.per_page, 20, 50, 100])].sort((a, b) => a - b));
const range = computed(() => t("Showing {start}–{end} of {total}", { start: first.value + 1, end: first.value + rows.value.length, total: meta.value.total }));

const results = useTemplateRef<HTMLElement>("results");
const width = shallowRef(0);
const compact = computed(() => width.value < 680);
const search = shallowRef(applied.value.filter ?? "");
const loading = shallowRef(false);
const failedQuery = shallowRef<Query>();
const deleteError = shallowRef<string>();
const deleting = shallowRef(false);
let pending: Query | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;
watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { width.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(timer));
watch(() => props.filters, () => {
  if (pending) return;
  clearTimeout(timer);
  search.value = applied.value.filter ?? "";
  failedQuery.value = undefined;
}, { flush: "sync" });

function queryData(query: Query) {
  return { ...query, page: query.page === 1 ? undefined : query.page };
}
function visit(query: Query) {
  pending = query;
  loading.value = true;
  failedQuery.value = deleteError.value = undefined;
  const fail = () => {
    if (pending === query) failedQuery.value = query;
    return false;
  };
  router.visit(route("roles"), {
    data: queryData(query), replace: true, preserveState: true, preserveScroll: true,
    onError: fail, onHttpException: fail, onNetworkError: fail,
    onFinish: () => {
      if (pending !== query) return;
      pending = undefined;
      loading.value = false;
    },
  });
}
function changeQuery(changes: Partial<Query>) {
  visit({ ...(pending ?? applied.value), page: 1, ...changes });
}
function updateSearch(value?: string) {
  search.value = value ?? "";
  clearTimeout(timer);
  timer = setTimeout(() => {
    const filter = search.value || undefined;
    if (failedQuery.value || filter !== (pending ?? applied.value).filter) changeQuery({ filter });
  }, 300);
}
function clearSearch() {
  search.value = "";
  clearTimeout(timer);
  changeQuery({ filter: undefined });
  document.getElementById("roles-search")?.focus();
}
function sortTable(event: DataTableSortEvent) {
  if (typeof event.sortField === "string") changeQuery({ order_by: event.sortField, order_direction: event.sortOrder === -1 ? "desc" : "asc" });
}
function applySettings({ order_by, order_direction, per_page }: RoleListSettings) {
  const current = pending ?? applied.value;
  if (failedQuery.value || order_by !== current.order_by || order_direction !== current.order_direction || per_page !== current.per_page) {
    changeQuery({ order_by, order_direction, per_page });
  }
}
function focusSettings() {
  const target = document.getElementById(compact.value ? "roles-settings-trigger" : "roles-search");
  if (document.activeElement === document.body || document.activeElement === results.value) target?.focus();
}
function recoverPage() {
  visit({ ...applied.value, page: 1 });
  results.value?.focus();
}

const canEdit = computed(() => can("role.edit"));
const canDelete = (row: RoleResponse) => {
  const state = props.roleStates[row.id];
  return can("role.delete") && !!state && !state.protected && !state.occupied;
};
const stateLabel = (row: RoleResponse) => props.roleStates[row.id]?.protected ? t("Protected role") : props.roleStates[row.id]?.occupied ? t("Has members") : undefined;
const actionName = (action: string, row: RoleResponse) => t(action, { name: row.name });
const rowSheet = shallowRef<RoleResponse>();
const sheetOpen = shallowRef(false);
let confirmAfterSheet = false;
function openSheet(row: RoleResponse) {
  rowSheet.value = row;
  sheetOpen.value = true;
}
function chooseDelete() {
  confirmAfterSheet = true;
  sheetOpen.value = false;
}
function rowDeleteTrigger(row: RoleResponse) {
  const more = compact.value && canEdit.value;
  return document.getElementById(`roles-${more ? 'more' : 'delete'}-${row.id}`);
}
function finishSheet() {
  const row = rowSheet.value;
  if (!row) return;
  const proceed = confirmAfterSheet;
  confirmAfterSheet = false;
  rowSheet.value = undefined;
  (rowDeleteTrigger(row) ?? results.value)?.focus();
  if (proceed) confirmDelete(row);
}
watch([compact, () => rowSheet.value && canEdit.value && canDelete(rowSheet.value)], ([narrow, eligible]) => {
  if (!narrow || !eligible) sheetOpen.value = false;
});
function confirmDelete(row: RoleResponse) {
  const eligible = () => !loading.value && !failedQuery.value && rows.value.some(r => r.id === row.id) && canDelete(row);
  if (deleting.value || !eligible()) return;
  confirm.require({
    header: t("Delete"), message: t('Delete role "{name}"? This cannot be undone.', { name: row.name }),
    rejectLabel: t("Cancel"), rejectProps: { severity: "secondary", outlined: true },
    acceptLabel: t("Delete"), acceptProps: { severity: "danger" }, defaultFocus: "reject",
    onHide: () => { void nextTick(() => (rowDeleteTrigger(row) ?? results.value)?.focus()); },
    accept: () => {
      if (deleting.value || !eligible()) return;
      deleting.value = true;
      deleteError.value = undefined;
      const fail = () => { deleteError.value = t("Could not delete the role. Refresh the list and try again."); return false; };
      router.delete(route("roles.destroy", row.id), {
        preserveScroll: true,
        onSuccess: () => { toast.add({ severity: "success", summary: t("Role deleted successfully"), life: 3000 }); },
        onError: errors => { deleteError.value = errors.role ? t(errors.role) : undefined; if (!deleteError.value) fail(); },
        onHttpException: fail, onNetworkError: fail,
        onFinish: () => { deleting.value = false; if (document.activeElement === document.body) results.value?.focus(); },
      });
    },
  });
}
</script>

<template>
  <main class="min-w-0">
    <AdminPageHeader :title="t('Roles')" class="mb-3">
      <template #actions>
        <Button v-can="'role.create'" :label="t('Add')" :aria-label="t('Add role')" icon="fa fa-plus" class="min-h-11" @click="router.visit(route('roles.create'))" />
      </template>
    </AdminPageHeader>
    <ConfirmDialog :pt="{ message: { class: 'min-w-0 wrap-anywhere' } }" />
    <Card class="border border-surface-200 !shadow-none dark:border-surface-700">
      <template #content>
        <section ref="results" :aria-label="t('Role results')" tabindex="-1" class="min-w-0">
          <div class="mb-3 flex min-w-0 items-center gap-2">
            <IconField class="min-w-0 flex-1 sm:max-w-72">
              <InputIcon class="fa fa-search" aria-hidden="true" />
              <InputText id="roles-search" type="search" :model-value="search" :aria-label="t('Search')" :placeholder="t('Search')" fluid class="min-h-11" @update:model-value="updateSearch" />
            </IconField>
            <ListSettings :compact="compact" :applied="applied" :columns="columns" :page-sizes="pageSizes" @apply="applySettings" @closed="focusSettings" />
          </div>
          <p v-if="deleteError" role="alert" class="my-3 wrap-anywhere text-red-700 dark:text-red-300">{{ deleteError }}</p>
          <p v-if="loading" role="status" class="my-2 text-sm text-surface-600 dark:text-surface-300">{{ t('Updating roles…') }}</p>
          <div :aria-busy="loading">
            <div v-if="failedQuery" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert" class="m-0">{{ t('Could not load roles') }}</p>
              <Button :label="t('Retry')" severity="secondary" outlined @click="visit(failedQuery)" />
            </div>
            <div v-else-if="stalePage && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <p class="m-0">{{ t('This page is no longer available') }}</p>
              <a :href="route('roles', queryData({ ...applied, page: 1 }))" class="rounded p-2 underline" @click.left.exact.prevent="recoverPage">{{ t('Back to first page') }}</a>
            </div>
            <div v-else-if="!rows.length && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!applied.filter" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p class="m-0">{{ t(applied.filter ? 'No roles match your search' : 'No roles found') }}</p>
              <Button v-if="applied.filter" :label="t('Clear search')" severity="secondary" outlined @click="clearSearch" />
              <Button v-else v-can="'role.create'" :label="t('Add role')" icon="fa fa-plus" @click="router.visit(route('roles.create'))" />
            </div>
            <DataTable
              v-else-if="!compact && rows.length" :value="rows" data-key="id" lazy resizable-columns
              :sort-field="applied.order_by" :sort-order="applied.order_direction === 'desc' ? -1 : 1"
              :pt="{ table: { class: 'w-full table-fixed' } }" class="border border-surface-300 dark:border-surface-700" @sort="sortTable">
              <Column field="name" :header="t('Name')" sortable>
                <template #body="{ data }">
                  <span class="block wrap-anywhere font-medium">{{ data.name }}</span>
                  <Tag v-if="stateLabel(data)" :value="stateLabel(data)" severity="secondary" class="mt-1" />
                </template>
              </Column>
              <Column v-for="column in columns.slice(1)" :key="column.field" :field="column.field" :header="t(column.label)" sortable class="wrap-anywhere" />
              <Column :header="t('Actions')" class="w-28">
                <template #body="{ data }">
                  <div class="flex gap-1">
                    <Button
                      v-if="canEdit" v-tooltip.top="t('Edit')" :aria-label="actionName('Edit: {name}', data)" icon="fa fa-edit"
                      :disabled="loading || deleting" text rounded severity="secondary" class="!size-11" @click="router.visit(route('roles.edit', data.id))" />
                    <Button
                      v-if="canDelete(data)" :id="`roles-delete-${data.id}`" v-tooltip.top="t('Delete')" :aria-label="actionName('Delete: {name}', data)" icon="fa fa-trash"
                      :disabled="loading || deleting" text rounded severity="danger" class="role-delete !size-11" @click="confirmDelete(data)" />
                  </div>
                </template>
              </Column>
            </DataTable>
            <ul v-else-if="rows.length" role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="row in rows" :key="row.id" class="grid gap-2 py-3">
                <div class="flex min-w-0 items-center justify-between gap-2">
                  <h2 class="m-0 min-w-0 wrap-anywhere text-base font-semibold">{{ row.name }}</h2>
                  <div class="flex shrink-0 gap-1">
                    <Button
                      v-if="canEdit" v-tooltip.top="t('Edit')" :aria-label="actionName('Edit: {name}', row)" icon="fa fa-edit"
                      :disabled="loading || deleting" text rounded severity="secondary" class="!size-11" @click="router.visit(route('roles.edit', row.id))" />
                    <Button
                      v-if="canDelete(row) && canEdit" :id="`roles-more-${row.id}`" v-tooltip.top="t('More actions: {name}', { name: row.name })"
                      :aria-label="actionName('More actions: {name}', row)" aria-haspopup="dialog" :aria-expanded="sheetOpen && rowSheet?.id === row.id"
                      :aria-controls="sheetOpen && rowSheet?.id === row.id ? 'roles-row-actions' : undefined" icon="fa fa-ellipsis"
                      :disabled="loading || deleting" text rounded severity="secondary" class="!size-11" @click="openSheet(row)" />
                    <Button
                      v-else-if="canDelete(row)" :id="`roles-delete-${row.id}`" v-tooltip.top="t('Delete')" :aria-label="actionName('Delete: {name}', row)" icon="fa fa-trash"
                      :disabled="loading || deleting" text rounded severity="danger" class="role-delete !size-11" @click="confirmDelete(row)" />
                  </div>
                </div>
                <Tag v-if="stateLabel(row)" :value="stateLabel(row)" severity="secondary" class="justify-self-start" />
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-2 gap-y-1 wrap-anywhere text-sm text-surface-600 dark:text-surface-300 [&>dd]:text-right">
                  <template v-for="column in columns.slice(1)" :key="column.field">
                    <dt>{{ t(column.label) }}</dt><dd>{{ row[column.field] }}</dd>
                  </template>
                </dl>
              </li>
            </ul>
            <nav v-if="!stalePage && !failedQuery && rows.length" :aria-label="t('Pagination')" class="mt-4 flex flex-wrap items-center gap-2" :class="compact ? 'flex-col text-center' : 'justify-between'">
              <div class="flex flex-wrap items-center gap-2 text-sm">
                <span>{{ range }}</span>
                <Select v-if="!compact" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes" :disabled="loading || deleting" @update:model-value="changeQuery({ per_page: $event })" />
              </div>
              <fieldset :disabled="loading || deleting" class="m-0 min-w-0 border-0 p-0">
                <Paginator
                  :first="first" :rows="meta.per_page" :total-records="meta.total" :page-link-size="width >= 360 ? 3 : 1"
                  template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                  :pt="{ root: { class: '!p-0 !gap-0' } }" @page="changeQuery({ page: $event.page + 1 })" />
              </fieldset>
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <Dialog
      id="roles-row-actions" v-model:visible="sheetOpen" :header="rowSheet?.name" :style="roleSheetStyle" position="bottom" modal :draggable="false"
      :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }" :close-button-props="{ severity: 'secondary', text: true, rounded: true, 'aria-label': t('Close'), class: '!size-11' }" @after-hide="finishSheet">
      <div v-if="rowSheet && canEdit && canDelete(rowSheet)" class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
        <Button :label="t('Delete')" icon="fa fa-trash" severity="danger" outlined class="min-h-12 w-full" @click="chooseDelete" />
      </div>
    </Dialog>
  </main>
</template>

<style scoped>
.role-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
