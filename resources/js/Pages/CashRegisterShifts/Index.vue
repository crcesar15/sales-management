<script setup lang="ts">
import { Button, Card, Paginator, Select, type PageState } from "primevue";
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { route } from "ziggy-js";
import AppLayout from "@layouts/admin.vue";
import AdminPageHeader from "@layouts/Components/AdminPageHeader.vue";
import OpenShiftDialog from "@pages/CashRegisterShifts/Components/OpenShiftDialog.vue";
import ShiftFiltersPanel from "@pages/CashRegisterShifts/Components/ShiftFilters.vue";
import ShiftList from "@pages/CashRegisterShifts/Components/ShiftList.vue";
import { useAuth } from "@composables/useAuth";
import { useDatetimeFormatter } from "@composables/useDatetimeFormatter";
import type { RegisterOption, ShiftFilters, ShiftListResponse } from "@app-types/cash-register-types";

defineOptions({ layout: AppLayout });

const props = defineProps<{
  shifts: ShiftListResponse;
  filters: ShiftFilters;
  registers: RegisterOption[];
  openingRegisters: RegisterOption[];
  cashiers: Array<{ id: number; full_name: string }>;
  stores: Array<{ id: number; name: string }>;
}>();

const { t } = useI18n();
const { formatDatetime, formatDateOnly } = useDatetimeFormatter();
const page = usePage();
const meta = computed(() => props.shifts.meta);
const results = useTemplateRef<HTMLElement>("results");
const resultsWidth = shallowRef(0);
const compactSettings = computed(() => resultsWidth.value < 640);
watch(results, (element, _, onCleanup) => {
  if (!element) return;
  const observer = new ResizeObserver(([entry]) => { resultsWidth.value = entry.contentRect.width; });
  observer.observe(element);
  onCleanup(() => observer.disconnect());
});

const applied = computed(() => ({
  ...props.filters,
  status: !props.filters.status || props.filters.status === "all" ? undefined : props.filters.status,
  date_basis: props.filters.date_basis ?? "opened",
  per_page: meta.value.per_page,
  page: meta.value.current_page,
}));
const activeFilterCount = computed(() => {
  const { status, store_id, cash_register_id, user_id, date_from, date_to, date_basis, report_to } = applied.value;
  return [status, store_id, cash_register_id, user_id, date_from, date_to, date_basis === "closed", report_to].filter(Boolean).length;
});
const pageSizes = computed(() => [...new Set([10, 20, 50, 100, meta.value.per_page])].sort((a, b) => a - b));
const first = computed(() => (meta.value.current_page - 1) * meta.value.per_page);
const stalePage = computed(() => meta.value.total > 0 && meta.value.current_page > meta.value.last_page);
const range = computed(() => t("Showing {start}–{end} of {total}", {
  start: first.value + 1,
  end: first.value + props.shifts.data.length,
  total: meta.value.total,
}));

const loading = shallowRef(false);
const failedQuery = shallowRef<ShiftFilters>();
watch(() => page.url, () => { if (!loading.value) failedQuery.value = undefined; });

function visit(query: ShiftFilters) {
  if (loading.value) return;
  loading.value = true;
  failedQuery.value = undefined;
  const fail = () => {
    failedQuery.value = query;
    return false;
  };
  const { store_id, date_basis, date_from, date_to, report_to, ...refinements } = query;
  const data = query.report_period ? refinements : { ...refinements, store_id, date_basis, date_from, date_to, report_to };
  router.visit(route("shifts"), {
    data: { ...data, page: query.page === 1 ? undefined : query.page },
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onError: fail,
    onHttpException: fail,
    onNetworkError: fail,
    onFinish: () => { loading.value = false; },
  });
}

function applyFilters(filters: ShiftFilters) {
  visit({ ...filters, page: 1 });
}

function pageChanged({ page: index, rows }: PageState) {
  visit({ ...applied.value, page: index + 1, per_page: rows });
}

function recoverResults(query: ShiftFilters) {
  visit(query);
  nextTick(() => { if (document.activeElement === document.body) results.value?.focus(); });
}

const { can } = useAuth();
const canOpenShift = computed(() => can("shift.open"));
const showOpenDialog = ref(false);
watch(canOpenShift, (allowed) => {
  if (!allowed) showOpenDialog.value = false;
});
const onShiftOpened = () => {
  showOpenDialog.value = false;
  router.visit(route("shifts"), { preserveState: false });
};
</script>

<template>
  <main class="min-w-0">
    <AdminPageHeader :title="t('Shifts')" title-id="shifts-title" class="mb-4">
      <template #actions>
        <Button v-if="canOpenShift" :label="t('Open Shift')" icon="fa fa-clock" @click="showOpenDialog = true" />
      </template>
    </AdminPageHeader>

    <Card class="min-w-0">
      <template #content>
        <section ref="results" aria-labelledby="shifts-title" tabindex="-1" class="@container min-w-0">
          <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div role="status" class="text-sm text-surface-600 dark:text-surface-300">
              <p v-if="loading" class="m-0">{{ t("Loading…") }}</p>
              <p v-else-if="!failedQuery" class="m-0">{{ t("Shifts found: {total}", { total: meta.total }) }}</p>
              <p v-if="applied.date_basis === 'closed'" class="m-0">
                {{ t("Shifts closed in the selected period") }}
                <span v-if="applied.report_period">
                  · {{ t("Dashboard reporting period: {from} to {to}", {
                    from: formatDateOnly(applied.date_from ?? null), to: formatDateOnly(applied.date_to ?? null),
                  }) }}
                </span>
                <span v-else-if="applied.report_to"> · {{ t("Before {time}", { time: formatDatetime(applied.report_to) }) }}</span>
              </p>
              <p v-else-if="applied.report_to" class="m-0">{{ t("Before {time}", { time: formatDatetime(applied.report_to) }) }}</p>
            </div>
            <ShiftFiltersPanel
              :applied="applied" :count="activeFilterCount" :compact="compactSettings" :loading="loading"
              :stores="stores" :registers="registers" :cashiers="cashiers" :page-sizes="pageSizes"
              class="ms-auto" @apply="applyFilters"
            />
          </div>

          <div class="mt-4" :aria-busy="loading">
            <div v-if="failedQuery" class="grid justify-items-center gap-3 py-8 text-center">
              <p role="alert">{{ t("Could not load shifts") }}</p>
              <Button :label="t('Retry')" outlined @click="recoverResults(failedQuery)" />
            </div>
            <div v-else-if="stalePage && !loading" class="grid justify-items-center gap-3 py-8 text-center">
              <p>{{ t("This page is no longer available") }}</p>
              <Button :label="t('Back to first page')" severity="secondary" outlined @click="recoverResults({ ...applied, page: 1 })" />
            </div>
            <div v-else-if="!shifts.data.length" class="grid justify-items-center gap-3 py-8 text-center text-surface-600 dark:text-surface-300">
              <div v-if="loading" aria-hidden="true" class="grid w-full gap-3">
                <div v-for="row in 3" :key="row" class="h-12 rounded bg-surface-100 dark:bg-surface-800" />
              </div>
              <template v-else-if="activeFilterCount">
                <p>{{ t("No results found") }}</p>
                <Button :label="t('Clear filters')" severity="secondary" outlined @click="recoverResults({ per_page: meta.per_page, page: 1 })" />
              </template>
              <template v-else>
                <i class="fa fa-folder-open text-xl" aria-hidden="true" />
                <p>{{ t("No shifts found") }}</p>
                <Button v-if="canOpenShift" :label="t('Open Shift')" icon="fa fa-clock" severity="secondary" outlined @click="showOpenDialog = true" />
              </template>
            </div>
            <ShiftList v-else :shifts="shifts.data" :list-url="page.url" :stacked="resultsWidth < 960" />

            <nav
              v-if="!failedQuery && !stalePage && shifts.data.length"
              :aria-label="t('Pagination')"
              class="mt-4 flex flex-col items-center gap-2 text-center @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:justify-between"
            >
              <div class="flex items-center gap-3 text-sm text-surface-600 dark:text-surface-300">
                <span>{{ range }}</span>
                <Select
                  v-if="!compactSettings" :aria-label="t('Per page')" :model-value="meta.per_page" :options="pageSizes"
                  :disabled="loading" @update:model-value="applyFilters({ ...applied, per_page: $event })"
                />
              </div>
              <div @click.capture="loading && $event.stopPropagation()">
                <Paginator
                  :first="first" :rows="meta.per_page" :total-records="meta.total"
                  :page-link-size="resultsWidth >= 360 ? 3 : 1"
                  template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
                  :pt="{ root: { class: '!p-0 !gap-0' } }" @page="pageChanged"
                />
              </div>
            </nav>
          </div>
        </section>
      </template>
    </Card>
    <OpenShiftDialog v-model:visible="showOpenDialog" :registers="openingRegisters" @shift-opened="onShiftOpened" />
  </main>
</template>
