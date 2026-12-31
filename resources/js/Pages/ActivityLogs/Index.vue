<script setup lang="ts">
import { computed, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import { useI18n } from "vue-i18n";
import {
  Button, Card, Column, DataTable, Dialog, Paginator, Select, Tag,
  type DataTableSortEvent,
} from "primevue";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import AuditToolbar from "./AuditToolbar.vue";
import type { ActivityLog, ActivityLogCollection, ActivityLogFilters, ActivityLogProperties } from "@app-types/activity-log-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{ activityLogs: ActivityLogCollection; filters: ActivityLogFilters }>();
const { t } = useI18n();
const { formatDatetimeWithOffset } = useDatetimeFormatter();
const search = shallowRef(props.filters.filter ?? "");
const loading = shallowRef(false);
const failed = shallowRef(false);
const selectedActivity = shallowRef<ActivityLog | null>(null);
const showChanges = shallowRef(false);
const credentialSources = {
  admin_replacement: "Administrative replacement",
  own_change: "Account holder change",
  email_recovery: "Email recovery",
} as const;
const contextFields = computed(() => {
  const properties = selectedActivity.value?.properties;
  if (!properties) return [];
  const access = selectedActivity.value?.access_context;
  const recordIds = (ids?: number[]) => ids?.length ? ids.map((id) => `#${id}`).join(", ") : undefined;
  const names = (values?: string[]) => values?.length ? values.join(", ") : undefined;
  return [
    { label: "Previous timezone", value: properties.old_timezone },
    { label: "New timezone", value: properties.new_timezone },
    { label: "Effective time", value: properties.effective_at && formatDatetimeWithOffset(properties.effective_at) },
    { label: "Original receipt", value: properties.receipt_id },
    { label: "Original sale", value: properties.source_sales_order_id },
    { label: "Destination sale", value: properties.target_sales_order_id },
    { label: "Permissions added", value: names(access?.permissions_added) },
    { label: "Permissions removed", value: names(access?.permissions_removed) },
    { label: "Users added", value: recordIds(access?.members_added) },
    { label: "Users removed", value: recordIds(access?.members_removed) },
    { label: "Roles added", value: recordIds(access?.roles_added) },
    { label: "Roles removed", value: recordIds(access?.roles_removed) },
    { label: "Client IP address", value: access?.client_ip === null ? t("Unavailable") : access?.client_ip },
    { label: "Attempted identifier (unverified)", value: access?.attempted_identifier },
    { label: "Password change source", value: access?.source && t(credentialSources[access.source]) },
  ].filter(({ value }) => value != null);
});
function openChanges(activity: ActivityLog) {
  selectedActivity.value = activity;
  showChanges.value = true;
}

function restoreDetailFocus() {
  const trigger = document.getElementById(`activity-changes-${selectedActivity.value?.id}`);
  (trigger ?? results.value)?.focus();
}

const rows = computed(() => props.activityLogs.data);
const meta = computed(() => props.activityLogs.meta);
const pageSizes = computed(() => [...new Set([meta.value.per_page, 15, 25, 50, 100])].sort((a, b) => a - b));
const results = useTemplateRef<HTMLElement>("results");
const resultsWidth = shallowRef(0);
const compact = computed(() => resultsWidth.value < 800);
const hasQuery = computed(() => Boolean(props.filters.event || props.filters.filter));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: rows.value.length ? first.value + 1 : 0,
  end: rows.value.length ? first.value + rows.value.length : 0,
  total: meta.value.total,
}));
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);

watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});
onBeforeUnmount(() => clearTimeout(searchTimer));

type Query = ActivityLogFilters & { page: number };
let lastQuery: Query = { ...props.filters, page: props.activityLogs.meta.current_page };
let sequence = 0;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let syncingSearch = false;

function visit(overrides: Partial<Query> = {}) {
  const query: Query = {
    ...(loading.value ? lastQuery : props.filters),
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

function applyFilters(settings: Omit<ActivityLogFilters, "filter">) {
  clearTimeout(searchTimer);
  visit({ ...settings, filter: search.value || null });
}

function recoverPage() {
  clearTimeout(searchTimer);
  visit({ filter: search.value || null });
  results.value?.focus();
}

function clearQuery() {
  clearTimeout(searchTimer);
  syncingSearch = true;
  search.value = "";
  syncingSearch = false;
  visit({ filter: null, event: null });
  results.value?.querySelector<HTMLInputElement>("#activity-search")?.focus();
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

function recordLabel(activity: ActivityLog) {
  if (!activity.subject_type) return "—";
  return `${t(activity.subject_type)}${activity.subject_id != null ? ` #${activity.subject_id}` : ""}`;
}

function actorLabel(activity: ActivityLog) {
  if (activity.access_actor === "unverified_attempt") return t("Unauthenticated attempt");
  if (activity.access_actor === "unavailable") return t("Actor unavailable");
  return activity.causer?.full_name ?? (activity.causer?.id != null
    ? `${t("User")} #${activity.causer.id}`
    : t(activity.access_context ? "Actor unavailable" : "System"));
}

function eventLabel(activity: ActivityLog) {
  if (activity.access_context) return t(activity.description);
  const labels: Record<string, string> = { created: "Created", updated: "Updated", deleted: "Deleted", restored: "Restored" };
  return activity.event ? t(labels[activity.event] ?? activity.event) : "—";
}

function meaningfulDescription(activity: ActivityLog) {
  const description = activity.description?.trim();
  if (!description || activity.access_context) return "";
  const normalized = description.toLocaleLowerCase();
  const redundant = [ "activity", t("Activity"), activity.event, eventLabel(activity) ];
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
  <main class="min-w-0">
    <AdminPageHeader :title="t('Activity Log')" title-id="activity-logs-title" class="mb-4" />
    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="activity-logs-title" tabindex="-1" class="min-w-0">
          <AuditToolbar v-model="search" :filters="filters" :compact="compact" :page-sizes="pageSizes" @apply="applyFilters" />
          <p role="status" class="mt-1 min-h-6 text-sm text-surface-600 dark:text-surface-300">{{ loading ? t("Loading…") : "" }}</p>
          <div :aria-busy="loading">
            <div v-if="failed" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t("Could not load activity logs") }}</p>
              <Button :label="t('Retry')" outlined @click="visit(lastQuery)" />
            </div>
            <div v-else-if="stalePage" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t("This page is no longer available") }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="recoverPage" />
            </div>
            <div v-else-if="!rows.length" class="grid justify-items-center gap-3 py-8 text-center">
              <i v-if="!hasQuery" class="fa fa-folder-open text-xl text-surface-600 dark:text-surface-300" aria-hidden="true" />
              <p>{{ t(hasQuery ? "No activity matches your filters" : "No activity found") }}</p>
              <Button v-if="hasQuery" :label="t(filters.event ? 'Clear search and filters' : 'Clear search')" severity="secondary" outlined @click="clearQuery" />
            </div>
            <DataTable
              v-else-if="!compact" :value="rows" data-key="id" lazy resizable-columns
              :sort-field="filters.order_by" :sort-order="filters.order_direction === 'asc' ? 1 : -1"
              :pt="{ table: { class: 'w-full table-fixed' } }" @sort="onSort"
            >
              <Column field="subject_type" :header="t('Record')" class="wrap-anywhere">
                <template #body="{ data }">
                  <span class="font-medium">{{ recordLabel(data) }}</span>
                  <div v-if="meaningfulDescription(data)" class="mt-2">{{ meaningfulDescription(data) }}</div>
                </template>
              </Column>
              <Column field="event" :header="t('Event')" class="w-36 wrap-anywhere" sortable>
                <template #body="{ data }"><Tag :severity="eventSeverity(data.event)" :value="eventLabel(data)" /></template>
              </Column>
              <Column field="causer" :header="t('Caused By')" class="wrap-anywhere">
                <template #body="{ data }">{{ actorLabel(data) }}</template>
              </Column>
              <Column field="created_at" :header="t('Date')" class="w-60" sortable>
                <template #body="{ data }">
                  <time v-if="data.created_at" :datetime="data.created_at" class="tabular-nums">{{ formatDatetimeWithOffset(data.created_at) }}</time>
                  <span v-else>—</span>
                </template>
              </Column>
              <Column :header="t('Actions')" class="w-28">
                <template #body="{ data }">
                  <Button
                    :id="`activity-changes-${data.id}`" v-tooltip.top="t('View changes')" :aria-label="t('View changes')" icon="fa fa-eye"
                    severity="secondary" text rounded size="large" class="min-h-11 min-w-11" @click="openChanges(data)" />
                </template>
              </Column>
            </DataTable>
            <ul v-else role="list" class="m-0 list-none divide-y divide-surface-300 border-y border-surface-300 p-0 dark:divide-surface-700 dark:border-surface-700">
              <li v-for="activity in rows" :key="activity.id" class="flex flex-col gap-2 py-3">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="!m-0 min-w-0 flex-1 wrap-anywhere text-base! font-semibold">{{ recordLabel(activity) }}</h2>
                  <Button
                    :id="`activity-changes-${activity.id}`" v-tooltip.top="t('View changes')" :aria-label="t('View changes')" icon="fa fa-eye"
                    severity="secondary" text rounded size="large" class="min-h-11 min-w-11 shrink-0" @click="openChanges(activity)" />
                </div>
                <p v-if="meaningfulDescription(activity)" class="wrap-anywhere">{{ meaningfulDescription(activity) }}</p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 wrap-anywhere">
                  <Tag :severity="eventSeverity(activity.event)" :value="eventLabel(activity)" />
                  <span>{{ actorLabel(activity) }}</span>
                </div>
                <time v-if="activity.created_at" :datetime="activity.created_at" class="text-sm tabular-nums text-surface-600 dark:text-surface-300">
                  {{ formatDatetimeWithOffset(activity.created_at) }}
                </time>
                <span v-else>—</span>
              </li>
            </ul>
            <nav
              v-if="!stalePage && !failed && rows.length"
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
                  @update:model-value="onPage({ page: 0, rows: $event })"
                />
              </div>
              <Paginator
                :first="first" :rows="meta.per_page" :total-records="meta.total"
                :page-link-size="resultsWidth >= 360 ? 3 : 1"
                template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                :pt="{ root: { class: '!p-0 !gap-0' } }"
                :inert="loading" @page="onPage"
              />
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <Dialog v-model:visible="showChanges" @after-hide="restoreDetailFocus" modal :header="t('Changes')" :style="{ width: 'min(36rem, 95vw)' }">
      <div v-if="selectedActivity && (contextFields.length || changeKeys(selectedActivity.properties).length || recognizedTextChanges(selectedActivity.text_change_fields).length)">
        <dl v-if="contextFields.length" class="mb-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
          <template v-for="field in contextFields" :key="field.label">
            <dt class="font-semibold">{{ t(field.label) }}</dt>
            <dd class="m-0 wrap-anywhere">{{ field.value }}</dd>
          </template>
        </dl>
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
  </main>
</template>
