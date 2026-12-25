<script setup lang="ts">
import { Button } from "primevue";
import { computed, ref, shallowRef } from "vue";
import { useI18n } from "vue-i18n";
import type { SalesOrderListSettings, SalesOrderSortField } from "@/Types/sales-order-types";

const props = defineProps<{
  compact: boolean;
  applied: SalesOrderListSettings;
  defaults: SalesOrderListSettings;
  resumedDraft?: { settings: SalesOrderListSettings; clearReportCutoff: boolean };
  focusControl?: string;
  appliedCount: number;
  reportPeriod: boolean;
  reportCutoff: boolean;
  stores: { id: number; name: string }[];
  saleStatuses: { label: string; value: SalesOrderListSettings["status"] }[];
  paymentStatuses: { label: string; value: SalesOrderListSettings["payment_status"] }[];
  sortOptions: { label: string; value: SalesOrderSortField }[];
  pageSizes: number[];
}>();

const emit = defineEmits<{
  apply: [settings: SalesOrderListSettings, clearReportCutoff: boolean];
  dismiss: [];
}>();

const { t } = useI18n();
const draft = ref({ ...(props.resumedDraft?.settings ?? props.applied) });
const clearReportCutoff = shallowRef(props.resumedDraft?.clearReportCutoff ?? false);
const initialFocus = props.focusControl ?? "sales-store-filter";

function snapshot() {
  return { settings: { ...draft.value }, clearReportCutoff: clearReportCutoff.value };
}

defineExpose({ snapshot });
const invalidDates = computed(() => Boolean(draft.value.from && draft.value.to && draft.value.to < draft.value.from));
const dirty = computed(() => (clearReportCutoff.value && props.reportCutoff) ||
  (Object.keys(draft.value) as (keyof SalesOrderListSettings)[]).some(key => draft.value[key] !== props.applied[key]));
const formControl = "sales-filter-control min-h-11 w-full min-w-0 rounded-md border border-surface-400 bg-surface-0 px-2.5 text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary dark:border-surface-500 dark:bg-surface-900 dark:scheme-dark";

function reset() {
  const { order_by, order_direction, per_page } = draft.value;
  draft.value = props.compact ? { ...props.defaults } : { ...props.defaults, order_by, order_direction, per_page };
  clearReportCutoff.value = true;
}

function apply(event: SubmitEvent) {
  if (invalidDates.value) {
    (event.currentTarget as HTMLFormElement).querySelector<HTMLInputElement>("#sales-date-to")?.focus();
    return;
  }
  const { settings, clearReportCutoff } = snapshot();
  emit("apply", settings, clearReportCutoff);
}
</script>

<template>
  <form class="flex min-h-0 flex-col" novalidate @submit.prevent="apply">
    <header v-if="!compact" class="flex items-start justify-between gap-3 border-b border-surface-200 px-4 py-3 dark:border-surface-700">
      <div>
        <h2 id="sales-filter-heading" class="!m-0 text-base font-semibold">{{ t("Sales filters") }}</h2>
        <p class="!m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Changes take effect when you apply them.") }}</p>
      </div>
      <Button id="sales-filters-close" :autofocus="initialFocus === 'sales-filters-close'" type="button" icon="fa fa-xmark" :aria-label="t('Close filters')" severity="secondary" text rounded class="min-h-11 min-w-11 shrink-0" @click="emit('dismiss')" />
    </header>
    <div class="flex min-h-0 flex-col gap-3 overflow-y-auto overscroll-contain px-4 py-3">
      <p v-if="compact" class="!m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Changes take effect when you apply them.") }}</p>
      <p v-if="reportPeriod" class="!m-0 text-sm text-surface-600 dark:text-surface-300">
        {{ t("Changing the store, dates or date basis leaves the Dashboard reporting period.") }}
      </p>
      <div>
        <label for="sales-store-filter" class="mb-1 block text-sm font-medium">{{ t("Store") }}</label>
        <select id="sales-store-filter" v-model="draft.store_id" :class="formControl" :autofocus="initialFocus === 'sales-store-filter'">
          <option :value="null">{{ t("All permitted stores") }}</option>
          <option v-for="store in stores" :key="store.id" :value="store.id">{{ store.name }}</option>
        </select>
      </div>
      <fieldset class="min-w-0 space-y-2 rounded-md border border-surface-200 px-3 pb-3 dark:border-surface-700">
        <legend class="px-1 text-sm font-semibold">{{ t("Period") }}</legend>
        <div>
          <label for="sales-date-basis" class="mb-1 block text-sm font-medium">{{ t("Use date of") }}</label>
          <select id="sales-date-basis" v-model="draft.date_basis" :class="formControl" :autofocus="initialFocus === 'sales-date-basis'">
            <option value="created">{{ t("Creation") }}</option>
            <option value="fulfilled">{{ t("Delivery") }}</option>
          </select>
        </div>
        <div class="sales-filter-pair grid gap-2">
          <div class="min-w-0">
            <label for="sales-date-from" class="mb-1 block text-sm font-medium">{{ t("From") }}</label>
            <input id="sales-date-from" v-model="draft.from" :class="formControl" :autofocus="initialFocus === 'sales-date-from'" type="date" />
          </div>
          <div class="min-w-0">
            <label for="sales-date-to" class="mb-1 block text-sm font-medium">{{ t("To") }}</label>
            <input id="sales-date-to" v-model="draft.to" :class="formControl" :autofocus="initialFocus === 'sales-date-to'" type="date" :aria-invalid="invalidDates || undefined" :aria-describedby="invalidDates ? 'sales-date-error' : undefined" />
          </div>
        </div>
        <p v-if="invalidDates" id="sales-date-error" role="alert" class="!m-0 text-sm text-red-700 dark:text-red-300">{{ t("The end date cannot be before the start date.") }}</p>
        <p v-if="draft.date_basis === 'fulfilled'" class="!m-0 text-sm text-surface-600 dark:text-surface-300">{{ t("Only fulfilled and completed sales are included.") }}</p>
      </fieldset>
      <div class="sales-filter-pair grid gap-2">
        <div class="min-w-0">
          <label for="sales-status-filter" class="mb-1 block text-sm font-medium">{{ t("Sale status") }}</label>
          <select id="sales-status-filter" v-model="draft.status" :class="formControl" :autofocus="initialFocus === 'sales-status-filter'">
            <option v-for="status in saleStatuses" :key="status.value" :value="status.value">{{ status.label }}</option>
          </select>
        </div>
        <div class="min-w-0">
          <label for="sales-payment-filter" class="mb-1 block text-sm font-medium">{{ t("Payment Status") }}</label>
          <select id="sales-payment-filter" v-model="draft.payment_status" :class="formControl" :autofocus="initialFocus === 'sales-payment-filter'">
            <option v-for="status in paymentStatuses" :key="status.value" :value="status.value">{{ status.label }}</option>
          </select>
        </div>
      </div>
      <p v-if="draft.payment_status === 'unpaid'" class="!m-0 text-sm text-surface-600 dark:text-surface-300">
        {{ t("Unpaid includes delivered sales with a balance, even if partially paid.") }}
      </p>
      <fieldset v-if="compact" class="min-w-0 space-y-2 rounded-md border border-surface-200 px-3 pb-3 dark:border-surface-700">
        <legend class="px-1 text-sm font-semibold">{{ t("Sort and pagination") }}</legend>
        <div class="sales-filter-pair grid gap-2">
          <div class="min-w-0">
            <label for="sales-sort-field" class="mb-1 block text-sm font-medium">{{ t("Sort by") }}</label>
            <select id="sales-sort-field" v-model="draft.order_by" :class="formControl">
              <option v-for="option in sortOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </div>
          <div class="min-w-0">
            <label for="sales-sort-direction" class="mb-1 block text-sm font-medium">{{ t("Direction") }}</label>
            <select id="sales-sort-direction" v-model="draft.order_direction" :class="formControl">
              <option value="asc">{{ t("Ascending") }}</option>
              <option value="desc">{{ t("Descending") }}</option>
            </select>
          </div>
        </div>
        <div>
          <label for="sales-sheet-size" class="mb-1 block text-sm font-medium">{{ t("Per page") }}</label>
          <select id="sales-sheet-size" v-model="draft.per_page" :class="formControl">
            <option v-for="size in pageSizes" :key="size" :value="size">{{ size }}</option>
          </select>
        </div>
      </fieldset>
    </div>
    <footer class="flex flex-wrap items-center justify-end gap-x-4 gap-y-2 border-t border-surface-200 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-surface-700">
      <p role="status" class="!m-0 mr-auto text-sm text-surface-600 dark:text-surface-300">
        {{ appliedCount ? t("{count} applied filters", appliedCount) : t("No filters applied") }}<template v-if="dirty"> · {{ t("Unapplied changes") }}</template>
      </p>
      <div class="flex gap-2">
        <Button id="sales-filters-reset" :autofocus="initialFocus === 'sales-filters-reset'" :label="t(compact ? 'Reset' : 'Clear')" type="button" severity="secondary" outlined class="min-h-11" @click="reset" />
        <Button id="sales-filters-apply" :autofocus="initialFocus === 'sales-filters-apply'" :label="t('Apply')" type="submit" class="min-h-11" />
      </div>
    </footer>
  </form>
</template>

<style scoped>
.sales-filter-control {
  /* Native pickers follow the approved mockup without nesting scrollable overlays. */
  color: inherit;
}

@media (width >= 23rem) {
  .sales-filter-pair {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
