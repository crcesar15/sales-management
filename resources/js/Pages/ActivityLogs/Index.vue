<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, shallowRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import {
  Button, Card, Column, DataTable, Dialog, Paginator, Select, Tag,
  type DataTableSortEvent,
} from "primevue";
import AppLayout from "@layouts/admin.vue";
import AuditToolbar from "./AuditToolbar.vue";
import type { ActivityLog, ActivityLogCollection, ActivityLogFilters, ActivityLogProperties } from "@app-types/activity-log-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{ activityLogs: ActivityLogCollection; filters: ActivityLogFilters }>();
const { t } = useI18n();
const search = shallowRef(props.filters.filter ?? "");
const loading = shallowRef(false);
const failed = shallowRef(false);
const compact = shallowRef(false);
const mobilePagination = shallowRef<HTMLElement | null>(null);
const mobilePaginationWidth = shallowRef(0);
const selectedActivity = shallowRef<ActivityLog | null>(null);
const showChanges = shallowRef(false);
function openChanges(activity: ActivityLog) {
  selectedActivity.value = activity;
  showChanges.value = true;
}
let compactQuery: MediaQueryList | undefined;
const updateCompact = () => { compact.value = compactQuery?.matches ?? false; };
onMounted(() => {
  compactQuery = window.matchMedia("(max-width: 767px)");
  updateCompact();
  compactQuery.addEventListener("change", updateCompact);
});
const hasQuery = computed(() => Boolean(props.filters.event || props.filters.filter));
watch(mobilePagination, (element, _previous, onCleanup) => {
  mobilePaginationWidth.value = 0;
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => {
    mobilePaginationWidth.value = entry.contentRect.width;
  });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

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

function applyFilters(event: string | null) {
  clearTimeout(searchTimer);
  visit({ event, filter: search.value || null });
}

function clearQuery() {
  clearTimeout(searchTimer);
  syncingSearch = true;
  search.value = "";
  syncingSearch = false;
  visit({ filter: null, event: null });
}

function onPage(event: { page: number; rows: number }) {
  if (loading.value) return;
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

onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  compactQuery?.removeEventListener("change", updateCompact);
});

const sortOptions = computed(() => [
  { label: t("Date, newest first"), value: "created_at:desc" },
  { label: t("Date, oldest first"), value: "created_at:asc" },
  { label: t("Event, ascending"), value: "event:asc" },
  { label: t("Event, descending"), value: "event:desc" },
  { label: t("Log name, ascending"), value: "log_name:asc" },
  { label: t("Log name, descending"), value: "log_name:desc" },
]);
const currentSort = computed(() => `${props.filters.order_by}:${props.filters.order_direction}`);
const rangeStart = computed(() => props.activityLogs.meta.total ? (props.activityLogs.meta.current_page - 1) * props.activityLogs.meta.per_page + 1 : 0);
const rangeEnd = computed(() => Math.min(props.activityLogs.meta.current_page * props.activityLogs.meta.per_page, props.activityLogs.meta.total));

function changeMobileSort(value: string) {
  const [order_by, order_direction] = value.split(":");
  if ((order_by !== "event" && order_by !== "created_at" && order_by !== "log_name") || (order_direction !== "asc" && order_direction !== "desc")) return;
  clearTimeout(searchTimer);
  visit({ order_by, order_direction, filter: search.value || null });
}

function changePageSize(per_page: number) {
  clearTimeout(searchTimer);
  visit({ per_page, filter: search.value || null });
}

function eventLabel(event: string | null) {
  const labels: Record<string, string> = { created: "Created", updated: "Updated", deleted: "Deleted", restored: "Restored" };
  return event ? t(labels[event] ?? event) : "—";
}

function meaningfulDescription(activity: ActivityLog) {
  const description = activity.description?.trim();
  if (!description) return "";
  const normalized = description.toLocaleLowerCase();
  const redundant = [ "activity", t("Activity"), activity.event, eventLabel(activity.event) ];
  return redundant.some((value) => value?.trim().toLocaleLowerCase() === normalized) ? "" : description;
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
          v-if="!compact"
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
            <AuditToolbar
              v-model="search" :event="props.filters.event" :compact="false"
              :current-sort="currentSort" :sort-options="sortOptions" @apply="applyFilters" @sort="changeMobileSort" />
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
          <Column field="subject_type" :header="t('Record')">
            <template #body="{ data }">
              <div class="min-w-48 break-words">
                <span class="font-medium">{{ data.subject_type ? `${t(data.subject_type)}${data.subject_id != null ? ` #${data.subject_id}` : ""}` : "—" }}</span>
                <div v-if="meaningfulDescription(data)" class="mt-2">{{ meaningfulDescription(data) }}</div>
              </div>
            </template>
          </Column>
          <Column field="event" :header="t('Event')" sortable>
            <template #body="{ data }"><Tag :severity="eventSeverity(data.event)" :value="eventLabel(data.event)" /></template>
          </Column>
          <Column field="causer" :header="t('Caused By')">
            <template #body="{ data }">
              {{ data.causer?.full_name ?? (data.causer?.id != null ? `${t("User")} #${data.causer.id}` : t("System")) }}
            </template>
          </Column>
          <Column field="created_at" :header="t('Date')" sortable />
          <Column :header="t('Actions')">
            <template #body="{ data }">
              <Button v-tooltip.top="t('View changes')" icon="fa fa-eye" :aria-label="t('View changes')" text rounded size="large" class="min-h-11 min-w-11" @click="openChanges(data)" />
            </template>
          </Column>
        </DataTable>
        <div v-else>
              <AuditToolbar
                v-model="search" :event="props.filters.event" :compact="true"
                :current-sort="currentSort" :sort-options="sortOptions" @apply="applyFilters" @sort="changeMobileSort" />
              <div v-if="loading" class="py-8 text-center" role="status">{{ t("Loading…") }}</div>
              <div v-else-if="failed" class="flex flex-col items-center gap-3 py-8" role="alert">
                <span>{{ t("Could not load activity logs") }}</span>
                <Button :label="t('Retry')" @click="visit(lastQuery)" />
              </div>
              <div v-else-if="!props.activityLogs.data.length && hasQuery" class="flex flex-col items-center gap-3 py-8">
                <span>{{ t("No activity matches your filters") }}</span>
                <Button :label="t('Clear search and filters')" severity="secondary" outlined @click="clearQuery" />
              </div>
              <div v-else-if="!props.activityLogs.data.length" class="flex flex-col items-center gap-3 py-8 text-surface-600 dark:text-surface-300">
                <i class="fa fa-folder-open text-4xl" aria-hidden="true"></i>
                <span>{{ t("No activity found") }}</span>
              </div>
              <ul v-else class="m-0 mt-4 list-none divide-y divide-surface-200 p-0 dark:divide-surface-700">
                <li v-for="activity in props.activityLogs.data" :key="activity.id">
                  <button type="button" class="flex w-full min-w-0 items-start gap-2 py-3 text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" @click="openChanges(activity)">
                    <span class="min-w-0 flex-1 break-words">
                      <span class="block font-medium">{{ activity.subject_type ? `${t(activity.subject_type)}${activity.subject_id != null ? ` #${activity.subject_id}` : ""}` : "—" }}</span>
                      <span v-if="meaningfulDescription(activity)" class="block">{{ meaningfulDescription(activity) }}</span>
                      <span class="mt-1 block text-sm text-surface-600 dark:text-surface-300">{{ eventLabel(activity.event) }} · {{ activity.causer?.full_name ?? (activity.causer?.id != null ? `${t("User")} #${activity.causer.id}` : t("System")) }}</span>
                      <span class="sr-only">{{ t("View changes") }}</span>
                    </span>
                    <span class="shrink-0 text-right text-sm text-surface-600 dark:text-surface-300">{{ activity.created_at ?? "—" }}</span>
                  </button>
                </li>
              </ul>
              <nav v-if="!failed" ref="mobilePagination" :aria-label="t('Pagination')" class="flex flex-col gap-3 pt-4 font-normal">
                <div class="flex items-center justify-between gap-2 text-sm">
                  <span>{{ t("Showing {start}–{end} of {total}", { start: rangeStart, end: rangeEnd, total: props.activityLogs.meta.total }) }}</span>
                  <div class="flex items-center gap-2">
                    <label id="activity-per-page-label" for="activity-per-page" class="sr-only">{{ t("Per page") }}</label>
                    <Select
                      input-id="activity-per-page" aria-labelledby="activity-per-page-label" :model-value="props.activityLogs.meta.per_page" :options="[15, 25, 50, 100]" :disabled="loading"
                      class="min-h-11" @update:model-value="changePageSize" />
                  </div>
                </div>
                <Paginator
                  :first="(props.activityLogs.meta.current_page - 1) * props.activityLogs.meta.per_page"
                  :rows="props.activityLogs.meta.per_page" :total-records="props.activityLogs.meta.total"
                  :page-link-size="mobilePaginationWidth >= 280 ? 3 : 1" :disabled="loading"
                  template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                  :pt="{ root: { style: { flexWrap: 'nowrap', padding: '0', gap: '0', justifyContent: 'center' } } }"
                  class="compact-paginator !flex-nowrap !gap-0 !p-0" @page="onPage" />
              </nav>
        </div>
      </template>
    </Card>
    <Dialog v-model:visible="showChanges" modal :header="t('Changes')" :style="{ width: 'min(36rem, 95vw)' }">
      <div v-if="selectedActivity && (changeKeys(selectedActivity.properties).length || recognizedTextChanges(selectedActivity.text_change_fields).length)">
        <div v-for="label in recognizedTextChanges(selectedActivity.text_change_fields)" :key="label" class="mb-3 break-words">
          {{ t(label) }}
        </div>
        <div v-for="key in changeKeys(selectedActivity.properties)" :key="key" class="mb-3 break-words">
          <span class="font-semibold">{{ t(fieldName(key)) }}:</span>
          <div v-if="selectedActivity.properties?.old && Object.prototype.hasOwnProperty.call(selectedActivity.properties.old, key)">
            {{ t("Before") }}: {{ displayValue(selectedActivity.properties.old[key]) }}
          </div>
          <div v-if="selectedActivity.properties?.attributes && Object.prototype.hasOwnProperty.call(selectedActivity.properties.attributes, key)">
            {{ t("After") }}: {{ displayValue(selectedActivity.properties.attributes[key]) }}
          </div>
        </div>
      </div>
      <p v-else>{{ t("No changes recorded") }}</p>
      <template #footer><Button :label="t('Close')" severity="secondary" @click="showChanges = false" /></template>
    </Dialog>
  </div>
</template>

<style scoped>
.compact-paginator :deep(.p-paginator-pages) {
  gap: 0;
}
</style>
