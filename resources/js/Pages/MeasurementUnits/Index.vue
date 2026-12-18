<script setup lang="ts">
import {
  Badge, Button, Card, Column, ConfirmDialog, DataTable, IconField, InputIcon, InputText, Dialog, Paginator, Popover, Select, Tag,
  useConfirm, useToast, type DataTableSortEvent, type PageState,
} from "primevue";
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useTemplateRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import ItemEditor from "@pages/MeasurementUnits/List/ItemEditor.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import { useAuth } from "@composables/useAuth";
import type { MeasurementUnitResponse } from "@/Types/measurement-unit-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  measurementUnits: {
    data: MeasurementUnitResponse[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
  };
  filters: {
    filter?: string | null;
    status?: string;
    order_by?: string;
    order_direction?: string;
    per_page?: number;
  };
}>();

const toast = useToast();
const confirm = useConfirm();
const { t } = useI18n();
const { formatDatetime } = useDatetimeFormatter();
const { can } = useAuth();

const meta = computed(() => props.measurementUnits.meta);
const applied = computed(() => ({
  filter: props.filters.filter || undefined,
  status: !props.filters.status || props.filters.status === "all" ? undefined : props.filters.status,
  order_by: props.filters.order_by ?? "name",
  order_direction: props.filters.order_direction === "desc" ? "desc" : "asc",
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
type Query = typeof applied.value;

const search = shallowRef(applied.value.filter ?? "");
const defaultSettings = { status: "all", order_by: "name", order_direction: "asc", per_page: 20 };
const draftSettings = ref({ ...defaultSettings });
const filterOverlay = useTemplateRef<InstanceType<typeof Popover> | InstanceType<typeof Dialog>>("filterOverlay");
const filtersOpen = shallowRef(false);
const results = useTemplateRef<HTMLElement>("results");
const resultsWidth = shallowRef(0);
const compact = computed(() => resultsWidth.value < 800);
const loading = shallowRef(false);
const failedQuery = shallowRef<Query>();
let pendingQuery: Query | undefined;
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(searchTimer));

watch(() => props.filters, () => {
  if (pendingQuery) return;
  clearTimeout(searchTimer);
  search.value = applied.value.filter ?? "";
  failedQuery.value = undefined;
});

function visit(query: Query) {
  if (pendingQuery && Object.keys(query).every(key => query[key as keyof Query] === pendingQuery?.[key as keyof Query])) return;
  pendingQuery = query;
  loading.value = true;
  failedQuery.value = undefined;
  const fail = () => {
    if (pendingQuery === query) failedQuery.value = query;
    return false;
  };
  router.visit(route("measurement-units"), {
    data: { ...query, page: query.page === 1 ? undefined : query.page },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => {
      if (pendingQuery !== query) return;
      pendingQuery = undefined;
      loading.value = false;
    },
  });
}

function changeQuery(changes: Partial<Query>) {
  visit({ ...(pendingQuery ?? failedQuery.value ?? applied.value), page: 1, ...changes });
}

function updateSearch(value: string | undefined) {
  search.value = value ?? "";
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    const filter = search.value || undefined;
    if (filter !== (pendingQuery ?? applied.value).filter || failedQuery.value) changeQuery({ filter });
  }, 300);
}

function clearQuery() {
  clearTimeout(searchTimer);
  search.value = "";
  draftSettings.value.status = "all";
  changeQuery({ filter: undefined, status: undefined });
  results.value?.querySelector<HTMLInputElement>("#measurement-unit-search")?.focus();
}

const sheetStyle = {
  width: "100%",
  maxHeight: "calc(100dvh - 1rem)",
  margin: "0",
  borderBottomLeftRadius: "0",
  borderBottomRightRadius: "0",
};
const filterOverlayProps = computed(() => compact.value ? {
  visible: filtersOpen.value,
  header: t("Filter and sort"),
  position: "bottom",
  modal: true,
  draggable: false,
  style: sheetStyle,
} : {
  "aria-label": t("Filters"),
  style: { width: "min(19rem, calc(100vw - 2rem))" },
});

function toggleFilters(event: Event) {
  const { status, order_by, order_direction, per_page } = applied.value;
  draftSettings.value = { status: status ?? "all", order_by, order_direction, per_page };
  if (compact.value) filtersOpen.value = true;
  else (filterOverlay.value as InstanceType<typeof Popover> | null)?.toggle(event);
}

function focusFilters() {
  results.value?.querySelector<HTMLButtonElement>("#measurement-unit-filters-button")?.focus();
}

function onFiltersHide() {
  filtersOpen.value = false;
  const overlay = document.getElementById("measurement-unit-filters");
  nextTick(() => {
    if (document.activeElement === document.body || overlay?.contains(document.activeElement)) focusFilters();
  });
}

function dismissFiltersOnEscape(event: KeyboardEvent) {
  const content = event.currentTarget as HTMLElement;
  if (content.querySelector('[role="combobox"][aria-expanded="true"]')) return;
  event.preventDefault();
  event.stopPropagation();
  if (compact.value) filtersOpen.value = false;
  else (filterOverlay.value as InstanceType<typeof Popover> | null)?.hide();
}

function applySettings() {
  const current = pendingQuery ?? applied.value;
  const { status: draftStatus, order_by, order_direction, per_page } = draftSettings.value;
  const status = draftStatus === "all" ? undefined : draftStatus;
  if (!compact.value) {
    if (status !== current.status || failedQuery.value) changeQuery({ status });
    return;
  }

  filtersOpen.value = false;
  clearTimeout(searchTimer);
  const filter = search.value || undefined;
  if (failedQuery.value || filter !== current.filter || status !== current.status || order_by !== current.order_by
    || order_direction !== current.order_direction || per_page !== current.per_page) {
    changeQuery({ filter, status, order_by, order_direction, per_page });
  }
}

const statusOptions = computed(() => [
  { label: t("All"), value: "all" },
  { label: t("Active"), value: "active" },
  { label: t("Archived"), value: "archived" },
]);
const columns = [
  { field: "name", label: "Name" },
  { field: "abbreviation", label: "Abbreviation" },
  { field: "created_at", label: "Created At" },
  { field: "updated_at", label: "Updated At" },
] as const;
const sortOptions = computed(() => columns.map(({ field, label }) => ({ label: t(label), value: field })));
const directions = computed(() => [
  { label: t("Ascending"), value: "asc" },
  { label: t("Descending"), value: "desc" },
]);
function sortBy(field: string, descending: boolean) {
  if (columns.some(column => column.field === field)) changeQuery({ order_by: field, order_direction: descending ? "desc" : "asc" });
}
function sortTable(event: DataTableSortEvent) {
  if (typeof event.sortField === "string") sortBy(event.sortField, event.sortOrder === -1);
}
const rows = computed(() => props.measurementUnits.data.map(unit => ({
  ...unit,
  created_at: formatDatetime(unit.created_at),
  updated_at: formatDatetime(unit.updated_at),
})));
const pageSizes = computed(() => [...new Set([meta.value.per_page, 10, 20, 50, 100])].sort((a, b) => a - b));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: rows.value.length ? first.value + 1 : 0,
  end: rows.value.length ? first.value + rows.value.length : 0,
  total: meta.value.total,
}));
const hasQuery = computed(() => Boolean(applied.value.filter || applied.value.status));
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);

function recoverPage() {
  changeQuery({});
  results.value?.focus();
}
const showEditor = shallowRef(false);
const selected = shallowRef<MeasurementUnitResponse | null>(null);
const confirmationUnit = shallowRef<MeasurementUnitResponse>();
const mutating = shallowRef(false);

function openEditor(unit: MeasurementUnitResponse | null) {
  selected.value = unit;
  showEditor.value = true;
}

const editAction = { label: "Edit", icon: "fa fa-edit", permission: "measurement_unit.edit" };
const restoreAction = { label: "Restore", icon: "fa fa-trash-arrow-up", permission: "measurement_unit.restore" };
const deleteAction = { label: "Delete", icon: "fa fa-trash", permission: "measurement_unit.delete" };
const primaryAction = (unit: MeasurementUnitResponse) => unit.deleted_at ? restoreAction : editAction;
const canDelete = (unit: MeasurementUnitResponse) => !unit.deleted_at && can(deleteAction.permission);

const rowActions = shallowRef<{ unit: MeasurementUnitResponse; opener: HTMLElement }>();
const rowSheetOpen = shallowRef(false);
let deleteChosen = false;
const isDisplayedUnit = (unit: MeasurementUnitResponse) => rows.value.some(row => row === unit);
const canStillDelete = (unit: MeasurementUnitResponse) => isDisplayedUnit(unit) && canDelete(unit);

function openRowActions(unit: MeasurementUnitResponse, event: Event) {
  if (rowActions.value || !canStillDelete(unit)) return;
  rowActions.value = { unit, opener: event.currentTarget as HTMLElement };
  rowSheetOpen.value = true;
}

function chooseDelete() {
  if (!rowActions.value || !canStillDelete(rowActions.value.unit)) return;
  deleteChosen = true;
  rowSheetOpen.value = false;
}

function finishRowActions() {
  const target = rowActions.value;
  if (!target) return;
  const confirmDelete = deleteChosen;
  deleteChosen = false;
  rowActions.value = undefined;
  rowSheetOpen.value = false;
  nextTick(() => {
    const opener = target.opener.isConnected ? target.opener
      : results.value?.querySelector<HTMLButtonElement>(`#measurement-unit-${compact.value ? 'more' : 'delete'}-${target.unit.id}`);
    if (confirmDelete || document.activeElement === document.body) (opener ?? results.value)?.focus();
    if (confirmDelete && canStillDelete(target.unit)) confirmStateChange(target.unit, true, opener);
  });
}

watch(() => rowActions.value && canStillDelete(rowActions.value.unit), eligible => {
  if (eligible !== false) return;
  deleteChosen = false;
  rowSheetOpen.value = false;
});

watch(rows, () => {
  if (confirmationUnit.value && !isDisplayedUnit(confirmationUnit.value)) {
    confirmationUnit.value = undefined;
    confirm.close();
    focusResultsIfUnfocused();
  }
});

watch(compact, () => {
  if (filtersOpen.value) onFiltersHide();
  if (rowActions.value) finishRowActions();
});

function runPrimaryAction(unit: MeasurementUnitResponse, event: Event) {
  if (!can(primaryAction(unit).permission)) return;
  if (unit.deleted_at) confirmStateChange(unit, false, event.currentTarget as HTMLElement);
  else openEditor(unit);
}

function confirmStateChange(unit: MeasurementUnitResponse, deleting: boolean, opener: HTMLElement | null | undefined) {
  if (deleting && !canStillDelete(unit)) return;
  confirmationUnit.value = unit;
  const label = t(deleting ? deleteAction.label : restoreAction.label);
  confirm.require({
    header: label,
    message: [
      t(deleting ? "Are you sure you want to delete this measurement unit?" : "Are you sure you want to restore this measurement unit?"),
      t(deleting ? "The unit will move to the archived list." : "The unit will return to the active list."),
    ].join("\n"),
    position: "center",
    defaultFocus: "reject",
    rejectLabel: t("Cancel"),
    rejectProps: { severity: "secondary", outlined: true },
    acceptLabel: label,
    acceptProps: { severity: deleting ? "danger" : "primary" },
    reject: () => { confirmationUnit.value = undefined; },
    onHide: () => { confirmationUnit.value = undefined; },
    accept: () => {
      confirmationUnit.value = undefined;
      if (deleting && !canStillDelete(unit)) return;
      mutating.value = true;
      const failure = (detail = t(deleting ? "Could not delete measurement unit" : "Could not restore measurement unit")) => {
        toast.add({ severity: "error", summary: t("Error"), detail, life: 3000 });
        return false;
      };
      router.visit(route(deleting ? "measurement-units.destroy" : "measurement-units.restore", unit.id), {
        method: deleting ? "delete" : "put",
        preserveState: true,
        onSuccess: page => {
          const error = page.flash.error;
          if (typeof error === "string" && error) return void failure(error);
          const returned = props.measurementUnits.data.find(row => row.id === unit.id);
          if (returned && Boolean(returned.deleted_at) !== deleting) return void failure();
          // A rejected delete can redirect back with an unshared Laravel session error.
          // If the row isn't on the returned page, don't infer a successful delete from the redirect alone.
          if (!deleting || returned) {
            toast.add({ severity: "success", summary: t("Success"), detail: t(deleting ? "Measurement Unit deleted successfully" : "Measurement Unit restored successfully"), life: 3000 });
          }
          if (!opener?.isConnected && document.activeElement === document.body) results.value?.focus();
        },
        onError: () => { failure(); },
        onHttpException: () => failure(),
        onNetworkError: () => failure(),
        onFinish: () => { mutating.value = false; },
      });
    },
  });
}

function pageChanged({ page, rows }: PageState) {
  changeQuery({ page: page + 1, per_page: rows });
}

function focusResultsIfUnfocused() {
  nextTick(() => {
    if (document.activeElement === document.body) results.value?.focus();
  });
}
</script>

<template>
  <main class="min-w-0">
    <AdminPageHeader :title="t('Measurement Units')" title-id="measurement-units-title" class="mb-4">
      <template #actions>
        <Button v-can="'measurement_unit.create'" :label="t('Add')" :aria-label="t('Add Measurement Unit')" icon="fa fa-plus" @click="openEditor(null)" />
      </template>
    </AdminPageHeader>
    <ConfirmDialog
      :draggable="false"
      :pt="{ root: { style: { width: 'min(30rem, calc(100% - 2rem))' }, 'aria-describedby': 'measurement-units-confirm-message' } }"
    >
      <template #message="{ message }">
        <div id="measurement-units-confirm-message" class="min-w-0 space-y-2 wrap-anywhere">
          <p v-for="paragraph in message.message?.split('\n')" :key="paragraph">{{ paragraph }}</p>
          <p v-if="confirmationUnit">
            <strong class="block">{{ confirmationUnit.name }}</strong>
            <span class="block">{{ t("Abbreviation") }}: {{ confirmationUnit.abbreviation }}</span>
          </p>
        </div>
      </template>
    </ConfirmDialog>
    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="measurement-units-title" tabindex="-1" class="min-w-0">
          <div class="flex items-center justify-between gap-2">
            <IconField :class="compact ? 'min-w-0 flex-1' : 'w-72'">
              <InputIcon class="fa fa-search" aria-hidden="true" />
              <InputText id="measurement-unit-search" :model-value="search" :placeholder="t('Search')" :aria-label="t('Search')" type="search" class="w-full" @update:model-value="updateSearch" />
            </IconField>
            <div class="flex shrink-0 items-center gap-2">
              <Button
                id="measurement-unit-filters-button"
                :label="compact ? undefined : t('Filters')"
                :aria-label="compact ? t('Filter and sort') : t('Filters')"
                :icon="compact ? 'fa fa-sliders' : 'fa fa-filter'"
                :severity="applied.status ? 'primary' : 'secondary'"
                aria-haspopup="dialog"
                :aria-expanded="filtersOpen"
                :aria-controls="filtersOpen ? 'measurement-unit-filters' : undefined"
                class="min-h-11 min-w-11 shrink-0"
                outlined
                @click="toggleFilters"
              />
              <Badge v-if="applied.status" value="1" severity="primary" />
            </div>
          </div>
          <component
            :is="compact ? Dialog : Popover"
            id="measurement-unit-filters"
            ref="filterOverlay"
            v-bind="filterOverlayProps"
            @update:visible="filtersOpen = $event"
            @show="filtersOpen = true"
            @hide="onFiltersHide"
          >
            <div class="flex flex-col gap-3" @keydown.escape.capture="dismissFiltersOnEscape">
              <div>
                <label id="measurement-unit-status-label" for="measurement-unit-status" class="mb-1 block text-sm font-medium">{{ t("Status") }}</label>
                <Select
                  v-model="draftSettings.status"
                  input-id="measurement-unit-status"
                  aria-labelledby="measurement-unit-status-label"
                  :options="statusOptions"
                  option-label="label"
                  option-value="value"
                  append-to="self"
                  :pt="{ label: { autofocus: true } }"
                  fluid
                />
              </div>
              <template v-if="compact">
                <div>
                  <label id="measurement-unit-sort-label" for="measurement-unit-sort" class="mb-1 block text-sm font-medium">{{ t("Sort by") }}</label>
                  <Select
                    v-model="draftSettings.order_by" input-id="measurement-unit-sort" aria-labelledby="measurement-unit-sort-label"
                    :options="sortOptions" option-label="label" option-value="value" append-to="self" fluid
                  />
                </div>
                <div>
                  <label id="measurement-unit-direction-label" for="measurement-unit-direction" class="mb-1 block text-sm font-medium">{{ t("Direction") }}</label>
                  <Select
                    v-model="draftSettings.order_direction" input-id="measurement-unit-direction" aria-labelledby="measurement-unit-direction-label"
                    :options="directions" option-label="label" option-value="value" append-to="self" fluid
                  />
                </div>
                <div>
                  <label id="measurement-unit-size-label" for="measurement-unit-size" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label>
                  <Select
                    v-model="draftSettings.per_page" input-id="measurement-unit-size" aria-labelledby="measurement-unit-size-label"
                    :options="pageSizes" append-to="self" fluid
                  />
                </div>
              </template>
              <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-3 dark:border-surface-700">
                <Button v-if="compact" :label="t('Reset')" severity="secondary" outlined @click="draftSettings = { ...defaultSettings }" />
                <Button v-else :label="t('Clear')" severity="secondary" outlined :disabled="draftSettings.status === 'all'" @click="draftSettings.status = 'all'" />
                <Button :label="t('Apply')" @click="applySettings" />
              </div>
            </div>
          </component>

          <p role="status" class="mt-1 min-h-6 text-sm text-surface-600 dark:text-surface-300">{{ loading ? t("Loading…") : "" }}</p>
          <div :aria-busy="loading">
            <div v-if="failedQuery" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t("Could not load measurement units") }}</p>
              <Button :label="t('Retry')" outlined @click="visit(failedQuery)" />
            </div>
            <div v-else-if="stalePage && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t("This page is no longer available") }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="recoverPage" />
            </div>
            <div v-else-if="!rows.length && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!hasQuery && !meta.total" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(hasQuery ? "No results found" : "No measurement units found") }}</p>
              <Button v-if="hasQuery" :label="t(applied.status ? 'Clear search and filters' : 'Clear search')" severity="secondary" outlined @click="clearQuery" />
              <Button v-else-if="!meta.total" v-can="'measurement_unit.create'" :label="t('Add Measurement Unit')" icon="fa fa-plus" @click="openEditor(null)" />
            </div>
            <DataTable
              v-else-if="!compact"
              :value="rows"
              data-key="id"
              lazy
              resizable-columns
              :sort-field="applied.order_by"
              :sort-order="applied.order_direction === 'desc' ? -1 : 1"
              :pt="{ table: { class: 'w-full table-fixed' } }"
              @sort="sortTable"
            >
              <Column
                v-for="column in columns"
                :key="column.field"
                :field="column.field"
                :header="t(column.label)"
                :pt="{
                  columnHeaderContent: { class: 'min-w-0 flex-wrap gap-y-1' },
                  columnTitle: { class: 'min-w-0 whitespace-normal wrap-anywhere' },
                  sort: { class: 'shrink-0' },
                }"
                sortable
                class="wrap-anywhere"
              />
              <Column :header="t('Status')" class="w-28">
                <template #body="{ data }">
                  <Tag :value="t(data.deleted_at ? 'Archived' : 'Active')" :severity="data.deleted_at ? 'secondary' : 'success'" />
                </template>
              </Column>
              <Column :header="t('Actions')" class="w-44">
                <template #body="{ data }">
                  <div class="flex gap-1">
                    <Button
                      v-can="primaryAction(data).permission"
                      v-tooltip.top="t(primaryAction(data).label)"
                      :aria-label="t(primaryAction(data).label)"
                      :icon="primaryAction(data).icon"
                      :disabled="mutating"
                      class="min-h-11 min-w-11"
                      severity="secondary" text rounded size="large"
                      @click="runPrimaryAction(data, $event)"
                    />
                    <Button
                      v-if="!data.deleted_at"
                      v-can="deleteAction.permission"
                      v-tooltip.top="t(deleteAction.label)"
                      :id="`measurement-unit-delete-${data.id}`"
                      :aria-label="t(deleteAction.label)"
                      :icon="deleteAction.icon"
                      :disabled="mutating"
                      class="desktop-delete min-h-11 min-w-11"
                      severity="danger" text rounded size="large"
                      @click="confirmStateChange(data, true, $event.currentTarget as HTMLElement)"
                    />
                  </div>
                </template>
              </Column>
            </DataTable>
            <ul v-else-if="rows.length" role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="unit in rows" :key="unit.id" class="flex flex-col gap-2 py-3">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere font-semibold">{{ unit.name }}</h2>
                  <div class="flex shrink-0 gap-1">
                    <Button
                      v-can="primaryAction(unit).permission"
                      v-tooltip.top="t(primaryAction(unit).label)"
                      :aria-label="t(primaryAction(unit).label)"
                      :icon="primaryAction(unit).icon"
                      :disabled="mutating"
                      class="min-h-11 min-w-11"
                      severity="secondary" text rounded size="large"
                      @click="runPrimaryAction(unit, $event)"
                    />
                    <Button
                      v-if="canDelete(unit)"
                      :id="`measurement-unit-more-${unit.id}`"
                      :aria-label="t('More actions: {name}', { name: unit.name })"
                      :aria-expanded="rowSheetOpen && rowActions?.unit.id === unit.id"
                      :aria-controls="rowSheetOpen && rowActions?.unit.id === unit.id ? 'measurement-unit-actions' : undefined"
                      :disabled="mutating"
                      aria-haspopup="dialog" icon="fa fa-ellipsis" severity="secondary" text rounded size="large"
                      @click="openRowActions(unit, $event)"
                    />
                  </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                  <span class="wrap-anywhere font-medium">{{ unit.abbreviation }}</span>
                  <Tag :value="t(unit.deleted_at ? 'Archived' : 'Active')" :severity="unit.deleted_at ? 'secondary' : 'success'" />
                </div>
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 wrap-anywhere text-sm text-surface-600 dark:text-surface-300">
                  <dt>{{ t("Created At") }}</dt><dd>{{ unit.created_at }}</dd>
                  <dt>{{ t("Updated At") }}</dt><dd>{{ unit.updated_at }}</dd>
                </dl>
              </li>
            </ul>
            <nav
              v-if="!stalePage && !failedQuery && meta.total"
              :aria-label="t('Pagination')"
              class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2"
              :class="compact ? 'flex-col text-center' : 'justify-between'"
            >
              <div class="flex flex-wrap items-center gap-2 text-sm" :class="{ 'text-surface-600 dark:text-surface-300': compact }">
                <span>{{ range }}</span>
                <Select
                  v-if="!compact"
                  :aria-label="t('Per page')"
                  :model-value="meta.per_page"
                  :options="pageSizes"
                  :disabled="loading"
                  @update:model-value="changeQuery({ per_page: $event })"
                />
              </div>
              <Paginator
                :first="first" :rows="meta.per_page" :total-records="meta.total"
                :page-link-size="resultsWidth >= 360 ? 3 : 1"
                template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                :pt="{ root: { class: '!p-0 !gap-0' } }"
                @page="pageChanged"
              />
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <Dialog
      v-if="compact"
      id="measurement-unit-actions"
      v-model:visible="rowSheetOpen"
      :header="rowActions?.unit.name"
      :style="sheetStyle"
      :pt="{ title: { class: 'min-w-0 wrap-anywhere' } }"
      position="bottom" modal :draggable="false"
      @after-hide="finishRowActions"
    >
      <p v-if="rowActions" class="!m-0 wrap-anywhere">{{ t("Abbreviation") }}: {{ rowActions.unit.abbreviation }}</p>
      <div v-if="rowActions && canStillDelete(rowActions.unit)" class="mt-4 flex flex-col gap-2 border-t border-surface-300 pt-4 dark:border-surface-700">
        <Button
          v-can="deleteAction.permission" :label="t(deleteAction.label)" :icon="deleteAction.icon"
          severity="danger" outlined class="!min-h-12 w-full" @click="chooseDelete"
        />
      </div>
    </Dialog>
    <ItemEditor v-model:show-modal="showEditor" :measurement-unit="selected" @closed="focusResultsIfUnfocused" />
  </main>
</template>

<style scoped>
.desktop-delete:not(:hover, :focus-visible, :active) {
  color: var(--p-button-text-secondary-color);
}
</style>
