<script setup lang="ts">
import { computed, onBeforeUnmount, shallowRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import {
  Badge, Button, Card, Column, DataTable, IconField, InputIcon, InputText, Popover, Select, Tag,
  type DataTablePageEvent, type DataTableSortEvent,
} from "primevue";
import AppLayout from "@layouts/admin.vue";
import type { ActivityLogCollection, ActivityLogFilters, ActivityLogProperties } from "@app-types/activity-log-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{ activityLogs: ActivityLogCollection; filters: ActivityLogFilters }>();
const { t } = useI18n();
const search = shallowRef(props.filters.filter ?? "");
const draftEvent = shallowRef<string | null>(props.filters.event);
const filterPopover = shallowRef<InstanceType<typeof Popover> | null>(null);
const loading = shallowRef(false);
const failed = shallowRef(false);
const activeFilterCount = computed(() => Number(Boolean(props.filters.event)));
const hasQuery = computed(() => Boolean(props.filters.event || props.filters.filter));
const eventOptions = computed(() => [
  { label: t("All Events"), value: null },
  { label: t("Created"), value: "created" },
  { label: t("Updated"), value: "updated" },
  { label: t("Deleted"), value: "deleted" },
  { label: t("Restored"), value: "restored" },
]);

type Query = ActivityLogFilters & { page: number };
let lastQuery: Query = { ...props.filters, page: props.activityLogs.meta.current_page };
let sequence = 0;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let syncingSearch = false;

function visit(overrides: Partial<Query> = {}) {
  const query: Query = {
    ...props.filters,
    page: 1,
    ...overrides,
  };
  lastQuery = query;
  const request = ++sequence;
  loading.value = true;
  failed.value = false;
  router.visit(route("activity-logs"), {
    data: { ...query },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onError: () => { if (request === sequence) failed.value = true; },
    onHttpException: () => { if (request === sequence) failed.value = true; return false; },
    onNetworkError: () => { if (request === sequence) failed.value = true; return false; },
    onFinish: () => { if (request === sequence) loading.value = false; },
  });
}

watch(search, (value, _previous, onCleanup) => {
  if (syncingSearch) return;
  searchTimer = setTimeout(() => visit({ filter: value || null }), 300);
  onCleanup(() => clearTimeout(searchTimer));
}, { flush: "sync" });

watch(() => props.filters.filter, (value) => {
  if (!loading.value && (value ?? "") !== search.value) {
    syncingSearch = true;
    search.value = value ?? "";
    syncingSearch = false;
  }
});

function toggleFilters(event: Event) {
  draftEvent.value = props.filters.event;
  filterPopover.value?.toggle(event);
}

function applyFilters() {
  clearTimeout(searchTimer);
  filterPopover.value?.hide();
  visit({ event: draftEvent.value, filter: search.value || null });
}

function clearQuery() {
  clearTimeout(searchTimer);
  syncingSearch = true;
  search.value = "";
  syncingSearch = false;
  draftEvent.value = null;
  visit({ filter: null, event: null });
}

function onPage(event: DataTablePageEvent) {
  clearTimeout(searchTimer);
  visit({ page: event.page + 1, per_page: event.rows, filter: search.value || null });
}

function onSort(event: DataTableSortEvent) {
  clearTimeout(searchTimer);
  visit({
    order_by: typeof event.sortField === "string" ? event.sortField : "created_at",
    order_direction: event.sortOrder === 1 ? "asc" : "desc",
    filter: search.value || null,
  });
}

onBeforeUnmount(() => clearTimeout(searchTimer));

function eventLabel(event: string | null) {
  const labels: Record<string, string> = { created: "Created", updated: "Updated", deleted: "Deleted", restored: "Restored" };
  return event ? t(labels[event] ?? event) : "—";
}

function eventSeverity(event: string | null) {
  const severities: Record<string, "success" | "info" | "danger" | "warn"> = {
    created: "success", updated: "info", deleted: "danger", restored: "warn",
  };
  return event ? severities[event] ?? "secondary" : "secondary";
}

function fieldName(key: string) {
  return key.split("_").map((word) => word.charAt(0).toUpperCase() + word.slice(1)).join(" ");
}

function changeKeys(properties: ActivityLogProperties | null | undefined) {
  return [...new Set([...Object.keys(properties?.old ?? {}), ...Object.keys(properties?.attributes ?? {})])];
}

const textChangeLabels = new Map<string, string>([
  ["name", "Name changed"],
  ["first_name", "First name changed"],
  ["last_name", "Last name changed"],
  ["email", "Email changed"],
  ["username", "Username changed"],
  ["phone", "Phone changed"],
  ["abbreviation", "Abbreviation changed"],
]);

function recognizedTextChanges(fields: string[] | null | undefined) {
  return (fields ?? []).flatMap((field) => {
    const label = textChangeLabels.get(field);
    return label ? [label] : [];
  });
}

function displayValue(value: unknown) {
  if (value === null || value === undefined) return "—";
  if (typeof value === "boolean") return value ? t("Yes") : t("No");
  return typeof value === "object" ? JSON.stringify(value) : String(value);
}
</script>

<template>
  <div>
    <h2 class="text-2xl font-bold mb-3">{{ t("Activity Log") }}</h2>
    <Card class="border border-surface-200 dark:border-surface-700 !shadow-none">
      <template #content>
        <DataTable
          :value="failed ? [] : props.activityLogs.data"
          :loading="loading"
          :total-records="failed ? 0 : props.activityLogs.meta.total"
          :rows="props.activityLogs.meta.per_page"
          :first="failed ? 0 : (props.activityLogs.meta.current_page - 1) * props.activityLogs.meta.per_page"
          :sort-field="props.filters.order_by"
          :sort-order="props.filters.order_direction === 'asc' ? 1 : -1"
          :paginator="!failed"
          :rows-per-page-options="[15, 25, 50, 100]"
          lazy resizable-columns scrollable
          @page="onPage" @sort="onSort"
        >
          <template #header>
            <div class="flex flex-wrap items-center gap-2">
              <Button
                type="button" icon="fa fa-filter" :label="t('Filters')" :aria-label="t('Filters')"
                :severity="activeFilterCount ? 'primary' : 'secondary'" outlined @click="toggleFilters" />
              <Badge v-if="activeFilterCount > 0" :value="activeFilterCount" severity="primary" />
              <IconField class="w-full sm:w-80 sm:ml-auto">
                <InputIcon class="fa fa-search" />
                <InputText v-model="search" :aria-label="t('Search activity logs')" :placeholder="t('Search')" maxlength="255" class="w-full" />
              </IconField>
            </div>
            <Popover ref="filterPopover" :aria-label="t('Filters')">
              <div class="flex flex-col gap-4 p-2">
                <div>
                  <label for="activity-event" class="block text-sm font-medium mb-1">{{ t("Event") }}</label>
                  <Select input-id="activity-event" v-model="draftEvent" :options="eventOptions" option-label="label" option-value="value" class="w-full" />
                </div>
                <div class="flex justify-end gap-2">
                  <Button :label="t('Clear')" severity="secondary" text @click="draftEvent = null" />
                  <Button :label="t('Apply')" @click="applyFilters" />
                </div>
              </div>
            </Popover>
          </template>
          <template #empty>
            <div v-if="failed" class="flex flex-col items-center gap-3 py-8" role="alert">
              <span>{{ t("Could not load activity logs") }}</span>
              <Button :label="t('Retry')" @click="visit(lastQuery)" />
            </div>
            <div v-else-if="!loading && hasQuery" class="flex flex-col items-center gap-3 py-8">
              <span>{{ t("No activity matches your filters") }}</span>
              <Button :label="t('Clear search and filters')" severity="secondary" outlined @click="clearQuery" />
            </div>
            <div v-else-if="!loading" class="flex flex-col items-center gap-3 py-8 text-surface-600 dark:text-surface-300">
              <i class="fa fa-folder-open text-4xl" aria-hidden="true"></i>
              <span>{{ t("No activity found") }}</span>
            </div>
          </template>
          <Column field="event" :header="t('Event')" sortable>
            <template #body="{ data }">
              <div class="min-w-48 break-words">
                <Tag :severity="eventSeverity(data.event)" :value="eventLabel(data.event)" />
                <div class="mt-2">{{ t("Description") }}: {{ data.description === "activity" ? t("Activity") : data.description }}</div>
              </div>
            </template>
          </Column>
          <Column field="subject_type" :header="t('Subject')">
            <template #body="{ data }">{{ data.subject_type ? `${t(data.subject_type)} #${data.subject_id}` : "—" }}</template>
          </Column>
          <Column field="causer" :header="t('Caused By')">
            <template #body="{ data }">
              {{ data.causer?.full_name ?? (data.causer?.id != null ? `${t("User")} #${data.causer.id}` : t("System")) }}
            </template>
          </Column>
          <Column field="properties" :header="t('Changes')">
            <template #body="{ data }">
              <div v-if="changeKeys(data.properties).length || recognizedTextChanges(data.text_change_fields).length" class="min-w-48">
                <div v-for="label in recognizedTextChanges(data.text_change_fields)" :key="label" class="mb-2 break-words">
                  {{ t(label) }}
                </div>
                <div v-for="key in changeKeys(data.properties)" :key="key" class="mb-2 break-words">
                  <span class="font-semibold">{{ t(fieldName(key)) }}:</span>
                  <div v-if="data.properties?.old && Object.prototype.hasOwnProperty.call(data.properties.old, key)">
                    {{ t("Before") }}: {{ displayValue(data.properties.old[key]) }}
                  </div>
                  <div v-if="data.properties?.attributes && Object.prototype.hasOwnProperty.call(data.properties.attributes, key)">
                    {{ t("After") }}: {{ displayValue(data.properties.attributes[key]) }}
                  </div>
                </div>
              </div>
              <span v-else>—</span>
            </template>
          </Column>
          <Column field="created_at" :header="t('Date')" sortable />
        </DataTable>
      </template>
    </Card>
  </div>
</template>
